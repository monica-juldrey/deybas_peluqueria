<?php

namespace App\Http\Requests\Admin;

use App\Models\Attention;
use App\Models\User;
use App\Services\BlockService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class StoreAttentionServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_id' => ['required', 'exists:services,id'],
            'employee_id' => ['required', 'exists:users,id'],
            'estimated_price' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['nullable', 'integer', 'min:5'],
        ];
    }

    /**
     * Adding or reassigning a service is a second way to put work on an
     * employee's calendar, so it has to honour block-outs too — otherwise the
     * rule enforced when creating an attention could be bypassed by creating the
     * attention first and assigning the blocked employee afterwards.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            $attention = $this->route('attention');

            if (! $attention instanceof Attention || blank($attention->scheduled_date)) {
                return;
            }

            $block = app(BlockService::class)->findBlock(
                (int) $this->employee_id,
                Carbon::parse($attention->scheduled_date)->format('Y-m-d'),
                $attention->scheduled_time,
                $attention->scheduled_end_time
            );

            if (! $block) {
                return;
            }

            $employeeName = User::find($this->employee_id)?->name ?? "Empleado #{$this->employee_id}";
            $window = $block->isFullDay()
                ? 'todo el día'
                : Carbon::parse($block->start_time)->format('h:i A').' a '.Carbon::parse($block->end_time)->format('h:i A');

            $validator->errors()->add(
                'employee_id',
                "El empleado {$employeeName} está bloqueado ({$window}): {$block->reason}."
            );
        });
    }
}
