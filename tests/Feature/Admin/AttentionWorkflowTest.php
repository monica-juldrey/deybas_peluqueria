<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\AttentionWorkflowController as AdminAttentionWorkflowController;
use App\Http\Controllers\Employee\AttentionWorkflowController as EmployeeAttentionWorkflowController;
use App\Models\Attention;
use App\Models\Client;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * W4/W1 — success paths and race guards for the guarded close/markPaid
 * transitions (design WARNING 4): close() only flips a row still
 * 'in_progress', markPaid() only flips a row still 'closed', and the
 * employee close() additionally requires attention_services.employee_id to
 * match the acting employee. A racing cancel therefore answers 409 instead of
 * resurrecting a cancelled attention as closed/paid. W1: close() runs the
 * guarded status UPDATE first and the recalc only after it succeeds, both
 * inside the same transaction (lock order attentions -> attention_services,
 * matching cancel(), to avoid ABBA) — on a 409 the recalc never runs at all.
 *
 * BLOCKED BY PREREQUISITE: pdo_sqlite/sqlite3 are not loaded in the CLI PHP
 * (C:\laragon\bin\php\php-8.3.2), so every DB-backed feature test fails with
 * "could not find driver (Connection: sqlite)". These tests are written and
 * correct per the design but cannot execute until the prerequisite is resolved
 * (enable pdo_sqlite or point phpunit.xml at a MySQL test DB).
 */
class AttentionWorkflowTest extends TestCase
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
        return Client::create(['name' => 'Test Client', 'document' => 'DOC-'.rand(1000, 9999)]);
    }

    private function service(): Service
    {
        return Service::create(['name' => 'Corte', 'base_price' => 50, 'duration_minutes' => 60, 'is_active' => true]);
    }

    /**
     * In-progress attention with a dated slot and one finalized service for
     * the employee — everything close() needs to succeed.
     *
     * $finalTotal lets a test stamp a divergent total on the row so a later
     * assertion can prove the close recalc rolled back (R1) on a 409.
     */
    private function inProgressAttention(User $employee, float $finalPrice = 50, ?float $finalTotal = null): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_IN_PROGRESS,
            'final_total' => $finalTotal ?? $finalPrice,
        ]);

        $attention->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $employee->id,
            'estimated_price' => $finalPrice,
            'final_price' => $finalPrice,
            'commission_rate' => 50,
            'commission_amount' => $finalPrice * 0.5,
            'duration_minutes' => 60,
        ]);

        return $attention->fresh();
    }

    /**
     * Closed attention with a dated slot and one finalized service — the row
     * state markPaid() expects.
     */
    private function closedAttention(User $employee): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_CLOSED,
            'closed_at' => now(),
            'final_total' => 50,
        ]);

        $attention->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $employee->id,
            'estimated_price' => 50,
            'final_price' => 50,
            'commission_rate' => 50,
            'commission_amount' => 25,
            'duration_minutes' => 60,
        ]);

        return $attention->fresh();
    }

    private function matchingPayment(Attention $attention): Payment
    {
        $method = PaymentMethod::create(['name' => 'Efectivo', 'is_active' => true]);

        return Payment::create([
            'attention_id' => $attention->id,
            'payment_method_id' => $method->id,
            'amount' => $attention->final_total,
        ]);
    }

    /**
     * Reserved attention with one service for the employee — the row state
     * start() expects. The service is what the employee-scope pre-check and
     * the start whereExists guard look at.
     */
    private function reservedAttention(User $employee): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_RESERVED,
        ]);

        $attention->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $employee->id,
            'estimated_price' => 50,
            'final_price' => 50,
            'commission_rate' => 50,
            'commission_amount' => 25,
            'duration_minutes' => 60,
        ]);

        return $attention->fresh();
    }

    public function test_admin_close_in_progress_attention_with_date_succeeds(): void
    {
        $admin = $this->admin();
        $attention = $this->inProgressAttention($this->employee());

        $response = $this->actingAs($admin)->post(route('admin.attentions.close', $attention->id));

        $response->assertRedirect(route('admin.attentions.show', $attention->id));
        $closed = $attention->fresh();
        $this->assertSame(Attention::STATUS_CLOSED, $closed->status);
        $this->assertNotNull($closed->closed_at);
    }

    public function test_admin_mark_paid_closed_attention_with_matching_payments_succeeds(): void
    {
        $admin = $this->admin();
        $attention = $this->closedAttention($this->employee());
        $this->matchingPayment($attention);

        $response = $this->actingAs($admin)->post(route('admin.attentions.pay', $attention->id));

        $response->assertRedirect(route('admin.attentions.show', $attention->id));
        $paid = $attention->fresh();
        $this->assertSame(Attention::STATUS_PAID, $paid->status);
        $this->assertNotNull($paid->paid_at);
    }

    public function test_employee_close_own_service_in_progress_attention_succeeds(): void
    {
        $employee = $this->employee();
        $attention = $this->inProgressAttention($employee);

        $response = $this->actingAs($employee)->post(route('employee.attentions.close', $attention->id));

        $response->assertRedirect(route('employee.attentions.show', $attention->id));
        $this->assertSame(Attention::STATUS_CLOSED, $attention->fresh()->status);
    }

    public function test_employee_close_other_employees_attention_is_forbidden(): void
    {
        $employeeA = $this->employee();
        $employeeB = $this->employee();
        $attention = $this->inProgressAttention($employeeA);

        $response = $this->actingAs($employeeB)->post(route('employee.attentions.close', $attention->id));

        $response->assertStatus(403);
        $this->assertSame(Attention::STATUS_IN_PROGRESS, $attention->fresh()->status);
    }

    public function test_admin_close_racing_cancel_returns_409(): void
    {
        // Stale-model race, mirroring the C1 technique: the route-bound model
        // is loaded before the racing cancel lands, so the status pre-check
        // passes and only the atomic guard can reject the transition.
        $attention = $this->inProgressAttention($this->employee(), finalTotal: 99.0);

        DB::table('attentions')->where('id', $attention->id)->update([
            'status' => Attention::STATUS_CANCELLED,
        ]);

        try {
            app(AdminAttentionWorkflowController::class)->close($attention);
            $this->fail('Expected a 409 HttpException from the close guard');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $row = $attention->fresh();
        $this->assertSame(Attention::STATUS_CANCELLED, $row->status);
        // W1: the guarded status UPDATE runs FIRST, so on the 409 the recalc
        // never ran — the divergent 99.00 stamped by the fixture is untouched.
        $this->assertSame(99.0, (float) $row->final_total);
    }

    public function test_admin_mark_paid_racing_cancel_returns_409(): void
    {
        $attention = $this->closedAttention($this->employee());
        $this->matchingPayment($attention);

        DB::table('attentions')->where('id', $attention->id)->update([
            'status' => Attention::STATUS_CANCELLED,
        ]);

        try {
            app(AdminAttentionWorkflowController::class)->markPaid($attention);
            $this->fail('Expected a 409 HttpException from the markPaid guard');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
    }

    public function test_admin_start_racing_cancel_returns_409(): void
    {
        // Stale-model race: the route-bound model still says 'reserved', but
        // the row was cancelled — only the atomic start guard can reject it.
        $attention = $this->reservedAttention($this->employee());

        DB::table('attentions')->where('id', $attention->id)->update([
            'status' => Attention::STATUS_CANCELLED,
        ]);

        try {
            app(AdminAttentionWorkflowController::class)->start($attention);
            $this->fail('Expected a 409 HttpException from the start guard');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
    }

    public function test_employee_start_racing_cancel_returns_409(): void
    {
        $employee = $this->employee();
        $attention = $this->reservedAttention($employee);

        DB::table('attentions')->where('id', $attention->id)->update([
            'status' => Attention::STATUS_CANCELLED,
        ]);

        $request = Request::create('/employee/attentions/'.$attention->id.'/start', 'POST');
        $request->setUserResolver(fn () => $employee);

        try {
            app(EmployeeAttentionWorkflowController::class)->start($request, $attention);
            $this->fail('Expected a 409 HttpException from the employee start guard');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
    }

    public function test_admin_start_reserved_attention_succeeds(): void
    {
        $admin = $this->admin();
        $attention = $this->reservedAttention($this->employee());

        $response = $this->actingAs($admin)->post(route('admin.attentions.start', $attention->id));

        $response->assertRedirect(route('admin.attentions.show', $attention->id));
        $this->assertSame(Attention::STATUS_IN_PROGRESS, $attention->fresh()->status);
    }

    public function test_employee_start_own_reserved_attention_succeeds(): void
    {
        $employee = $this->employee();
        $attention = $this->reservedAttention($employee);

        $response = $this->actingAs($employee)->post(route('employee.attentions.start', $attention->id));

        $response->assertRedirect(route('employee.attentions.show', $attention->id));
        // W3: the guarded UPDATE with the attention_services.employee_id
        // whereExists scope succeeded — the employee's own service qualifies.
        $this->assertSame(Attention::STATUS_IN_PROGRESS, $attention->fresh()->status);
    }

    public function test_employee_start_other_employees_reserved_attention_is_forbidden(): void
    {
        $employeeA = $this->employee();
        $employeeB = $this->employee();
        $attention = $this->reservedAttention($employeeA);

        $response = $this->actingAs($employeeB)->post(route('employee.attentions.start', $attention->id));

        $response->assertStatus(403);
        $this->assertSame(Attention::STATUS_RESERVED, $attention->fresh()->status);
    }

    public function test_admin_mark_paid_with_difference_creates_payment_and_succeeds(): void
    {
        $admin = $this->admin();
        $attention = $this->closedAttention($this->employee()); // final_total 50.00

        $method = PaymentMethod::create(['name' => 'Efectivo', 'is_active' => true]);
        Payment::create([
            'attention_id' => $attention->id,
            'payment_method_id' => $method->id,
            'amount' => 30,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.attentions.pay', $attention->id));

        $response->assertRedirect(route('admin.attentions.show', $attention->id));
        $paid = $attention->fresh();
        $this->assertSame(Attention::STATUS_PAID, $paid->status);
        $this->assertNotNull($paid->paid_at);

        // W4: the make-up payment completed the 30.00 registered towards the
        // 50.00 total — the attention is paid exactly.
        $payments = $attention->payments()->get();
        $this->assertCount(2, $payments);
        $this->assertSame(50.0, (float) $payments->sum('amount'));
    }

    public function test_admin_mark_paid_no_payments_is_rejected(): void
    {
        $admin = $this->admin();
        $attention = $this->closedAttention($this->employee()); // final_total 50, no payments

        $response = $this->actingAs($admin)->post(route('admin.attentions.pay', $attention->id));

        $response->assertStatus(422);
        // W4 post-UPDATE rollback semantics: the guarded UPDATE flipped the row
        // to paid inside the transaction, then the missing-payment check aborted
        // 422 and the transaction rolled back — the row must still be closed.
        $this->assertSame(Attention::STATUS_CLOSED, $attention->fresh()->status);
        $this->assertNull($attention->fresh()->paid_at);
    }

    public function test_admin_mark_paid_overpaid_is_rejected(): void
    {
        $admin = $this->admin();
        $attention = $this->closedAttention($this->employee()); // final_total 50
        $method = PaymentMethod::create(['name' => 'Efectivo', 'is_active' => true]);
        Payment::create([
            'attention_id' => $attention->id,
            'payment_method_id' => $method->id,
            'amount' => 70,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.attentions.pay', $attention->id));

        $response->assertStatus(422);
        // Overpaid aborts BEFORE the guarded UPDATE — nothing was written.
        $this->assertSame(Attention::STATUS_CLOSED, $attention->fresh()->status);
        $this->assertSame(1, $attention->payments()->count());
        $this->assertSame(70.0, (float) $attention->payments()->sum('amount'));
    }
}
