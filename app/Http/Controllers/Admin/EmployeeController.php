<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmployeeRequest;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(): Response
    {
        $employees = User::where('role', 'employee')
            ->latest()
            ->get();

        // Outstanding debt per employee, so the admin sees who owes something
        // before opening the payroll screen. Derived from the loan allocations —
        // there is no stored balance to read.
        $employees->each(function (User $employee) {
            $employee->setAttribute(
                'outstanding_debt',
                EmployeeLoan::outstandingTotalFor($employee->id)
            );
        });

        return Inertia::render('Admin/Employees/Index', [
            'employees' => $employees,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Employees/Create', [
            'palette' => User::colorPalette(),
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'employee',
            'color' => $request->color,
        ]);

        return redirect()->route('admin.employees.index');
    }

    public function edit(User $employee): Response
    {
        return Inertia::render('Admin/Employees/Edit', [
            'employee' => $employee,
            'palette' => User::colorPalette(),
            'fallbackColor' => $employee->paletteColor(),
        ]);
    }

    public function update(StoreEmployeeRequest $request, User $employee): RedirectResponse
    {
        $data = [
            'name' => $request->name,
            'email' => $request->email,
            'color' => $request->color,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $employee->update($data);

        return redirect()->route('admin.employees.index');
    }

    /**
     * Employees with any history are not deletable, and the refusal is explicit.
     *
     * `attention_services.employee_id`, `employee_payments.employee_id` and
     * `employee_loans.employee_id` are all RESTRICT: deleting would either destroy
     * financial history or, worse, clear the settlement stamps and make paid
     * services eligible again. Without this pre-check the database raises a raw
     * 1451 and the admin gets a 500 instead of a reason. Blocks are not listed —
     * they cascade, being operational data rather than history.
     */
    public function destroy(User $employee): RedirectResponse
    {
        $blockers = [];

        if ($employee->executedServices()->exists()) {
            $blockers[] = 'servicios realizados';
        }

        if (EmployeeLoan::where('employee_id', $employee->id)->exists()) {
            $blockers[] = 'préstamos registrados';
        }

        if (EmployeePayment::where('employee_id', $employee->id)->exists()) {
            $blockers[] = 'liquidaciones de quincena';
        }

        if ($blockers !== []) {
            return back()->withErrors([
                'employee' => 'No se puede eliminar a '.$employee->name.' porque tiene '.
                    implode(', ', $blockers).'. Ese historial debe conservarse.',
            ]);
        }

        try {
            $employee->delete();
        } catch (QueryException $e) {
            // A reference created between the checks above and this delete. Still
            // a refusal with a reason, never a raw constraint error.
            if (in_array($e->errorInfo[1] ?? null, [1451, 1452], true)) {
                return back()->withErrors([
                    'employee' => 'No se puede eliminar a '.$employee->name.' porque tiene historial asociado.',
                ]);
            }

            throw $e;
        }

        return redirect()->route('admin.employees.index');
    }
}
