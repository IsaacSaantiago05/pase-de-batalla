<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'correo' => ['required', 'email'],
        ];
    }

    public function messages(): array
    {
        return [
            'correo.required' => 'Escribe tu correo.',
            'correo.email' => 'El correo no es válido.',
        ];
    }
}
