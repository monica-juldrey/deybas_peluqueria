<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePayrollRequest;
use App\Models\AttentionService;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayment;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    /**
     * Default share of the invoiced total paid to the employee. Matches the
     * per-service commission_rate default so an unedited run behaves the same as
     * the existing per-service commissions.
     */
    private const DEFAULT_PERCENTAGE = 50;

    public function __construct(
        private PayrollService $payroll
    ) {}

    public function index(Request $request): Response
    {
        $employees = User::where('role', 'employee')->orderBy('name')->get();

        $employeeId = $request->integer('employee_id') ?: null;
        $from = $request->query('from') ?: now()->startOfMonth()->format('Y-m-d');
        $to = $request->query('to') ?: now()->format('Y-m-d');

        $services = collect();
        $loans = collect();
        $outstanding = 0.0;

        if ($employeeId) {
            $services = $this->payroll->eligibleServices($employeeId, $from, $to);

            $loans = EmployeeLoan::with('allocations')
                ->where('employee_id', $employeeId)
                ->outstanding()
                ->orderBy('loan_date')
                ->orderBy('id')
                ->get();

            $outstanding = round($loans->sum(fn (EmployeeLoan $loan) => $loan->balance), 2);
        }

        $totalInvoiced = $this->payroll->totalInvoiced($services);

        return Inertia::render('Admin/Payroll/Index', [
            'employees' => $employees,
            'filters' => [
                'employee_id' => $employeeId,
                'from' => $from,
                'to' => $to,
            ],
            // Plain rows, no selection: the settlement always covers the whole
            // eligible set, so offering checkboxes would imply a choice the server
            // does not honour.
            'services' => $services->map(fn (AttentionService $service) => [
                'id' => $service->id,
                'date' => $service->attention->scheduled_date?->format('Y-m-d'),
                'client' => $service->attention->client?->name,
                'service' => $service->service?->name,
                'final_price' => (float) $service->final_price,
                'additives' => $service->total_additives,
                'discounts' => $service->total_discounts,
                'subtotal' => $service->subtotal,
            ]),
            'summary' => [
                'count' => $services->count(),
                'total_invoiced' => $totalInvoiced,
                'default_percentage' => self::DEFAULT_PERCENTAGE,
                'outstanding_debt' => $outstanding,
            ],
            'loans' => $loans->map(fn (EmployeeLoan $loan) => [
                'id' => $loan->id,
                'loan_date' => $loan->loan_date?->format('Y-m-d'),
                'amount' => (float) $loan->amount,
                'balance' => $loan->balance,
                'description' => $loan->description,
            ]),
            'history' => EmployeePayment::with('employee')
                ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
                ->orderByDesc('date_from')
                ->orderByDesc('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function store(StorePayrollRequest $request): RedirectResponse
    {
        $this->payroll->settle(
            employeeId: (int) $request->employee_id,
            from: $request->period_start,
            to: $request->period_end,
            percentage: (float) $request->percentage,
            requestedDeduction: (float) ($request->loan_deduction ?? 0),
            paidAt: $request->payment_date,
            notes: $request->notes,
            createdBy: $request->user()->id,
        );

        return redirect()->route('admin.payroll.index', [
            'employee_id' => $request->employee_id,
            'from' => $request->period_start,
            'to' => $request->period_end,
        ])->with('success', 'Liquidación registrada.');
    }
}
