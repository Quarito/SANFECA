<?php

namespace App\Console\Commands;

use App\Services\Admin\InicializacionAdmin;
use Illuminate\Console\Command;

/** C01 · Estado de la inicialización del Admin técnico (solo lectura; no imprime correos ni secretos). */
class AdminEstadoAnfeca extends Command
{
    protected $signature = 'anfeca:admin-estado {--json : Salida JSON}';

    protected $description = 'Estado de la activación inicial del perfil técnico (solo lectura).';

    public function handle(InicializacionAdmin $i): int
    {
        $e = $i->estado();
        if ($this->option('json')) {
            $this->line(json_encode($e, JSON_PRETTY_PRINT));

            return $e['abierta'] ? self::SUCCESS : 2;
        }
        $si = fn (bool $b) => $b ? 'sí' : 'no';
        $this->line('Identidad institucional autorizada en el despliegue: '.$si($e['configurada']));
        $this->line('Inicialización cerrada (marca privada o cuenta admin existente): '.$si($e['cerrada']));
        $this->line('Catálogo del perfil admin registrado (rol + admin_tecnico + admin_usuarios): '.$si($e['catalogo']));
        $this->line('Registro de catálogo por la activación autorizado expresamente: '.$si($e['registra_catalogo']));
        $this->line('Correo efectivo (no simulado en producción): '.$si($e['correo_real']));
        $this->line($e['abierta'] ? 'ESTADO: ABIERTA (la persona autorizada puede activar desde el navegador).' : 'ESTADO: NO DISPONIBLE · motivo: '.$e['motivo']);

        return $e['abierta'] ? self::SUCCESS : 2;
    }
}
