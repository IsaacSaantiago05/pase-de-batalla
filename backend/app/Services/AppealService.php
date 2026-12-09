<?php

namespace App\Services;

use App\Models\Appeal;
use App\Models\Business;
use App\Models\User;
use App\Notifications\AppealResolvedNotification;
use App\Support\LoginCaptcha;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Apelacion de una suspension.
 *
 * Quien no puede entrar porque su cuenta fue desactivada, o porque su negocio fue suspendido, pide desde la
 * pantalla de acceso que se revise. Como no tiene sesion, se identifica con su correo y su contraseña. El
 * administrador general la acepta (la cuenta o el negocio se reactiva) o la rechaza, y la respuesta llega por
 * correo y se ve en la pantalla de acceso.
 *
 * - Solo hay una apelacion abierta a la vez. La de un negocio es una sola para todos sus administradores.
 * - Tras un rechazo hay que esperar RETRY_DAYS para enviar otra.
 * - Una baja definitiva no se apela: las cuentas de sus administradores ya no existen.
 */
class AppealService
{
    // Dias que hay que esperar para volver a apelar despues de un rechazo.
    public const RETRY_DAYS = 7;

    public const INVALID_CREDENTIALS = 'Credenciales inválidas.';

    public const NOT_SUSPENDED = 'Tu cuenta no está suspendida: ya puedes iniciar sesión.';

    public const NOT_APPEALABLE = 'Esta baja es definitiva y no se puede apelar desde aquí.';

    public const ALREADY_PENDING ='Ya hay una apelación en revisión. Te avisaremos por correo cuando haya respuesta.';

    public const ALREADY_RESOLVED = 'Esta apelación ya fue resuelta.';

    public const SUBJECT_GONE = 'La cuenta o el negocio de esta apelación ya no existe.';

    public function __construct(private readonly BusinessLifecycleService $lifecycle)
    {
    }

    /**
     * Lo que la pantalla de acceso necesita saber de una cuenta que no puede entrar: de que es la suspension,
     * si puede apelar y en que va su apelacion. Null si la cuenta no esta suspendida o si es una baja definitiva.
     *
     * @return array<string, mixed>|null
     */
    public function statusFor(User $user): ?array
    {
        $suspension = $this->suspensionOf($user);

        if ($suspension === null) {
            return null;
        }

        [$type, $business] = $suspension;
        $appeal = $this->currentAppeal($user, $type, $business)->first();
        $retryAt = $this->retryAt($appeal);

        return [
            'tipo' => $type,
            'negocio' => $business?->nombre,
            'puede_apelar' => $appeal === null || ($appeal->estado === Appeal::REJECTED && $retryAt === null),
            // Solo despues de un rechazo, mientras dura la espera.
            'apelar_desde' => $retryAt,
            'apelacion' => $appeal === null ? null : [
                'estado' => $appeal->estado,
                'fecha' => $appeal->created_at,
                'respuesta' => $appeal->respuesta,
                'resuelta_en' => $appeal->resuelta_en,
            ],
        ];
    }

    /**
     * Guarda la apelacion de quien escribe ese correo y esa contraseña, y devuelve en que quedo (como statusFor).
     * Sin las credenciales correctas responde igual que el inicio de sesion: no sirve para saber si un correo
     * existe ni si esta suspendido.
     *
     * @return array<string, mixed>
     */
    public function submit(string $email, #[\SensitiveParameter] string $password, string $message, mixed $captcha = null): array
    {
        // Comparte los fallos con el inicio de sesion: tras varios, primero el captcha y despues la contraseña.
        LoginCaptcha::ensureSolved($email, request()->ip(), $captcha);

        // El guard de sesion, por nombre: comprueba las credenciales sin iniciar ninguna sesion.
        $guard = Auth::guard('web');

        if (! $guard->validate(['correo' => $email, 'password' => $password])) {
            LoginCaptcha::recordFailure($email, request()->ip());

            throw ValidationException::withMessages(['correo' => [self::INVALID_CREDENTIALS]]);
        }

        LoginCaptcha::clear($email);

        /** @var User $user */
        $user = $guard->getLastAttempted();

        DB::transaction(function () use ($user, $message): void {
            // Bloquear la cuenta pone en fila dos envios seguidos de la misma persona.
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $suspension = $this->suspensionOf($locked);

            if ($suspension === null) {
                // O ya puede entrar, o lo que le impide entrar es una baja definitiva.
                $canSignIn = $locked->isActive() && $locked->businessAccessBlockedMessage() === null;

                throw ValidationException::withMessages(['apelacion' => [$canSignIn ? self::NOT_SUSPENDED : self::NOT_APPEALABLE]]);
            }

            [$type, $business] = $suspension;

            // Y bloquear el negocio, los de dos administradores del mismo negocio.
            if ($business !== null) {
                Business::query()->lockForUpdate()->findOrFail($business->id);
            }

            $appeal = $this->currentAppeal($locked, $type, $business)->first();

            if ($appeal?->estado === Appeal::PENDING) {
                throw ValidationException::withMessages(['apelacion' => [self::ALREADY_PENDING]]);
            }

            $retryAt = $this->retryAt($appeal);
            if ($retryAt !== null) {
                throw ValidationException::withMessages(['apelacion' => [self::retryMessage($retryAt)]]);
            }

            Appeal::query()->create([
                'usuario_id' => $locked->id,
                'tipo' => $type,
                'negocio_id' => $business?->id,
                'mensaje' => $message,
                'estado' => Appeal::PENDING,
                'vigente' => true,
            ]);
        });

        return $this->statusFor($user->fresh());
    }

    /**
     * El administrador general acepta o rechaza una apelacion pendiente. Aceptarla reactiva la cuenta o el
     * negocio. Despues se le avisa por correo a quien apelo; si el correo no sale, la decision queda igual.
     *
     * @return array{0: Appeal, 1: bool}  La apelacion ya resuelta y si el correo salio.
     */
    public function resolve(Appeal $appeal, string $status, ?string $response, User $actor): array
    {
        $resolved = DB::transaction(function () use ($appeal, $status, $response, $actor): Appeal {
            $locked = Appeal::query()->lockForUpdate()->findOrFail($appeal->id);

            if ($locked->estado !== Appeal::PENDING) {
                throw new RuntimeException(self::ALREADY_RESOLVED);
            }

            if ($status === Appeal::ACCEPTED) {
                $this->liftSuspension($locked);
                // Por si la cuenta o el negocio ya estaba activo y no hubo nada que reactivar.
                Appeal::suspensionEnded($locked->tipo, (int) ($locked->tipo === Appeal::TYPE_BUSINESS ? $locked->negocio_id : $locked->usuario_id));
            }

            $locked->update([
                'estado' => $status,
                'respuesta' => $response,
                'resuelta_por' => $actor->id,
                'resuelta_en' => now(),
                // Una rechazada sigue vigente: es la que cuenta la espera para volver a apelar.
                'vigente' => $status === Appeal::REJECTED,
            ]);

            return $locked;
        });

        $resolved->load(['user.role', 'business', 'resolver']);

        return [$resolved, $this->notifyQuietly($resolved)];
    }

    /**
     * De que esta suspendida la cuenta: [tipo, negocio]. Null si puede entrar, si su dueño la elimino o si su
     * negocio fue dado de baja (nada de eso se apela). Mismo orden que el inicio de sesion: primero la cuenta.
     *
     * @return array{0: string, 1: Business|null}|null
     */
    private function suspensionOf(User $user): ?array
    {
        if ($user->isDeleted()) {
            return null;
        }

        if (! $user->isActive()) {
            return [Appeal::TYPE_ACCOUNT, null];
        }

        if ($user->hasRole('ADMINISTRADOR_NEGOCIO') && $user->business?->situation() === Business::SUSPENDED) {
            return [Appeal::TYPE_BUSINESS, $user->business];
        }

        return null;
    }

    /**
     * La apelacion mas reciente de la suspension que sigue en pie.
     */
    private function currentAppeal(User $user, string $type, ?Business $business)
    {
        return Appeal::query()
            ->currentFor($type, $type === Appeal::TYPE_BUSINESS ? $business->id : $user->id)
            ->latest('id');
    }

    /**
     * Desde cuando se puede volver a apelar tras un rechazo, o null si ya se puede (o no hubo rechazo).
     */
    private function retryAt(?Appeal $appeal): ?Carbon
    {
        if ($appeal?->estado !== Appeal::REJECTED || $appeal->resuelta_en === null) {
            return null;
        }

        $retryAt = $appeal->resuelta_en->copy()->addDays(self::RETRY_DAYS);

        return $retryAt->isFuture() ? $retryAt : null;
    }

    /**
     * Reactiva la cuenta o el negocio de la apelacion.
     */
    private function liftSuspension(Appeal $appeal): void
    {
        if ($appeal->tipo === Appeal::TYPE_BUSINESS) {
            $business = $appeal->business;

            if ($business === null || $business->isRetired()) {
                throw new RuntimeException($business === null ? self::SUBJECT_GONE : Business::RETIRED_MESSAGE.' No se puede reactivar.');
            }

            // Si ya lo reactivaron desde Negocios no hay nada que cambiar.
            if (! $business->estado) {
                $this->lifecycle->reactivate($business);
            }

            return;
        }

        $user = $appeal->user;

        if ($user === null || $user->isDeleted()) {
            throw new RuntimeException(self::SUBJECT_GONE);
        }

        if (! $user->estado) {
            $user->update(['estado' => true]);
        }
    }

    /**
     * Avisa por correo a quien apelo. Si el correo no sale se registra el error y la decision queda igual:
     * la persona la ve de todos modos en la pantalla de acceso.
     */
    private function notifyQuietly(Appeal $appeal): bool
    {
        try {
            $appeal->user->notify((new AppealResolvedNotification($appeal))->locale('es'));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }

    public static function retryMessage(Carbon $retryAt): string
    {
        // Dias completos que faltan, redondeando hacia arriba: nunca dice "0 dias".
        $days = max(1, (int) ceil(now()->diffInSeconds($retryAt) / 86_400));

        return 'Tu apelación anterior fue rechazada. Podrás enviar otra en '.($days === 1 ? '1 día' : "$days días").'.';
    }
}
