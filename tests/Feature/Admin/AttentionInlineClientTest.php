<?php

namespace Tests\Feature\Admin;

use App\Models\Attention;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Creating an attention for a client that does not exist yet: the admin fills
 * the client inline (new_client) and both rows are created in one transaction.
 */
class AttentionInlineClientTest extends TestCase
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

    private function payload(array $overrides = [], ?User $employee = null): array
    {
        return array_merge([
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'services' => [[
                'service_id' => $this->service()->id,
                'employee_id' => ($employee ?? $this->employee())->id,
                'estimated_price' => 50,
                'duration_minutes' => 60,
            ]],
        ], $overrides);
    }

    public function test_store_with_new_client_creates_client_and_linked_attention(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload([
            'client_id' => null,
            'new_client' => [
                'name' => 'Ana Pérez',
                'phone' => '3001234567',
                'document' => '123456',
                'email' => 'ana@example.com',
            ],
        ]));

        $response->assertSessionHasNoErrors();

        $client = Client::where('name', 'Ana Pérez')->first();
        $this->assertNotNull($client);
        $this->assertSame('3001234567', $client->phone);
        $this->assertSame('123456', $client->document);
        $this->assertSame('ana@example.com', $client->email);

        $attention = Attention::where('client_id', $client->id)->first();
        $this->assertNotNull($attention);
        $response->assertRedirect(route('admin.attentions.show', $attention));
    }

    public function test_store_without_client_id_or_new_client_fails_validation(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload());

        $response->assertSessionHasErrors(['client_id', 'new_client']);
        $this->assertSame(0, Attention::count());
    }

    public function test_new_client_without_name_fails_validation(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload([
            'new_client' => ['name' => '', 'phone' => '3001234567'],
        ]));

        $response->assertSessionHasErrors('new_client.name');
        $this->assertSame(0, Client::count());
        $this->assertSame(0, Attention::count());
    }

    public function test_no_client_is_created_when_attention_has_no_services(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload([
            'new_client' => ['name' => 'Ana Pérez'],
            'services' => [],
        ]));

        $response->assertSessionHasErrors('services');
        $this->assertSame(0, Client::count());
    }

    public function test_no_client_is_created_when_employee_overlaps(): void
    {
        $employee = $this->employee();

        $existing = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
            'scheduled_end_time' => '11:00',
            'status' => Attention::STATUS_RESERVED,
        ]);
        $existing->services()->create([
            'service_id' => $this->service()->id,
            'employee_id' => $employee->id,
            'estimated_price' => 50,
            'commission_rate' => 50,
            'duration_minutes' => 60,
        ]);

        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload([
            'scheduled_time' => '10:30',
            'new_client' => ['name' => 'Ana Pérez'],
        ], $employee));

        $response->assertSessionHasErrors('services');
        $this->assertNull(Client::where('name', 'Ana Pérez')->first());
        $this->assertSame(1, Attention::count());
    }

    public function test_store_with_existing_client_id_still_works(): void
    {
        $client = $this->client();

        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload([
            'client_id' => $client->id,
        ]));

        $response->assertSessionHasNoErrors();
        $this->assertSame(1, Client::count());
        $this->assertNotNull(Attention::where('client_id', $client->id)->first());
    }

    public function test_store_rejects_both_client_id_and_new_client(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.attentions.store'), $this->payload([
            'client_id' => $this->client()->id,
            'new_client' => ['name' => 'Ana Pérez'],
        ]));

        $response->assertSessionHasErrors('new_client');
        $this->assertSame(0, Attention::count());
    }

    public function test_update_rejects_missing_client_id(): void
    {
        $attention = Attention::create([
            'client_id' => $this->client()->id,
            'scheduled_date' => '2026-08-10',
            'status' => Attention::STATUS_RESERVED,
        ]);

        $response = $this->actingAs($this->admin())->patch(route('admin.attentions.update', $attention->id), [
            'new_client' => ['name' => 'Ana Pérez'],
            'scheduled_date' => '2026-08-10',
            'scheduled_time' => '10:00',
        ]);

        $response->assertSessionHasErrors(['client_id', 'new_client']);
        $this->assertSame(1, Client::count());
    }
}
