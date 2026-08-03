<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BillingReportRequest;
use App\Models\User;
use App\Services\BillingExporter;
use App\Services\BillingReport;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private BillingReport $report,
        private BillingExporter $exporter
    ) {}

    public function billing(BillingReportRequest $request): Response
    {
        $rows = $this->report->rows($request->year(), $request->month(), $request->employeeId());

        return Inertia::render('Admin/Reports/Billing', [
            'employees' => User::where('role', 'employee')->orderBy('name')->get(),
            'filters' => [
                'year' => $request->year(),
                'month' => $request->month(),
                'employee_id' => $request->employeeId(),
            ],
            'rows' => $rows,
            'summary' => $this->report->summary($rows),
        ]);
    }

    public function export(BillingReportRequest $request): StreamedResponse
    {
        $employeeId = $request->employeeId();

        return $this->exporter->download(
            $request->year(),
            $request->month(),
            $employeeId,
            $employeeId ? User::find($employeeId)?->name : null,
        );
    }
}
