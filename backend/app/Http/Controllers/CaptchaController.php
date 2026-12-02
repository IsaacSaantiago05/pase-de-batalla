<?php

namespace App\Http\Controllers;

use App\Support\ApiResponse;
use App\Support\Captcha;
use Illuminate\Http\JsonResponse;

/**
 * Entrega un reto del captcha (App\Support\Captcha) para registrarse o pedir recuperar la contraseña.
 */
class CaptchaController extends Controller
{
    use ApiResponse;

    public function __invoke(): JsonResponse
    {
        return $this->success('Reto listo.', Captcha::challenge())
            // Cada reto es de un solo uso: que ningun intermediario lo guarde y lo repita.
            ->header('Cache-Control', 'no-store');
    }
}
