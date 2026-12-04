<?php

namespace Tests\Feature\Admin;

use App\Models\Additive;
use App\Models\Attention;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin can edit everything of an unfinished attention (reserved / in_progress),
 * including its services; finished or cancelled attentions are locked.
 */
class AttentionEditTest extends TestCase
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

    private function service(string $name = 'Corte', float $price = 50, int $minutes = 60): Service
    {
        return Service::create(['name' => $name, 'base_price' => $price, 'duration_minutes' => $minutes, 'is_active' => true]);
    }

    private function attention(string $status = Attention::STATUS_RESERVED): Attention
    {
        $client = Client::create(['name' => 'Client '.rand(1, 99999), 'document' => 'DOC-'.rand(1000, 99999)]);
        $attention = Attention::create([
            'client_id' => $client->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => $status,
        ]);
        $attention->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $this->employee()->id,
            'estimated_price' => 50,
            'commission_rate' => 40,
            'duration_minutes' => 60,
        ]);

        return $attention->fresh('services');
    }

    private function payload(Attention $attention, array $overrides = []): array
    {
        $line = $attention->services->first();

        return array_merge([
            'client_id' => $attention->client_id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'notes' => null,
            'services' => [[
                'id' => $line->id,
                'service_id' => $line->service_id,
                'employee_id' => $line->employee_id,
                'estimated_price' => 50,
                'duration_minutes' => 60,
            ]],
        ], $overrides);
    }

    private function update(Attention $attention, array $payload)
    {
        return $this->actingAs($this->admin())->patch(route('admin.attentions.update', $attention->id), $payload);
    }

    public function test_reserved_attention_can_be_fully_edited(): void
    {
        $attention = $this->attention();
        $newClient = Client::create(['name' => 'Other Client', 'document' => 'OTHER-1']);
        $line = $attention->services->first();
        $newService = $this->service('Tinte', 120, 90);
        $newEmployee = $this->employee();

        $response = $this->update($attention, $this->payload($attention, [
            'client_id' => $newClient->id,
            'scheduled_date' => '2026-08-12',
            'scheduled_time' => '14:00',
            'notes' => 'Updated notes',
            'services' => [[
                'id' => $line->id,
                'service_id' => $newService->id,
                'employee_id' => $newEmployee->id,
                'estimated_price' => 120,
                'duration_minutes' => 90,
            ]],
        ]));

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('admin.attentions.show', $attention));

        $attention->refresh();
        $this->assertSame($newClient->id, $attention->client_id);
        $this->assertSame('2026-08-12', $attention->scheduled_date->format('Y-m-d'));
        $this->assertSame('Updated notes', $attention->notes);

        $line->refresh();
        $this->assertSame($newService->id, $line->service_id);
        $this->assertSame($newEmployee->id, $line->employee_id);
        $this->assertEquals(120, $line->estimated_price);
        $this->assertSame(90, $line->duration_minutes);
        // Existing line keeps its commission rate.
        $this->assertEquals(40, $line->commission_rate);
        $this->assertSame(1, $attention->services()->count());
    }

    public function test_in_progress_attention_can_be_edited_including_services(): void
    {
        $attention = $this->attention(Attention::STATUS_IN_PROGRESS);
        $extra = $this->service('Peinado', 30, 30);

        $payload = $this->payload($attention, ['notes' => 'During service']);
        $payload['services'][] = [
            'service_id' => $extra->id,
            'employee_id' => $attention->services->first()->employee_id,
            'estimated_price' => 30,
            'duration_minutes' => 30,
        ];

        $this->update($attention, $payload)->assertSessionHasNoErrors();

        $attention->refresh();
        $this->assertSame('During service', $attention->notes);
        $this->assertSame(2, $attention->services()->count());
    }

    public function test_added_service_gets_default_commission_and_totals_are_recalculated(): void
    {
        $attention = $this->attention();
        $extra = $this->service('Peinado', 30, 30);

        $payload = $this->payload($attention);
        $payload['services'][] = [
            'service_id' => $extra->id,
            'employee_id' => $attention->services->first()->employee_id,
            'estimated_price' => 30,
            'duration_minutes' => 30,
        ];

        $this->update($attention, $payload)->assertSessionHasNoErrors();

        $attention->refresh();
        $this->assertEquals(80, $attention->estimated_total);
        $added = $attention->services()->where('service_id', $extra->id)->first();
        $this->assertEquals(50, $added->commission_rate);
    }

    public function test_end_time_is_recomputed_from_services_and_start_time(): void
    {
        $attention = $this->attention();
        $line = $attention->services->first();

        $this->update($attention, $this->payload($attention, [
            'scheduled_time' => '13:00',
            'services' => [[
                'id' => $line->id,
                'service_id' => $line->service_id,
                'employee_id' => $line->employee_id,
                'estimated_price' => 50,
                'duration_minutes' => 90,
            ]],
        ]))->assertSessionHasNoErrors();

        $this->assertSame('14:30', $attention->fresh()->scheduled_end_time->format('H:i'));
    }

    public function test_clearing_the_time_clears_the_end_time(): void
    {
        $attention = $this->attention();

        $this->update($attention, $this->payload($attention, ['scheduled_time' => null]))
            ->assertSessionHasNoErrors();

        $this->assertNull($attention->fresh()->scheduled_end_time);
    }

    public function test_removed_service_is_deleted_with_its_additives_and_totals_shrink(): void
    {
        $attention = $this->attention(Attention::STATUS_IN_PROGRESS);
        $keep = $attention->services->first();
        $drop = $attention->services()->create([
            'service_id' => $this->service('Peinado', 30, 30)->id,
            'employee_id' => $keep->employee_id,
            'estimated_price' => 30,
            'commission_rate' => 50,
            'duration_minutes' => 30,
        ]);
        $drop->additives()->create([
            'additive_id' => Additive::create(['name' => 'Keratin', 'price' => 10, 'is_active' => true])->id,
            'price' => 10,
        ]);

        $this->update($attention, $this->payload($attention))->assertSessionHasNoErrors();

        $this->assertNull($drop->fresh());
        $this->assertSame(0, $drop->additives()->count());
        $this->assertEquals(50, $attention->fresh()->estimated_total);
    }

    public function test_edited_service_keeps_its_additives_and_final_price(): void
    {
        $attention = $this->attention(Attention::STATUS_IN_PROGRESS);
        $line = $attention->services->first();
        $line->update(['final_price' => 55]);
        $line->additives()->create([
            'additive_id' => Additive::create(['name' => 'Keratin', 'price' => 10, 'is_active' => true])->id,
            'price' => 10,
        ]);

        $payload = $this->payload($attention);
        $payload['services'][0]['estimated_price'] = 60;
        $this->update($attention, $payload)->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertEquals(55, $line->final_price);
        $this->assertEquals(60, $line->estimated_price);
        $this->assertSame(1, $line->additives()->count());
    }

    public function test_editing_does_not_conflict_with_the_attention_itself(): void
    {
        $attention = $this->attention();

        // Same employee, overlapping window with its own previous slot.
        $this->update($attention, $this->payload($attention, ['scheduled_time' => '10:30']))
            ->assertSessionHasNoErrors();
    }

    public function test_editing_still_detects_conflicts_with_other_attentions(): void
    {
        $attention = $this->attention();
        $other = $this->attention();
        $other->update(['scheduled_time' => '15:00', 'scheduled_end_time' => '16:00']);
        $employeeId = $other->services->first()->employee_id;

        $payload = $this->payload($attention, ['scheduled_time' => '15:30']);
        $payload['services'][0]['employee_id'] = $employeeId;

        $this->update($attention, $payload)->assertSessionHasErrors('services');
    }

    public function test_service_id_from_another_attention_is_rejected(): void
    {
        $attention = $this->attention();
        $other = $this->attention();

        $payload = $this->payload($attention);
        $payload['services'][0]['id'] = $other->services->first()->id;

        $this->update($attention, $payload)->assertSessionHasErrors('services.0.id');
    }

    #[DataProvider('lockedStatuses')]
    public function test_locked_statuses_cannot_be_updated(string $status): void
    {
        $attention = $this->attention($status);

        $this->update($attention, $this->payload($attention, ['notes' => 'Nope']))->assertStatus(422);

        $this->assertNull($attention->fresh()->notes);
    }

    #[DataProvider('lockedStatuses')]
    public function test_locked_statuses_cannot_open_the_edit_page(string $status): void
    {
        $attention = $this->attention($status);

        $this->actingAs($this->admin())
            ->get(route('admin.attentions.edit', $attention->id))
            ->assertStatus(422);
    }

    public function test_edit_page_opens_for_reserved_and_in_progress(): void
    {
        foreach ([Attention::STATUS_RESERVED, Attention::STATUS_IN_PROGRESS] as $status) {
            $attention = $this->attention($status);

            $this->actingAs($this->admin())
                ->get(route('admin.attentions.edit', $attention->id))
                ->assertOk();
        }
    }

    public static function lockedStatuses(): array
    {
        return [
            'closed' => [Attention::STATUS_CLOSED],
            'paid' => [Attention::STATUS_PAID],
            'cancelled' => [Attention::STATUS_CANCELLED],
        ];
    }
}
