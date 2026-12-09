<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso a la direccion ANTERIOR de que el correo de la cuenta cambio (App\Services\SecurityNoticeService): es la que
 * el dueño sigue leyendo si alguien le quito la cuenta. El correo nuevo se muestra enmascarado.
 */
class EmailChangedNotification extends Notification
{
    public function __construct(
        public readonly string $name,
        public readonly string $maskedNewEmail,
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
        return (new MailMessage)
            ->subject('El correo de tu cuenta de Pase de Batalla cambió')
            ->greeting('¡Hola, '.$this->name.'!')
            ->line($this->byAdministrator
                ? 'Un administrador de Pase de Batalla cambió el correo de tu cuenta el '.$this->when.'.'
                : 'El correo de tu cuenta se cambió el '.$this->when.'.')
            ->line('Correo nuevo: '.$this->maskedNewEmail)
            ->line('Desde ahora los avisos y la recuperación de contraseña llegan a esa dirección, no a esta.')
            ->line('Si no fuiste tú ni lo pediste, contacta al equipo de Pase de Batalla lo antes posible.')
            ->salutation('Saludos, el equipo de Pase de Batalla.');
    }
}
