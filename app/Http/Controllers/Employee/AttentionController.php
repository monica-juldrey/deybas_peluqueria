<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttentionController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $employeeId = $request->user()->id;

        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        $attentions = Attention::whereHas('services', function ($query) use ($employeeId) {
            $query->where('employee_id', $employeeId);
        })
            ->whereNotNull('scheduled_date')
            ->whereYear('scheduled_date', $year)
            ->whereMonth('scheduled_date', $month)
            ->with(['client', 'services.service'])
            ->orderBy('scheduled_date')
            ->orderBy('scheduled_time')
            ->get();

        return Inertia::render('Employee/Dashboard', [
            'attentions' => $attentions,
            'calendarYear' => $year,
            'calendarMonth' => $month,
        ]);
    }

    public function index(Request $request): Response
    {
        $employeeId = $request->user()->id;

        $attentions = Attention::whereHas('services', function ($query) use ($employeeId) {
            $query->where('employee_id', $employeeId);
        })
            ->with(['client', 'services.service', 'services.employee'])
            ->latest()
            ->get();

        return Inertia::render('Employee/Attentions/Index', [
            'attentions' => $attentions,
        ]);
    }

    public function show(Request $request, Attention $attention): Response
    {
        $employeeId = $request->user()->id;

        $hasAccess = $attention->services->contains('employee_id', $employeeId);

        if (!$hasAccess) {
            abort(403);
        }

        $attention->load([
            'client',
            'services.service',
            'services.employee',
            'services.additives.additive',
            'services.discounts.discount',
        ]);

        $myServiceIds = $attention->services
            ->where('employee_id', $employeeId)
            ->pluck('id')
            ->toArray();

        return Inertia::render('Employee/Attentions/Show', [
            'attention' => $attention,
            'myServiceIds' => $myServiceIds,
            'additives' => \App\Models\Additive::where('is_active', true)->orderBy('name')->get(),
            'discounts' => \App\Models\Discount::where('is_active', true)->orderBy('name')->get(),
        ]);
    }
}
