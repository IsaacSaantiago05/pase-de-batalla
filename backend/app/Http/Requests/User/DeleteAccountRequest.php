<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Eliminar la propia cuenta: pide la contraseña (una sesion abierta o un token robado no bastan) y una
 * confirmacion aparte, porque no se puede deshacer.
 */
class DeleteAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password_actual' => ['bail', 'required', 'string', 'current_password:sanctum'],
            'confirmacion' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'password_actual.required' => 'Escribe tu contraseña para eliminar tu cuenta.',
            'password_actual.string' => 'La contraseña no es correcta.',
            'password_actual.current_password' => 'La contraseña no es correcta.',
            'confirmacion.accepted' => 'Confirma que quieres eliminar tu cuenta de forma definitiva.',
        ];
    }
}
