<?php

namespace App\Services;

use App\Models\Appeal;
use App\Models\IslandConfiguration;
use App\Models\Redemption;
use App\Models\User;
use App\Models\UserBattlePassTier;
use App\Models\UserIslandElement;
use App\Notifications\RewardRedeemed;
use App\Support\MediaStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Un cliente elimina su propia cuenta desde la app. Es inmediato y no se puede deshacer.
 *
 * Se borra todo lo que lo identifica o es solo suyo: nombre, correo, contraseña, foto, sesiones, avisos, isla,
 * niveles reclamados, la constancia de los terminos aceptados y las apelaciones que haya enviado.
 *
 * Se conserva, ya sin relacion con la persona, lo que es historial de los negocios: sus movimientos de puntos,
 * sus canjes y los codigos QR que uso. Para eso la fila de `usuarios` se queda (de ella cuelga ese historial)
 * con el nombre "Cuenta eliminada" y un correo de relleno que nadie puede usar. Asi las estadisticas, las
 * visitas y el numero de clientes de cada negocio no cambian.
 */
class AccountDeletionService
{
    // Dominio reservado (RFC 2606): un correo ahi nunca llega a nadie.
    private const PLACEHOLDER_DOMAIN = 'cuenta-eliminada.invalid';

    public function __construct(private readonly RedemptionService $redemptionService)
    {
    }

    /**
     * @return array{canjes_cancelados: int}
     */
    public function delete(User $user): array
    {
        // La foto se borra del disco hasta que la transaccion termina bien.
        $photo = null;

        $summary = DB::transaction(function () use ($user, &$photo) {
            // Los canjes sin entregar se cancelan antes de bloquear la cuenta: es el mismo orden de bloqueos que
            // al suspender un negocio (canjes y despues clientes), para que las dos cosas no se estorben.
            $cancelled = $this->redemptionService->cancelUndeliveredForClient($user);

            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->isDeleted()) {
                return ['canjes_cancelados' => 0];
            }

            // Por si entro un canje entre la cancelacion de arriba y el bloqueo de la cuenta.
            $cancelled += $this->redemptionService->cancelUndeliveredForClient($locked);

            $this->forgetInBusinessNotices($locked);

            $morphClass = $locked->getMorphClass();
            DB::table('personal_access_tokens')->where('tokenable_type', $morphClass)->where('tokenable_id', $locked->id)->delete();
            DB::table('notifications')->where('notifiable_type', $morphClass)->where('notifiable_id', $locked->id)->delete();
            DB::table('password_reset_tokens')->where('email', $locked->correo)->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
            // Los dispositivos desde los que entraba (avisos de inicio de sesion nuevo).
            DB::table('dispositivos_sesion')->where('usuario_id', $locked->id)->delete();

            $locked->emailVerificationCode()->delete();
            $locked->legalAcceptances()->delete();
            // Las apelaciones que haya enviado llevan su mensaje: tampoco se conservan.
            Appeal::query()->where('usuario_id', $locked->id)->delete();
            IslandConfiguration::query()->where('usuario_id', $locked->id)->delete();
            UserIslandElement::query()->where('usuario_id', $locked->id)->delete();
            UserBattlePassTier::query()->where('usuario_id', $locked->id)->delete();

            $photo = $locked->foto;

            $locked->forceFill([
                'nombre' => User::DELETED_NAME,
                // Unico por cuenta y con una parte al azar: no se puede adivinar ni usar para entrar o recuperar.
                'correo' => 'eliminada-'.$locked->id.'-'.Str::lower(Str::random(20)).'@'.self::PLACEHOLDER_DOMAIN,
                'correo_verificado_en' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'foto' => null,
                'negocio_id' => null,
                'estado' => false,
                'eliminada_en' => now(),
            ])->save();

            return ['canjes_cancelados' => $cancelled];
        });

        MediaStorage::delete($photo);

        return $summary;
    }

    /**
     * Los avisos de "nueva recompensa canjeada" que recibieron los negocios guardan el nombre del cliente:
     * se cambia por "Cuenta eliminada" para que tampoco quede ahi.
     */
    private function forgetInBusinessNotices(User $user): void
    {
        $redemptionIds = Redemption::query()->where('usuario_id', $user->id)->pluck('id');

        if ($redemptionIds->isEmpty()) {
            return;
        }

        DB::table('notifications')
            ->where('type', RewardRedeemed::class)
            ->whereIn('data->canje_id', $redemptionIds)
            ->orderBy('id')
            ->get(['id', 'data'])
            ->each(function (object $notice): void {
                $data = json_decode((string) $notice->data, true);

                if (! is_array($data)) {
                    return;
                }

                DB::table('notifications')->where('id', $notice->id)->update([
                    'data' => json_encode(RewardRedeemed::withoutClient($data)),
                ]);
            });
    }
}
