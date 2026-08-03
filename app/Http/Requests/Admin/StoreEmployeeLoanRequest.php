<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeLoanRequest extends FormRequest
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
            // Greater than zero: a loan of 0 is not a loan, and a negative one
            // would be a payment to the employee wearing the wrong name.
            'amount' => ['required', 'numeric', 'gt:0'],
            'loan_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.exists' => 'Seleccione un empleado válido.',
            'amount.gt' => 'El monto del préstamo debe ser mayor a cero.',
        ];
    }
}
