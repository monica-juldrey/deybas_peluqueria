<?php

namespace Tests\Feature\Admin;

use App\Models\Additive;
use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\Client;
use App\Models\Discount;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayment;
use App\Models\Service;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quincena settlement. The two invariants under test throughout: a service is
 * paid exactly once, and the per-service commission_amount is never rewritten by
 * a settlement.
 */
class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function employee(): User
    {
        return User::factory()->create(['role' => 'employee']);
    }

    private function client(): Client
    {
        return Client::create(['name' => 'Cliente', 'document' => 'D'.rand(100000, 999999)]);
    }

    private function service(): Service
    {
        return Service::create(['name' => 'Corte', 'base_price' => 100, 'duration_minutes' => 60, 'is_active' => true]);
    }

    /**
     * A closed attention with one service at the given final price.
     */
    private function closedService(
        User $employee,
        string $date,
        float $finalPrice,
        string $status = Attention::STATUS_CLOSED
    ): AttentionService {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => $date,
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => $status,
        ]);

        return $attention->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $employee->id,
            'estimated_price' => $finalPrice,
            'final_price' => $finalPrice,
            'duration_minutes' => 60,
            'commission_rate' => 50,
            'commission_amount' => $finalPrice * 0.5,
        ]);
    }

    private function settlePayload(User $employee, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $employee->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-15',
            'percentage' => 50,
            'loan_deduction' => 0,
        ], $overrides);
    }

    // ---------------------------------------------------------------- eligibility

    public function test_only_closed_and_paid_services_are_eligible(): void
    {
        $employee = $this->employee();

        $this->closedService($employee, '2026-09-05', 100, Attention::STATUS_CLOSED);
        $this->closedService($employee, '2026-09-06', 100, Attention::STATUS_PAID);
        $this->closedService($employee, '2026-09-07', 100, Attention::STATUS_RESERVED);
        $this->closedService($employee, '2026-09-08', 100, Attention::STATUS_IN_PROGRESS);
        $this->closedService($employee, '2026-09-09', 100, Attention::STATUS_CANCELLED);

        $eligible = app(PayrollService::class)->eligibleServices($employee->id, '2026-09-01', '2026-09-15');

        $this->assertCount(2, $eligible);
    }

    public function test_the_period_is_inclusive_on_both_ends(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-01', 100);
        $this->closedService($employee, '2026-09-15', 100);
        $this->closedService($employee, '2026-08-31', 100);
        $this->closedService($employee, '2026-09-16', 100);

        $eligible = app(PayrollService::class)->eligibleServices($employee->id, '2026-09-01', '2026-09-15');

        $this->assertCount(2, $eligible);
    }

    public function test_eligibility_is_scoped_to_the_employee(): void
    {
        $target = $this->employee();
        $other = $this->employee();
        $this->closedService($target, '2026-09-05', 100);
        $this->closedService($other, '2026-09-05', 100);

        $eligible = app(PayrollService::class)->eligibleServices($target->id, '2026-09-01', '2026-09-15');

        $this->assertCount(1, $eligible);
    }

    /**
     * The invoiced total is the subtotal, so additives count and discounts come
     * off — not the bare final_price.
     */
    public function test_total_invoiced_uses_the_subtotal(): void
    {
        $employee = $this->employee();
        $service = $this->closedService($employee, '2026-09-05', 100);

        $additive = Additive::create(['name' => 'Ampolla', 'default_price' => 30, 'is_active' => true]);
        $discount = Discount::create(['name' => 'Promo', 'type' => 'fixed', 'value' => 10, 'is_active' => true]);

        $service->additives()->create(['additive_id' => $additive->id, 'price' => 30]);
        $service->discounts()->create(['discount_id' => $discount->id, 'amount' => 10]);

        $payroll = app(PayrollService::class);
        $eligible = $payroll->eligibleServices($employee->id, '2026-09-01', '2026-09-15');

        // 100 + 30 - 10
        $this->assertSame(120.0, $payroll->totalInvoiced($eligible));
    }

    // ---------------------------------------------------------------- happy path

    public function test_happy_path_settlement(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 600);
        $this->closedService($employee, '2026-09-06', 400);
        EmployeeLoan::create([
            'employee_id' => $employee->id,
            'amount' => 300,
            'loan_date' => '2026-08-01',
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 100]))
            ->assertRedirect();

        $payment = EmployeePayment::first();

        $this->assertSame('1000.00', $payment->total_invoiced);
        $this->assertSame('500.00', $payment->commission_amount);
        $this->assertSame('100.00', $payment->loan_deduction);
        $this->assertSame('400.00', $payment->net_paid);
        $this->assertSame('50.00', $payment->percentage);

        // Every eligible service stamped, none left behind.
        $this->assertSame(2, $payment->attentionServices()->count());
    }

    /**
     * A settlement is a layer on top of the per-service commissions, never a
     * rewrite of them.
     */
    public function test_settlement_does_not_rewrite_per_service_commissions(): void
    {
        $employee = $this->employee();
        $service = $this->closedService($employee, '2026-09-05', 600);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['percentage' => 30]));

        $this->assertSame('300.00', $service->fresh()->commission_amount);
        $this->assertSame('50.00', $service->fresh()->commission_rate);
    }

    public function test_the_percentage_is_snapshotted_on_the_payment(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 1000);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['percentage' => 35]));

        $payment = EmployeePayment::first();
        $this->assertSame('35.00', $payment->percentage);
        $this->assertSame('350.00', $payment->commission_amount);
    }

    // ---------------------------------------------------------------- double pay

    public function test_already_settled_services_are_excluded_from_a_later_period(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 1000);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee));

        // Same services, wider period: nothing left to settle.
        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, [
                'period_start' => '2026-09-01',
                'period_end' => '2026-09-30',
            ]))
            ->assertStatus(422);

        $this->assertSame(1, EmployeePayment::count());
    }

    public function test_a_duplicate_settlement_for_the_same_period_is_refused(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 1000);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee))
            ->assertRedirect();

        // The eligible set is now empty, so this is a 422 rather than reaching the
        // UNIQUE constraint — either way no second payment exists.
        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee))
            ->assertStatus(422);

        $this->assertSame(1, EmployeePayment::count());
    }

    /**
     * A stale or double-clicked submit with nothing to settle must NOT create a
     * zero-total row, which would permanently occupy the UNIQUE(employee, period)
     * key and block the real settlement.
     */
    public function test_an_empty_eligible_set_creates_nothing(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee))
            ->assertStatus(422);

        $this->assertSame(0, EmployeePayment::count());
    }

    public function test_each_employee_is_settled_independently_on_a_shared_attention(): void
    {
        $first = $this->employee();
        $second = $this->employee();

        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-09-05',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '12:00',
            'status' => Attention::STATUS_CLOSED,
        ]);

        foreach ([$first, $second] as $employee) {
            $attention->services()->create([
                'service_id' => $this->service()->id,
                'employee_id' => $employee->id,
                'estimated_price' => 500,
                'final_price' => 500,
                'duration_minutes' => 60,
                'commission_rate' => 50,
            ]);
        }

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($first));

        $this->assertSame(1, EmployeePayment::count());

        // The other employee's half is untouched and still settleable.
        $remaining = app(PayrollService::class)->eligibleServices($second->id, '2026-09-01', '2026-09-15');
        $this->assertCount(1, $remaining);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($second))
            ->assertRedirect();

        $this->assertSame(2, EmployeePayment::count());
    }

    // ---------------------------------------------------------------- loans

    public function test_a_single_typed_amount_is_spread_over_loans_oldest_first(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 2000);

        $oldest = EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 150, 'loan_date' => '2026-07-01']);
        $newest = EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 300, 'loan_date' => '2026-08-01']);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 200]))
            ->assertRedirect();

        // 150 clears the oldest loan, the remaining 50 goes to the newer one.
        $this->assertSame(0.0, $oldest->fresh()->balance);
        $this->assertTrue($oldest->fresh()->is_paid_off);
        $this->assertSame(250.0, $newest->fresh()->balance);
        $this->assertFalse($newest->fresh()->is_paid_off);
    }

    public function test_the_deduction_cannot_exceed_the_outstanding_debt(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 2000);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 100, 'loan_date' => '2026-08-01']);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 500]))
            ->assertStatus(422);

        $this->assertSame(0, EmployeePayment::count());
    }

    /**
     * Spec §5: net_paid is floored at 0 and the excess stays as debt — a
     * settlement never turns into money the employee owes back.
     */
    public function test_the_deduction_cannot_exceed_the_commission(): void
    {
        $employee = $this->employee();
        // 400 invoiced at 50% = 200 commission.
        $this->closedService($employee, '2026-09-05', 400);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 300, 'loan_date' => '2026-08-01']);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 300]))
            ->assertStatus(422);

        // Capped at the commission, the settlement goes through with net 0.
        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 200]))
            ->assertRedirect();

        $payment = EmployeePayment::first();
        $this->assertSame('0.00', $payment->net_paid);
        // 300 - 200: the rest stays owed.
        $this->assertSame(100.0, EmployeeLoan::first()->balance);
    }

    public function test_settling_without_a_deduction_leaves_the_debt_untouched(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 1000);
        $loan = EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 300, 'loan_date' => '2026-08-01']);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 0]))
            ->assertRedirect();

        $this->assertSame(300.0, $loan->fresh()->balance);
        $this->assertSame('500.00', EmployeePayment::first()->net_paid);
    }

    public function test_another_employees_loan_is_never_deducted(): void
    {
        $employee = $this->employee();
        $other = $this->employee();
        $this->closedService($employee, '2026-09-05', 2000);
        EmployeeLoan::create(['employee_id' => $other->id, 'amount' => 500, 'loan_date' => '2026-08-01']);

        // This employee owes nothing, so any deduction exceeds the cap of 0.
        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 100]))
            ->assertStatus(422);
    }

    public function test_a_loan_balance_is_derived_from_its_allocations(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 2000);
        $loan = EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 500, 'loan_date' => '2026-08-01']);

        $this->assertSame(500.0, $loan->balance);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 120]));

        $this->assertSame(380.0, $loan->fresh()->balance);
    }

    // ---------------------------------------------------------------- validation

    public function test_the_percentage_is_bounded(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['percentage' => 150]))
            ->assertSessionHasErrors('percentage');

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['percentage' => -1]))
            ->assertSessionHasErrors('percentage');
    }

    public function test_the_period_must_not_be_inverted(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, [
                'period_start' => '2026-09-15',
                'period_end' => '2026-09-01',
            ]))
            ->assertSessionHasErrors('period_end');
    }

    public function test_an_admin_cannot_settle_a_non_employee(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.payroll.store'), $this->settlePayload($admin))
            ->assertSessionHasErrors('employee_id');
    }

    public function test_employees_cannot_reach_payroll(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee)->get(route('admin.payroll.index'))->assertForbidden();
        $this->actingAs($employee)
            ->post(route('admin.payroll.store'), $this->settlePayload($employee))
            ->assertForbidden();
    }

    // ---------------------------------------------------------------- cancellation

    /**
     * Cancelling an attention that was already settled must not rewrite the
     * payment: the money was disbursed. The stamp stays, the commission is
     * reversed, and the service never becomes eligible again.
     */
    public function test_cancelling_a_settled_attention_leaves_the_payment_intact(): void
    {
        $employee = $this->employee();
        $service = $this->closedService($employee, '2026-09-05', 1000);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee));

        $payment = EmployeePayment::first();

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.cancel', $service->attention_id), ['reason' => 'Reclamo del cliente']);

        $payment->refresh();
        $this->assertSame('1000.00', $payment->total_invoiced);
        $this->assertSame('500.00', $payment->commission_amount);

        $service->refresh();
        $this->assertSame($payment->id, $service->employee_payment_id);
        $this->assertSame('0.00', $service->commission_amount);

        $eligible = app(PayrollService::class)->eligibleServices($employee->id, '2026-09-01', '2026-09-30');
        $this->assertCount(0, $eligible);
    }

    // ---------------------------------------------------------------- concurrency

    /**
     * The race the guarded UPDATE exists for: the eligible set is derived, then
     * the attention is cancelled before the stamp lands.
     *
     * The window is reproduced by cancelling inside the `created` hook of the
     * payment row — that fires after the payment is inserted (step 3) and before
     * any service is stamped (step 4), which is exactly where a concurrent cancel
     * would commit. The stamp's EXISTS re-check must then fail and take the whole
     * settlement down with it.
     */
    public function test_a_cancel_landing_mid_settlement_rolls_the_whole_payment_back(): void
    {
        $employee = $this->employee();
        $service = $this->closedService($employee, '2026-09-05', 1000);

        EmployeePayment::created(function () use ($service) {
            DB::table('attentions')
                ->where('id', $service->attention_id)
                ->update(['status' => Attention::STATUS_CANCELLED]);
        });

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee))
            ->assertStatus(409);

        // Nothing survives: no payment row, no stamp.
        $this->assertSame(0, EmployeePayment::count());
        $this->assertNull($service->fresh()->employee_payment_id);
    }

    /**
     * A service stamped by an earlier settlement is filtered out before anything
     * is written, so it can never be paid a second time.
     */
    public function test_an_already_stamped_service_is_never_restamped(): void
    {
        $employee = $this->employee();
        $service = $this->closedService($employee, '2026-09-05', 1000);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee));

        $firstPaymentId = $service->fresh()->employee_payment_id;
        $this->assertNotNull($firstPaymentId);

        // A second, wider period finds nothing eligible and writes nothing.
        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, [
                'period_start' => '2026-08-01',
                'period_end' => '2026-10-31',
            ]))
            ->assertStatus(422);

        $this->assertSame($firstPaymentId, $service->fresh()->employee_payment_id);
        $this->assertSame(1, EmployeePayment::count());
    }

    /**
     * The stored total must always agree with the per-loan breakdown, otherwise the
     * derived balances and the payment record tell different stories.
     */
    public function test_the_stored_deduction_equals_the_sum_of_its_allocations(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 2000);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 120, 'loan_date' => '2026-06-01']);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 200, 'loan_date' => '2026-07-01']);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 250]));

        $payment = EmployeePayment::first();

        $this->assertSame('250.00', $payment->loan_deduction);
        $this->assertSame(250.0, (float) $payment->loanAllocations()->sum('amount'));
        $this->assertSame(2, $payment->loanAllocations()->count());
    }

    // ---------------------------------------------------------------- index screen

    public function test_the_payroll_screen_reports_the_consolidated_debt(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 1000);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 200, 'loan_date' => '2026-07-01']);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 300, 'loan_date' => '2026-08-01']);

        $this->actingAs($this->admin())
            ->get(route('admin.payroll.index', [
                'employee_id' => $employee->id,
                'from' => '2026-09-01',
                'to' => '2026-09-15',
            ]))
            ->assertOk()
            // Compared as numbers: JSON renders 500.0 as 500, and the type of the
            // serialized literal is not what this test is about.
            ->assertInertia(fn ($page) => $page
                ->where('summary.outstanding_debt', fn ($value) => (float) $value === 500.0)
                ->where('summary.total_invoiced', fn ($value) => (float) $value === 1000.0)
                ->where('summary.count', 1)
                ->has('loans', 2)
            );
    }

    public function test_paid_off_loans_are_not_offered_on_the_payroll_screen(): void
    {
        $employee = $this->employee();
        $this->closedService($employee, '2026-09-05', 2000);
        EmployeeLoan::create(['employee_id' => $employee->id, 'amount' => 100, 'loan_date' => '2026-07-01']);

        $this->actingAs($this->admin())
            ->post(route('admin.payroll.store'), $this->settlePayload($employee, ['loan_deduction' => 100]));

        $this->actingAs($this->admin())
            ->get(route('admin.payroll.index', ['employee_id' => $employee->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('loans', 0)
                ->where('summary.outstanding_debt', fn ($value) => (float) $value === 0.0)
            );
    }
}
