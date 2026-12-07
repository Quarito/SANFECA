<?php

namespace App\Console\Commands;

use App\Services\Anfeca\TransferenciaTransparente;
use Illuminate\Console\Command;

/**
 * Reintento seguro de las transferencias automáticas de antecedentes que quedaron pendientes por una causa técnica.
 * Idempotente; no modifica historico_certificado ni la estructura; solo transfiere folios de titulares autorizados.
 */
final class ReintentarTransferenciasAnfeca extends Command
{
    protected $signature = 'anfeca:reintentar-transferencias {--simular : Solo cuenta los pendientes; no escribe}';
    protected $description = 'Reintenta de forma segura las transferencias automáticas de antecedentes pendientes';

    public function handle(TransferenciaTransparente $transferencia): int
    {
        $simular = (bool) $this->option('simular');
        $this->info($simular ? 'MODO SIMULACIÓN' : 'REINTENTANDO PENDIENTES');
        $this->line(json_encode($transferencia->reintentarPendientes(!$simular)));

        return self::SUCCESS;
    }
}
