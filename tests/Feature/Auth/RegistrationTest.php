<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Public self-registration is deliberately disabled: accounts are created by an
 * admin through the employees module, so the Breeze register routes were removed
 * from routes/auth.php. These tests lock that decision in — if someone
 * re-publishes the Breeze scaffolding, an unauthenticated visitor must not be
 * able to create a user and grant themselves access to the salon's data.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_route_is_not_registered(): void
    {
        $this->assertFalse(Route::has('register'));
    }

    public function test_registration_screen_is_not_reachable(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_guests_can_not_register_themselves(): void
    {
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }
}
