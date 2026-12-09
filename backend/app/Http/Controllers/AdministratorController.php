<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StoreAdministratorRequest;
use App\Http\Requests\Admin\UpdateAdministratorRequest;
use App\Http\Resources\UserResource;
use App\Models\Business;
use App\Models\Role;
use App\Models\User;
use App\Services\AdministratorService;
use App\Services\SecurityNoticeService;
use App\Services\TwoFactorService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdministratorController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly AdministratorService $administratorService,
        private readonly SecurityNoticeService $securityNotices,
    )
    {
    }

    public function index(): JsonResponse
    {
        $roleIds = Role::query()
            ->whereIn('nombre', ['ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL'])
            ->pluck('id');

        $administrators = User::query()
            ->whereIn('rol_id', $roleIds)
            ->with(['role', 'business'])
            ->paginate(20);

        return $this->success('Administradores listados correctamente.', UserResource::collection($administrators));
    }

    public function store(StoreAdministratorRequest $request): JsonResponse
    {
        try {
            $admin = $this->administratorService->createAdministrator($request->validated());
        } catch (InvalidArgumentException $exception) {
            return $this->error($exception->getMessage(), null, 422);
        }

        return $this->success('Administrador creado correctamente.', new UserResource($admin->load(['role', 'business'])), 201);
    }

    public function show(User $administrator): JsonResponse
    {
        if (! $administrator->hasRole('ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL')) {
            return $this->error('El usuario solicitado no es administrador.', null, 404);
        }

        return $this->success('Administrador obtenido correctamente.', new UserResource($administrator->load(['role', 'business'])));
    }

    public function update(UpdateAdministratorRequest $request, User $administrator): JsonResponse
    {
        if (! $administrator->hasRole('ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL')) {
            return $this->error('El usuario solicitado no es administrador.', null, 404);
        }

        $data = $request->validated();
        $resetsPassword = ! empty($data['password']);

        if (! $resetsPassword) {
            unset($data['password']);
        }

        // La contrasena propia se cambia desde el perfil, que exige la actual: asi un token robado no basta.
        if ($resetsPassword && $administrator->is($request->user())) {
            return $this->error('Para cambiar tu propia contraseña usa "Mi cuenta" e indica tu contraseña actual.', null, 422);
        }

        // Reenviar el mismo correo (o cambiarle solo mayusculas) no cuenta como cambio.
        $changesEmail = isset($data['correo']) && mb_strtolower($data['correo']) !== mb_strtolower((string) $administrator->correo);

        // El correo propio tampoco se cambia por aqui: como la contrasena, pide la contrasena actual (PUT /profile).
        if ($changesEmail && $administrator->is($request->user())) {
            return $this->error('Tu propio correo no se cambia desde aquí: hace falta tu contraseña actual.', null, 422);
        }

        if ($administrator->hasRole('ADMINISTRADOR_GENERAL')) {
            $data['negocio_id'] = null;
        }

        // No se puede pasar una cuenta a un negocio dado de baja.
        if (Business::isRetiredId($data['negocio_id'] ?? null)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $previousEmail = (string) $administrator->correo;
        $administrator->update($data);

        if ($changesEmail) {
            $this->securityNotices->emailChanged($administrator, $previousEmail, byAdministrator: true);
        }
        if ($resetsPassword) {
            $this->securityNotices->passwordChanged($administrator, byAdministrator: true);
        }

        if ($resetsPassword || $changesEmail) {
            // Al restablecer la contrasena o cambiar el correo se cierran las sesiones abiertas de esa cuenta.
            $administrator->tokens()->delete();
        }

        return $this->success('Administrador actualizado correctamente.', new UserResource($administrator->fresh()->load(['role', 'business'])));
    }

    public function updateStatus(Request $request, User $administrator): JsonResponse
    {
        if (! $administrator->hasRole('ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL')) {
            return $this->error('El usuario solicitado no es administrador.', null, 404);
        }

        $validated = $request->validate([
            'estado' => ['required', 'boolean'],
        ]);

        $administrator->update([
            'estado' => $validated['estado'],
        ]);

        return $this->success('Estado de administrador actualizado correctamente.', new UserResource($administrator->fresh()->load(['role', 'business'])));
    }

    /**
     * Quita la verificacion en dos pasos de otro administrador general (perdio su telefono y sus codigos de respaldo) y
     * cierra sus sesiones: la proxima vez que entre al panel la configura de nuevo. La propia no se quita desde aqui;
     * para eso existe `php artisan dos-factores:quitar` (README, "Verificación en dos pasos"). Los administradores de
     * negocio no la usan.
     */
    public function resetTwoFactor(Request $request, User $administrator, TwoFactorService $twoFactor): JsonResponse
    {
        if (! $administrator->hasRole('ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL')) {
            return $this->error('El usuario solicitado no es administrador.', null, 404);
        }

        if (! $administrator->requiresTwoFactor()) {
            return $this->error('Los administradores de negocio no usan la verificación en dos pasos.', null, 422);
        }

        if ($request->user()->is($administrator)) {
            return $this->error('No puedes quitar tu propia verificación en dos pasos.', null, 422);
        }

        $twoFactor->reset($administrator);

        return $this->success(
            'Verificación en dos pasos quitada. La próxima vez que entre al panel la configura de nuevo.',
            new UserResource($administrator->fresh()->load(['role', 'business'])),
        );
    }
}
