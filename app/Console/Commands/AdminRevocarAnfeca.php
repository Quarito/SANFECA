<?php

namespace App\Console\Commands;

use App\Models\Cuenta;
use App\Services\Admin\AuditoriaAdmin;
use App\Services\Admin\AutorizacionTecnica;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

/**
 * REVOCACIÓN EFECTIVA de la autorización técnica de una cuenta (solo quita facultades; no modifica la cuenta, la persona ni la base). Deja registro en la auditoría operativa.
 *   php artisan anfeca:admin-revocar <id_usuario> --motivo="…"
 * La cuenta queda sin acceso técnico y sin facultades académicas (una cuenta técnica nunca pasa a coordinación nacional por revocación).
 */
class AdminRevocarAnfeca extends Command
{
    protected $signature = 'anfeca:admin-revocar {usuario : ID de la cuenta (USUARIO.USUA_ID_USUARIO)} {--motivo= : Motivo (obligatorio)}';

    protected $description = 'Revoca la autorización técnica de una cuenta (efectiva de inmediato; con evidencia de auditoría).';

    public function handle(): int
    {
        $c = Cuenta::find((int) $this->argument('usuario'));
        if (!$c || !AutorizacionTecnica::registrada($c)) {
            $this->error('La cuenta no existe o no tiene registro de autorización técnica.');

            return self::FAILURE;
        }
        if (blank($this->option('motivo'))) {
            $this->error('Indique --motivo.');

            return self::FAILURE;
        }
        if (!AuditoriaAdmin::disponible()) {
            $this->error('No es posible conservar la evidencia de auditoría: la revocación no se ejecuta.');

            return self::FAILURE;
        }
        AutorizacionTecnica::revocar((int) $c->usua_id_usuario, (string) $this->option('motivo'));
        AuditoriaAdmin::registrar(Request::create('/cli', 'POST'), 'revocar_autorizacion_tecnica', (int) $c->usua_id_usuario, 'correcta', ['motivo' => (string) $this->option('motivo')]);
        $this->info('Autorización técnica revocada para la cuenta #'.$c->usua_id_usuario.'. Efecto inmediato.');

        return self::SUCCESS;
    }
}
