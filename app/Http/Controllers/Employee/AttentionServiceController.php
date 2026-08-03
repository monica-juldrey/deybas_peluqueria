<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\AttentionServiceAdditive;
use App\Models\AttentionServiceDiscount;
use App\Services\AttentionServiceCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class AttentionServiceController extends Controller
{
    public function __construct(
        private AttentionServiceCalculator $calculator
    ) {}

    public function update(Request $request, Attention $attention, AttentionService $attentionService): RedirectResponse
    {
        // Scope authorization first: an unassigned employee probing a
        // cancelled attention gets 403 (no state disclosure), not a 422.
        $this->authorizeEmployee($request, $attentionService);

        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $validated = $request->validate([
            'final_price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'duration_minutes' => ['nullable', 'integer', 'min:5'],
        ]);

        if (
            isset($validated['final_price'])
            && isset($attentionService->estimated_price)
            && $validated['final_price'] != $attentionService->estimated_price
            && empty($validated['description'])
        ) {
            throw ValidationException::withMessages([
                'description' => 'La descripción es obligatoria cuando el precio final difiere del estimado.',
            ]);
        }

        $attentionService->update($validated);

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('employee.attentions.show', $attention);
    }

    public function storeAdditive(Request $request, Attention $attention, AttentionService $attentionService): RedirectResponse
    {
        $this->authorizeEmployee($request, $attentionService);

        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $validated = $request->validate([
            'additive_id' => ['required', 'exists:additives,id'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        $attentionService->additives()->create($validated);

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('employee.attentions.show', $attention);
    }

    public function destroyAdditive(Request $request, Attention $attention, AttentionService $attentionService, AttentionServiceAdditive $additive): RedirectResponse
    {
        $this->authorizeEmployee($request, $attentionService);

        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $additive->delete();

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('employee.attentions.show', $attention);
    }

    public function storeDiscount(Request $request, Attention $attention, AttentionService $attentionService): RedirectResponse
    {
        $this->authorizeEmployee($request, $attentionService);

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

        return redirect()->route('employee.attentions.show', $attention);
    }

    public function destroyDiscount(Request $request, Attention $attention, AttentionService $attentionService, AttentionServiceDiscount $discount): RedirectResponse
    {
        $this->authorizeEmployee($request, $attentionService);

        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden modificar servicios de una atención cancelada.');
        }

        $discount->delete();

        $this->calculator->recalculateAttentionTotals($attention);

        return redirect()->route('employee.attentions.show', $attention);
    }

    private function authorizeEmployee(Request $request, AttentionService $attentionService): void
    {
        if ($attentionService->employee_id !== $request->user()->id) {
            abort(403, 'No tienes permiso para modificar este servicio.');
        }
    }
}
