<?php

namespace App\Console\Commands;

use App\Services\Anfeca\ProcedenciaCertificados;
use App\Services\Coordinacion\CorreccionCertificados;
use Illuminate\Console\Command;

/**
 * Conciliación operativa de evidencia pendiente (procedencia de antecedentes y auditoría de correcciones) tras una
 * interrupción entre el almacenamiento privado y PostgreSQL. Por omisión SOLO SIMULA; con --aplicar confirma lo ya
 * aplicado y marca como «descartada» (sin borrar) lo que nunca se aplicó. No modifica PostgreSQL.
 */
final class ConciliarPendientesAnfeca extends Command
{
    protected $signature = 'anfeca:conciliar-pendientes {--aplicar : Escribe los cambios (sin esta opción solo se simula)}';
    protected $description = 'Concilia evidencia privada pendiente (simulación por omisión; no borra ni toca PostgreSQL)';

    public function handle(ProcedenciaCertificados $procedencia, CorreccionCertificados $correcciones): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $this->info($aplicar ? 'MODO APLICAR' : 'MODO SIMULACIÓN (use --aplicar para escribir)');
        $this->line('Procedencia de antecedentes: '.json_encode($procedencia->conciliarPendientes($aplicar)));
        $this->line('Auditoría de correcciones: '.json_encode($correcciones->conciliarPendientes($aplicar)));

        return self::SUCCESS;
    }
}
