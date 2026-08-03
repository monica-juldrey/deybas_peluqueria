<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmployeeBlockRequest;
use App\Models\EmployeeBlock;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeBlockController extends Controller
{
    public function index(Request $request): Response
    {
        $query = EmployeeBlock::with(['employee', 'creator']);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        // Deactivated blocks are hidden by default: they constrain nothing, so
        // showing them alongside live ones would misrepresent the schedule.
        if (! $request->boolean('include_inactive')) {
            $query->active();
        }

        return Inertia::render('Admin/EmployeeBlocks/Index', [
            'blocks' => $query->orderByDesc('date_from')->orderBy('start_time')->get(),
            'employees' => $this->employees(),
            'filters' => [
                'employee_id' => $request->employee_id,
                'include_inactive' => $request->boolean('include_inactive'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/EmployeeBlocks/Create', [
            'employees' => $this->employees(),
            'defaults' => [
                'employee_id' => $request->query('employee_id'),
                'date_from' => $request->query('date'),
                'date_to' => $request->query('date'),
            ],
        ]);
    }

    public function store(StoreEmployeeBlockRequest $request): RedirectResponse
    {
        EmployeeBlock::create([
            'employee_id' => $request->employee_id,
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
            'start_time' => $request->start_time,
            'end_time' => $request->end_time,
            'reason' => $request->reason,
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.employee-blocks.index')
            ->with('success', 'Bloqueo creado.');
    }

    public function edit(EmployeeBlock $employeeBlock): Response
    {
        return Inertia::render('Admin/EmployeeBlocks/Edit', [
            'block' => $employeeBlock->load('employee'),
            'employees' => $this->employees(),
        ]);
    }

    public function update(StoreEmployeeBlockRequest $request, EmployeeBlock $employeeBlock): RedirectResponse
    {
        $employeeBlock->update([
            'employee_id' => $request->employee_id,
            'date_from' => $request->date_from,
            'date_to' => $request->date_to,
            'start_time' => $request->start_time,
            'end_time' => $request->end_time,
            'reason' => $request->reason,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.employee-blocks.index')
            ->with('success', 'Bloqueo actualizado.');
    }

    /**
     * Soft deactivation, not deletion: the record of what was blocked and why is
     * worth keeping, and an inactive block constrains nothing (BlockService only
     * considers active ones).
     */
    public function destroy(EmployeeBlock $employeeBlock): RedirectResponse
    {
        $employeeBlock->update(['is_active' => false]);

        return redirect()->route('admin.employee-blocks.index')
            ->with('success', 'Bloqueo desactivado.');
    }

    private function employees()
    {
        return User::where('role', 'employee')->orderBy('name')->get();
    }
}
