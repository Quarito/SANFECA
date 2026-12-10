<?php
// ANFECA · Fase 18.1 · Fixture de laboratorio de la prueba de actualización (idéntico al de las suites de Evaluaciones): catálogo documental 6/7, estado 9 y trámite inicial. Solo laboratorio.
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { exit(1); }
if (!DB::table('documento')->where('docu_id_documento', 6)->where('docu_descripcion', 'Fotografías físicas')->exists()) {
    foreach ([6 => 106, 7 => 107] as $viejo => $nuevo) { $fila = (array) DB::table('documento')->where('docu_id_documento', $viejo)->first(); DB::table('documento')->insert(['docu_id_documento' => $nuevo] + $fila); DB::table('solicitud_documento')->where('socu_id_documento', $viejo)->update(['socu_id_documento' => $nuevo]); DB::table('documento')->where('docu_id_documento', $viejo)->delete(); }
    DB::table('documento')->insert([['docu_id_documento' => 6, 'docu_descripcion' => 'Fotografías físicas', 'docu_estatus' => 'ACT'], ['docu_id_documento' => 7, 'docu_descripcion' => 'Comprobante de pago original', 'docu_estatus' => 'ACT']]);
}
if (!DB::table('c_estado_solicitud')->where('ceso_id_c_estado_solicitud', 9)->exists()) { DB::table('c_estado_solicitud')->insert(['ceso_id_c_estado_solicitud' => 9, 'ceso_estado_solicitud' => 'Completado']); }
$pv = (int) DB::table('solicitud as s')->join('usuario as x', 'x.usua_id_persona', '=', 's.soli_id_persona')->where('x.usua_nombre', 'cedA_flujo_pv@lab.invalid')->value('s.soli_id_solicitud');
DB::table('solicitud')->where('soli_id_solicitud', $pv)->update(['soli_numero_certificado' => null]);
foreach (['nacional@lab.invalid', 'coord@lab.invalid'] as $c) { DB::table('usuario')->where('usua_nombre', $c)->update(['usua_contrasenia' => Illuminate\Support\Facades\Hash::make('LabUI#2026')]); }
echo $pv."\n";
