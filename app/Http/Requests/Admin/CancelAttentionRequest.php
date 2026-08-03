<?php

namespace App\Http\Requests\Admin;

use App\Models\Attention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class CancelAttentionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // min:3 is a deliberate tightening of the spec's "non-empty"
            // (design note 3) — a reason is required for the audit trail.
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * Rejects re-cancellation server-side so the audit trail
     * (cancelled_at, cancelled_by_user_id, cancelled_reason) is NEVER
     * overwritten by a stale page or a double-click.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->any()) {
                return;
            }

            $attention = $this->route('attention');

            if ($attention && $attention->status === Attention::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'reason' => 'La atención ya fue cancelada.',
                ]);
            }
        });
    }
}
