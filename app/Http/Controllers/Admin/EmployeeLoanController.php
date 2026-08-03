<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmployeeLoanRequest;
use App\Models\EmployeeLoan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeLoanController extends Controller
{
    public function index(Request $request): Response
    {
        $query = EmployeeLoan::with(['employee', 'creator', 'allocations']);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        if ($request->boolean('only_outstanding')) {
            $query->outstanding();
        }

        $loans = $query->orderByDesc('loan_date')->orderByDesc('id')->get();

        return Inertia::render('Admin/EmployeeLoans/Index', [
            'loans' => $loans,
            'employees' => $this->employees(),
            'filters' => [
                'employee_id' => $request->employee_id,
                'only_outstanding' => $request->boolean('only_outstanding'),
            ],
            'totals' => [
                'lent' => round((float) $loans->sum('amount'), 2),
                'outstanding' => round($loans->sum(fn (EmployeeLoan $loan) => $loan->balance), 2),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/EmployeeLoans/Create', [
            'employees' => $this->employees(),
            'defaults' => [
                'employee_id' => $request->query('employee_id'),
            ],
        ]);
    }

    public function store(StoreEmployeeLoanRequest $request): RedirectResponse
    {
        EmployeeLoan::create([
            'employee_id' => $request->employee_id,
            'amount' => $request->amount,
            'loan_date' => $request->loan_date,
            'description' => $request->description,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.employee-loans.index')
            ->with('success', 'Préstamo registrado.');
    }

    public function edit(EmployeeLoan $employeeLoan): Response
    {
        return Inertia::render('Admin/EmployeeLoans/Edit', [
            'loan' => $employeeLoan->load('employee', 'allocations.payment'),
            'employees' => $this->employees(),
        ]);
    }

    public function update(StoreEmployeeLoanRequest $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $employeeLoan->load('allocations');

        // Once a settlement has deducted against this loan, its amount and owner
        // are history. Lowering the amount below what was already deducted would
        // produce a negative balance; moving it to another employee would credit
        // deductions to someone who never received the money.
        if ($employeeLoan->allocations->isNotEmpty()) {
            $deducted = (float) $employeeLoan->allocations->sum('amount');

            if ((float) $request->amount < $deducted) {
                return back()->withErrors([
                    'amount' => 'El monto no puede ser menor a '.number_format($deducted, 2).
                        ', que ya fue descontado en liquidaciones.',
                ]);
            }

            if ((int) $request->employee_id !== (int) $employeeLoan->employee_id) {
                return back()->withErrors([
                    'employee_id' => 'No se puede cambiar el empleado de un préstamo que ya tiene descuentos aplicados.',
                ]);
            }
        }

        $employeeLoan->update([
            'employee_id' => $request->employee_id,
            'amount' => $request->amount,
            'loan_date' => $request->loan_date,
            'description' => $request->description,
        ]);

        return redirect()->route('admin.employee-loans.index')
            ->with('success', 'Préstamo actualizado.');
    }

    /**
     * Deleting a loan is only allowed while it is untouched history: no deduction
     * ever applied to it, and nothing still owed. Anything else would either erase
     * a deduction record or forgive a debt silently — writing off an outstanding
     * loan is a deliberate decision that deserves its own flow.
     */
    public function destroy(EmployeeLoan $employeeLoan): RedirectResponse
    {
        $employeeLoan->load('allocations');

        if ($employeeLoan->allocations->isNotEmpty()) {
            return back()->withErrors([
                'loan' => 'Este préstamo ya tiene descuentos aplicados en liquidaciones y no puede eliminarse.',
            ]);
        }

        if ($employeeLoan->balance > 0) {
            return back()->withErrors([
                'loan' => 'Este préstamo tiene saldo pendiente de '.number_format($employeeLoan->balance, 2).
                    '. No puede eliminarse sin registrar su pago.',
            ]);
        }

        $employeeLoan->delete();

        return redirect()->route('admin.employee-loans.index')
            ->with('success', 'Préstamo eliminado.');
    }

    private function employees()
    {
        return User::where('role', 'employee')->orderBy('name')->get();
    }
}
