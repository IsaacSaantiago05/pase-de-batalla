<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    use ApiResponse;

    public const RESET_LINK_MESSAGE = 'Si el correo está registrado, te enviamos un enlace para restablecer tu contraseña. Revisa tu bandeja de entrada y la carpeta de spam.';

    public function __construct(private readonly AuthService $authService)
    {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        [$user, $token] = $this->authService->register($request->validated());

        return $this->success('Registro completado correctamente.', [
            'user' => new UserResource($user),
            'token' => $token,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        [$user, $token] = $this->authService->login($request->validated());

        return $this->success('Inicio de sesión correcto.', [
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    /**
     * La respuesta es la misma si el correo esta registrado o no, y tambien si ya se mando un enlace hace menos
     * de un minuto: asi no sirve para averiguar que correos tienen cuenta.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        Password::sendResetLink(['correo' => $validated['correo']]);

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
        return $this->success('Perfil obtenido correctamente.', new UserResource($request->user()->load('role')));
    }
}
