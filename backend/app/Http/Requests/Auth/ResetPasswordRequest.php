<?php

namespace App\Http\Requests\Auth;

use App\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'correo' => ['required', 'email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ];
    }

    public function messages(): array
    {
        // El token y el correo llegan en el enlace del correo, no los escribe la persona.
        $badLink = 'El enlace para restablecer la contraseña no está completo. Pide uno nuevo.';

        return [
            'token.required' => $badLink,
            'token.string' => $badLink,
            'correo.required' => $badLink,
            'correo.email' => $badLink,
            ...PasswordPolicy::messages(),
            'password.required' => 'Escribe tu nueva contraseña.',
            'password.string' => 'La contraseña no es válida.',
        ];
    }
}
