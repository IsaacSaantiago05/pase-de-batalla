<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthService
{
    // Apps desde las que se inicia sesion. El nombre del token guarda de cual vino.
    public const APP_CLIENT = 'cliente';
    public const APP_PANEL = 'panel';
    public const APPS = [self::APP_CLIENT, self::APP_PANEL];

    // Cada app acepta solo sus cuentas: la del cliente a los clientes y el panel a los administradores.
    private const APP_ROLES = [
        self::APP_CLIENT => ['CLIENTE'],
        self::APP_PANEL => ['ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL'],
    ];

    // Lo que se le dice a quien entra con una cuenta de la otra app.
    private const WRONG_APP_MESSAGES = [
        self::APP_CLIENT => 'Esta cuenta es del panel de administración. Inicia sesión en el panel.',
        self::APP_PANEL => 'Esta cuenta es de cliente. Inicia sesión en la app de Pase de Batalla.',
    ];

    public function register(array $payload): array
    {
        $clientRole = Role::query()->where('nombre', 'CLIENTE')->firstOrFail();

        $user = DB::transaction(function () use ($payload, $clientRole) {
            return User::query()->create([
                'nombre' => $payload['nombre'],
                'correo' => $payload['correo'],
                'password' => $payload['password'],
                'rol_id' => $clientRole->id,
                'fecha_registro' => now(),
                'estado' => true,
            ]);
        });

        // El registro solo existe en la app del cliente.
        $token = $user->createToken(self::APP_CLIENT)->plainTextToken;

        return [$user->load('role'), $token];
    }

    /**
     * Inicia sesion desde una app (`$payload['app']`). Orden de las comprobaciones: credenciales, usuario
     * inactivo, cuenta que no es de esa app y negocio suspendido o dado de baja. El aviso de "esta cuenta es
     * de la otra app" solo sale con el correo y la contrasena correctos: no sirve para saber si un correo existe.
     */
    public function login(array $payload): array
    {
        if (! Auth::attempt(['correo' => $payload['correo'], 'password' => $payload['password']])) {
            throw ValidationException::withMessages([
                'correo' => ['Credenciales inválidas.'],
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'correo' => ['Usuario inactivo.'],
            ]);
        }

        $app = $payload['app'];
        if (! $user->hasRole(...self::APP_ROLES[$app])) {
            throw ValidationException::withMessages([
                'correo' => [self::WRONG_APP_MESSAGES[$app]],
            ]);
        }

        // Los administradores de un negocio suspendido o dado de baja no entran al panel.
        $blocked = $user->businessAccessBlockedMessage();
        if ($blocked !== null) {
            throw ValidationException::withMessages([
                'correo' => [$blocked],
            ]);
        }

        $token = $user->createToken($app)->plainTextToken;

        return [$user->load('role'), $token];
    }
}
