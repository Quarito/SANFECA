<?php
// ANFECA · C5 · Recepción documental física (documentos 6 y 7; estado Completado) en el expediente. HTTP real contra
// PostgreSQL de LABORATORIO con datos ficticios. Prerrequisito: solicitantes ficticios del laboratorio con solicitud enviada.
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
function je($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-96s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 150)); };
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$nac = $u('nacional');

// FIXTURE DE LABORATORIO: el catálogo institucional (documentos 6/7 y estado 9 «Completado») no existe en la base de laboratorio.
// La aplicación no lo crea; aquí se reproduce SOLO en la copia de laboratorio, desplazando los documentos de laboratorio 6/7.
if (!DB::table('documento')->where('docu_id_documento', 6)->where('docu_descripcion', 'Fotografías físicas')->exists()) {
    foreach ([6 => 106, 7 => 107] as $viejo => $nuevo) {
        $fila = (array) DB::table('documento')->where('docu_id_documento', $viejo)->first();
        DB::table('documento')->insert(['docu_id_documento' => $nuevo] + $fila);
        DB::table('solicitud_documento')->where('socu_id_documento', $viejo)->update(['socu_id_documento' => $nuevo]);
        DB::table('documento')->where('docu_id_documento', $viejo)->delete();
    }
    DB::table('documento')->insert([['docu_id_documento' => 6, 'docu_descripcion' => 'Fotografías físicas', 'docu_estatus' => 'ACT'], ['docu_id_documento' => 7, 'docu_descripcion' => 'Comprobante de pago original', 'docu_estatus' => 'ACT']]);
}
if (!DB::table('c_estado_solicitud')->where('ceso_id_c_estado_solicitud', 9)->exists()) {
    DB::table('c_estado_solicitud')->insert(['ceso_id_c_estado_solicitud' => 9, 'ceso_estado_solicitud' => 'Completado']);
}
$sid = fn (string $c) => (int) DB::table('solicitud as s')->join('usuario as x', 'x.usua_id_persona', '=', 's.soli_id_persona')->where('x.usua_nombre', "$c@lab.invalid")->value('s.soli_id_solicitud');
$s1 = $sid('cedA_flujo_rf'); $s2 = $sid('cedA_flujo_pv');
$ev = fn (int $s, string $sig) => DB::table('estado_solicitud')->where('esso_id_solicitud', $s)->where('esso_siglas', $sig)->count();
$docs = fn (int $s) => DB::table('solicitud_documento')->where('socu_id_solicitud', $s)->whereIn('socu_id_documento', [6, 7])->count();
$est = fn (int $s) => DB::table('estado_solicitud_documento as e')->join('solicitud_documento as d', 'd.socu_id_documentacion', '=', 'e.esdo_id_documentacion')->where('d.socu_id_solicitud', $s)->whereIn('d.socu_id_documento', [6, 7])->count();
$evalu = fn () => DB::table('evaluacion')->count();
$ver('C5-100', 'Prerrequisitos: dos solicitudes enviadas sin recepción previa', $s1 > 0 && $s2 > 0 && $ev($s1, 'EN') === 1 && $ev($s1, 'CO') === 0 && $docs($s1) === 0);
$ev0 = $evalu();

$g = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$s1");
$ver('C5-101', 'Expediente: dos tarjetas compactas (Fotografías físicas y Comprobante de pago original) pendientes y formulario', $g['estado'] === 200 && substr_count($g['cuerpo'], '&quot;descripcion&quot;:&quot;') === 2
    && str_contains($g['cuerpo'], 'Fotografías físicas') && str_contains($g['cuerpo'], 'Comprobante de pago original') && str_contains($g['cuerpo'], 'puedeConfirmar&quot;:true'));
$url = "/coordinacion/solicitudes/$s1/recepcion";
$ver('C5-102', 'Sin confirmar ambos documentos: rechazado y sin registros', !empty(arnes_llamar($nac, 'POST', $url, ['fotografias' => '1'])['errores']) && $docs($s1) === 0 && $ev($s1, 'CO') === 0);
$ver('C5-103', 'Observación de más de 220 caracteres: rechazada', !empty(arnes_llamar($nac, 'POST', $url, ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1', 'observacion' => str_repeat('x', 221)])['errores']) && $docs($s1) === 0);
$p = arnes_llamar($nac, 'POST', $url, ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1', 'observacion' => 'Entrega en ventanilla']);
$ver('C5-104', 'Confirmación válida: 302, estado Completado (ID 9) y documentos 6 y 7 entregados', $p['estado'] === 302 && $ev($s1, 'CO') === 1 && $docs($s1) === 2 && $est($s1) === 2
    && (int) DB::table('estado_solicitud')->where('esso_id_solicitud', $s1)->where('esso_siglas', 'CO')->value('esso_id_c_estado_solicitud') === 9, je($p['errores']));
$ver('C5-105', 'Estado documental «Entregado» (1) con nota y sin evaluación creada', DB::table('estado_solicitud_documento')->whereIn('esdo_id_documentacion', DB::table('solicitud_documento')->where('socu_id_solicitud', $s1)->whereIn('socu_id_documento', [6, 7])->pluck('socu_id_documentacion'))->where('esdo_id_estado_documento', 1)->where('esdo_observacion', 'like', 'Recepción física confirmada.%Entrega en ventanilla')->count() === 2 && $evalu() === $ev0);
arnes_llamar($nac, 'POST', $url, ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$ver('C5-106', 'Idempotente: repetir no duplica documentos, estados ni evento', $ev($s1, 'CO') === 1 && $docs($s1) === 2 && $est($s1) === 2);
$g107 = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$s1");
$ver('C5-107', 'Expediente: recepción completada (props Vue) y ya no se ofrece la confirmación', $g107['estado'] === 200 && str_contains($g107['cuerpo'], 'completada&quot;:true') && str_contains($g107['cuerpo'], 'puedeConfirmar&quot;:false'), 'completada='.(int) str_contains($g107['cuerpo'], 'completada&quot;:true').' puede='.(int) str_contains($g107['cuerpo'], 'puedeConfirmar&quot;:false'));

echo "== Autorización y consistencia\n";
$ver('C5-108', 'Solicitante no accede', !in_array(arnes_llamar($u('cedA_flujo_pv'), 'POST', "/coordinacion/solicitudes/$s2/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1'])['estado'], [200, 302], true) || $ev($s2, 'CO') === 0);
$ver('C5-109', 'Anónimo redirigido al inicio de sesión', arnes_llamar(null, 'POST', "/coordinacion/solicitudes/$s2/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1'])['estado'] === 302 && $ev($s2, 'CO') === 0);
DB::table('documento')->where('docu_id_documento', 6)->update(['docu_descripcion' => 'Fotografías (alterado)']);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$s2/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$ver('C5-110', 'Catálogo documental inconsistente: conflicto recuperable (redirección con mensaje) y sin cambios', $p['estado'] === 302 && !empty($p['flash']['coordinacion_conflicto']['mensaje']) && $ev($s2, 'CO') === 0 && $docs($s2) === 0, 'HTTP '.$p['estado'].' '.$p['excepcion'].' CO='.$ev($s2, 'CO').' docs='.$docs($s2));
DB::table('documento')->where('docu_id_documento', 6)->update(['docu_descripcion' => 'Fotografías físicas']);
$borr = (int) DB::table('solicitud as s')->join('estado_solicitud as e', 'e.esso_id_solicitud', '=', 's.soli_id_solicitud')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as x')->whereColumn('x.esso_id_solicitud', 's.soli_id_solicitud')->where('x.esso_siglas', 'EN'))->value('s.soli_id_solicitud');
if ($borr) {
    $pb = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$borr/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
    $ver('C5-111', 'Solicitud no enviada: conflicto recuperable (redirección con mensaje) y sin cambios', $pb['estado'] === 302 && !empty($pb['flash']['coordinacion_conflicto']['mensaje']) && $ev($borr, 'CO') === 0, 'HTTP '.$pb['estado'].' '.$pb['excepcion']);
}

echo "== Concurrencia\n";
$cmd = fn () => 'APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/concurrencia_recepcion.php '.$s2.' 2>&1';
$pa = popen($cmd(), 'r'); $pb = popen($cmd(), 'r'); $sa = stream_get_contents($pa); $sb = stream_get_contents($pb); pclose($pa); pclose($pb);
$ver('C5-112', 'Dos confirmaciones simultáneas: un solo evento, un documento por tipo, un estado por documento', $ev($s2, 'CO') === 1 && $docs($s2) === 2 && $est($s2) === 2, trim($sa.$sb));
$ver('C5-113', 'Sin evaluaciones creadas en ningún momento', $evalu() === $ev0);
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
