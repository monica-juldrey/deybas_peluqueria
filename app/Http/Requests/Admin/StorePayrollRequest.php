<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', 'employee'),
            ],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            // The cap (never more than owed, never more than the commission) is
            // enforced in PayrollService under the loan row lock — validating it
            // here against a pre-lock balance would be racy. This only rejects
            // nonsense values.
            'loan_deduction' => ['nullable', 'numeric', 'min:0'],
            'payment_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.exists' => 'Seleccione un empleado válido.',
            'period_end.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
            'percentage.max' => 'El porcentaje no puede superar 100.',
        ];
    }
}
