<?php

namespace App\Services;

use App\Models\Attention;
use App\Models\AttentionService;

class AttentionServiceCalculator
{
    public function __construct(
        private SchedulingService $scheduling
    ) {}

    public function calculateServiceCommission(AttentionService $attentionService): float
    {
        $subtotal = $attentionService->subtotal;

        return round($subtotal * $attentionService->commission_rate / 100, 2);
    }

    public function recalculateService(AttentionService $attentionService): void
    {
        $attentionService->commission_amount = $this->calculateServiceCommission($attentionService);
        $attentionService->saveQuietly();
    }

    public function recalculateAttentionTotals(Attention $attention): void
    {
        $attention->estimated_total = $attention->services->sum('estimated_price');

        $finalTotal = 0.0;
        foreach ($attention->services as $service) {
            $this->recalculateService($service);
            $finalTotal += $service->subtotal;
        }

        $attention->final_total = round($finalTotal, 2);
        $attention->saveQuietly();

        $this->scheduling->recalculateEndTime($attention);
    }

    /**
     * Commission reversal for soft-cancellation of closed/paid attentions
     * (design decision: zeroing commission_amount IS the reversal — no extra
     * column). commission_rate and the payment history stay untouched; the
     * service keeps its employee_payment_id stamp.
     */
    public function reverseCommissions(Attention $attention): void
    {
        foreach ($attention->services as $service) {
            $service->commission_amount = 0;
            $service->saveQuietly();
        }
    }

    public function validateServiceClosing(AttentionService $attentionService): array
    {
        $errors = [];

        if (is_null($attentionService->final_price)) {
            $errors['final_price'] = ['El precio final es obligatorio al cerrar la atención.'];
        }

        if (
            ! is_null($attentionService->final_price)
            && ! is_null($attentionService->estimated_price)
            && $attentionService->final_price != $attentionService->estimated_price
            && empty($attentionService->description)
        ) {
            $errors['description'] = [
                'La descripción es obligatoria cuando el precio final difiere del estimado.',
            ];
        }

        return $errors;
    }
}
