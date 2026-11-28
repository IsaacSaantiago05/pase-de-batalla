<?php

namespace App\Http\Requests\Business;

use Illuminate\Foundation\Http\FormRequest;

// Baja definitiva de un negocio: exclusiva del administrador general (la ruta restringe el rol).
class RetireBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // El nombre del negocio, escrito por quien confirma. El servicio comprueba que coincida.
            'confirmacion' => ['required', 'string', 'max:150'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmacion.required' => 'Escribe el nombre del negocio para confirmar la baja.',
            'confirmacion.max' => 'Escribe el nombre del negocio exactamente para confirmar.',
            'motivo.max' => 'El motivo no puede tener más de 255 caracteres.',
        ];
    }
}
