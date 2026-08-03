<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAttentionServiceRequest;
use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\AttentionServiceAdditive;
use App\Models\AttentionServiceDiscount;
use App\Services\AttentionServiceCalculator;
use Illuminate\Http\RedirectResponse;

class AttentionServiceController extends Controller
{
    public function __construct(
        private AttentionServiceCalculator $calculator
    ) {}

    public function store(StoreAttentionServiceRequest $request, Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'in_progress') {
            abort(422, 'Solo se pueden agregar servicios durante la atención.');
        }

        $duration = $request->duration_minutes ?? \App\Models\Service::find($request->service_id)?->duration_minutes ?? 60;

        $attention->services()->create([
            'service_id' => $request->service_id,
            'employee_id' => $request->employee_id,
            'estimated_price' => $request->estimated_price,
            'duration_minutes' => $duration,
            'commission_rate' => 50,
        ]);

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function update(Attention $attention, AttentionService $attentionService, StoreAttentionServiceRequest $request): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $duration = $request->duration_minutes ?? \App\Models\Service::find($request->service_id)?->duration_minutes ?? 60;

        $attentionService->update([
            'service_id' => $request->service_id,
            'employee_id' => $request->employee_id,
            'estimated_price' => $request->estimated_price,
            'duration_minutes' => $duration,
        ]);

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function destroy(Attention $attention, AttentionService $attentionService): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        if ($attention->status === 'paid') {
            abort(422, 'No se pueden eliminar servicios de una atención pagada.');
        }

        $attentionService->delete();

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function storeAdditive(Attention $attention, AttentionService $attentionService, \Illuminate\Http\Request $request): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $validated = $request->validate([
            'additive_id' => ['required', 'exists:additives,id'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        $attentionService->additives()->create($validated);

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function destroyAdditive(Attention $attention, AttentionService $attentionService, AttentionServiceAdditive $additive): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $additive->delete();

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function storeDiscount(Attention $attention, AttentionService $attentionService, \Illuminate\Http\Request $request): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $validated = $request->validate([
            'discount_id' => ['required', 'exists:discounts,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string'],
        ]);

        $attentionService->discounts()->create($validated);

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function destroyDiscount(Attention $attention, AttentionService $attentionService, AttentionServiceDiscount $discount): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $discount->delete();

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('admin.attentions.show', $attention);
    }
}
