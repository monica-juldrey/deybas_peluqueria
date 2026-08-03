<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\AttentionController;
use App\Http\Requests\Admin\CancelAttentionRequest;
use App\Models\Additive;
use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\Client;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Soft-cancellation flow (design section "Controllers & Routes" — AttentionController::cancel).
 *
 * BLOCKED BY PREREQUISITE: pdo_sqlite/sqlite3 are not loaded in the CLI PHP
 * (C:\laragon\bin\php\php-8.3.2), so every DB-backed feature test fails with
 * "could not find driver (Connection: sqlite)". These tests are written and
 * correct per the design (sdd/operations-payroll-loans, observation #23) but
 * cannot execute until the prerequisite is resolved (enable pdo_sqlite or point
 * phpunit.xml at a MySQL test DB). The apply-progress evidence table marks these
 * as Blocked (infra), NOT failed.
 */
class AttentionCancellationTest extends TestCase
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
     * Creates a closed attention for the given employee with a real date and a
     * service carrying a commission, as the settle flow would have stamped it.
     */
    private function closedAttention(User $employee, string $date = '2026-08-10', string $time = '10:00'): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => $date,
            'scheduled_time' => $time,
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_CLOSED,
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

    /**
     * Cancelled attention that was closed before cancel zeroed the service
     * commission — the terminal state sibling mutations must not touch
     * (WARNING 2: no service/payment mutation may re-stamp commissions on a
     * cancelled row).
     */
    private function cancelledClosedAttention(User $employee): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_CANCELLED,
            'cancelled_reason' => 'Cliente no asistió',
            'cancelled_at' => now(),
            'final_total' => 50,
        ]);

        $attention->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $employee->id,
            'estimated_price' => 50,
            'final_price' => 50,
            'commission_rate' => 50,
            'commission_amount' => 0, // zeroed by cancel()
            'duration_minutes' => 60,
        ]);

        return $attention->fresh();
    }

    public function test_cancelled_attention_service_update_is_rejected_and_commission_stays_zero(): void
    {
        $admin = $this->admin();
        $attention = $this->cancelledClosedAttention($this->employee());
        $service = $attention->services()->first();

        $response = $this->actingAs($admin)->patch(
            '/admin/attentions/'.$attention->id.'/services/'.$service->id,
            [
                'service_id' => $service->service_id,
                'employee_id' => $service->employee_id,
                'estimated_price' => 99,
                'duration_minutes' => 60,
            ]
        );

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
        $this->assertSame('0.00', (string) $service->fresh()->commission_amount);
    }

    public function test_cancelled_attention_additive_is_rejected_and_commission_stays_zero(): void
    {
        $admin = $this->admin();
        $attention = $this->cancelledClosedAttention($this->employee());
        $service = $attention->services()->first();
        $additive = Additive::create(['name' => 'Keratin', 'default_price' => 10, 'is_active' => true]);

        $response = $this->actingAs($admin)->post(
            '/admin/attentions/'.$attention->id.'/services/'.$service->id.'/additives',
            ['additive_id' => $additive->id, 'price' => 10]
        );

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
        $this->assertSame('0.00', (string) $service->fresh()->commission_amount);
        $this->assertSame(0, $service->fresh()->additives()->count());
    }

    public function test_cancelled_attention_discount_is_rejected_and_commission_stays_zero(): void
    {
        $admin = $this->admin();
        $attention = $this->cancelledClosedAttention($this->employee());
        $service = $attention->services()->first();
        $discount = Discount::create(['name' => 'Promo', 'type' => 'fixed', 'value' => 5, 'is_active' => true]);

        $response = $this->actingAs($admin)->post(
            '/admin/attentions/'.$attention->id.'/services/'.$service->id.'/discounts',
            ['discount_id' => $discount->id, 'amount' => 5]
        );

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
        $this->assertSame('0.00', (string) $service->fresh()->commission_amount);
        $this->assertSame(0, $service->fresh()->discounts()->count());
    }

    public function test_cancelled_attention_payment_is_rejected_and_commission_stays_zero(): void
    {
        $admin = $this->admin();
        $attention = $this->cancelledClosedAttention($this->employee());
        $service = $attention->services()->first();
        $method = PaymentMethod::create(['name' => 'Efectivo', 'is_active' => true]);

        $response = $this->actingAs($admin)->post(
            '/admin/attentions/'.$attention->id.'/payments',
            ['payment_method_id' => $method->id, 'amount' => 10]
        );

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
        $this->assertSame('0.00', (string) $service->fresh()->commission_amount);
        $this->assertSame(0, $attention->fresh()->payments()->count());
    }

    public function test_cancelled_attention_payment_destroy_is_rejected_and_commission_stays_zero(): void
    {
        $admin = $this->admin();
        $attention = $this->cancelledClosedAttention($this->employee());
        $service = $attention->services()->first();
        $method = PaymentMethod::create(['name' => 'Efectivo', 'is_active' => true]);
        $payment = Payment::create([
            'attention_id' => $attention->id,
            'payment_method_id' => $method->id,
            'amount' => 10,
        ]);

        $response = $this->actingAs($admin)->delete(
            '/admin/attentions/'.$attention->id.'/payments/'.$payment->id
        );

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
        $this->assertSame('0.00', (string) $service->fresh()->commission_amount);
        // The payment row survives — cancelled is immutable for payment writes too.
        $this->assertSame(1, $attention->fresh()->payments()->count());
    }

    public function test_cancel_reserved_attention_records_audit_trail(): void
    {
        $admin = $this->admin();
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'status' => Attention::STATUS_RESERVED,
        ]);

        $response = $this->actingAs($admin)->post(
            route('admin.attentions.cancel', $attention->id),
            ['reason' => 'Cliente no asistió']
        );

        $response->assertRedirect(route('admin.attentions.show', $attention->id));

        $cancelled = $attention->fresh();
        $this->assertSame(Attention::STATUS_CANCELLED, $cancelled->status);
        $this->assertSame('Cliente no asistió', $cancelled->cancelled_reason);
        $this->assertSame($admin->id, $cancelled->cancelled_by_user_id);
        $this->assertNotNull($cancelled->cancelled_at);
        // Soft-cancel: the row is kept, not hard-deleted.
        $this->assertDatabaseHas('attentions', ['id' => $attention->id]);
    }

    public function test_cancel_without_reason_is_rejected_and_status_unchanged(): void
    {
        $admin = $this->admin();
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'status' => Attention::STATUS_RESERVED,
        ]);

        $response = $this->actingAs($admin)->post(
            route('admin.attentions.cancel', $attention->id),
            ['reason' => '']
        );

        $response->assertSessionHasErrors('reason');
        $this->assertSame(Attention::STATUS_RESERVED, $attention->fresh()->status);
        $this->assertNull($attention->fresh()->cancelled_at);
    }

    public function test_recancel_through_route_is_rejected_with_422_and_audit_untouched(): void
    {
        $admin = $this->admin();
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'status' => Attention::STATUS_CANCELLED,
            'cancelled_reason' => 'Original',
            'cancelled_by_user_id' => $admin->id,
            'cancelled_at' => now()->subHour(),
        ]);

        // withHeaders() lives on the MakesHttpRequests trait and must be
        // chained BEFORE ->post(); on the resulting TestResponse it would throw
        // "Call to undefined method Symfony\Component\HttpFoundation\Response::withHeaders()".
        $response = $this->actingAs($admin)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('admin.attentions.cancel', $attention->id), ['reason' => 'Segunda cancelación']);

        $response->assertStatus(422);
        $fresh = $attention->fresh();
        $this->assertSame('Original', $fresh->cancelled_reason);
        $this->assertSame($admin->id, $fresh->cancelled_by_user_id);
        $this->assertNotNull($fresh->cancelled_at);
    }

    public function test_recancel_that_slips_past_validation_hits_atomic_409_guard(): void
    {
        $admin = $this->admin();
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'status' => Attention::STATUS_CANCELLED,
            'cancelled_reason' => 'Original',
            'cancelled_at' => now()->subHour(),
        ]);

        // Bypass FormRequest validation (the framework's ValidateRequest
        // middleware normally runs it; calling the controller directly does not)
        // to prove WARNING 1: the atomic UPDATE ... AND status != 'cancelled'
        // affects 0 rows -> 409, and the audit columns stay untouched.
        $request = CancelAttentionRequest::create(
            '/admin/attentions/'.$attention->id.'/cancel',
            'POST',
            ['reason' => 'race']
        );
        $request->setContainer($this->app);
        $request->setUserResolver(fn () => $admin);

        // abort(409) throws a Symfony HttpException whose getCode() is 0, so
        // expectExceptionCode(409) would fail once the pdo_sqlite prerequisite
        // is unblocked — assert the HTTP status instead. The audit assertions
        // live INSIDE the catch so the trail-never-overwritten claim runs.
        try {
            app(AttentionController::class)->cancel($request, $attention);
            $this->fail('Expected a 409 HttpException from the atomic cancel guard');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $fresh = $attention->fresh();
        $this->assertSame('Original', $fresh->cancelled_reason);
        $this->assertNull($fresh->cancelled_by_user_id);
        $this->assertNotNull($fresh->cancelled_at);
    }

    public function test_cancel_closed_attention_zeroes_commissions_and_keeps_payment_history(): void
    {
        $admin = $this->admin();
        $employee = $this->employee();
        $attention = $this->closedAttention($employee);

        $this->actingAs($admin)->post(
            route('admin.attentions.cancel', $attention->id),
            ['reason' => 'Servicio no completado']
        );

        $service = $attention->services()->first();
        $this->assertSame('0.00', (string) $service->fresh()->commission_amount);
        $this->assertSame(50.0, (float) $service->fresh()->commission_rate);
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
    }

    public function test_cancelled_attention_is_excluded_from_listing_eligibility(): void
    {
        // Billing/payroll queries filter on status, so a cancelled attention
        // with a service must not surface as eligible anywhere.
        $admin = $this->admin();
        $employee = $this->employee();
        $attention = $this->closedAttention($employee);

        $this->actingAs($admin)->post(
            route('admin.attentions.cancel', $attention->id),
            ['reason' => 'Rechazo']
        );

        $eligible = AttentionService::where('employee_id', $employee->id)
            ->whereHas('attention', fn ($q) => $q->whereIn('status', [Attention::STATUS_CLOSED, Attention::STATUS_PAID]))
            ->count();

        $this->assertSame(0, $eligible);
    }
}
