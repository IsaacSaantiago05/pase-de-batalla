<?php

namespace App\Exceptions;

use App\Models\User;
use Exception;

/**
 * El correo y la contraseña son correctos, pero la cuenta no puede entrar: esta desactivada, o su negocio esta
 * suspendido o dado de baja. Lleva la cuenta para que la respuesta diga si puede apelar (ver AuthController::login).
 */
class AccessBlockedException extends Exception
{
    public function __construct(string $message, public readonly User $user)
    {
        parent::__construct($message);
    }
}
