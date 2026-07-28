<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAttentionRequest;
use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Services\AttentionServiceCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AttentionController extends Controller
{
    public function __construct(
        private AttentionServiceCalculator $calculator
    ) {}

    public function index(Request $request): Response
    {
        $query = Attention::with(['client', 'services.employee', 'services.service', 'payments']);

        if ($request->filled('year') && $request->filled('month')) {
            $query->whereYear('scheduled_date', $request->year)
                  ->whereMonth('scheduled_date', $request->month);
        }

        $attentions = $query->orderBy('scheduled_date')->orderBy('scheduled_time')->get();

        $employees = User::where('role', 'employee')->orderBy('name')->get();

        return Inertia::render('Admin/Attentions/Index', [
            'attentions' => $attentions,
            'employees' => $employees,
            'calendarYear' => (int) $request->query('year', now()->year),
            'calendarMonth' => (int) $request->query('month', now()->month),
        ]);
    }

    public function create(): Response
    {
        $clients = Client::orderBy('name')->get();
        $services = Service::where('is_active', true)->orderBy('name')->get();
        $employees = User::where('role', 'employee')->orderBy('name')->get();

        return Inertia::render('Admin/Attentions/Create', [
            'clients' => $clients,
            'services' => $services,
            'employees' => $employees,
        ]);
    }

    public function store(StoreAttentionRequest $request): RedirectResponse
    {
        return DB::transaction(function () use ($request) {
            $totalMinutes = collect($request->services)->sum('duration_minutes') ?: 60;

            $scheduledEndTime = null;
            if ($request->scheduled_date && $request->scheduled_time) {
                $scheduling = app(\App\Services\SchedulingService::class);
                $scheduledEndTime = $scheduling->calculateEndTime($request->scheduled_time, $totalMinutes);
            }

            $attention = Attention::create([
                'client_id' => $request->client_id,
                'scheduled_date' => $request->scheduled_date,
                'scheduled_time' => $request->scheduled_time,
                'scheduled_end_time' => $scheduledEndTime,
                'status' => 'reserved',
                'notes' => $request->notes,
            ]);

            foreach ($request->services as $serviceData) {
                $duration = $serviceData['duration_minutes'] ?? \App\Models\Service::find($serviceData['service_id'])?->duration_minutes ?? 60;

                $attention->services()->create([
                    'service_id' => $serviceData['service_id'],
                    'employee_id' => $serviceData['employee_id'],
                    'estimated_price' => $serviceData['estimated_price'],
                    'duration_minutes' => $duration,
                    'commission_rate' => 50,
                ]);
            }

            $this->calculator->recalculateAttentionTotals($attention);

            return redirect()->route('admin.attentions.show', $attention);
        });
    }

    public function show(Attention $attention): Response
    {
        $attention->load([
            'client',
            'services.service',
            'services.employee',
            'services.additives.additive',
            'services.discounts.discount',
            'payments.paymentMethod',
        ]);

        return Inertia::render('Admin/Attentions/Show', [
            'attention' => $attention,
            'services' => Service::where('is_active', true)->orderBy('name')->get(),
            'employees' => User::where('role', 'employee')->orderBy('name')->get(),
            'additives' => \App\Models\Additive::where('is_active', true)->orderBy('name')->get(),
            'discounts' => \App\Models\Discount::where('is_active', true)->orderBy('name')->get(),
            'paymentMethods' => \App\Models\PaymentMethod::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function edit(Attention $attention): Response
    {
        $clients = Client::orderBy('name')->get();

        return Inertia::render('Admin/Attentions/Edit', [
            'attention' => $attention->load('services.service', 'services.employee'),
            'clients' => $clients,
        ]);
    }

    public function update(StoreAttentionRequest $request, Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'reserved') {
            abort(422, 'Solo se puede editar una atención reservada.');
        }

        $attention->update([
            'client_id' => $request->client_id,
            'scheduled_date' => $request->scheduled_date,
            'scheduled_time' => $request->scheduled_time,
            'notes' => $request->notes,
        ]);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function destroy(Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'reserved') {
            abort(422, 'Solo se pueden eliminar atenciones reservadas.');
        }

        $attention->delete();

        return redirect()->route('admin.attentions.index');
    }
}
