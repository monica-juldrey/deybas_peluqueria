<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Services\BlockService;
use App\Services\SchedulingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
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
            ...$this->clientRules(),
            // Fix A: date-less attentions are no longer creatable/editable —
            // every newly-created payable service provably carries a date.
            'scheduled_date' => ['required', 'date'],
            'scheduled_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string'],
            'services' => ['required', 'array', 'min:1'],
            // Present only when editing: id of an existing service line to keep.
            'services.*.id' => [
                'nullable',
                'integer',
                Rule::exists('attention_services', 'id')->where('attention_id', $this->route('attention')?->id),
            ],
            'services.*.service_id' => ['required', 'exists:services,id'],
            'services.*.employee_id' => ['required', 'exists:users,id'],
            'services.*.estimated_price' => ['required', 'numeric', 'min:0'],
            'services.*.duration_minutes' => ['nullable', 'integer', 'min:5'],
        ];
    }

    public function messages(): array
    {
        return [
            'client_id.required_without' => 'Seleccione un cliente o registre uno nuevo.',
            'new_client.required_without' => 'Seleccione un cliente o registre uno nuevo.',
            'new_client.prohibits' => 'Seleccione un cliente existente o registre uno nuevo, no ambos.',
            'new_client.prohibited' => 'No se puede registrar un cliente nuevo al editar una atención.',
            'new_client.name.required_with' => 'El nombre del cliente es obligatorio.',
        ];
    }

    /**
     * On create the client is either an existing one (client_id) or registered
     * inline (new_client). Editing keeps client_id strictly required.
     */
    private function clientRules(): array
    {
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            return [
                'client_id' => ['required', 'exists:clients,id'],
                'new_client' => ['prohibited'],
            ];
        }

        // Same field rules as the client form, nested under new_client. The
        // plain `required` on name becomes required_with so it only applies
        // when the inline client is actually sent.
        $newClientRules = collect(StoreClientRequest::fieldRules())
            ->only(['name', 'phone', 'document', 'email'])
            ->mapWithKeys(fn (array $rules, string $field) => [
                "new_client.{$field}" => array_map(
                    fn (string $rule) => $rule === 'required' ? 'required_with:new_client' : $rule,
                    $rules
                ),
            ])
            ->all();

        return [
            'client_id' => ['required_without:new_client', 'nullable', 'exists:clients,id'],
            'new_client' => ['required_without:client_id', 'array', 'prohibits:client_id'],
            ...$newClientRules,
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            $scheduling = app(SchedulingService::class);
            $totalMinutes = collect($this->services)->sum('duration_minutes') ?: 60;

            // A time window is optional; the date is not (see the rules above).
            $endTime = $this->scheduled_time
                ? $scheduling->calculateEndTime($this->scheduled_time, $totalMinutes)
                : null;

            if ($this->scheduled_time && $this->crossesMidnight($this->scheduled_time, $endTime)) {
                throw ValidationException::withMessages([
                    'scheduled_time' => 'La atención terminaría después de medianoche. Divídala en dos atenciones.',
                ]);
            }

            $employeeIds = collect($this->services)->pluck('employee_id')->unique();
            $excludeAttentionId = $this->route('attention')?->id;

            foreach ($employeeIds as $employeeId) {
                // Block check runs ALWAYS, even with no time: called with null
                // times it matches full-day blocks, so a date-only attention
                // cannot slip into a fully blocked day.
                $this->assertNotBlocked($employeeId, $endTime);

                // Overlap against other appointments only makes sense once there
                // is a window to compare.
                if (! $this->scheduled_time) {
                    continue;
                }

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

    private function assertNotBlocked(mixed $employeeId, ?string $endTime): void
    {
        $block = app(BlockService::class)->findBlock(
            (int) $employeeId,
            $this->scheduled_date,
            $this->scheduled_time,
            $endTime
        );

        if (! $block) {
            return;
        }

        $employeeName = User::find($employeeId)?->name ?? "Empleado #{$employeeId}";
        $window = $block->isFullDay()
            ? 'todo el día'
            : Carbon::parse($block->start_time)->format('h:i A').' a '.Carbon::parse($block->end_time)->format('h:i A');

        throw ValidationException::withMessages([
            'services' => "El empleado {$employeeName} está bloqueado ({$window}): {$block->reason}.",
        ]);
    }

    /**
     * The stored end time is a plain TIME column with no date, so a window that
     * wraps past midnight would compare as if it ran backwards. Rejecting it here
     * is what lets every overlap check work in minutes-since-midnight.
     */
    private function crossesMidnight(string $startTime, ?string $endTime): bool
    {
        if (blank($endTime)) {
            return false;
        }

        return SchedulingService::toMinutes($endTime) <= SchedulingService::toMinutes($startTime);
    }
}
