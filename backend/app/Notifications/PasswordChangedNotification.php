<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de que la contraseña de la cuenta cambio (App\Services\SecurityNoticeService).
 */
class PasswordChangedNotification extends Notification
{
    public function __construct(
        public readonly bool $byAdministrator,
        public readonly string $when,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Tu contraseña de Pase de Batalla cambió')
            ->greeting('¡Hola, '.$notifiable->nombre.'!')
            ->line($this->byAdministrator
                ? 'Un administrador de Pase de Batalla restableció la contraseña de tu cuenta el '.$this->when.'.'
                : 'La contraseña de tu cuenta se cambió el '.$this->when.'.')
            ->line('Por seguridad se cerraron las otras sesiones que tenías abiertas.');

        return $mail
            ->line('Si no fuiste tú ni lo pediste, recupera tu cuenta con "Olvidé mi contraseña" en la pantalla de inicio de sesión y avísanos.')
            ->salutation('Saludos, el equipo de Pase de Batalla.');
    }
}
