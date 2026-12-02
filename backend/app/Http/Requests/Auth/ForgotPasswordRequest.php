<?php

namespace App\Http\Requests\Auth;

use App\Support\Captcha;
use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'correo' => ['required', 'email'],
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
            'correo.required' => 'Escribe tu correo.',
            'correo.email' => 'El correo no es válido.',
            ...Captcha::messages(),
        ];
    }
}
