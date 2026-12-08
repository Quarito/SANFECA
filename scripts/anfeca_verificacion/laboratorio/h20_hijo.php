<?php
// ANFECA · H-20 · Proceso hijo de las pruebas de fallos (solo laboratorio): ejecuta UNA operación sobre EtapasSolicitud y
// termina (o se interrumpe con kill -9) en el punto indicado.  Uso: php h20_hijo.php <modo> <solicitud> <etapa>
use App\Services\Anfeca\EtapasSolicitud;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
[$_, $modo, $solicitud, $etapa] = $argv; $solicitud = (int) $solicitud;
$e = app(EtapasSolicitud::class);
$matar = fn () => posix_kill(getmypid(), 9);   // equivale a la muerte del proceso PHP-FPM / corte
switch ($modo) {
    case 'normal':
        DB::transaction(fn () => $e->registrar($solicitud, $etapa)); echo "ok\n"; break;
    case 'concurrente':
        usleep(random_int(0, 40000)); DB::transaction(fn () => $e->registrar($solicitud, $etapa)); echo "ok\n"; break;
    case 'rollback':
        try { DB::transaction(function () use ($e, $solicitud, $etapa) { $e->registrar($solicitud, $etapa); throw new RuntimeException('fallo de negocio'); }); } catch (RuntimeException) { echo "revertido\n"; } break;
    case 'crash_antes':   // el proceso muere con la transacción abierta y la evidencia pendiente ya escrita
        DB::beginTransaction(); $e->registrar($solicitud, $etapa); $matar(); break;
    case 'crash_despues': // COMMIT real en PostgreSQL y muerte ANTES de confirmar el JSON
        DB::beginTransaction(); $e->registrar($solicitud, $etapa); DB::statement('COMMIT'); $matar(); break;
    case 'confirmacion_falla': // commit correcto, pero la confirmación del JSON no puede escribirse (bloqueo no disponible)
        DB::beginTransaction(); $e->registrar($solicitud, $etapa);
        $lock = app(App\Services\Anfeca\AlmacenPrivado::class)->ruta("etapas/s{$solicitud}.json").'.lock';
        @unlink($lock); mkdir($lock);   // un directorio en lugar del archivo de bloqueo: fopen falla
        DB::commit(); echo "commit\n"; break;
    case 'abierta':      // transacción abierta (no resuelta) durante unos segundos y después rollback
        DB::beginTransaction(); $e->registrar($solicitud, $etapa); sleep(6); DB::rollBack(); echo "abierta-revertida\n"; break;
    default: fwrite(STDERR, "modo desconocido\n"); exit(2);
}
