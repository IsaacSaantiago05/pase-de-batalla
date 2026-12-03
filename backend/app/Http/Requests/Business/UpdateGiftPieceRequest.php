<?php

namespace App\Http\Requests\Business;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGiftPieceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Que la pieza sea de regalo y este libre lo revisa GiftPieceService.
            'elemento_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'elemento_id.required' => 'Elige la pieza que vas a regalar.',
            'elemento_id.integer' => 'La pieza elegida no es válida.',
            'elemento_id.min' => 'La pieza elegida no es válida.',
        ];
    }
}
