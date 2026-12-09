<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Business;
use App\Models\User;
use App\Services\EmailVerificationService;
use App\Services\SecurityNoticeService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponse;

    public const BUSINESS_ADMIN_RESTRICTED_MESSAGE = 'No puedes modificar rol, negocio, correo, contraseña ni estado de un usuario.';

    public const ADMINISTRATOR_EMAIL_MESSAGE = 'El correo de un administrador se cambia desde Administradores.';

    public const OWN_EMAIL_MESSAGE = 'Tu propio correo no se cambia desde aquí: hace falta tu contraseña actual.';

    public const OWN_PASSWORD_MESSAGE = 'Para cambiar tu propia contraseña usa "Mi cuenta" e indica tu contraseña actual.';

    // Desactivarse a uno mismo dejaria la cuenta fuera del panel sin nadie que la reactive si es el unico
    // administrador general.
    public const OWN_STATUS_MESSAGE = 'No puedes desactivar tu propia cuenta.';

    // Valores que acepta el filtro `rol` de GET /api/users.
    private const FILTERABLE_ROLES = ['CLIENTE', 'ADMINISTRADOR_NEGOCIO', 'ADMINISTRADOR_GENERAL'];

    public function __construct(
        private readonly EmailVerificationService $emailVerification,
        private readonly SecurityNoticeService $securityNotices,
    )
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

    /**
     * Filtros opcionales: `buscar` (parte del nombre o del correo, sin distinguir mayusculas), `rol` (uno de
     * FILTERABLE_ROLES), `estado` (1 las activas, 0 las desactivadas) y `per_page` (hasta 100; 20 si no viene). Un
     * valor que no se reconoce se ignora, como en los demas listados. Van en orden alfabetico por nombre.
     */
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()->hasRole('ADMINISTRADOR_GENERAL')
            ? User::query()->whereNull('eliminada_en')
            : $this->businessClientsQuery((int) $request->user()->negocio_id);

        $search = $request->query('buscar');
        $search = is_string($search) ? mb_strtolower(mb_substr(trim($search), 0, 100)) : '';
        if ($search !== '') {
            // `!` escapa los comodines de LIKE que alguien escriba (% y _), en MySQL y en SQLite por igual.
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(function (Builder $query) use ($pattern): void {
                $query->whereRaw("lower(nombre) like ? escape '!'", [$pattern])
                    ->orWhereRaw("lower(correo) like ? escape '!'", [$pattern]);
            });
        }

        $role = $request->query('rol');
        if (in_array($role, self::FILTERABLE_ROLES, true)) {
            $query->whereHas('role', fn (Builder $roles) => $roles->where('nombre', $role));
        }

        $status = $request->query('estado');
        $status = is_string($status) && $status !== '' ? filter_var($status, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
        if ($status !== null) {
            $query->where('estado', $status);
        }

        $users = $query
            ->with(['role', 'business'])
            ->orderByRaw('lower(nombre)')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));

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

    /**
     * Quien puede cambiar que:
     *  - ADMINISTRADOR_NEGOCIO: solo `nombre`, y solo de sus clientes (canBusinessAdminManageUser). El `estado` no:
     *    una cuenta desactivada pierde el acceso a toda la plataforma, no solo a ese negocio.
     *  - ADMINISTRADOR_GENERAL: todos los campos de cualquier cuenta; el `correo`, solo el de un cliente, y la
     *    `password`, la de cualquier cuenta menos la suya.
     *
     * El correo es lo mas delicado: quien lo controla puede pedir "olvide mi contrasena" y quedarse con la cuenta.
     * Por eso un negocio no lo cambia, y cuando el administrador general corrige el de un cliente el correo nuevo
     * queda sin verificar y se cierran las sesiones abiertas de esa cuenta. Restablecer la contrasena tambien las
     * cierra, y la contrasena nueva cumple la regla del proyecto (UpdateUserRequest).
     */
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
        $resetsPassword = ! empty($data['password']);

        if (! $resetsPassword) {
            unset($data['password']);
        }

        // Basta con que el campo venga en la peticion, aunque traiga el mismo valor que ya tiene la cuenta.
        $restrictedFields = ['rol_id', 'negocio_id', 'correo', 'password', 'estado'];
        if ($request->user()->hasRole('ADMINISTRADOR_NEGOCIO') && array_intersect($restrictedFields, array_keys($data)) !== []) {
            return $this->error(self::BUSINESS_ADMIN_RESTRICTED_MESSAGE, null, 403);
        }

        // La contrasena propia se cambia desde el perfil (PUT /profile), que exige la actual: asi un token robado
        // del administrador general no basta para quedarse con su cuenta.
        if ($resetsPassword && $user->is($request->user())) {
            return $this->error(self::OWN_PASSWORD_MESSAGE, null, 422);
        }

        if (array_key_exists('estado', $data) && ! $data['estado'] && $user->is($request->user())) {
            return $this->error(self::OWN_STATUS_MESSAGE, null, 422);
        }

        // Reenviar el mismo correo (o cambiarle solo mayusculas) no cuenta como cambio.
        $changesEmail = isset($data['correo']) && mb_strtolower($data['correo']) !== mb_strtolower((string) $user->correo);

        // Por aqui solo se corrige el correo de un cliente. El de un administrador va por
        // PUT /admin/administrators/{administrator}, y el propio por PUT /profile, que pide la contrasena actual:
        // asi un token robado del administrador general no basta para quedarse con su cuenta.
        if ($changesEmail && ! $user->hasRole('CLIENTE')) {
            return $this->error($user->is($request->user()) ? self::OWN_EMAIL_MESSAGE : self::ADMINISTRATOR_EMAIL_MESSAGE, null, 422);
        }

        // No se puede asignar una cuenta a un negocio dado de baja.
        if (Business::isRetiredId($data['negocio_id'] ?? null)) {
            return $this->error(Business::RETIRED_MESSAGE, null, 422);
        }

        $previousEmail = (string) $user->correo;
        $user->update($data);

        if ($changesEmail) {
            // El correo nuevo queda sin verificar: el cliente pide su codigo desde la app; aqui no se envia nada.
            $this->emailVerification->reset($user);
            $this->securityNotices->emailChanged($user, $previousEmail, byAdministrator: true);
        }

        if ($resetsPassword) {
            $this->securityNotices->passwordChanged($user, byAdministrator: true);
        }

        if ($changesEmail || $resetsPassword) {
            // Al cambiar el correo o restablecer la contrasena se cierran las sesiones abiertas de esa cuenta:
            // vuelve a entrar con sus datos nuevos.
            $user->tokens()->delete();
        }

        return $this->success('Usuario actualizado correctamente.', new UserResource($user->fresh()->load(['role', 'business'])));
    }

    /**
     * Activar o desactivar una cuenta. Solo el administrador general (la ruta lo exige en routes/api.php): una cuenta
     * desactivada pierde el acceso a toda la plataforma, asi que no lo decide un negocio.
     */
    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'estado' => ['required', 'boolean'],
        ]);

        if ($user->isDeleted()) {
            return $this->error(User::DELETED_MESSAGE, null, 404);
        }

        if (! $validated['estado'] && $user->is($request->user())) {
            return $this->error(self::OWN_STATUS_MESSAGE, null, 422);
        }

        $user->update(['estado' => $validated['estado']]);

        return $this->success('Estado de usuario actualizado correctamente.', new UserResource($user->fresh()->load(['role', 'business'])));
    }
}
