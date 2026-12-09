<?php

namespace App\Console\Commands;

use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
use Illuminate\Console\Command;

/**
 * F17-01 · Diagnóstico de acceso de una cuenta (SOLO LECTURA; sin contraseñas, hashes ni tokens).
 *   php /ruta/artisan anfeca:acceso correo@dominio
 * Código de salida 1 si se detecta alguna causa de gravedad alta.
 */
class AccesoAnfeca extends Command
{
    protected $signature = 'anfeca:acceso {correo : Correo (USUARIO.USUA_NOMBRE) de la cuenta}';

    protected $description = 'Explica por qué una cuenta puede o no iniciar sesión (solo lectura, F17-01).';

    public function handle(DiagnosticoAcceso $diagnostico): int
    {
        $r = $diagnostico->de((string) $this->argument('correo'));
        $this->line(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return collect($r['causas'])->contains(fn ($c) => $c['gravedad'] === 'alta') ? self::FAILURE : self::SUCCESS;
    }
}
