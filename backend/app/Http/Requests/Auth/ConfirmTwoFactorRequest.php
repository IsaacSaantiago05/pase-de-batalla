<?php

namespace App\Http\Requests\Auth;

use App\Services\TwoFactorService;
use Illuminate\Foundation\Http\FormRequest;

// Primer codigo de la app de autenticacion: activa la verificacion en dos pasos (ver TwoFactorService::confirmSetup).
class ConfirmTwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo.required' => TwoFactorService::CODE_REQUIRED,
            'codigo.string' => TwoFactorService::WRONG_CODE,
            'codigo.max' => TwoFactorService::WRONG_CODE,
        ];
    }
}
