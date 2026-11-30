<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Correo para restablecer la contrasena, en español. El enlace es el de Laravel (/reset-password/{token}), que
 * routes/web.php redirige a la pantalla "Nueva contraseña" de la app del cliente.
 *
 * Los textos fijos de la plantilla de Laravel (el aviso de copiar el enlace y "All rights reserved.") se
 * traducen en lang/es.json; por eso User::sendPasswordResetNotification lo envia con el idioma 'es'.
 */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Restablece tu contraseña de Pase de Batalla')
            ->greeting('¡Hola, '.$notifiable->nombre.'!')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta de Pase de Batalla.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line("El enlace vence en $minutes minutos y solo se puede usar una vez.")
            ->line('Si no lo pediste, ignora este correo: tu contraseña no cambia.')
            ->salutation('Saludos, el equipo de Pase de Batalla.');
    }
}
