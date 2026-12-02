<?php

namespace App\Http\Requests\Auth;

use App\Support\Captcha;
use App\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
            'correo' => ['required', 'string', 'email', 'max:150', 'unique:usuarios,correo'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            // Sin aceptar los Terminos y el Aviso de Privacidad no se crea la cuenta.
            ...AcceptTermsRequest::termsRules(),
            // Reto resuelto por la app para comprobar que no es un robot (se revisa al final, en after()).
            ...Captcha::rules(),
        ];
    }

    public function after(): array
    {
        return [Captcha::validationHook()];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'Escribe tu nombre.',
            'nombre.string' => 'El nombre no es válido.',
            'nombre.max' => 'El nombre no puede pasar de 150 caracteres.',
            'correo.required' => 'Escribe tu correo.',
            'correo.string' => 'El correo no es válido.',
            'correo.email' => 'El correo no es válido.',
            'correo.max' => 'El correo no puede pasar de 150 caracteres.',
            'correo.unique' => 'Ya existe una cuenta con ese correo.',
            ...PasswordPolicy::messages(),
            ...AcceptTermsRequest::termsMessages(),
            'acepta_terminos.accepted' => 'Para crear tu cuenta debes aceptar los Términos y Condiciones y el Aviso de Privacidad.',
            ...Captcha::messages(),
        ];
    }
}
