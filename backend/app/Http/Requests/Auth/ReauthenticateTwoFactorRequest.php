<?php

namespace App\Http\Requests\Auth;

use App\Services\TwoFactorService;
use Illuminate\Foundation\Http\FormRequest;

// Antes de cambiar de telefono o de pedir codigos de respaldo nuevos (ver TwoFactorService::reauthenticate).
class ReauthenticateTwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password_actual' => ['required', 'string', 'max:255'],
            // El codigo de 6 digitos de la app, o en su lugar uno de los codigos de respaldo (si perdio el telefono).
            'codigo' => ['nullable', 'required_without:codigo_respaldo', 'string', 'max:20'],
            'codigo_respaldo' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'password_actual.required' => 'Escribe tu contraseña actual.',
            'password_actual.string' => TwoFactorService::WRONG_PASSWORD,
            'password_actual.max' => TwoFactorService::WRONG_PASSWORD,
            'codigo.required_without' => TwoFactorService::CODE_REQUIRED,
            'codigo.string' => TwoFactorService::WRONG_CODE,
            'codigo.max' => TwoFactorService::WRONG_CODE,
            'codigo_respaldo.string' => TwoFactorService::WRONG_RECOVERY_CODE,
            'codigo_respaldo.max' => TwoFactorService::WRONG_RECOVERY_CODE,
        ];
    }
}
