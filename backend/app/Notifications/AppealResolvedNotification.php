<?php

namespace App\Notifications;

use App\Models\Appeal;
use App\Services\AppealService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo para quien apelo una suspension, con lo que decidio el administrador general, en español.
 * La misma respuesta se ve en la pantalla de acceso al intentar entrar (ver App\Services\AppealService).
 */
class AppealResolvedNotification extends Notification
{
    public function __construct(public readonly Appeal $appeal)
    {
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
        $accepted = $this->appeal->estado === Appeal::ACCEPTED;
        $business = $this->appeal->tipo === Appeal::TYPE_BUSINESS ? ($this->appeal->business?->nombre ?? 'tu negocio') : null;

        $mail = (new MailMessage)
            ->subject($accepted ? 'Tu apelación en Pase de Batalla fue aceptada' : 'Respuesta a tu apelación en Pase de Batalla')
            ->greeting('¡Hola, '.$notifiable->nombre.'!');

        if ($accepted) {
            $mail->line($business === null
                ? 'Revisamos tu apelación y tu cuenta de Pase de Batalla volvió a estar activa. Ya puedes iniciar sesión.'
                : "Revisamos tu apelación y $business volvió a estar activo en Pase de Batalla. Ya puedes entrar al panel, y sus recompensas y productos se ven de nuevo en la app.");
        } else {
            $mail->line($business === null
                ? 'Revisamos tu apelación y la suspensión de tu cuenta de Pase de Batalla se mantiene.'
                : "Revisamos tu apelación y la suspensión de $business en Pase de Batalla se mantiene.");
        }

        if (filled($this->appeal->respuesta)) {
            $mail->line('Respuesta del administrador:')->line($this->appeal->respuesta);
        }

        if (! $accepted) {
            $mail->line('Si quieres que se revise de nuevo, podrás enviar otra apelación cuando pasen '.AppealService::RETRY_DAYS.' días, desde la pantalla de inicio de sesión.');
        }

        return $mail->salutation('Saludos, el equipo de Pase de Batalla.');
    }
}
