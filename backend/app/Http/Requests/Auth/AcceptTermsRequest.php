<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Aceptacion de los Terminos y Condiciones y del Aviso de Privacidad. La version es la fecha de los documentos
 * que la app mostro (AAAA-MM-DD): se guarda la que la persona vio, no la que el servidor suponga.
 */
class AcceptTermsRequest extends FormRequest
{
    public const ACCEPT_MESSAGE = 'Debes aceptar los Términos y Condiciones y el Aviso de Privacidad.';

    public const VERSION_MESSAGE = 'No se pudo identificar la versión de los términos. Actualiza la app e inténtalo de nuevo.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::termsRules();
    }

    public function messages(): array
    {
        return self::termsMessages();
    }

    /** Reglas comunes con el registro, que tambien pide la aceptacion. */
    public static function termsRules(): array
    {
        return [
            'acepta_terminos' => ['accepted'],
            'terminos_version' => ['required', 'string', 'date_format:Y-m-d'],
        ];
    }

    public static function termsMessages(): array
    {
        return [
            'acepta_terminos.accepted' => self::ACCEPT_MESSAGE,
            'terminos_version.required' => self::VERSION_MESSAGE,
            'terminos_version.string' => self::VERSION_MESSAGE,
            'terminos_version.date_format' => self::VERSION_MESSAGE,
        ];
    }
}
