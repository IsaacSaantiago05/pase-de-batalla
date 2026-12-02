<?php

namespace App\Http\Requests\Auth;

use App\Services\TwoFactorService;
use Illuminate\Foundation\Http\FormRequest;

// Segundo paso del inicio de sesion del panel (ver TwoFactorService::completeLogin).
class TwoFactorLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Lo que devolvio POST /auth/login despues de la contraseña.
            'desafio' => ['required', 'string', 'max:2048'],
            // El codigo de 6 digitos de la app, o en su lugar uno de los codigos de respaldo.
            'codigo' => ['nullable', 'required_without:codigo_respaldo', 'string', 'max:20'],
            'codigo_respaldo' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'desafio.required' => TwoFactorService::EXPIRED,
            'desafio.string' => TwoFactorService::EXPIRED,
            'desafio.max' => TwoFactorService::EXPIRED,
            'codigo.required_without' => TwoFactorService::CODE_REQUIRED,
            'codigo.string' => TwoFactorService::WRONG_CODE,
            'codigo.max' => TwoFactorService::WRONG_CODE,
            'codigo_respaldo.string' => TwoFactorService::WRONG_RECOVERY_CODE,
            'codigo_respaldo.max' => TwoFactorService::WRONG_RECOVERY_CODE,
        ];
    }
}
