<?php

namespace App\Http\Requests\Island;

use App\Support\IslandGrid;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Colocar o mover una pieza: la casilla (x, y) de la isla y hacia donde mira, en cuartos de vuelta.
 * Que la casilla este dentro de la isla del cliente y libre lo revisa IslandService.
 */
class UpdateIslandLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'elemento_id' => ['required', 'integer', 'exists:elementos_isla,id'],
            'posicion_x' => ['required', 'integer', 'between:-10,10'],
            'posicion_y' => ['required', 'integer', 'between:-10,10'],
            'rotacion' => ['nullable', 'integer', Rule::in(IslandGrid::ROTATIONS)],
        ];
    }

    public function messages(): array
    {
        return [
            'elemento_id.required' => 'Falta indicar qué pieza quieres colocar.',
            'elemento_id.integer' => 'La pieza no es válida.',
            'elemento_id.exists' => 'Esa pieza no existe.',
            'posicion_x.required' => 'Falta indicar la casilla.',
            'posicion_y.required' => 'Falta indicar la casilla.',
            'posicion_x.integer' => 'La casilla no es válida.',
            'posicion_y.integer' => 'La casilla no es válida.',
            'posicion_x.between' => 'Esa casilla está fuera de tu isla.',
            'posicion_y.between' => 'Esa casilla está fuera de tu isla.',
            'rotacion.integer' => 'El giro de la pieza no es válido.',
            'rotacion.in' => 'El giro de la pieza no es válido.',
        ];
    }
}
