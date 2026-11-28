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
            ->subject('Recuperación de contraseña · ANFECA')
            ->greeting('Recuperación de contraseña')
            ->line('Recibimos una solicitud para restablecer la contraseña de su cuenta en el Sistema de Certificación Académica ANFECA.')
            ->action('Restablecer contraseña', $this->url)
            ->line("El enlace caduca en {$this->minutos} minutos y solo puede usarse una vez.")
            ->line('Si usted no lo solicitó, ignore este mensaje: su contraseña no cambiará.');
    }
}
