<?php

namespace Tests\Feature\Admin;

use App\Models\Attention;
use App\Models\Client;
use App\Models\EmployeeLoan;
use App\Models\Service;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Loan CRUD and the rules that protect deduction history: a loan that has been
 * paid down cannot be reassigned, shrunk below what was deducted, or deleted.
 */
class EmployeeLoanTest extends TestCase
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

    private function loanPayload(User $employee, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $employee->id,
            'amount' => 500,
            'loan_date' => '2026-08-01',
            'description' => 'Adelanto',
        ], $overrides);
    }

    /**
     * Settles a period so a deduction lands on the employee's loans.
     */
    private function settleWithDeduction(User $employee, float $invoiced, float $deduction): void
    {
        $attention = Attention::create([
            'client_id' => Client::create(['name' => 'C', 'document' => 'D'.rand(100000, 999999)])->id,
            'scheduled_date' => '2026-09-05',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_CLOSED,
        ]);

        $attention->services()->create([
            'service_id' => Service::create(['name' => 'Corte', 'base_price' => $invoiced, 'duration_minutes' => 60, 'is_active' => true])->id,
            'employee_id' => $employee->id,
            'estimated_price' => $invoiced,
            'final_price' => $invoiced,
            'duration_minutes' => 60,
            'commission_rate' => 50,
        ]);

        $this->actingAs($this->admin())->post(route('admin.payroll.store'), [
            'employee_id' => $employee->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-15',
            'percentage' => 50,
            'loan_deduction' => $deduction,
        ])->assertRedirect();
    }

    public function test_admin_can_register_a_loan(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-loans.store'), $this->loanPayload($employee))
            ->assertRedirect(route('admin.employee-loans.index'));

        $this->assertDatabaseHas('employee_loans', [
            'employee_id' => $employee->id,
            'amount' => 500.00,
        ]);
    }

    public function test_a_loan_must_be_greater_than_zero(): void
    {
        $employee = $this->employee();

        foreach ([0, -100] as $amount) {
            $this->actingAs($this->admin())
                ->post(route('admin.employee-loans.store'), $this->loanPayload($employee, ['amount' => $amount]))
                ->assertSessionHasErrors('amount');
        }

        $this->assertDatabaseCount('employee_loans', 0);
    }

    public function test_a_loan_cannot_be_given_to_a_non_employee(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.employee-loans.store'), $this->loanPayload($admin))
            ->assertSessionHasErrors('employee_id');
    }

    public function test_a_fresh_loan_balance_equals_its_amount(): void
    {
        $employee = $this->employee();
        $loan = EmployeeLoan::create($this->loanPayload($employee));

        $this->assertSame(500.0, $loan->balance);
        $this->assertFalse($loan->is_paid_off);
    }

    public function test_an_untouched_loan_with_no_balance_can_be_deleted(): void
    {
        $employee = $this->employee();
        // Amount 0 is not creatable through the form, so build the edge directly.
        $loan = EmployeeLoan::create($this->loanPayload($employee, ['amount' => 0]));

        $this->actingAs($this->admin())
            ->delete(route('admin.employee-loans.destroy', $loan))
            ->assertRedirect(route('admin.employee-loans.index'));

        $this->assertDatabaseCount('employee_loans', 0);
    }

    public function test_a_loan_with_an_outstanding_balance_cannot_be_deleted(): void
    {
        $employee = $this->employee();
        $loan = EmployeeLoan::create($this->loanPayload($employee));

        $this->actingAs($this->admin())
            ->delete(route('admin.employee-loans.destroy', $loan))
            ->assertSessionHasErrors('loan');

        $this->assertDatabaseCount('employee_loans', 1);
    }

    /**
     * Deleting a loan that a settlement deducted from would erase the deduction
     * record and resurrect the debt.
     */
    public function test_a_loan_with_applied_deductions_cannot_be_deleted(): void
    {
        $employee = $this->employee();
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 200]));
        $this->settleWithDeduction($employee, 2000, 200);

        $loan = EmployeeLoan::first();
        $this->assertSame(0.0, $loan->balance);
        $this->assertTrue($loan->is_paid_off);

        $this->actingAs($this->admin())
            ->delete(route('admin.employee-loans.destroy', $loan))
            ->assertSessionHasErrors('loan');

        $this->assertDatabaseCount('employee_loans', 1);
    }

    public function test_a_loan_amount_cannot_be_lowered_below_what_was_deducted(): void
    {
        $employee = $this->employee();
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 500]));
        $this->settleWithDeduction($employee, 2000, 300);

        $loan = EmployeeLoan::first();

        $this->actingAs($this->admin())
            ->patch(route('admin.employee-loans.update', $loan), $this->loanPayload($employee, ['amount' => 100]))
            ->assertSessionHasErrors('amount');

        $this->assertSame('500.00', $loan->fresh()->amount);
    }

    public function test_a_loan_with_deductions_cannot_be_reassigned(): void
    {
        $employee = $this->employee();
        $other = $this->employee();
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 500]));
        $this->settleWithDeduction($employee, 2000, 300);

        $loan = EmployeeLoan::first();

        $this->actingAs($this->admin())
            ->patch(route('admin.employee-loans.update', $loan), $this->loanPayload($other, ['amount' => 500]))
            ->assertSessionHasErrors('employee_id');

        $this->assertSame($employee->id, $loan->fresh()->employee_id);
    }

    public function test_an_untouched_loan_can_be_freely_edited(): void
    {
        $employee = $this->employee();
        $other = $this->employee();
        $loan = EmployeeLoan::create($this->loanPayload($employee));

        $this->actingAs($this->admin())
            ->patch(route('admin.employee-loans.update', $loan), $this->loanPayload($other, ['amount' => 250]))
            ->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertSame($other->id, $loan->employee_id);
        $this->assertSame('250.00', $loan->amount);
    }

    public function test_the_outstanding_scope_excludes_paid_off_loans(): void
    {
        $employee = $this->employee();
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 200]));
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 400, 'loan_date' => '2026-08-15']));

        $this->settleWithDeduction($employee, 4000, 200);

        $this->assertCount(1, EmployeeLoan::outstanding()->get());
        $this->assertSame(400.0, EmployeeLoan::outstandingTotalFor($employee->id));
    }

    public function test_the_employees_list_shows_the_outstanding_debt(): void
    {
        $employee = $this->employee();
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 200]));
        EmployeeLoan::create($this->loanPayload($employee, ['amount' => 300, 'loan_date' => '2026-08-15']));

        $this->actingAs($this->admin())
            ->get(route('admin.employees.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'employees',
                fn ($employees) => (float) collect($employees)
                    ->firstWhere('id', $employee->id)['outstanding_debt'] === 500.0
            ));
    }

    public function test_employees_cannot_reach_the_loans_module(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee)->get(route('admin.employee-loans.index'))->assertForbidden();
        $this->actingAs($employee)
            ->post(route('admin.employee-loans.store'), $this->loanPayload($employee))
            ->assertForbidden();
    }

    // ------------------------------------------------- allocation arithmetic

    /**
     * The typed amount is spread oldest-first. Tested directly because the
     * arithmetic is what decides which debt gets cleared.
     */
    public function test_allocation_fills_loans_oldest_first(): void
    {
        $employee = $this->employee();
        $first = EmployeeLoan::create($this->loanPayload($employee, ['amount' => 100, 'loan_date' => '2026-06-01']));
        $second = EmployeeLoan::create($this->loanPayload($employee, ['amount' => 100, 'loan_date' => '2026-07-01']));
        $third = EmployeeLoan::create($this->loanPayload($employee, ['amount' => 100, 'loan_date' => '2026-08-01']));

        $loans = new Collection([$first, $second, $third]);

        $allocations = app(PayrollService::class)->allocateDeduction($loans, 150);

        $this->assertSame([$first->id => 100.0, $second->id => 50.0], $allocations);
        $this->assertArrayNotHasKey($third->id, $allocations);
    }

    public function test_allocation_stops_when_the_amount_is_exhausted(): void
    {
        $employee = $this->employee();
        $loan = EmployeeLoan::create($this->loanPayload($employee, ['amount' => 500]));

        $allocations = app(PayrollService::class)->allocateDeduction(new Collection([$loan]), 0);

        $this->assertSame([], $allocations);
    }

    // ------------------------------------------------- employee deletion guard

    /**
     * The FKs on loans and payments are RESTRICT, so without an explicit guard the
     * database would answer with a raw 1451 and the admin would see a 500.
     */
    public function test_an_employee_with_a_loan_cannot_be_deleted(): void
    {
        $employee = $this->employee();
        EmployeeLoan::create($this->loanPayload($employee));

        $this->actingAs($this->admin())
            ->delete(route('admin.employees.destroy', $employee))
            ->assertSessionHasErrors('employee');

        $this->assertDatabaseHas('users', ['id' => $employee->id]);
    }

    public function test_an_employee_with_a_settlement_cannot_be_deleted(): void
    {
        $employee = $this->employee();
        $this->settleWithDeduction($employee, 1000, 0);

        $this->actingAs($this->admin())
            ->delete(route('admin.employees.destroy', $employee))
            ->assertSessionHasErrors('employee');

        $this->assertDatabaseHas('users', ['id' => $employee->id]);
    }

    public function test_an_employee_with_no_history_can_still_be_deleted(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->delete(route('admin.employees.destroy', $employee))
            ->assertRedirect(route('admin.employees.index'));

        $this->assertDatabaseMissing('users', ['id' => $employee->id]);
    }
}
