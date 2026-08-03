<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePaymentRequest;
use App\Models\Attention;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;

class PaymentController extends Controller
{
    public function store(StorePaymentRequest $request, Attention $attention): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden registrar pagos en una atención cancelada.');
        }

        if ($attention->status === 'paid') {
            abort(422, 'La atención ya está pagada.');
        }

        $totalPaid = $attention->payments->sum('amount') + $request->amount;

        if ($totalPaid > $attention->final_total + 0.01) {
            return back()->withErrors([
                'amount' => 'El total de pagos excede el valor de la atención.',
            ]);
        }

        $attention->payments()->create($request->validated());

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function destroy(Attention $attention, Payment $payment): RedirectResponse
    {
        if ($attention->status === Attention::STATUS_CANCELLED) {
            abort(422, 'No se pueden eliminar pagos de una atención cancelada.');
        }

        if ($attention->status === 'paid') {
            abort(422, 'No se pueden eliminar pagos de una atención pagada.');
        }

        $payment->delete();

        return redirect()->route('admin.attentions.show', $attention);
    }
}
