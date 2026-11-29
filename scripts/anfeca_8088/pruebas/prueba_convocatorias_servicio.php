<?php
/**
 * ANFECA · OBS-027. Pruebas del servicio Convocatorias a nivel PHP sobre una base de PRUEBA, dentro de una transacción
 * que se REVIERTE (ninguna fila queda modificada). Escenarios que no conviene simular por HTTP: varias convocatorias
 * vigentes aplicables, ausencia total de filas, restricciones NOT NULL de las fechas y cambio de día por zona horaria.
 * Uso: php prueba_convocatorias_servicio.php <copia de ANFECA>
 */
[$_, $dir] = $argv + [null, null];
require $dir.'/vendor/autoload.php';
$app = require $dir.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\Anfeca\Convocatorias;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

$base = DB::selectOne('select current_database() as b')->b;
if ($base === 'certificacion_anfeca' || str_starts_with($base, 'bd_') || str_ends_with($base, '_8090')) {
    fwrite(STDERR, "DETENIDO: use una base de PRUEBA desechable, no {$base}.\n");
    exit(1);
}
$ok = $total = 0;
$prueba = function (string $n, bool $r, string $d = '') use (&$ok, &$total) {
    $total++; $ok += $r ? 1 : 0;
    echo ($r ? 'APROBADA ' : 'FALLIDA  ').$n.($d !== '' && !$r ? " — {$d}" : '')."\n";
};
$mensaje = function (callable $f) {
    try { $f(); return null; } catch (ValidationException $e) { return collect($e->errors())->flatten()->first(); }
};
$nuevo = fn () => new Convocatorias();

$nulos = DB::table('information_schema.columns')->where('table_name', 'convocatoria')
    ->whereIn('column_name', ['conv_fecha_inicio_registro', 'conv_fecha_fin_registro'])->pluck('is_nullable')->unique()->all();
$prueba('Fechas de registro NOT NULL en el modelo físico (no existe vigencia por NULL)', $nulos === ['NO'], implode(',', $nulos));

Carbon::setTestNow(Carbon::parse('2026-11-29 03:30:00', 'UTC'));
$prueba('Fecha institucional: 03:30 UTC del 29 corresponde al 28 en America/Mexico_City', $nuevo()->hoy() === '2026-11-28', $nuevo()->hoy());
Carbon::setTestNow();

DB::beginTransaction();
try {
    // Fechas comunicadas por la institución reproducidas únicamente en la base de prueba.
    DB::table('convocatoria')->whereIn('conv_id_convocatoria', [1, 2, 3])->update([
        'conv_fecha_inicio_registro' => '2026-11-30',
        'conv_fecha_fin_registro' => '2027-02-26',
        'conv_anio' => 2027,
    ]);
    foreach ([
        ['2026-11-30 05:59:59', false, 'Un segundo antes de apertura'],
        ['2026-11-30 06:00:00', true, 'Apertura a medianoche'],
        ['2027-02-27 05:59:59', true, 'Último segundo de cierre'],
        ['2027-02-27 06:00:00', false, 'Primer segundo después del cierre'],
    ] as [$utc, $vigente, $caso]) {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $reglas = $nuevo();
        $prueba("OBS-033 {$caso} en Ciudad de México", $reglas->registroAbierto(1) === $vigente
            && $reglas->registroAbierto(2) === $vigente && $reglas->registroAbierto(3) === $vigente);
    }
    Carbon::setTestNow();

    $hoy = $nuevo()->hoy();
    DB::table('convocatoria')->whereIn('conv_id_convocatoria', [1, 2, 3])->update([
        'conv_fecha_inicio_registro' => Carbon::parse($hoy)->subDays(5)->toDateString(), 'conv_fecha_fin_registro' => Carbon::parse($hoy)->addDays(5)->toDateString()]);
    $prueba('Con la 1 vigente, primera vez PTC se asigna a la convocatoria 1', $nuevo()->aplicable('ANFECA', 1, false) === 1);

    // Varias convocatorias vigentes para la misma combinación: se rechaza (no se elige una arbitrariamente).
    $fila = (array) DB::table('convocatoria')->where('conv_id_convocatoria', 1)->first();
    unset($fila['conv_id_convocatoria']);
    $fila['conv_nombre'] = 'Convocatoria ficticia duplicada';
    $extra = DB::table('convocatoria')->insertGetId($fila, 'conv_id_convocatoria');
    config(['anfeca_8088.convocatorias_reglas.'.$extra => ['certificacion' => 'ANFECA', 'tramites' => ['inicial'], 'tipos_personal' => [1, 2]]]);
    $prueba('Dos convocatorias vigentes aplicables: rechazo por ambigüedad', $mensaje(fn () => $nuevo()->aplicable('ANFECA', 1, false)) === Convocatorias::AMBIGUA);
    config(['anfeca_8088.convocatorias_reglas.'.$extra => null]);
    $prueba('Una convocatoria vigente SIN regla autorizada no se ofrece ni provoca ambigüedad', $nuevo()->aplicable('ANFECA', 1, false) === 1
        && collect($nuevo()->todas())->firstWhere('id', $extra)->situacion === 'sin_regla');

    // Certificación registrada en la base que contradice la regla: inconsistente.
    $cert = DB::table('certificacion')->insertGetId(['certi_nombre' => 'CACECA'], 'certi_id_certificacion');
    DB::table('convocatoria')->where('conv_id_convocatoria', 3)->update(['conv_id_certificacion' => $cert]);
    $prueba('Certificación de la base (CACECA) contraria a la regla (ANFECA): convocatoria inconsistente, no se ofrece',
        collect($nuevo()->todas())->firstWhere('id', 3)->situacion === 'inconsistente');

    // Ausencia total de convocatorias.
    DB::table('solicitud')->update(['soli_id_convocatoria' => null]);
    DB::table('convocatoria')->delete();
    $estado = $nuevo()->estadoPantalla();
    $prueba('Sin ninguna fila en convocatoria: no se puede iniciar y el mensaje es el institucional',
        $estado['puede_iniciar'] === false && $estado['mensaje'] === Convocatorias::SIN_CONVOCATORIA && $estado['certificaciones'] === []);
    $prueba('Sin convocatorias, iniciar un trámite lanza el mensaje institucional', $mensaje(fn () => $nuevo()->aplicable('ANFECA', 1, false)) === Convocatorias::SIN_CONVOCATORIA);
} finally {
    DB::rollBack();
}
$prueba('La base de prueba queda intacta (transacción revertida)', DB::table('convocatoria')->count() === 3
    && DB::table('certificacion')->where('certi_nombre', 'CACECA')->doesntExist());
echo "Resultado: {$ok}/{$total} verificaciones aprobadas.\n";
exit($ok === $total ? 0 : 1);
