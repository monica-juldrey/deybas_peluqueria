<?php

namespace Tests\Feature\Admin;

use App\Models\Attention;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Services\SchedulingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Single time-occupancy policy (design Architecture Decisions — Time occupancy
 * policy): ONLY status 'cancelled' frees a slot. Every other status (reserved,
 * in_progress, closed, paid) occupies the time window for conflict checks.
 *
 * BLOCKED BY PREREQUISITE: pdo_sqlite/sqlite3 are not loaded in the CLI PHP
 * (C:\laragon\bin\php\php-8.3.2), so every DB-backed feature test fails with
 * "could not find driver (Connection: sqlite)". These tests are written and
 * correct per the design but cannot execute until the prerequisite is resolved.
 */
class AttentionSchedulingTest extends TestCase
{
    use RefreshDatabase;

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

    private function attentionWithSlot(User $employee, string $date, string $start, string $end, string $status): Attention
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => $date,
            'scheduled_time' => $start,
            'scheduled_end_time' => $end,
            'status' => $status,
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

        return $attention;
    }

    public function test_reserved_attention_occupies_its_slot(): void
    {
        $employee = $this->employee();
        $this->attentionWithSlot($employee, '2026-08-10', '10:00', '11:00', Attention::STATUS_RESERVED);

        $conflict = app(SchedulingService::class)->findConflict($employee->id, '2026-08-10', '10:30', '11:30');

        $this->assertNotNull($conflict);
    }

    public function test_paid_attention_still_occupies_its_slot(): void
    {
        // Deliberate behavior change (design tradeoff table): paid attentions
        // still occupy time; the old predicate excluded 'paid', this one does not.
        $employee = $this->employee();
        $this->attentionWithSlot($employee, '2026-08-10', '10:00', '11:00', Attention::STATUS_PAID);

        $conflict = app(SchedulingService::class)->findConflict($employee->id, '2026-08-10', '10:30', '11:30');

        $this->assertNotNull($conflict);
    }

    public function test_closed_attention_occupies_its_slot(): void
    {
        $employee = $this->employee();
        $this->attentionWithSlot($employee, '2026-08-10', '10:00', '11:00', Attention::STATUS_CLOSED);

        $conflict = app(SchedulingService::class)->findConflict($employee->id, '2026-08-10', '10:30', '11:30');

        $this->assertNotNull($conflict);
    }

    public function test_cancelled_attention_frees_its_slot(): void
    {
        $employee = $this->employee();
        $this->attentionWithSlot($employee, '2026-08-10', '10:00', '11:00', Attention::STATUS_CANCELLED);

        $conflict = app(SchedulingService::class)->findConflict($employee->id, '2026-08-10', '10:30', '11:30');

        $this->assertNull($conflict);
    }

    public function test_find_conflict_ignores_other_employees(): void
    {
        $employeeA = $this->employee();
        $employeeB = $this->employee();
        $this->attentionWithSlot($employeeA, '2026-08-10', '10:00', '11:00', Attention::STATUS_RESERVED);

        $conflict = app(SchedulingService::class)->findConflict($employeeB->id, '2026-08-10', '10:30', '11:30');

        $this->assertNull($conflict);
    }

    public function test_find_conflict_excludes_the_attention_being_edited(): void
    {
        $employee = $this->employee();
        $attention = $this->attentionWithSlot($employee, '2026-08-10', '10:00', '11:00', Attention::STATUS_RESERVED);

        $conflict = app(SchedulingService::class)->findConflict(
            $employee->id,
            '2026-08-10',
            '10:30',
            '11:30',
            $attention->id
        );

        $this->assertNull($conflict);
    }

    public function test_boundary_touch_is_not_a_conflict(): void
    {
        $employee = $this->employee();
        $this->attentionWithSlot($employee, '2026-08-10', '10:00', '11:00', Attention::STATUS_RESERVED);

        $conflict = app(SchedulingService::class)->findConflict($employee->id, '2026-08-10', '11:00', '12:00');

        $this->assertNull($conflict);
    }
}
