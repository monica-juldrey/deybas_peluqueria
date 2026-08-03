<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillingReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Month and year are bounded rather than free-form: they feed
     * Carbon::create(), which happily accepts month 47 and silently rolls into
     * another year, producing a report for a period nobody asked for.
     */
    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'employee_id' => [
                'nullable',
                Rule::exists('users', 'id')->where('role', 'employee'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'month.min' => 'El mes debe estar entre 1 y 12.',
            'month.max' => 'El mes debe estar entre 1 y 12.',
            'employee_id.exists' => 'Seleccione un empleado válido.',
        ];
    }

    public function year(): int
    {
        return (int) ($this->input('year') ?: now()->year);
    }

    public function month(): int
    {
        return (int) ($this->input('month') ?: now()->month);
    }

    public function employeeId(): ?int
    {
        return $this->input('employee_id') ? (int) $this->input('employee_id') : null;
    }
}
