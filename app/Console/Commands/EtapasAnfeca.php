<?php

namespace App\Console\Commands;

use App\Services\Anfeca\EtapasSolicitud;
use Illuminate\Console\Command;

/**
 * H-20 · Operación de la evidencia JSON de etapas (RF, FA, DP, CA). No crea ni altera estructuras.
 *   recuperar          resuelve evidencias pendientes por el testigo de commit de PostgreSQL (--simular: solo cuenta).
 *   tras-restauracion  marca como «ambigua» toda evidencia pendiente (ejecutar tras restaurar una copia de seguridad).
 *   diagnosticar       solo lectura: almacenamiento, permisos, integridad y pérdida probable (código de salida 1 si hay problemas graves).
 *   exportar-eventos   REVERSIÓN: escribe en ESTADO_SOLICITUD (IDs 1-6) las etapas solo-JSON con su fecha original (--aplicar).
 */
class EtapasAnfeca extends Command
{
    protected $signature = 'anfeca:etapas {accion : recuperar|tras-restauracion|exportar-eventos|diagnosticar|ubicaciones} {--simular : No escribe nada} {--aplicar : Aplica exportar-eventos}';

    protected $description = 'Recupera, verifica o exporta la evidencia JSON de etapas de solicitud (H-20).';

    public function handle(EtapasSolicitud $etapas): int
    {
        switch ($this->argument('accion')) {
            case 'recuperar':
                $r = $etapas->recuperar(!$this->option('simular'));
                break;
            case 'tras-restauracion':
                $r = ['pendientes_marcadas_ambiguas' => $etapas->marcarPendientesAmbiguas(!$this->option('simular'))];
                break;
            case 'exportar-eventos':
                $r = $etapas->exportarAEventos((bool) $this->option('aplicar'));
                break;
            case 'ubicaciones':   // rutas de los datos PERSISTENTES que una actualización no debe tocar (para scripts de respaldo/validación)
                $disco = config('filesystems.disks.'.config('anfeca_8088.disco').'.root');
                $this->line(json_encode([
                    'almacen_privado' => (string) config('anfeca_8088.almacen_privado'),
                    'documentos' => $disco ? (string) $disco : null,
                    // Acuses y correccion_pendiente.json: RUTA FIJA (no sigue ANFECA_ALMACEN_PRIVADO; DT-002 #7/#8). Solo se informa; no se modifica.
                    'acuses' => storage_path('app/private/anfeca/acuses'),
                ], JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            case 'diagnosticar':
                $r = $etapas->diagnosticar();
                $this->line(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

                return $r['graves'] === [] ? self::SUCCESS : self::FAILURE;
            default:
                $this->error('Acción no válida.');

                return self::FAILURE;
        }
        $this->line(json_encode($r, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
