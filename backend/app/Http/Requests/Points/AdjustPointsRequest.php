<?php

namespace App\Http\Requests\Points;

use App\Support\PointLimits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustPointsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Las cuentas que su dueño elimino no reciben ajustes: para el panel ya no existen.
            'correo' => ['required', 'email', Rule::exists('usuarios', 'correo')->whereNull('eliminada_en')],
            'negocio_id' => ['nullable', 'integer', 'exists:negocios,id'],
            'cantidad' => ['required', 'integer', 'not_in:0', 'min:-'.PointLimits::PRODUCT_MAX, 'max:'.PointLimits::PRODUCT_MAX],
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }
}
