<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\NewLoginNotification;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Avisos de seguridad por correo, para que el dueño de la cuenta se entere si alguien mas la usa:
 *
 * - Inicio de sesion desde un dispositivo nuevo (navegador y sistema que la cuenta no habia usado).
 * - Cambio de contraseña (desde el perfil, con "Olvide mi contraseña" o por un administrador).
 * - Cambio de correo: el aviso va a la direccion anterior, que es la que el dueño sigue leyendo.
 *
 * Si el correo no sale, se registra el error y la accion sigue: un aviso nunca impide entrar ni guardar.
 */
class SecurityNoticeService
{
    /**
     * Despues de iniciar sesion. La primera vez que se registra un dispositivo de la cuenta no se avisa: es el
     * punto de partida (cuentas nuevas, o que ya existian antes de estos avisos).
     */
    public function loginSucceeded(User $user): void
    {
        $fingerprint = $this->fingerprint();
        $now = now();

        $known = DB::table('dispositivos_sesion')->where('usuario_id', $user->id);
        $isFirstDevice = ! (clone $known)->exists();

        // Se pregunta antes de actualizar: MySQL dice "0 filas" si ultimo_uso ya tenia ese mismo valor.
        $sameDevice = (clone $known)->where('huella', $fingerprint);
        if ($sameDevice->exists()) {
            $sameDevice->update(['ultimo_uso' => $now]);

            return;
        }

        DB::table('dispositivos_sesion')->insertOrIgnore([
            'usuario_id' => $user->id,
            'huella' => $fingerprint,
            'primer_uso' => $now,
            'ultimo_uso' => $now,
        ]);

        if (! $isFirstDevice) {
            $this->sendQuietly(fn () => $user->notify(new NewLoginNotification(
                $this->deviceDescription(),
                (string) request()->ip(),
                $this->localTime(),
            )));
        }
    }

    /**
     * Al crear la cuenta: su primer dispositivo queda conocido, asi el primer inicio de sesion no genera aviso.
     */
    public function rememberDevice(User $user): void
    {
        DB::table('dispositivos_sesion')->insertOrIgnore([
            'usuario_id' => $user->id,
            'huella' => $this->fingerprint(),
            'primer_uso' => now(),
            'ultimo_uso' => now(),
        ]);
    }

    public function passwordChanged(User $user, bool $byAdministrator = false): void
    {
        $this->sendQuietly(fn () => $user->notify(new PasswordChangedNotification($byAdministrator, $this->localTime())));
    }

    public function emailChanged(User $user, string $previousEmail, bool $byAdministrator = false): void
    {
        $this->sendQuietly(fn () => Notification::route('mail', $previousEmail)->notify(
            new EmailChangedNotification($user->nombre, self::maskEmail((string) $user->correo), $byAdministrator, $this->localTime()),
        ));
    }

    /**
     * "ana.lopez@gmail.com" -> "an***@gmail.com": el aviso dice a que correo se cambio sin exponerlo completo.
     */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'***@'.$domain;
    }

    /**
     * El mismo navegador en el mismo sistema da la misma huella aunque se actualice: se quitan los numeros de version.
     */
    private function fingerprint(): string
    {
        $agent = (string) request()->userAgent();

        return hash('sha256', preg_replace('/[\d._]+/', '', mb_strtolower($agent)) ?? '');
    }

    private function deviceDescription(): string
    {
        $agent = (string) request()->userAgent();

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'un navegador desconocido',
        };

        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iPhone o iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system === null ? $browser : "$browser en $system";
    }

    private function localTime(): string
    {
        return now(config('app.local_timezone'))->format('d/m/Y \a \l\a\s H:i');
    }

    private function sendQuietly(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
