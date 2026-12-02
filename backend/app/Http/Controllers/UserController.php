<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Business;
use App\Models\User;
use App\Services\EmailVerificationService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly EmailVerificationService $emailVerification)
    {
    }

    private function canBusinessAdminManageUser(Request $request, User $user): bool
    {
        if (! $request->user()->hasRole('ADMINISTRADOR_NEGOCIO')) {
            return true;
        }

        if (! $user->hasRole('CLIENTE')) {
            return false;
        }

        return $this->businessClientsQuery((int) $request->user()->negocio_id)
            ->whereKey($user->id)
            ->exists();
    }

    /**
     * Los clientes no pertenecen a un negocio; se consideran clientes de un negocio
     * quienes tienen movimientos de puntos en él (o el negocio asignado, por compatibilidad).
     */
    private function businessClientsQuery(int $businessId): Builder
    {
        return User::query()
            // Una cuenta que su dueño elimino ya no es una cuenta que administrar.
            ->whereNull('eliminada_en')
            ->whereHas('role', fn (Builder $query) => $query->where('nombre', 'CLIENTE'))
            ->where(function (Builder $query) use ($businessId): void {
                $query->where('negocio_id', $businessId)
                    ->orWhereExists(function ($movements) use ($businessId): void {
                        $movements->selectRaw('1')
                            ->from('movimientos_puntos')
                            ->whereColumn('movimientos_puntos.usuario_id', 'usuarios.id')
                            ->where('movimientos_puntos.negocio_id', $businessId);
                    });
            });
    }

    public function index(Request $request): JsonResponse
    {
        if ($request->user()->hasRole('ADMINISTRADOR_GENERAL')) {
            $users = User::query()->whereNull('eliminada_en')->with(['role', 'business'])->paginate(20);

            return $this->success('Usuarios listados correctamente.', UserResource::collection($users));
        }

        $users = $this->businessClientsQuery((int) $request->user()->negocio_id)
            ->with(['role', 'business'])
            ->paginate(20);

        return $this->success('Usuarios listados correctamente.', UserResource::collection($users));
    }

    public function show(Request $request, User $user): JsonResponse
    {
        if (! $this->canBusinessAdminManageUser($request, $user)) {
            return $this->error('No tienes permiso para acceder a este usuario.', null, 403);
        }

        if ($user->isDeleted()) {
            return $this->error(User::DELETED_MESSAGE, null, 404);
        }

        return $this->success('Usuario obtenido correctamente.', new UserResource($user->load(['role', 'business'])));
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        if (! $this->canBusinessAdminManageUser($request, $user)) {
            return $this->error('No tienes permiso para editar este usuario.', null, 403);
        }

        // Una cuenta eliminada no se edita ni se reactiva: ya no es de nadie.
        if ($user->isDeleted()) {
            return $this->error(User::DELETED_MESSAGE, null, 404);
        }

        $data = $request->validated();

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $restrictedFields = ['rol_id', 'negocio_id', 'password'];
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO') && array_intersect($restrictedFields, array_keys($data)) !== []) {
            return $this->error('No puedes modificar rol, negocio ni contraseña de un usuario.', null, 403);
        }

        // No se puede asignar una cuenta a un negocio dado de baja.
        if (Business::isRetiredId($data['negocio_id'] ?? null)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $previousEmail = mb_strtolower((string) $user->correo);

        $user->update($data);

        // Si a un cliente le cambian el correo, el nuevo queda sin verificar: lo verifica el desde la app.
        if ($user->hasRole('CLIENTE') && mb_strtolower((string) $user->correo) !== $previousEmail) {
            $this->emailVerification->reset($user);
        }

        return $this->success('Usuario actualizado correctamente.', new UserResource($user->fresh()->load(['role', 'business'])));
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'estado' => ['required', 'boolean'],
        ]);

        if (! $this->canBusinessAdminManageUser($request, $user)) {
            return $this->error('No tienes permiso para modificar este usuario.', null, 403);
        }

        if ($user->isDeleted()) {
            return $this->error(User::DELETED_MESSAGE, null, 404);
        }

        $user->update(['estado' => $validated['estado']]);

        return $this->success('Estado de usuario actualizado correctamente.', new UserResource($user->fresh()->load(['role', 'business'])));
    }
}
