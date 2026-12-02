<?php

namespace App\Http\Requests\Appeals;

use App\Models\Appeal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * El administrador general acepta o rechaza una apelacion, con una respuesta opcional para quien apelo.
 */
class ResolveAppealRequest extends FormRequest
{
    public const MAX_LENGTH = 1000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Una respuesta en blanco es no responder nada.
        if (is_string($this->input('respuesta'))) {
            $respuesta = trim($this->input('respuesta'));
            $this->merge(['respuesta' => $respuesta === '' ? null : $respuesta]);
        }
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', Rule::in([Appeal::ACCEPTED, Appeal::REJECTED])],
            'respuesta' => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
        ];
    }

    public function messages(): array
    {
        return [
            'estado.required' => 'Indica si la apelación se acepta o se rechaza.',
            'estado.string' => 'El estado indicado no es válido. Usa ACEPTADA o RECHAZADA.',
            'estado.in' => 'El estado indicado no es válido. Usa ACEPTADA o RECHAZADA.',
            'respuesta.string' => 'La respuesta debe ser un texto.',
            'respuesta.max' => 'La respuesta no puede tener más de '.self::MAX_LENGTH.' caracteres.',
        ];
    }
}
