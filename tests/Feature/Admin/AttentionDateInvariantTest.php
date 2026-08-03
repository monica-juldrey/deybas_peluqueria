<?php

namespace Tests\Feature\Admin;

use App\Models\Attention;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Fix A — the scheduled_date invariant for payable statuses (design section
 * "Controllers & Routes" — Fix A). No NEWLY-created payable service is silently
 * unpayable: date-less attentions can no longer be created (StoreAttentionRequest
 * required rule), the Attention model saving hook rejects transitions to
 * closed/paid on a NULL date, and the workflow controllers guard the same
 * transition as belt-and-suspenders.
 *
 * BLOCKED BY PREREQUISITE: pdo_sqlite/sqlite3 are not loaded in the CLI PHP
 * (C:\laragon\bin\php\php-8.3.2), so every DB-backed feature test fails with
 * "could not find driver (Connection: sqlite)". These tests are written and
 * correct per the design but cannot execute until the prerequisite is resolved.
 */
class AttentionDateInvariantTest extends TestCase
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
     * Legacy-style row: in_progress, scheduled_date NULL, one service for the
     * employee. This is exactly the row the rollout-gate backfill repairs.
     */
    private function dateLessInProgressAttention(User $employee): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => null,
            'status' => Attention::STATUS_IN_PROGRESS,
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
     * Legacy closed row: scheduled_date NULL, status already 'closed'. The
     * saving hook itself rejects a NULL-date row reaching closed/paid, so the
     * fixture is built with a raw insert (bypassing Eloquent events) — exactly
     * the legacy-row scenario Fix A protects in markPaid().
     */
    private function dateLessClosedAttention(): Attention
    {
        $id = DB::table('attentions')->insertGetId([
            'client_id' => $this->client()->id,
            'scheduled_date' => null,
            'status' => Attention::STATUS_CLOSED,
            'estimated_total' => 0,
            'final_total' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Attention::query()->find($id);
    }

    private function reservedAttention(?string $date = '2026-08-10'): Attention
    {
        return Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => $date,
            'status' => Attention::STATUS_RESERVED,
        ]);
    }

    public function test_create_attention_without_scheduled_date_is_rejected(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.attentions.store'), [
            'client_id' => $this->client()->id,
            'scheduled_date' => null,
            'services' => [[
                'service_id' => $this->service()->id,
                'employee_id' => $this->employee()->id,
                'estimated_price' => 50,
                'duration_minutes' => 60,
            ]],
        ]);

        $response->assertSessionHasErrors('scheduled_date');
    }

    public function test_update_reserved_attention_with_null_scheduled_date_is_rejected(): void
    {
        $admin = $this->admin();
        $attention = $this->reservedAttention();

        $response = $this->actingAs($admin)->patch(route('admin.attentions.update', $attention->id), [
            'client_id' => $this->client()->id,
            'scheduled_date' => null,
            'scheduled_time' => '10:00',
        ]);

        $response->assertSessionHasErrors('scheduled_date');
        $this->assertNotNull($attention->fresh()->scheduled_date);
    }

    public function test_model_saving_hook_rejects_transition_to_closed_with_null_date(): void
    {
        $employee = $this->employee();
        $attention = $this->dateLessInProgressAttention($employee);

        try {
            $attention->update(['status' => Attention::STATUS_CLOSED]);
            $this->fail('Expected a 422 HttpException from the Attention saving hook');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        $this->assertSame(Attention::STATUS_IN_PROGRESS, $attention->fresh()->status);
    }

    public function test_model_saving_hook_rejects_transition_to_paid_with_null_date(): void
    {
        $this->employee();

        // Setup must bypass the saving hook (raw insert): the hook already
        // rejects a NULL-date row reaching 'closed', so a plain
        // $attention->update(['status' => closed]) here would throw an
        // uncaught 422 before the try block. The closed date-less row is the
        // legacy scenario Fix A protects — it must never become paid.
        $attention = $this->dateLessClosedAttention();

        try {
            $attention->update(['status' => Attention::STATUS_PAID]);
            $this->fail('Expected a 422 HttpException from the Attention saving hook');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        $this->assertSame(Attention::STATUS_CLOSED, $attention->fresh()->status);
    }

    public function test_admin_close_of_date_less_attention_is_rejected(): void
    {
        $admin = $this->admin();
        $attention = $this->dateLessInProgressAttention($this->employee());

        $response = $this->actingAs($admin)->post(route('admin.attentions.close', $attention->id));

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_IN_PROGRESS, $attention->fresh()->status);
    }

    public function test_admin_mark_paid_of_date_less_attention_is_rejected(): void
    {
        $admin = $this->admin();

        // Fixture is CLOSED (not in_progress) so the 422 must come from the
        // Fix A markPaid date guard, not from the pre-existing
        // status !== 'closed' guard.
        $attention = $this->dateLessClosedAttention();

        $response = $this->actingAs($admin)->post(route('admin.attentions.pay', $attention->id));

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_CLOSED, $attention->fresh()->status);
    }

    public function test_employee_close_of_date_less_attention_is_rejected(): void
    {
        $employee = $this->employee();
        $attention = $this->dateLessInProgressAttention($employee);

        $response = $this->actingAs($employee)->post(route('employee.attentions.close', $attention->id));

        $response->assertStatus(422);
        $this->assertSame(Attention::STATUS_IN_PROGRESS, $attention->fresh()->status);
    }

    public function test_closing_attention_with_date_succeeds(): void
    {
        $employee = $this->employee();
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_IN_PROGRESS,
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

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.attentions.close', $attention->id));

        $this->assertSame(Attention::STATUS_CLOSED, $attention->fresh()->status);
    }

    public function test_cancel_is_the_cleanup_exit_for_date_less_in_progress_rows(): void
    {
        $admin = $this->admin();
        $attention = $this->dateLessInProgressAttention($this->employee());

        $response = $this->actingAs($admin)->post(
            route('admin.attentions.cancel', $attention->id),
            ['reason' => 'Fila sin fecha de la etapa legacy']
        );

        $response->assertRedirect(route('admin.attentions.show', $attention->id));
        $this->assertSame(Attention::STATUS_CANCELLED, $attention->fresh()->status);
    }
}
