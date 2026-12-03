<?php

namespace App\Services;

use App\Models\Appeal;
use App\Models\Business;
use App\Models\PointMovement;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Sale;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Suspender, reactivar y dar de baja un negocio, con todo lo que depende de el.
 *
 * - Suspender se puede revertir: el negocio deja de operar (sin acceso al panel, sin QR, sin recompensas
 *   a la vista) hasta que el administrador general lo reactive.
 * - Dar de baja es definitivo: ademas borra las cuentas de sus administradores.
 *
 * En ningun caso se toca lo que los clientes ya ganaron: sus movimientos de puntos se conservan y lo unico
 * que cambia en su saldo son las devoluciones de los canjes que el negocio no llego a entregar.
 */
class BusinessLifecycleService
{
    public const CONFIRMATION_MESSAGE = 'Escribe el nombre del negocio exactamente para confirmar.';

    public function __construct(private readonly RedemptionService $redemptionService)
    {
    }

    /**
     * Lo que pasaria al suspender o dar de baja el negocio. No cambia nada.
     *
     * @return array<string, mixed>
     */
    public function impact(Business $business): array
    {
        $undelivered = $this->undeliveredRedemptions($business);

        return [
            'negocio_id' => $business->id,
            'nombre' => $business->nombre,
            'situacion' => $business->situation(),
            'recompensas_activas' => Reward::query()->where('negocio_id', $business->id)->where('estado', true)->count(),
            'productos_activos' => Product::query()->where('negocio_id', $business->id)->where('estado', true)->count(),
            'canjes_por_cancelar' => (clone $undelivered)->count(),
            'puntos_a_devolver' => (int) (clone $undelivered)->sum('puntos_utilizados'),
            'clientes_afectados' => (clone $undelivered)->distinct()->count('usuario_id'),
            'qr_vigentes' => $this->liveQrCodes($business)->count(),
            'administradores' => $this->administrators($business)
                ->map(fn (User $admin) => ['id' => $admin->id, 'nombre' => $admin->nombre, 'correo' => $admin->correo])
                ->values()
                ->all(),
            'tiene_historial' => $this->hasHistory($business),
        ];
    }

    /**
     * @return array<string, int>  Resumen de lo que se hizo.
     */
    public function suspend(Business $business): array
    {
        return DB::transaction(function () use ($business) {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->id);

            if ($locked->isRetired()) {
                throw new RuntimeException(Business::RETIRED_MESSAGE);
            }

            if (! $locked->estado) {
                throw new RuntimeException('Este negocio ya está suspendido.');
            }

            $locked->update(['estado' => false]);

            return $this->shutDown($locked, 'se suspendió');
        });
    }

    /**
     * Devuelve el acceso a sus administradores y vuelve a mostrar sus recompensas y productos.
     * Los canjes y QR cancelados al suspender se quedan cancelados.
     */
    public function reactivate(Business $business): Business
    {
        return DB::transaction(function () use ($business) {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->id);

            if ($locked->isRetired()) {
                throw new RuntimeException(Business::RETIRED_MESSAGE.' No se puede reactivar.');
            }

            if ($locked->estado) {
                throw new RuntimeException('Este negocio ya está activo.');
            }

            $locked->update(['estado' => true]);

            return $locked;
        });
    }

    /**
     * Baja definitiva. `$confirmation` debe ser el nombre del negocio.
     * `$actor` es el administrador general que la ejecuta (ver deleteAdministrators).
     *
     * @return array<string, mixed>  Resumen de lo que se hizo.
     */
    public function retire(Business $business, string $confirmation, ?string $reason = null, ?User $actor = null): array
    {
        if (! self::confirmationMatches($business->nombre, $confirmation)) {
            throw ValidationException::withMessages(['confirmacion' => [self::CONFIRMATION_MESSAGE]]);
        }

        // Rutas de las imagenes que dejan de usarse. Se borran del disco hasta que la transaccion termina bien.
        $orphanFiles = [];

        $summary = DB::transaction(function () use ($business, $reason, $actor, &$orphanFiles) {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->id);

            if ($locked->isRetired()) {
                throw new RuntimeException('Este negocio ya está dado de baja.');
            }

            // Primero todo lo de suspender. Si ya estaba suspendido no encuentra nada que cancelar.
            $locked->update(['estado' => false]);
            $summary = $this->shutDown($locked, 'se dio de baja');

            $summary['recompensas_desactivadas'] = Reward::query()->where('negocio_id', $locked->id)->where('estado', true)->count();
            $summary['productos_desactivados'] = Product::query()->where('negocio_id', $locked->id)->where('estado', true)->count();
            $summary['administradores_borrados'] = $this->deleteAdministrators($locked, $actor, $orphanFiles);

            // La baja es definitiva: las apelaciones de su suspension ya no tienen nada que revisar.
            Appeal::query()->where('negocio_id', $locked->id)->delete();

            // Sin ventas, QR, movimientos ni canjes no hay historial que conservar: el negocio se borra entero.
            if (! $this->hasHistory($locked)) {
                $this->deleteCompletely($locked, $orphanFiles);

                return [...$summary, 'eliminado_por_completo' => true];
            }

            Reward::query()->where('negocio_id', $locked->id)->where('estado', true)->update(['estado' => false]);
            // Actualizacion directa: se fija aqui la fecha desde la que corre el plazo de eliminacion del producto.
            Product::query()->where('negocio_id', $locked->id)->where('estado', true)->update(['estado' => false, 'desactivado_en' => now()]);

            // Deja de regalar su pieza de la isla. Si algun cliente ya la recibio, la conserva y la pieza sigue
            // apartada (GiftPieceService); si nadie la recibio, queda libre para otro negocio.
            $locked->update([
                'fecha_baja' => now(),
                'motivo_baja' => $reason,
                'elemento_regalo_id' => null,
            ]);

            return [...$summary, 'eliminado_por_completo' => false];
        });

        foreach ($orphanFiles as $path) {
            MediaStorage::delete($path);
        }

        return $summary;
    }

    /**
     * Misma comparacion que hace el panel: sin espacios al inicio o al final y sin distinguir mayusculas.
     */
    public static function confirmationMatches(string $businessName, string $confirmation): bool
    {
        return mb_strtolower(trim($businessName)) === mb_strtolower(trim($confirmation));
    }

    /**
     * Lo comun a suspender y dar de baja: cancela los canjes sin entregar (devolviendo los puntos),
     * cancela los QR vigentes y cierra las sesiones de sus administradores.
     *
     * @return array<string, int>
     */
    private function shutDown(Business $business, string $cause): array
    {
        $refunds = $this->redemptionService->cancelUndeliveredForBusiness($business, $cause);

        // Solo los QR vigentes: los que ya vencieron se quedan como expirados para no alterar las estadisticas.
        $cancelledQrCodes = $this->liveQrCodes($business)->update(['estado' => 'CANCELADO']);

        $administratorIds = $this->administrators($business)->pluck('id');
        $closedSessions = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', $administratorIds)
            ->delete();

        return [
            'canjes_cancelados' => $refunds['canjes'],
            'puntos_devueltos' => $refunds['puntos'],
            'clientes_con_devolucion' => $refunds['clientes'],
            'qr_cancelados' => $cancelledQrCodes,
            'administradores_sin_acceso' => $administratorIds->count(),
            'sesiones_cerradas' => $closedSessions,
        ];
    }

    /**
     * Borra las cuentas de los administradores del negocio con todo lo que cuelga de ellas.
     * Las ventas que registraron y los puntos que otorgaron se conservan, ya sin autor.
     *
     * @param  array<int, string>  $orphanFiles
     */
    private function deleteAdministrators(Business $business, ?User $actor, array &$orphanFiles): int
    {
        $administrators = $this->administrators($business);
        if ($administrators->isEmpty()) {
            return 0;
        }

        $ids = $administrators->pluck('id');
        $morphClass = (new User)->getMorphClass();

        DB::table('personal_access_tokens')->where('tokenable_type', $morphClass)->whereIn('tokenable_id', $ids)->delete();
        DB::table('notifications')->where('notifiable_type', $morphClass)->whereIn('notifiable_id', $ids)->delete();
        DB::table('password_reset_tokens')->whereIn('email', $administrators->pluck('correo'))->delete();
        DB::table('sessions')->whereIn('user_id', $ids)->delete();
        // Las apelaciones que enviaron se van con la cuenta; las que resolvieron solo pierden el autor.
        Appeal::query()->whereIn('usuario_id', $ids)->delete();
        Appeal::query()->whereIn('resuelta_por', $ids)->update(['resuelta_por' => null]);

        // Un ajuste manual cuenta como puntos ganados mientras tenga autor. Los hace el administrador general,
        // pero si alguna de estas cuentas lo fue antes y registro ajustes, pasan a nombre de quien ejecuta la baja:
        // asi ningun cliente pierde puntos ganados ni nivel.
        PointMovement::query()->where('tipo', 'AJUSTE')->whereIn('otorgado_por', $ids)->update(['otorgado_por' => $actor?->id]);

        // El resto solo pierde el autor (la base haria lo mismo al borrar la cuenta; aqui queda explicito).
        PointMovement::query()->whereIn('otorgado_por', $ids)->update(['otorgado_por' => null]);
        Sale::query()->whereIn('creado_por', $ids)->update(['creado_por' => null]);

        foreach ($administrators as $administrator) {
            if ($administrator->foto !== null) {
                $orphanFiles[] = $administrator->foto;
            }
        }

        try {
            User::query()->whereKey($ids)->delete();
        } catch (QueryException) {
            // Solo pasa si la cuenta tambien tiene historial propio como cliente (puntos, canjes o isla).
            throw new RuntimeException('No se pudo borrar la cuenta de un administrador porque tiene historial propio como cliente. Cámbiale el rol o quítala del negocio y vuelve a intentar.');
        }

        return $administrators->count();
    }

    /**
     * Negocio sin historial: se borra con sus recompensas, productos e imagenes.
     *
     * @param  array<int, string>  $orphanFiles
     */
    private function deleteCompletely(Business $business, array &$orphanFiles): void
    {
        $rewards = Reward::query()->where('negocio_id', $business->id)->get();

        foreach ([$business->logo, $business->portada, ...$rewards->pluck('foto')] as $path) {
            if ($path !== null) {
                $orphanFiles[] = $path;
            }
        }

        Reward::query()->whereKey($rewards->pluck('id'))->delete();
        Product::query()->where('negocio_id', $business->id)->delete();
        // Cuentas que no son administradores de negocio pero lo tenian asignado: solo se desligan.
        User::query()->where('negocio_id', $business->id)->update(['negocio_id' => null]);

        $business->delete();
    }

    /**
     * Ventas, QR, movimientos de puntos o canjes de sus recompensas: cualquiera cuenta como historial.
     */
    private function hasHistory(Business $business): bool
    {
        return Sale::query()->where('negocio_id', $business->id)->exists()
            || QrCode::query()->where('negocio_id', $business->id)->exists()
            || PointMovement::query()->where('negocio_id', $business->id)->exists()
            || Redemption::query()->whereHas('reward', fn (Builder $reward) => $reward->where('negocio_id', $business->id))->exists();
    }

    private function undeliveredRedemptions(Business $business): Builder
    {
        return Redemption::query()
            ->whereIn('estado', RedemptionService::UNDELIVERED)
            ->whereHas('reward', fn (Builder $reward) => $reward->where('negocio_id', $business->id));
    }

    private function liveQrCodes(Business $business): Builder
    {
        return QrCode::query()->where('negocio_id', $business->id)->withRealStatus(['ACTIVO']);
    }

    /**
     * Administradores de negocio del negocio, activos o no.
     *
     * @return Collection<int, User>
     */
    private function administrators(Business $business): Collection
    {
        return User::query()
            ->where('negocio_id', $business->id)
            ->whereHas('role', fn (Builder $role) => $role->where('nombre', 'ADMINISTRADOR_NEGOCIO'))
            ->orderBy('id')
            ->get();
    }
}
