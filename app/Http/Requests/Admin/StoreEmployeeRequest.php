<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('employee')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email,' . $userId],
            'password' => [
                $userId ? 'nullable' : 'required',
                'confirmed',
                Rules\Password::defaults(),
            ],
            // Six-digit hex only: the value is injected straight into an inline
            // style in the calendar, so anything other than #RRGGBB is rejected
            // here rather than sanitised at render time. NULL is allowed and
            // means "use the palette fallback" (User::getDisplayColorAttribute).
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
