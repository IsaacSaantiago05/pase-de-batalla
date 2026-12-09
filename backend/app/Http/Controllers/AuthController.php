<?php

namespace App\Http\Controllers;

use App\Exceptions\AccessBlockedException;
use App\Http\Requests\Auth\AcceptTermsRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\TwoFactorLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AppealService;
use App\Services\AuthService;
use App\Services\SecurityNoticeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    use ApiResponse;

    public const RESET_LINK_MESSAGE = 'Si el correo está registrado, te enviamos un enlace para restablecer tu contraseña. Revisa tu bandeja de entrada y la carpeta de spam.';

    public const MAIL_FAILED_MESSAGE = 'No pudimos enviar el correo en este momento. Inténtalo de nuevo en unos minutos.';

    public const TWO_FACTOR_CODE_MESSAGE = 'Escribe el código de tu app de autenticación.';

    public function __construct(
        private readonly AuthService $authService,
        private readonly AppealService $appeals,
        private readonly SecurityNoticeService $securityNotices,
    ) {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        [$user, $token, $codeSent] = $this->authService->register($request->validated());

        return $this->success('Registro completado correctamente.', [
            'user' => new UserResource($user),
            'token' => $token,
            // Si el codigo para verificar el correo salio; si no, la app ofrece pedirlo de nuevo.
            'verificacion' => ['codigo_enviado' => $codeSent],
        ], 201);
    }

    /**
     * Un administrador general con la verificacion en dos pasos activa no recibe sesion aqui: recibe
     * `data.dos_factores` (el desafio) y la sesion llega con el codigo en POST /auth/two-factor/login.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            [$user, $token, $challenge] = $this->authService->login($request->validated());
        } catch (AccessBlockedException $blocked) {
            return $this->blockedResponse($blocked);
        }

        if ($challenge !== null) {
            return $this->success(self::TWO_FACTOR_CODE_MESSAGE, ['dos_factores' => $challenge])
                ->header('Cache-Control', 'no-store');
        }

        return $this->success('Inicio de sesión correcto.', [
            'user' => new UserResource($user),
            'token' => $token,
        ])->header('Cache-Control', 'no-store');
    }

    // Segundo paso del inicio de sesion del panel: el desafio y el codigo de la app de autenticacion (o uno de respaldo).
    public function twoFactorLogin(TwoFactorLoginRequest $request): JsonResponse
    {
        try {
            [$user, $token] = $this->authService->completeTwoFactorLogin($request->validated());
        } catch (AccessBlockedException $blocked) {
            return $this->blockedResponse($blocked);
        }

        return $this->success('Inicio de sesión correcto.', [
            'user' => new UserResource($user),
            'token' => $token,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Mismo formato que cualquier otro rechazo del inicio de sesion (mensaje y `errors.correo`), mas
     * `data.bloqueo`: si esa suspension se puede apelar y en que va la apelacion (null si no se puede).
     * Solo llega aqui quien escribio bien el correo y la contraseña.
     */
    private function blockedResponse(AccessBlockedException $blocked): JsonResponse
    {
        return response()->json([
            'message' => $blocked->getMessage(),
            'errors' => ['correo' => [$blocked->getMessage()]],
            'data' => ['bloqueo' => $this->appeals->statusFor($blocked->user)],
        ], 422);
    }

    /**
     * La respuesta es la misma si el correo esta registrado o no, y tambien si ya se mando un enlace hace menos
     * de un minuto: asi no sirve para averiguar que correos tienen cuenta.
     *
     * Si el servidor de correo falla (sin conexion, credenciales mal puestas...) se dice que no se pudo enviar,
     * en vez de un error 500 o de prometer un correo que no va a llegar.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $credentials = ['correo' => $request->validated()['correo']];

        try {
            Password::sendResetLink($credentials);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            // El enlace no salio: se borra su token para poder pedir otro sin esperar el minuto entre correos.
            $user = Password::getUser($credentials);
            if ($user !== null) {
                Password::deleteToken($user);
            }

            return $this->error(self::MAIL_FAILED_MESSAGE, null, 503);
        }

        return $this->success(self::RESET_LINK_MESSAGE, null);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $status = Password::reset(
            [
                'correo' => $validated['correo'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Se cierran todas las sesiones abiertas: quien restablece la contrasena puede estar
                // recuperando una cuenta que otra persona usaba.
                $user->tokens()->delete();

                $this->securityNotices->passwordChanged($user);
            }
        );

        // Token vencido, ya usado o de otro correo: no se dice cual, para no revelar si el correo tiene cuenta.
        if ($status !== Password::PASSWORD_RESET) {
            return $this->error('El enlace para restablecer la contraseña no es válido o ya venció. Pide uno nuevo.', null, 422);
        }

        return $this->success('Contraseña restablecida. Ya puedes iniciar sesión con tu nueva contraseña.', null);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return $this->success('Sesión cerrada correctamente.');
    }

    public function me(Request $request): JsonResponse
    {
        return $this->success('Perfil obtenido correctamente.', new UserResource($request->user()->load(['role', 'legalAcceptances'])));
    }

    // La cuenta que inicio sesion acepta los Terminos y Condiciones y el Aviso de Privacidad (clientes y administradores).
    public function acceptTerms(AcceptTermsRequest $request): JsonResponse
    {
        $user = $this->authService->acceptTerms($request->user(), $request->validated()['terminos_version']);

        return $this->success('Aceptación guardada correctamente.', new UserResource($user));
    }
}
