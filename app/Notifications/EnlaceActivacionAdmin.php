<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con el enlace de activación inicial del perfil técnico (token firmado; no se almacena). */
final class EnlaceActivacionAdmin extends Notification
{
    public function __construct(private readonly string $url, private readonly int $minutos)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('ANFECA  Activación del perfil técnico')
            ->greeting('Estimado(a) responsable técnico(a):')
            ->line('Se solicitó la activación inicial del perfil técnico del Sistema de Certificación de la ANFECA con este correo.')
            ->action('Continuar la activación', $this->url)
            ->line("El enlace tiene una vigencia de {$this->minutos} minutos y la activación solo puede completarse una vez.")
            ->line('Si usted no lo solicitó, ignore este mensaje: no se realiza ningún cambio.')
            ->salutation('Atentamente, Sistema de Certificación ANFECA')
            ->line('Este mensaje ha sido generado automáticamente. Por favor, no responda a este correo.');
    }
}
