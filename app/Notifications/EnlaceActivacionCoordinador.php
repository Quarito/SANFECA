<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con la liga para establecer la contraseña de una cuenta de coordinación (token firmado; no se almacena). */
final class EnlaceActivacionCoordinador extends Notification
{
    public function __construct(private readonly string $url, private readonly int $horas)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('ANFECA  Acceso a la coordinación')
            ->greeting('Estimado(a) coordinador(a):')
            ->line('Se habilitó su acceso al módulo de coordinación del Sistema de Certificación de la ANFECA.')
            ->line('Para establecer su contraseña, seleccione la siguiente opción:')
            ->action('Establecer contraseña', $this->url)
            ->line("Esta liga tendrá una vigencia de {$this->horas} horas y podrá utilizarse una sola vez.")
            ->line('Si no esperaba este mensaje, puede ignorarlo y avisar a la coordinación nacional.')
            ->salutation('Atentamente, Sistema de Certificación ANFECA')
            ->line('Este mensaje ha sido generado automáticamente. Por favor, no responda a este correo.');
    }
}
