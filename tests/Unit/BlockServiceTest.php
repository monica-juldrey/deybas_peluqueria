<?php

namespace Tests\Unit;

use App\Models\Attention;
use App\Models\Client;
use App\Models\EmployeeBlock;
use App\Models\Service;
use App\Models\User;
use App\Services\BlockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The block conflict predicate, exercised rule by rule. These are the semantics
 * both directions depend on (creating a block, and creating an attention), so
 * each clause gets its own test rather than being covered incidentally.
 */
class BlockServiceTest extends TestCase
{
    use RefreshDatabase;

    private BlockService $blocks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->blocks = app(BlockService::class);
    }

    private function employee(): User
    {
        return User::factory()->create(['role' => 'employee']);
    }

    private function block(User $employee, array $attributes = []): EmployeeBlock
    {
        return EmployeeBlock::create(array_merge([
            'employee_id' => $employee->id,
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
            'start_time' => null,
            'end_time' => null,
            'reason' => 'Vacaciones',
            'is_active' => true,
        ], $attributes));
    }

    private function attention(User $employee, ?string $date, ?string $start, ?string $end, string $status = Attention::STATUS_RESERVED): Attention
    {
        $client = Client::create(['name' => 'Cliente', 'document' => 'D'.rand(10000, 99999)]);
        $service = Service::create(['name' => 'Corte', 'base_price' => 50, 'duration_minutes' => 60, 'is_active' => true]);

        $attention = Attention::create([
            'client_id' => $client->id,
            'scheduled_date' => $date,
            'scheduled_time' => $start,
            'scheduled_end_time' => $end,
            'status' => $status,
        ]);

        $attention->services()->create([
            'service_id' => $service->id,
            'employee_id' => $employee->id,
            'estimated_price' => 50,
            'duration_minutes' => 60,
            'commission_rate' => 50,
        ]);

        return $attention;
    }

    public function test_full_day_block_covers_any_time_on_that_date(): void
    {
        $employee = $this->employee();
        $this->block($employee);

        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10', '08:00', '09:00'));
        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10', '23:00', '23:30'));
    }

    /**
     * Spec §3: a date-only attention must also be refused inside a full-day
     * block. There is no time to compare, so the block's unboundedness is what
     * decides.
     */
    public function test_full_day_block_covers_an_attention_with_no_time(): void
    {
        $employee = $this->employee();
        $this->block($employee);

        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10'));
    }

    public function test_time_range_block_does_not_cover_an_attention_with_no_time(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['start_time' => '09:00', 'end_time' => '13:00']);

        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10'));
    }

    public function test_time_range_block_only_covers_overlapping_windows(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['start_time' => '09:00', 'end_time' => '13:00']);

        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10', '12:00', '14:00'));
        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10', '14:00', '15:00'));
    }

    /**
     * Exclusive boundaries, identical to SchedulingService: a block starting at
     * 13:00 must not collide with an appointment that ends at 13:00, otherwise
     * back-to-back scheduling becomes impossible.
     */
    public function test_boundary_touch_is_not_a_conflict(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['start_time' => '13:00', 'end_time' => '17:00']);

        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10', '11:00', '13:00'));
        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10', '17:00', '18:00'));
        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10', '12:59', '13:01'));
    }

    public function test_multi_day_block_applies_its_window_to_every_day(): void
    {
        $employee = $this->employee();
        $this->block($employee, [
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-12',
            'start_time' => '09:00',
            'end_time' => '13:00',
        ]);

        foreach (['2026-09-10', '2026-09-11', '2026-09-12'] as $date) {
            $this->assertTrue($this->blocks->isBlocked($employee->id, $date, '10:00', '11:00'), $date);
            $this->assertFalse($this->blocks->isBlocked($employee->id, $date, '15:00', '16:00'), $date);
        }

        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-13', '10:00', '11:00'));
        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-09', '10:00', '11:00'));
    }

    public function test_dates_are_inclusive_on_both_ends(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['date_from' => '2026-09-10', 'date_to' => '2026-09-12']);

        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10'));
        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-12'));
    }

    public function test_a_block_never_constrains_another_employee(): void
    {
        $blocked = $this->employee();
        $other = $this->employee();
        $this->block($blocked);

        $this->assertTrue($this->blocks->isBlocked($blocked->id, '2026-09-10'));
        $this->assertFalse($this->blocks->isBlocked($other->id, '2026-09-10'));
    }

    public function test_a_deactivated_block_constrains_nothing(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['is_active' => false]);

        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10'));
        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10', '10:00', '11:00'));
    }

    public function test_the_blocking_block_is_returned_so_its_reason_can_be_quoted(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['reason' => 'Cita médica']);

        $this->assertSame('Cita médica', $this->blocks->findBlock($employee->id, '2026-09-10')?->reason);
    }

    /**
     * An attention with a start but no end still occupies its starting instant;
     * dropping it would let work of unknown length be booked into a blocked hour.
     */
    public function test_attention_with_start_but_no_end_conflicts_when_the_start_is_inside(): void
    {
        $employee = $this->employee();
        $this->block($employee, ['start_time' => '09:00', 'end_time' => '13:00']);

        $this->assertTrue($this->blocks->isBlocked($employee->id, '2026-09-10', '10:00', null));
        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10', '14:00', null));
        // The block's own end is exclusive, so a start exactly at 13:00 is free.
        $this->assertFalse($this->blocks->isBlocked($employee->id, '2026-09-10', '13:00', null));
    }

    public function test_find_conflicts_lists_existing_attentions_inside_a_proposed_full_day_block(): void
    {
        $employee = $this->employee();
        $this->attention($employee, '2026-09-10', '10:00', '11:00');

        $conflicts = $this->blocks->findConflicts([
            'employee_id' => $employee->id,
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
            'start_time' => null,
            'end_time' => null,
        ]);

        $this->assertCount(1, $conflicts);
    }

    /**
     * Single occupancy policy: only 'cancelled' frees a slot, so a block may be
     * created over a cancelled attention but not over any other status.
     */
    public function test_find_conflicts_ignores_cancelled_attentions_only(): void
    {
        $employee = $this->employee();
        $this->attention($employee, '2026-09-10', '10:00', '11:00', Attention::STATUS_CANCELLED);

        $payload = [
            'employee_id' => $employee->id,
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
            'start_time' => null,
            'end_time' => null,
        ];

        $this->assertCount(0, $this->blocks->findConflicts($payload));

        foreach ([Attention::STATUS_RESERVED, Attention::STATUS_IN_PROGRESS, Attention::STATUS_CLOSED, Attention::STATUS_PAID] as $status) {
            $employee = $this->employee();
            $this->attention($employee, '2026-09-10', '10:00', '11:00', $status);

            $this->assertCount(
                1,
                $this->blocks->findConflicts(array_merge($payload, ['employee_id' => $employee->id])),
                "status {$status} must occupy time"
            );
        }
    }

    public function test_find_conflicts_for_a_time_range_block_ignores_time_less_attentions(): void
    {
        $employee = $this->employee();
        $this->attention($employee, '2026-09-10', null, null);

        $conflicts = $this->blocks->findConflicts([
            'employee_id' => $employee->id,
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
            'start_time' => '09:00',
            'end_time' => '13:00',
        ]);

        $this->assertCount(0, $conflicts);
    }

    public function test_find_conflicts_is_scoped_to_the_blocks_employee(): void
    {
        $target = $this->employee();
        $other = $this->employee();
        $this->attention($other, '2026-09-10', '10:00', '11:00');

        $conflicts = $this->blocks->findConflicts([
            'employee_id' => $target->id,
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
            'start_time' => null,
            'end_time' => null,
        ]);

        $this->assertCount(0, $conflicts);
    }
}
