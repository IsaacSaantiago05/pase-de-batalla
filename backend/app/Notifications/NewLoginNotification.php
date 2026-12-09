<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de que se inicio sesion en la cuenta desde un dispositivo que no habia usado (App\Services\SecurityNoticeService).
 */
class NewLoginNotification extends Notification
{
    public function __construct(
        public readonly string $device,
        public readonly string $ip,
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
        return (new MailMessage)
            ->subject('Nuevo inicio de sesión en tu cuenta de Pase de Batalla')
            ->greeting('¡Hola, '.$notifiable->nombre.'!')
            ->line('Se inició sesión en tu cuenta desde un dispositivo que no habías usado antes.')
            ->line('Dispositivo: '.$this->device)
            ->line('Dirección IP: '.$this->ip)
            ->line('Fecha: '.$this->when)
            ->line('Si fuiste tú, no tienes que hacer nada.')
            ->line('Si no fuiste tú, cambia tu contraseña de inmediato con "Olvidé mi contraseña" en la pantalla de inicio de sesión: al cambiarla se cierran todas las sesiones abiertas.')
            ->salutation('Saludos, el equipo de Pase de Batalla.');
    }
}
