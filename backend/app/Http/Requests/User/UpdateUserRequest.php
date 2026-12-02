<?php

namespace App\Http\Requests\User;

use App\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        // El correo y la contrasena solo los cambia el administrador general (ver UserController::update), asi que
        // solo a el se le aplican las reglas de quien si puede cambiarlos. Un administrador de negocio recibe siempre
        // el mismo 403: no se le comprueba si el correo ya existe (la respuesta le serviria para averiguar que correos
        // tienen cuenta) ni si la contrasena cumple la regla.
        $emailRules = ['sometimes', 'email', 'max:150'];
        $passwordRules = ['nullable', 'string'];
        if ($this->user()?->hasRole('ADMINISTRADOR_GENERAL')) {
            $emailRules[] = Rule::unique('usuarios', 'correo')->ignore($userId);
            // Al restablecerla aplica la misma regla que las demas contrasenas del proyecto.
            array_push($passwordRules, Password::defaults(), 'confirmed');
        }

        return [
            'nombre' => ['sometimes', 'string', 'max:150'],
            'correo' => $emailRules,
            'rol_id' => ['sometimes', 'exists:roles,id'],
            'negocio_id' => ['nullable', 'exists:negocios,id'],
            'estado' => ['sometimes', 'boolean'],
            'password' => $passwordRules,
        ];
    }

    public function messages(): array
    {
        return [
            'correo.email' => 'El correo no es válido.',
            'correo.max' => 'El correo no puede pasar de 150 caracteres.',
            'correo.unique' => 'Ya existe una cuenta con ese correo.',
            ...PasswordPolicy::messages(),
        ];
    }
}
