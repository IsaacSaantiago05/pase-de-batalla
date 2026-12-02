<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\VerifyEmailCodeRequest;
use App\Http\Resources\UserResource;
use App\Services\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Verificacion del correo de la cuenta de cliente que inicio sesion, con un codigo de 6 digitos.
 */
class EmailVerificationController extends Controller
{
    use ApiResponse;

    public const SENT_MESSAGE = 'Te enviamos un código a tu correo. Revisa tu bandeja de entrada y la carpeta de spam.';

    public const ALREADY_VERIFIED_MESSAGE = 'Tu correo ya está verificado.';

    public const VERIFIED_MESSAGE = 'Correo verificado. Ya puedes canjear recompensas.';

    public function __construct(private readonly EmailVerificationService $verification)
    {
    }

    /**
     * Manda un codigo nuevo. Entre un envio y otro hay que esperar (RESEND_SECONDS).
     */
    public function send(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return $this->success(self::ALREADY_VERIFIED_MESSAGE, ['correo_verificado' => true]);
        }

        $wait = $this->verification->secondsUntilResend($user);
        if ($wait > 0) {
            return $this->error(
                'Ya te enviamos un código. Revisa tu correo o espera '.($wait === 1 ? '1 segundo' : "$wait segundos").' para pedir otro.',
                ['reenviar_en' => $wait],
                429,
            );
        }

        try {
            $this->verification->send($user);
        } catch (Throwable $exception) {
            // Sin conexion con el servidor de correo, credenciales mal puestas...: no se promete un correo que no va a llegar.
            report($exception);

            return $this->error(AuthController::MAIL_FAILED_MESSAGE, null, 503);
        }

        return $this->success(self::SENT_MESSAGE, [
            'correo_verificado' => false,
            'correo' => $user->correo,
            'reenviar_en' => EmailVerificationService::RESEND_SECONDS,
            'vigencia_minutos' => EmailVerificationService::CODE_MINUTES,
        ]);
    }

    public function verify(VerifyEmailCodeRequest $request): JsonResponse
    {
        $alreadyVerified = $request->user()->hasVerifiedEmail();
        $user = $this->verification->verify($request->user(), $request->validated()['codigo']);

        return $this->success(
            $alreadyVerified ? self::ALREADY_VERIFIED_MESSAGE : self::VERIFIED_MESSAGE,
            new UserResource($user->load(['role', 'legalAcceptances'])),
        );
    }
}
