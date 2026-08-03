<?php

namespace Tests\Feature\Admin;

use App\Models\Attention;
use App\Models\Client;
use App\Models\EmployeeBlock;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Block CRUD plus the two enforcement points: a block cannot be created over
 * existing work (PREVENT), and no service can be assigned inside an active block
 * — neither when creating an attention nor when adding a service to one.
 */
class EmployeeBlockTest extends TestCase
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
        return Client::create(['name' => 'Cliente', 'document' => 'D'.rand(10000, 99999)]);
    }

    private function service(): Service
    {
        return Service::create(['name' => 'Corte', 'base_price' => 50, 'duration_minutes' => 60, 'is_active' => true]);
    }

    private function blockPayload(User $employee, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $employee->id,
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
            'start_time' => null,
            'end_time' => null,
            'reason' => 'Vacaciones',
        ], $overrides);
    }

    private function attentionFor(User $employee, ?string $date, ?string $start, ?string $end, string $status = Attention::STATUS_RESERVED): Attention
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
            'duration_minutes' => 60,
            'commission_rate' => 50,
        ]);

        return $attention;
    }

    public function test_admin_can_create_a_full_day_block(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee))
            ->assertRedirect(route('admin.employee-blocks.index'));

        $this->assertDatabaseHas('employee_blocks', [
            'employee_id' => $employee->id,
            'start_time' => null,
            'end_time' => null,
            'is_active' => true,
            'reason' => 'Vacaciones',
        ]);
    }

    public function test_a_reason_is_required(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, ['reason' => '']))
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('employee_blocks', 0);
    }

    public function test_end_date_cannot_precede_start_date(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, [
                'date_from' => '2026-09-12',
                'date_to' => '2026-09-10',
            ]))
            ->assertSessionHasErrors('date_to');
    }

    public function test_a_half_specified_time_window_is_rejected(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, ['start_time' => '09:00']))
            ->assertSessionHasErrors('end_time');

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, ['end_time' => '13:00']))
            ->assertSessionHasErrors('start_time');
    }

    /**
     * Midnight-crossing windows are refused, not supported: every overlap check
     * compares minutes since midnight, and a wrapped range inverts them.
     */
    public function test_a_window_crossing_midnight_is_rejected(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, [
                'start_time' => '22:00',
                'end_time' => '02:00',
            ]))
            ->assertSessionHasErrors('end_time');

        $this->assertDatabaseCount('employee_blocks', 0);
    }

    public function test_a_zero_length_window_is_rejected(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, [
                'start_time' => '10:00',
                'end_time' => '10:00',
            ]))
            ->assertSessionHasErrors('end_time');
    }

    /**
     * PREVENT policy: nothing is cancelled or moved automatically, the admin is
     * told what is in the way.
     */
    public function test_a_block_cannot_be_created_over_an_existing_attention(): void
    {
        $employee = $this->employee();
        $this->attentionFor($employee, '2026-09-10', '10:00', '11:00');

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee))
            ->assertSessionHasErrors('date_from');

        $this->assertDatabaseCount('employee_blocks', 0);
    }

    public function test_a_block_can_be_created_over_a_cancelled_attention(): void
    {
        $employee = $this->employee();
        $this->attentionFor($employee, '2026-09-10', '10:00', '11:00', Attention::STATUS_CANCELLED);

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('employee_blocks', 1);
    }

    public function test_a_time_range_block_can_be_created_outside_existing_attentions(): void
    {
        $employee = $this->employee();
        $this->attentionFor($employee, '2026-09-10', '10:00', '11:00');

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($employee, [
                'start_time' => '14:00',
                'end_time' => '17:00',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('employee_blocks', 1);
    }

    public function test_another_employees_attention_does_not_prevent_the_block(): void
    {
        $target = $this->employee();
        $other = $this->employee();
        $this->attentionFor($other, '2026-09-10', '10:00', '11:00');

        $this->actingAs($this->admin())
            ->post(route('admin.employee-blocks.store'), $this->blockPayload($target))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('employee_blocks', 1);
    }

    public function test_destroy_deactivates_instead_of_deleting(): void
    {
        $employee = $this->employee();
        $block = EmployeeBlock::create($this->blockPayload($employee, ['is_active' => true]));

        $this->actingAs($this->admin())
            ->delete(route('admin.employee-blocks.destroy', $block))
            ->assertRedirect(route('admin.employee-blocks.index'));

        $this->assertDatabaseHas('employee_blocks', ['id' => $block->id, 'is_active' => false]);
    }

    public function test_creating_an_attention_inside_a_full_day_block_is_rejected(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee));

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.store'), [
                'client_id' => $this->client()->id,
                'scheduled_date' => '2026-09-10',
                'scheduled_time' => '10:00',
                'services' => [[
                    'service_id' => $this->service()->id,
                    'employee_id' => $employee->id,
                    'estimated_price' => 50,
                    'duration_minutes' => 60,
                ]],
            ])
            ->assertSessionHasErrors('services');

        $this->assertDatabaseCount('attentions', 0);
    }

    /**
     * Spec §3: the date-only case must be rejected too. It has no time window, so
     * only the full-day block's unboundedness can catch it — this is the case the
     * old early-return in StoreAttentionRequest let through.
     */
    public function test_creating_a_date_only_attention_inside_a_full_day_block_is_rejected(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee));

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.store'), [
                'client_id' => $this->client()->id,
                'scheduled_date' => '2026-09-10',
                'scheduled_time' => null,
                'services' => [[
                    'service_id' => $this->service()->id,
                    'employee_id' => $employee->id,
                    'estimated_price' => 50,
                    'duration_minutes' => 60,
                ]],
            ])
            ->assertSessionHasErrors('services');

        $this->assertDatabaseCount('attentions', 0);
    }

    public function test_a_date_only_attention_is_accepted_against_a_time_range_block(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee, ['start_time' => '09:00', 'end_time' => '13:00']));

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.store'), [
                'client_id' => $this->client()->id,
                'scheduled_date' => '2026-09-10',
                'scheduled_time' => null,
                'services' => [[
                    'service_id' => $this->service()->id,
                    'employee_id' => $employee->id,
                    'estimated_price' => 50,
                    'duration_minutes' => 60,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('attentions', 1);
    }

    public function test_an_attention_outside_the_blocked_window_is_accepted(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee, ['start_time' => '09:00', 'end_time' => '13:00']));

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.store'), [
                'client_id' => $this->client()->id,
                'scheduled_date' => '2026-09-10',
                'scheduled_time' => '14:00',
                'services' => [[
                    'service_id' => $this->service()->id,
                    'employee_id' => $employee->id,
                    'estimated_price' => 50,
                    'duration_minutes' => 60,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('attentions', 1);
    }

    public function test_a_deactivated_block_does_not_prevent_an_attention(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee, ['is_active' => false]));

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.store'), [
                'client_id' => $this->client()->id,
                'scheduled_date' => '2026-09-10',
                'scheduled_time' => '10:00',
                'services' => [[
                    'service_id' => $this->service()->id,
                    'employee_id' => $employee->id,
                    'estimated_price' => 50,
                    'duration_minutes' => 60,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('attentions', 1);
    }

    /**
     * The second assignment path: creating the attention first and adding the
     * blocked employee afterwards must not bypass the rule.
     */
    public function test_adding_a_service_for_a_blocked_employee_is_rejected(): void
    {
        $free = $this->employee();
        $blocked = $this->employee();

        $attention = $this->attentionFor($free, '2026-09-10', '10:00', '11:00', Attention::STATUS_IN_PROGRESS);
        EmployeeBlock::create($this->blockPayload($blocked));

        $this->actingAs($this->admin())
            ->post("/admin/attentions/{$attention->id}/services", [
                'service_id' => $this->service()->id,
                'employee_id' => $blocked->id,
                'estimated_price' => 40,
                'duration_minutes' => 30,
            ])
            ->assertSessionHasErrors('employee_id');

        $this->assertDatabaseCount('attention_services', 1);
    }

    public function test_reassigning_a_service_to_a_blocked_employee_is_rejected(): void
    {
        $free = $this->employee();
        $blocked = $this->employee();

        $attention = $this->attentionFor($free, '2026-09-10', '10:00', '11:00', Attention::STATUS_IN_PROGRESS);
        $service = $attention->services()->first();
        EmployeeBlock::create($this->blockPayload($blocked));

        $this->actingAs($this->admin())
            ->patch("/admin/attentions/{$attention->id}/services/{$service->id}", [
                'service_id' => $service->service_id,
                'employee_id' => $blocked->id,
                'estimated_price' => 50,
                'duration_minutes' => 60,
            ])
            ->assertSessionHasErrors('employee_id');

        $this->assertSame($free->id, $service->fresh()->employee_id);
    }

    public function test_an_attention_window_crossing_midnight_is_rejected(): void
    {
        $employee = $this->employee();

        $this->actingAs($this->admin())
            ->post(route('admin.attentions.store'), [
                'client_id' => $this->client()->id,
                'scheduled_date' => '2026-09-10',
                'scheduled_time' => '23:00',
                'services' => [[
                    'service_id' => $this->service()->id,
                    'employee_id' => $employee->id,
                    'estimated_price' => 50,
                    'duration_minutes' => 120,
                ]],
            ])
            ->assertSessionHasErrors('scheduled_time');

        $this->assertDatabaseCount('attentions', 0);
    }

    public function test_blocks_reach_the_calendar_payload(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee, [
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-10',
        ]));

        $this->actingAs($this->admin())
            ->get(route('admin.attentions.index', ['year' => 2026, 'month' => 9]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('blocks', 1));
    }

    public function test_blocks_outside_the_displayed_month_are_not_sent(): void
    {
        $employee = $this->employee();
        EmployeeBlock::create($this->blockPayload($employee, [
            'date_from' => '2026-11-10',
            'date_to' => '2026-11-10',
        ]));

        $this->actingAs($this->admin())
            ->get(route('admin.attentions.index', ['year' => 2026, 'month' => 9]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('blocks', 0));
    }
}
