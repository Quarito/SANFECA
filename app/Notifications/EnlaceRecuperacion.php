<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con el enlace de recuperación (token firmado; no se almacena). */
final class EnlaceRecuperacion extends Notification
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
            ->subject('ANFECA  Recuperación de contraseña')
            ->greeting('Estimado(a) solicitante:')
            ->line('Hemos recibido una solicitud para restablecer la contraseña de su cuenta en el Sistema de Certificación de la ANFECA.')
            ->line('Para establecer una nueva contraseña, seleccione la siguiente opción:')
            ->action('Restablecer contraseña', $this->url)
            ->line("Este enlace tendrá una vigencia de {$this->minutos} minutos y podrá utilizarse una sola vez.")
            ->line('Si usted no solicitó el restablecimiento de su contraseña, puede ignorar este mensaje.')
            ->salutation('Atentamente, Sistema de Certificación ANFECA')
            ->line('Este mensaje ha sido generado automáticamente. Por favor, no responda a este correo.');
    }
}
