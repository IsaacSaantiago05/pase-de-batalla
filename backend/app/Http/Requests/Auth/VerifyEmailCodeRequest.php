<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyEmailCodeRequest extends FormRequest
{
    public const CODE_MESSAGE = 'Escribe el código de 6 dígitos que te enviamos.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'codigo.required' => self::CODE_MESSAGE,
            'codigo.string' => self::CODE_MESSAGE,
            'codigo.digits' => self::CODE_MESSAGE,
        ];
    }
}
