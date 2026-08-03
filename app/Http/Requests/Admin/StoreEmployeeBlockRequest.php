<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\BlockService;
use App\Services\SchedulingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class StoreEmployeeBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'exists:users,id'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            // Both or neither: a half-specified window has no meaning, and
            // treating it as full-day would silently block more than asked.
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_with:start_time'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'date_to.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'start_time.required_with' => 'Indique la hora de inicio o deje ambas vacías para bloquear el día completo.',
            'end_time.required_with' => 'Indique la hora de fin o deje ambas vacías para bloquear el día completo.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            $this->rejectMidnightCrossing($validator);

            if ($validator->errors()->any()) {
                return;
            }

            $this->rejectExistingAttentions($validator);
        });
    }

    /**
     * A window ending at or before it starts would wrap past midnight. Those are
     * refused rather than supported: every overlap comparison in BlockService and
     * SchedulingService works in minutes-since-midnight, and a wrapped range
     * silently inverts those comparisons. Two blocks express the same intent.
     */
    private function rejectMidnightCrossing($validator): void
    {
        if (blank($this->start_time) || blank($this->end_time)) {
            return;
        }

        $start = SchedulingService::toMinutes($this->start_time);
        $end = SchedulingService::toMinutes($this->end_time);

        if ($end <= $start) {
            $validator->errors()->add(
                'end_time',
                'La hora de fin debe ser posterior a la de inicio. Para bloquear de noche a madrugada cree dos bloqueos.'
            );
        }
    }

    /**
     * PREVENT policy: the block is rejected and the conflicting appointments are
     * listed, so the admin decides what to do with them. Nothing is cancelled or
     * moved automatically — that would destroy work without consent.
     */
    private function rejectExistingAttentions($validator): void
    {
        $conflicts = app(BlockService::class)->findConflicts([
            'employee_id' => $this->employee_id,
            'date_from' => $this->date_from,
            'date_to' => $this->date_to,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
        ]);

        if ($conflicts->isEmpty()) {
            return;
        }

        $employeeName = User::find($this->employee_id)?->name ?? 'El empleado';

        $details = $conflicts->take(5)->map(function ($service) {
            $date = Carbon::parse($service->attention->scheduled_date)->format('d/m/Y');
            $time = $service->attention->scheduled_time
                ? Carbon::parse($service->attention->scheduled_time)->format('h:i A')
                : 'sin hora';
            $client = $service->attention->client?->name ?? 'cliente';

            return "{$date} {$time} — {$client} ({$service->service?->name})";
        })->implode('; ');

        $extra = $conflicts->count() > 5
            ? ' y '.($conflicts->count() - 5).' más'
            : '';

        $validator->errors()->add(
            'date_from',
            "{$employeeName} ya tiene ".$conflicts->count().
            " atención(es) en ese rango: {$details}{$extra}. Cancele o reprograme esas atenciones antes de crear el bloqueo."
        );
    }
}
