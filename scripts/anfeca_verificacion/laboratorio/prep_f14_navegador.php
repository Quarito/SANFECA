<?php
// ANFECA · Fase 17.1 final · Prepara los DATOS DE LABORATORIO que la prueba de navegador de Coordinación F14 necesita (no existen en el modelo institucional): catálogo documental 6/7, estado 9
// «Completado», un expediente EVALUABLE (recepción física registrada) y otro COMPLETADO (evaluación registrada). Mismos fixtures que pruebas_f14_evaluaciones.php. Solo laboratorio, datos ficticios.
use App\Models\Cuenta;
use App\Services\Coordinacion\EvaluacionNumerica;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
if (!DB::table('documento')->where('docu_id_documento', 6)->where('docu_descripcion', 'Fotografías físicas')->exists()) {
    foreach ([6 => 106, 7 => 107] as $viejo => $nuevo) {
        $fila = (array) DB::table('documento')->where('docu_id_documento', $viejo)->first();
        DB::table('documento')->insert(['docu_id_documento' => $nuevo] + $fila);
        DB::table('solicitud_documento')->where('socu_id_documento', $viejo)->update(['socu_id_documento' => $nuevo]);
        DB::table('documento')->where('docu_id_documento', $viejo)->delete();
    }
    DB::table('documento')->insert([['docu_id_documento' => 6, 'docu_descripcion' => 'Fotografías físicas', 'docu_estatus' => 'ACT'], ['docu_id_documento' => 7, 'docu_descripcion' => 'Comprobante de pago original', 'docu_estatus' => 'ACT']]);
}
if (!DB::table('c_estado_solicitud')->where('ceso_id_c_estado_solicitud', 9)->exists()) { DB::table('c_estado_solicitud')->insert(['ceso_id_c_estado_solicitud' => 9, 'ceso_estado_solicitud' => 'Completado']); }
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$sid = fn (string $c) => (int) DB::table('solicitud as s')->join('usuario as x', 'x.usua_id_persona', '=', 's.soli_id_persona')->where('x.usua_nombre', "$c@lab.invalid")->value('s.soli_id_solicitud');
$s1 = $sid('cedA_flujo_rf'); $s2 = $sid('cedA_flujo_pv');
DB::table('solicitud')->where('soli_id_solicitud', $s2)->update(['soli_numero_certificado' => null]);
foreach ([$s1, $s2] as $s) { $r = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$s/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']); echo "recepcion $s: {$r['estado']}\n"; }
$ev = app(EvaluacionNumerica::class)->registrar($nac, $s2, 1999);
echo 'evaluable='.$s1.' completado='.$s2.' evaluacion='.json_encode($ev['resultado'] ?? $ev)."\n";
