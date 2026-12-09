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
        $this->line('Autorización firmada en el paquete: '.($e['autorizacion_id'] !== null ? 'sí (ambiente: '.$e['ambiente'].'; id '.$e['autorizacion_id'].')' : 'no válida o ausente'));
        $this->line('Ventana de activación: '.($e['vence'] ? 'vence '.\Illuminate\Support\Carbon::createFromTimestamp($e['vence'])->toIso8601String() : 'no iniciada (comienza con la primera solicitud web)'));
        $this->line('Inicialización cerrada (marca privada o cuenta admin existente): '.$si($e['cerrada']));
        $this->line('Rol institucional superusuario existe en el catálogo (la activación NO inserta catálogos): '.$si($e['rol_superusuario']));
        $this->line('Llave pública institucional (huella SHA-256): '.(\App\Services\Admin\AutorizacionTecnica::huellaLlave() ?? 'NO DISPONIBLE'));
        $this->line('Correo efectivo (no simulado en producción): '.$si($e['correo_real']));
        $this->line($e['abierta'] ? 'ESTADO: ABIERTA (la persona autorizada puede activar desde el navegador).' : 'ESTADO: NO DISPONIBLE · motivo: '.$e['motivo']);

        return $e['abierta'] ? self::SUCCESS : 2;
    }
}
