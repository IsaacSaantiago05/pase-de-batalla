<?php

namespace App\Http\Requests\Appeals;

use App\Support\Captcha;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Apelacion enviada desde la pantalla de acceso. Quien apela no tiene sesion: se identifica con el correo y la
 * contraseña que acaba de escribir para entrar (ver App\Services\AppealService::submit).
 */
class StoreAppealRequest extends FormRequest
{
    public const MIN_LENGTH = 10;

    public const MAX_LENGTH = 1000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('mensaje'))) {
            $this->merge(['mensaje' => trim($this->input('mensaje'))]);
        }
    }

    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'mensaje' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:'.self::MAX_LENGTH],
            // Revisa la contraseña como el inicio de sesion: tras varios fallos tambien pide el captcha (LoginCaptcha).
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
            'mensaje.required' => 'Explica por qué pides que se revise.',
            'mensaje.string' => 'El mensaje debe ser un texto.',
            'mensaje.min' => 'Explica con un poco más de detalle por qué pides que se revise (mínimo '.self::MIN_LENGTH.' caracteres).',
            'mensaje.max' => 'El mensaje no puede tener más de '.self::MAX_LENGTH.' caracteres.',
            'captcha.array' => Captcha::FAILED,
        ];
    }
}
