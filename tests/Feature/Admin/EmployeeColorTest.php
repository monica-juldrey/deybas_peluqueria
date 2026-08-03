<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per-employee calendar colours. `users.color` is nullable and NULL means "no
 * explicit choice": the model then derives a colour from a fixed palette keyed
 * by id, so every employee is already visually distinct in the calendar before
 * an admin configures anything.
 */
class EmployeeColorTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function employeePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Gomez',
            'email' => 'ana@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ], $overrides);
    }

    public function test_admin_can_assign_a_colour_when_creating_an_employee(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.employees.store'), $this->employeePayload(['color' => '#DC2626']))
            ->assertRedirect(route('admin.employees.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'ana@example.com',
            'color' => '#DC2626',
            'role' => 'employee',
        ]);
    }

    public function test_admin_can_change_and_clear_an_employee_colour(): void
    {
        $admin = $this->admin();
        $employee = User::factory()->create(['role' => 'employee', 'color' => '#DC2626']);

        $this->actingAs($admin)
            ->patch(route('admin.employees.update', $employee), [
                'name' => $employee->name,
                'email' => $employee->email,
                'color' => '#16A34A',
            ])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertSame('#16A34A', $employee->fresh()->color);

        // Clearing the colour must return the employee to the automatic palette,
        // not persist an empty string that would render as a broken style.
        $this->actingAs($admin)
            ->patch(route('admin.employees.update', $employee), [
                'name' => $employee->name,
                'email' => $employee->email,
                'color' => null,
            ])
            ->assertRedirect(route('admin.employees.index'));

        $this->assertNull($employee->fresh()->color);
    }

    /**
     * The value ends up inside an inline style attribute in the calendar, so
     * anything that is not #RRGGBB is refused at the boundary.
     */
    public function test_malformed_colours_are_rejected(): void
    {
        $admin = $this->admin();

        foreach (['red', '#FFF', '#12345', '#1234567', 'DC2626', 'javascript:alert(1)', '#GGGGGG'] as $i => $invalid) {
            $this->actingAs($admin)
                ->post(route('admin.employees.store'), $this->employeePayload([
                    'email' => "candidate{$i}@example.com",
                    'color' => $invalid,
                ]))
                ->assertSessionHasErrors('color');
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_employees_without_an_explicit_colour_get_a_palette_colour(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'color' => null]);

        $this->assertNull($employee->color);
        $this->assertContains($employee->display_color, User::colorPalette());
    }

    public function test_an_explicit_colour_wins_over_the_palette(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'color' => '#123456']);

        $this->assertSame('#123456', $employee->display_color);
        $this->assertContains($employee->paletteColor(), User::colorPalette());
        $this->assertNotSame($employee->display_color, $employee->paletteColor());
    }

    /**
     * Keyed by id rather than by position in a list: adding or deleting an
     * employee must not reshuffle everyone else's colour in the calendar.
     */
    public function test_palette_colour_is_stable_for_a_given_employee(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'color' => null]);
        $first = $employee->display_color;

        User::factory()->count(3)->create(['role' => 'employee', 'color' => null]);

        $this->assertSame($first, $employee->fresh()->display_color);
    }

    public function test_consecutive_employees_do_not_share_a_palette_colour(): void
    {
        $employees = User::factory()->count(5)->create(['role' => 'employee', 'color' => null]);

        $colors = $employees->map->display_color;

        $this->assertCount(5, $colors->unique(), 'Consecutively created employees must be distinguishable.');
    }

    public function test_the_colour_reaches_the_calendar_payload(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'color' => '#7C3AED']);

        $this->actingAs($this->admin())
            ->get(route('admin.attentions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where(
                    'employees',
                    fn ($employees) => collect($employees)
                        ->firstWhere('id', $employee->id)['display_color'] === '#7C3AED'
                )
            );
    }
}
