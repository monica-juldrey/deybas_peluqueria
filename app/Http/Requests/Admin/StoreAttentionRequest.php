<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\SchedulingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class StoreAttentionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_id' => ['required', 'exists:clients,id'],
            // Fix A: date-less attentions are no longer creatable/editable —
            // every newly-created payable service provably carries a date.
            'scheduled_date' => ['required', 'date'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string'],
            'services' => ['required', 'array', 'min:1'],
            'services.*.service_id' => ['required', 'exists:services,id'],
            'services.*.employee_id' => ['required', 'exists:users,id'],
            'services.*.estimated_price' => ['required', 'numeric', 'min:0'],
            'services.*.duration_minutes' => ['nullable', 'integer', 'min:5'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            if (! $this->scheduled_date || ! $this->scheduled_time) {
                return;
            }

            $scheduling = app(SchedulingService::class);
            $totalMinutes = collect($this->services)->sum('duration_minutes') ?: 60;
            $endTime = $scheduling->calculateEndTime($this->scheduled_time, $totalMinutes);

            $employeeIds = collect($this->services)->pluck('employee_id')->unique();
            $excludeAttentionId = $this->route('attention')?->id;

            foreach ($employeeIds as $employeeId) {
                $conflict = $scheduling->findConflict(
                    $employeeId,
                    $this->scheduled_date,
                    $this->scheduled_time,
                    $endTime,
                    $excludeAttentionId
                );

                if ($conflict) {
                    $employeeName = User::find($employeeId)?->name ?? "Empleado #{$employeeId}";
                    $from = Carbon::parse($conflict->attention->scheduled_time)->format('h:i A');
                    $to = Carbon::parse($conflict->attention->scheduled_end_time)->format('h:i A');

                    throw ValidationException::withMessages([
                        'services' => "El empleado {$employeeName} ya tiene una atención programada de {$from} a {$to}.",
                    ]);
                }
            }
        });
    }
}
