<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelAttentionRequest;
use App\Http\Requests\Admin\StoreAttentionRequest;
use App\Models\Additive;
use App\Models\Attention;
use App\Models\Client;
use App\Models\Discount;
use App\Models\EmployeeBlock;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\User;
use App\Services\AttentionServiceCalculator;
use App\Services\SchedulingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        return Inertia::render('Admin/Attentions/Index', [
            'attentions' => $attentions,
            'employees' => $employees,
            // Only active blocks touching the displayed month: the grid shades
            // the affected slots so an admin sees why a slot is unavailable
            // instead of discovering it as a validation error on submit.
            'blocks' => EmployeeBlock::active()
                ->whereDate('date_from', '<=', Carbon::create($year, $month)->endOfMonth()->format('Y-m-d'))
                ->whereDate('date_to', '>=', Carbon::create($year, $month)->startOfMonth()->format('Y-m-d'))
                ->get(),
            'calendarYear' => $year,
            'calendarMonth' => $month,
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
                $scheduling = app(SchedulingService::class);
                $scheduledEndTime = $scheduling->calculateEndTime($request->scheduled_time, $totalMinutes);
            }

            // Created inside the transaction so a later failure leaves no orphan client.
            $clientId = $request->filled('new_client')
                ? Client::create($request->validated('new_client'))->id
                : $request->client_id;

            $attention = Attention::create([
                'client_id' => $clientId,
                'scheduled_date' => $request->scheduled_date,
                'scheduled_time' => $request->scheduled_time,
                'scheduled_end_time' => $scheduledEndTime,
                'status' => 'reserved',
                'notes' => $request->notes,
            ]);

            foreach ($request->services as $serviceData) {
                $duration = $serviceData['duration_minutes'] ?? Service::find($serviceData['service_id'])?->duration_minutes ?? 60;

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
            'cancelledBy',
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
            'additives' => Additive::where('is_active', true)->orderBy('name')->get(),
            'discounts' => Discount::where('is_active', true)->orderBy('name')->get(),
            'paymentMethods' => PaymentMethod::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function edit(Attention $attention): Response
    {
        $this->assertEditable($attention);

        return Inertia::render('Admin/Attentions/Edit', [
            'attention' => $attention->load('services.service', 'services.employee'),
            'clients' => Client::orderBy('name')->get(),
            'services' => Service::where('is_active', true)->orderBy('name')->get(),
            'employees' => User::where('role', 'employee')->orderBy('name')->get(),
        ]);
    }

    public function update(StoreAttentionRequest $request, Attention $attention): RedirectResponse
    {
        $this->assertEditable($attention);

        return DB::transaction(function () use ($request, $attention) {
            $attention->update([
                'client_id' => $request->client_id,
                'scheduled_date' => $request->scheduled_date,
                'scheduled_time' => $request->scheduled_time,
                'notes' => $request->notes,
            ]);

            $this->syncServices($attention, $request->services);

            $attention->load('services');
            $this->calculator->recalculateAttentionTotals($attention);

            // recalculateEndTime() is a no-op without a start time, so a cleared
            // time must reset the stored end time explicitly.
            if (! $attention->scheduled_time && $attention->scheduled_end_time) {
                $attention->scheduled_end_time = null;
                $attention->saveQuietly();
            }

            return redirect()->route('admin.attentions.show', $attention);
        });
    }

    /**
     * Only unfinished attentions (reserved / in progress) can be edited.
     */
    private function assertEditable(Attention $attention): void
    {
        if (! in_array($attention->status, [Attention::STATUS_RESERVED, Attention::STATUS_IN_PROGRESS], true)) {
            abort(422, 'Solo se puede editar una atención reservada o en curso.');
        }
    }

    /**
     * Updates existing services by id (keeping commission rate, final price,
     * additives and discounts), creates the ones without id and deletes the
     * ones no longer submitted (their additives/discounts cascade).
     */
    private function syncServices(Attention $attention, array $servicesData): void
    {
        $existing = $attention->services()->get()->keyBy('id');
        $keptIds = [];

        foreach ($servicesData as $serviceData) {
            $duration = $serviceData['duration_minutes']
                ?? Service::find($serviceData['service_id'])?->duration_minutes
                ?? 60;

            $values = [
                'service_id' => $serviceData['service_id'],
                'employee_id' => $serviceData['employee_id'],
                'estimated_price' => $serviceData['estimated_price'],
                'duration_minutes' => $duration,
            ];

            $current = isset($serviceData['id']) ? $existing->get($serviceData['id']) : null;

            if ($current) {
                $current->update($values);
                $keptIds[] = $current->id;
            } else {
                $created = $attention->services()->create($values + ['commission_rate' => 50]);
                $keptIds[] = $created->id;
            }
        }

        $attention->services()->whereNotIn('id', $keptIds)->delete();
    }

    public function destroy(Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'reserved') {
            abort(422, 'Solo se pueden eliminar atenciones reservadas.');
        }

        $attention->delete();

        return redirect()->route('admin.attentions.index');
    }

    /**
     * Auditable soft-cancel (design WARNING 1): the atomic
     * UPDATE ... WHERE id = ? AND status != 'cancelled' makes the cancel
     * idempotent under concurrent requests — if a racing request already
     * cancelled this attention, the UPDATE affects 0 rows and we answer 409
     * WITHOUT touching the audit trail. Closed/paid cancellations reverse
     * commissions (zeroed per service); employee_payments history is never
     * rewritten (refunds out of scope). S1: status UPDATE + commission reversal
     * run in one transaction — if the reversal throws, the whole cancel rolls
     * back (no cancelled row with commissions still booked).
     */
    public function cancel(CancelAttentionRequest $request, Attention $attention): RedirectResponse
    {
        DB::transaction(function () use ($request, $attention) {
            // R3/R1: read the CURRENT row state inside the transaction instead
            // of trusting the route-bound model — a racing close() can leave
            // $attention->status stale, and the commission reversal must be
            // decided against the state the guarded UPDATE just validated.
            // SELECT ... FOR UPDATE locks the row so the decision is atomic
            // with the status change (no-op on SQLite).
            $fresh = DB::table('attentions')
                ->where('id', $attention->id)
                ->lockForUpdate()
                ->first();

            if (! $fresh) {
                abort(404);
            }

            $updated = DB::table('attentions')
                ->where('id', $attention->id)
                ->where('status', '!=', Attention::STATUS_CANCELLED)
                ->update([
                    'status' => Attention::STATUS_CANCELLED,
                    'cancelled_reason' => $request->reason,
                    'cancelled_by_user_id' => $request->user()->id,
                    'cancelled_at' => now(),
                ]);

            if ($updated === 0) {
                abort(409, 'La atención ya fue cancelada.');
            }

            if (in_array($fresh->status, [Attention::STATUS_CLOSED, Attention::STATUS_PAID], true)) {
                $this->calculator->reverseCommissions($attention);
            }
        });

        return redirect()->route('admin.attentions.show', $attention);
    }
}
