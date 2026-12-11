<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con la liga de recuperación de una cuenta administrativa (un solo uso; solo se conserva su hash). No contiene contraseñas. */
final class EnlaceRecuperacionAdmin extends Notification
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
            ->subject('ANFECA  Recuperación de acceso administrativo')
            ->greeting('Estimado(a) responsable técnico(a):')
            ->line('Se solicitó recuperar el acceso de su cuenta administrativa del Sistema de Certificación de la ANFECA con este correo.')
            ->action('Establecer mi contraseña', $this->url)
            ->line("El enlace tiene una vigencia de {$this->minutos} minutos y solo puede utilizarse una vez. Usted elegirá su propia contraseña: no se envía ninguna por correo.")
            ->line('Si usted no lo solicitó, ignore este mensaje: no se realiza ningún cambio.')
            ->salutation('Atentamente, Sistema de Certificación ANFECA')
            ->line('Este mensaje ha sido generado automáticamente. Por favor, no responda a este correo.');
    }
}
