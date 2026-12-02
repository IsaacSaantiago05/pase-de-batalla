<?php

use App\Models\Product;
use App\Models\QrCode;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

// Borra de la base los tokens vencidos hace mas de 24 h (requiere `php artisan schedule:work` o cron).
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Elimina los productos que llevan 7 dias inactivos y los QR que nadie canjeo en 30 dias
// (mismo requisito: `php artisan schedule:work` o cron).
Schedule::command('model:prune', ['--model' => [Product::class, QrCode::class]])->daily();

// Borra las notificaciones con mas de 60 dias para que la tabla no crezca sin limite (mismo requisito).
Schedule::call(fn () => DB::table('notifications')->where('created_at', '<', now()->subDays(60))->delete())
    ->daily()
    ->name('notificaciones:limpiar');

// Comprueba la configuracion de correo (MAIL_* del .env) enviando un correo de prueba:
// `php artisan correo:probar tu@correo.com`. Si falla, muestra el motivo que da el servidor de correo.
Artisan::command('correo:probar {destino : Direccion a la que se manda el correo de prueba}', function (string $destino) {
    $mailer = config('mail.default');

    if (in_array($mailer, ['log', 'array'], true)) {
        $this->warn("MAIL_MAILER=$mailer: los correos no se envian. Con \"log\" solo se escriben en storage/logs/laravel.log.");
        $this->line('Para enviarlos de verdad configura MAIL_MAILER=smtp y los demas MAIL_* en backend/.env (README, "Correo real").');

        return 1;
    }

    try {
        Mail::raw('Este es un correo de prueba de Pase de Batalla. Si lo recibiste, el envío de correos funciona.', function ($message) use ($destino) {
            $message->to($destino)->subject('Prueba de correo de Pase de Batalla');
        });
    } catch (TransportExceptionInterface $exception) {
        $this->error('No se pudo enviar: '.$exception->getMessage());

        return 1;
    }

    $this->info("Correo de prueba enviado a $destino desde ".config('mail.from.address').'. Revisa la bandeja de entrada y la carpeta de spam.');

    return 0;
})->purpose('Envia un correo de prueba para comprobar la configuracion de correo (MAIL_*)');

// Quita la verificacion en dos pasos de un administrador general que perdio su telefono y sus codigos de respaldo, y
// cierra sus sesiones: `php artisan dos-factores:quitar correo@ejemplo.com`. Sirve sobre todo para el unico
// administrador general (a otro se la puede quitar un administrador general desde el panel). Los administradores de
// negocio no la usan.
Artisan::command('dos-factores:quitar {correo : Correo del administrador general}', function (string $correo, TwoFactorService $twoFactor) {
    $user = User::query()->whereRaw('lower(correo) = ?', [mb_strtolower(trim($correo))])->first();

    if ($user === null || ! $user->requiresTwoFactor()) {
        $this->error($user?->isPanelAccount()
            ? 'Los administradores de negocio no usan la verificación en dos pasos.'
            : 'No hay una cuenta de administrador general con ese correo.');

        return 1;
    }

    $twoFactor->reset($user);
    $this->info("Se quitó la verificación en dos pasos de {$user->correo} y se cerraron sus sesiones. La próxima vez que entre al panel la configura de nuevo.");

    return 0;
})->purpose('Quita la verificacion en dos pasos de un administrador general (por ejemplo, si perdio su telefono)');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
