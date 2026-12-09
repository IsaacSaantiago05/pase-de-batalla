<?php

namespace App\Http\Requests\Auth;

use App\Services\AuthService;
use App\Support\Captcha;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            // Desde que app se inicia sesion: cada una acepta solo sus cuentas (ver AuthService::login).
            'app' => ['required', 'string', Rule::in(AuthService::APPS)],
            // Solo hace falta despues de varios intentos fallidos (App\Support\LoginCaptcha).
            'captcha' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'correo.required' => 'Escribe tu correo.',
            'correo.string' => 'El correo no es válido.',
            'correo.email' => 'El correo no es válido.',
            'password.required' => 'Escribe tu contraseña.',
            'password.string' => 'La contraseña no es válida.',
            'app.required' => 'Falta indicar desde qué app se inicia sesión.',
            'app.string' => 'La app indicada no es válida.',
            'app.in' => 'La app indicada no es válida.',
            'captcha.array' => Captcha::FAILED,
        ];
    }
}
