<?php

namespace App\Http\Requests\Rewards;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRedemptionStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', Rule::in(['CONFIRMADO', 'COMPLETADO', 'CANCELADO'])],
            // Motivo opcional de la cancelacion; el cliente lo ve en el aviso y en "Mis canjes".
            'motivo' => ['nullable', 'string', 'max:255', 'prohibited_unless:estado,CANCELADO'],
        ];
    }

    public function messages(): array
    {
        return [
            'estado.required' => 'Indica el nuevo estado del canje.',
            'estado.in' => 'El estado indicado no es válido. Usa CONFIRMADO, COMPLETADO o CANCELADO.',
            'motivo.string' => 'El motivo debe ser un texto.',
            'motivo.max' => 'El motivo no puede tener más de 255 caracteres.',
            'motivo.prohibited_unless' => 'El motivo solo se puede indicar al cancelar un canje.',
        ];
    }
}
