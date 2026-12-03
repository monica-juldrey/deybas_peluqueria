<?php

namespace Tests\Feature\Employee;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_exposes_only_the_authenticated_employee_for_the_grid(): void
    {
        $employee = User::factory()->create(['role' => 'employee']);
        User::factory()->create(['role' => 'employee']);

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Dashboard')
                ->has('attentions', 0)
                ->has('blocks', 0)
                ->has('employees', 1)
                ->where('employees.0.id', $employee->id));
    }
}
