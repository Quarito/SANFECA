<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * C07 · En PRODUCCIÓN ningún registro conserva tokens ni enlaces de recuperación/activación (p. ej. con MAIL_MAILER=log el correo completo,
 * con su enlace vigente, se escribiría en laravel.log). Enmascara el token y el correo del enlace (#t=…&e=…, ?t=…) y los encabezados de
 * autorización. En laboratorio/pruebas no actúa (las pruebas leen el enlace del registro de correo simulado). No toca la entrega del correo real.
 */
final class OcultarEnlacesSensibles
{
    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(function (LogRecord $r): LogRecord {
            if (!app()->environment('production')) {
                return $r;
            }

            return $r->with(message: self::limpiar($r->message), context: self::contexto($r->context));
        });
    }

    public static function limpiar(string $t): string
    {
        $t = preg_replace('~([#?&;]|&amp;)(t|token)=[A-Za-z0-9_.\-%]{16,}~', '$1$2=[OCULTO]', $t) ?? $t;
        $t = preg_replace('~([#?&;]|&amp;)(e|email)=[^&\s"<>]+~', '$1$2=[OCULTO]', $t) ?? $t;

        return preg_replace('~(Authorization:\s*Bearer\s+)\S+~i', '$1[OCULTO]', $t) ?? $t;
    }

    private static function contexto(array $c): array
    {
        foreach ($c as $k => $v) {
            $c[$k] = is_string($v) ? self::limpiar($v) : (is_array($v) ? self::contexto($v) : $v);
        }

        return $c;
    }
}
