<?php

namespace App\Http\Requests\User;

use App\Support\PasswordPolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    public const EMAIL_LOCKED = 'Tu correo solo lo puede cambiar el administrador general.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'string', 'max:150'],
            'correo' => [
                'sometimes',
                'bail',
                'email',
                'max:150',
                // El correo de un administrador de negocio lo fija el administrador general (pantalla Administradores).
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->emailIsLocked() && $this->changesEmail()) {
                        $fail(self::EMAIL_LOCKED);
                    }
                },
                Rule::unique('usuarios', 'correo')->ignore($this->user()->id),
            ],
            // Cambiar la contrasena o el correo exige la contrasena actual, para que una sesion abierta o un
            // token robado no basten para quedarse con la cuenta (cambiar el correo y luego "olvide mi contrasena").
            'password' => ['sometimes', 'string', Password::defaults(), 'confirmed'],
            'password_actual' => ['bail', 'required_with:password', Rule::requiredIf(fn () => $this->changesEmail() && ! $this->emailIsLocked()), 'current_password:sanctum'],
        ];
    }

    /**
     * Quien inicio sesion no puede cambiar su propio correo: es un administrador de negocio.
     */
    public function emailIsLocked(): bool
    {
        return $this->user()->hasRole('ADMINISTRADOR_NEGOCIO');
    }

    /**
     * El correo enviado es distinto del que ya tiene la cuenta. Reenviar el mismo (como hace "Editar perfil"
     * al cambiar solo el nombre) no cuenta como cambio; tampoco una diferencia solo de mayusculas.
     */
    public function changesEmail(): bool
    {
        $email = $this->input('correo');

        return is_string($email) && mb_strtolower(trim($email)) !== mb_strtolower((string) $this->user()->correo);
    }

    public function messages(): array
    {
        return [
            'nombre.string' => 'El nombre no es válido.',
            'nombre.max' => 'El nombre no puede pasar de 150 caracteres.',
            'correo.email' => 'El correo no es válido.',
            'correo.max' => 'El correo no puede pasar de 150 caracteres.',
            'correo.unique' => 'Ya existe una cuenta con ese correo.',
            'password_actual.required_with' => 'Escribe tu contraseña actual.',
            'password_actual.required' => 'Escribe tu contraseña actual para cambiar el correo.',
            'password_actual.current_password' => 'La contraseña actual no es correcta.',
            ...PasswordPolicy::messages(),
        ];
    }
}
