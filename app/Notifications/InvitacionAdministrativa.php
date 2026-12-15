<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** ANFECA 1.1.1 · Plan D: invitación administrativa (alta o recuperación controlada). El enlace es de un solo uso; el secreto viaja en el fragmento de la URL. */
final class InvitacionAdministrativa extends Notification
{
    public function __construct(private readonly string $url, private readonly int $vence, private readonly string $operacion)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $recuperar = $this->operacion === 'recuperar';

        return (new MailMessage)
            ->subject($recuperar ? 'ANFECA  Recuperación de acceso administrativo' : 'ANFECA  Invitación a Administración técnica')
            ->greeting('Estimado(a) responsable técnico(a):')
            ->line($recuperar
                ? 'La Coordinación Nacional autorizó la recuperación del acceso de su cuenta administrativa del Sistema de Certificación ANFECA.'
                : 'La Coordinación Nacional lo(a) invita a contar con una cuenta de Administración técnica del Sistema de Certificación ANFECA.')
            ->action('Continuar', $this->url)
            ->line('El enlace es personal, solo puede utilizarse una vez y vence el '.date('d/m/Y H:i', $this->vence).' (hora del servidor). Un enlace posterior lo sustituye.')
            ->line('Usted establecerá su propia contraseña; nadie de la institución se la solicitará ni la conocerá.')
            ->line('Si no esperaba este mensaje, ignórelo: no se realiza ningún cambio.')
            ->salutation('Atentamente, Sistema de Certificación ANFECA')
            ->line('Este mensaje ha sido generado automáticamente. Por favor, no responda a este correo.');
    }
}
