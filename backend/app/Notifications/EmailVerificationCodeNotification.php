<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo con el codigo de 6 digitos para verificar el correo de una cuenta de cliente, en español.
 * El codigo solo existe aqui: en la base se guarda su hash (ver App\Services\EmailVerificationService).
 */
class EmailVerificationCodeNotification extends Notification
{
    public function __construct(
        #[\SensitiveParameter] public readonly string $code,
        public readonly int $minutes,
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
            ->subject('Tu código de verificación de Pase de Batalla')
            ->greeting('¡Hola, '.$notifiable->nombre.'!')
            ->line('Usa este código para verificar el correo de tu cuenta de Pase de Batalla:')
            ->line('**'.$this->code.'**')
            ->line("Escríbelo en la app. Vence en {$this->minutes} minutos y solo se puede usar una vez.")
            ->line('Si no creaste una cuenta en Pase de Batalla ni pediste este código, ignora este correo.')
            ->salutation('Saludos, el equipo de Pase de Batalla.');
    }
}
