<?php
// ANFECA · H-20 · ACEPTACIÓN sobre HTTP y PostgreSQL REALES (laboratorio, datos sintéticos). Prerrequisito: haber ejecutado
// pruebas_cedula_profesional.php con ANFECA_ETAPAS_JSON=true (crea y envía por el flujo HTTP real cedA_flujo_pv y cedA_flujo_rf).
use App\Models\Cuenta;
use App\Services\Anfeca\EtapasSolicitud;
use App\Services\Anfeca\Tramites;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-9s | %-104s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$px = getenv('H20_PREFIJO') ?: 'cedB';   // prefijo de la corrida de la suite de cédula (cedB = sin posgrado declarado)
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail(); $nac = $u('nacional'); $json = ['Accept' => 'application/json'];
$sid = fn (string $c) => (int) DB::table('solicitud as s')->join('usuario as x', 'x.usua_id_persona', '=', 's.soli_id_persona')->where('x.usua_nombre', "$c@lab.invalid")->value('s.soli_id_solicitud');
$ruta = rtrim((string) config('anfeca_8088.almacen_privado'), '/'); $e = app(EtapasSolicitud::class);
$pv = $sid($px.'_flujo_pv'); $rf = $sid($px.'_flujo_rf');
$evt = fn (int $s, string $sig) => DB::table('estado_solicitud')->where('esso_id_solicitud', $s)->where('esso_siglas', $sig)->first();
$arch = fn (int $s) => is_file("$ruta/etapas/s$s.json") ? json_decode(file_get_contents("$ruta/etapas/s$s.json"), true) : null;

echo "== Estados generales 7/8/9 y etapas JSON en el flujo HTTP real\n";
$ver('H20-A00', 'Prerrequisito: persistencia JSON activa y dos solicitudes enviadas por el flujo real', EtapasSolicitud::activa() && $pv > 0 && $rf > 0 && $evt($pv, 'EN') !== null);
$ver('H20-A01', 'Nueva solicitud: el evento BO se registró con el estado 7 «En borrador»', (int) $evt($pv, 'BO')->esso_id_c_estado_solicitud === 7 && $evt($pv, 'BO')->esso_descripcion === 'En borrador' && (int) $evt($rf, 'BO')->esso_id_c_estado_solicitud === 7);
$ver('H20-A02', 'Envío: el evento EN se registró con el estado 8 «Enviado»', (int) $evt($pv, 'EN')->esso_id_c_estado_solicitud === 8 && $evt($pv, 'EN')->esso_descripcion === 'Enviado');
$ver('H20-A03', 'Las etapas FA, DP y CA NO generaron filas en ESTADO_SOLICITUD (ni con IDs 1-6)', collect(['FA', 'DP', 'CA'])->every(fn ($x) => $evt($pv, $x) === null && $evt($rf, $x) === null));
$a = $arch($rf);
// RF del refrendo lo registra el helper de la suite de cédula como evento HISTÓRICO (fixture); la etapa RF por la ruta real se prueba en H20-A26.
$ver('H20-A04', 'Refrendo: FA, DP y CA constan como evidencia JSON confirmada con fecha y hora; RF se reconoce (histórica)', $a !== null && collect(['FA', 'DP', 'CA'])->every(fn ($x) => ($a['etapas'][$x]['estado'] ?? '') === 'confirmada' && !empty($a['etapas'][$x]['fecha'])) && $e->tiene($rf, 'RF'), implode(',', array_keys($a['etapas'] ?? [])));
$ap = $arch($pv);
$ver('H20-A05', 'Primera vez: FA, DP y CA confirmadas; RF no aplica y no existe', $ap !== null && collect(['FA', 'DP', 'CA'])->every(fn ($x) => ($ap['etapas'][$x]['estado'] ?? '') === 'confirmada') && !isset($ap['etapas']['RF']));
$cron = collect(['FA', 'DP', 'CA'])->map(fn ($x) => $ap['etapas'][$x]['fecha'].' '.$ap['etapas'][$x]['hora'])->all();
$ver('H20-A06', 'Fechas y horas conservadas en orden cronológico del flujo (FA ≤ DP ≤ CA ≤ EN)', $cron === collect($cron)->sort()->values()->all() && end($cron) <= $evt($pv, 'EN')->esso_fecha.' '.$evt($pv, 'EN')->esso_hora, implode(' | ', $cron));
$ver('H20-A07', 'Sin datos personales en la evidencia (solo ids y metadatos)', !preg_match('/curp|rfc|@|nombre|apellido|cedula/i', json_encode([$a, $ap])));

echo "== Cierre y reapertura de sesión / reinicio del proceso\n";
$r = arnes_llamar($u($px.'_flujo_pv'), 'GET', '/registro/formacion-academica');
$ver('H20-A08', 'Tras cerrar y reabrir (aplicación nueva por petición), la formación sigue autorizada y bloqueada', $r['estado'] === 200 && str_contains($r['cuerpo'], 'data-formacion-bloqueada="true"'), (string) $r['estado']);
$sal = []; exec('APP_ENV=testing ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php -r \'require "scripts/anfeca_verificacion/laboratorio/arnes_http.php"; arnes_arrancar(); $t=app(App\Services\Anfeca\Tramites::class); echo json_encode([$t->tieneEvento('.$pv.',"FA"), $t->tieneEvento('.$pv.',"CA"), (string)$t->momentoEvento('.$pv.',"FA")]);\' 2>/dev/null', $sal);
$ver('H20-A09', 'Un proceso PHP nuevo (reinicio de PHP-FPM) reconoce FA y CA y conserva la fecha original', str_starts_with($sal[0] ?? '', '[true,true,'), $sal[0] ?? '');
$ac = arnes_llamar($u($px.'_flujo_pv'), 'GET', "/registro/acuse/$pv");
$ver('H20-A10', 'El acuse se genera y descarga (PDF) con el compromiso proveniente de la evidencia JSON', $ac['estado'] === 200 && str_starts_with($ac['cuerpo'], '%PDF-'), (string) $ac['estado']);

echo "== Coordinación y seguimiento\n";
$g = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$pv");
$ver('H20-A11', 'El expediente muestra el compromiso aceptado (etapa CA desde JSON) y estado «Enviada»', $g['estado'] === 200 && str_contains($g['cuerpo'], 'Aceptado'), (string) $g['estado']);
$uid = (int) DB::table('usuario')->where('usua_nombre', $px.'_flujo_pv@lab.invalid')->value('usua_id_usuario');
$sj = json_decode(arnes_llamar($nac, 'GET', "/coordinacion/seguimiento/$uid/json", [], [], $json)['cuerpo'], true) ?: [];
$ver('H20-A12', 'Seguimiento: las 11 etapas se leen de JSON/PG, avance de captura completo y estado general «Enviada» (no se confunden)', ($sj['estado_administrativo'] ?? '') === 'Enviada' && ($sj['etapas']['formacion_academica'] ?? '') === 'completada'
    && ($sj['etapas']['documentos_probatorios'] ?? '') === 'completada' && ($sj['etapas']['aceptacion_compromiso'] ?? '') === 'completada' && ($sj['etapas']['envio_definitivo'] ?? '') === 'completada' && count($sj['etapas'] ?? []) === 11, json_encode($sj));

echo "== Recepción integral → estado 9 (integridad electrónica y física) y evaluación\n";
// FIXTURE DE LABORATORIO: catálogo institucional documental 6/7 (idéntico al de C5-recepción).
if (!DB::table('documento')->where('docu_id_documento', 6)->where('docu_descripcion', 'Fotografías físicas')->exists()) {
    foreach ([6 => 106, 7 => 107] as $viejo => $nuevo) { $fila = (array) DB::table('documento')->where('docu_id_documento', $viejo)->first(); DB::table('documento')->insert(['docu_id_documento' => $nuevo] + $fila); DB::table('solicitud_documento')->where('socu_id_documento', $viejo)->update(['socu_id_documento' => $nuevo]); DB::table('documento')->where('docu_id_documento', $viejo)->delete(); }
    DB::table('documento')->insert([['docu_id_documento' => 6, 'docu_descripcion' => 'Fotografías físicas', 'docu_estatus' => 'ACT'], ['docu_id_documento' => 7, 'docu_descripcion' => 'Comprobante de pago original', 'docu_estatus' => 'ACT']]);
}
App\Services\Anfeca\Catalogo::olvidar();   // el fixture cambió los IDs documentales: se descarta la memoria del catálogo del proceso
$disco = app(App\Services\Anfeca\DocumentosPdm::class)->disco();
$modelo = $e ? app(Tramites::class)->porId($pv) : null; $docs = app(App\Services\Coordinacion\DocumentosAplicables::class);
$campo = collect(array_keys(App\Services\Coordinacion\DocumentosAplicables::DOCUMENTOS))->first(fn ($c) => $docs->aplica($modelo, $c) && $docs->ruta($modelo, $c) !== null);
$rutaDoc = $docs->ruta($modelo, $campo); $contenido = $disco->get($rutaDoc);
$disco->delete($rutaDoc);   // simula un documento electrónico perdido
$ver('H20-A13', 'Con un documento electrónico ausente la integridad es incompleta', !$docs->integridadElectronica($pv)['completa']);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$ver('H20-A14', 'Recepción física guardada pero SIN estado 9: documentación electrónica incompleta', $evt($pv, 'CO') === null && DB::table('solicitud_documento')->where('socu_id_solicitud', $pv)->whereIn('socu_id_documento', [6, 7])->count() === 2, 'HTTP '.$p['estado']);
$ver('H20-A15', 'Estado general sigue «Enviado» (8) y la solicitud NO es elegible para evaluación', app(Tramites::class)->estadoGeneral($pv)['id'] === 8
    && ($pe = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$pv", ['puntuacion' => '2500', 'confirmacion' => '1'], [], $json))['estado'] === 409 && DB::table('evaluacion')->where('eval_id_solicitud', $pv)->doesntExist());
$disco->put($rutaDoc, $contenido);   // se restituye el documento
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$ver('H20-A16', 'Con integridad electrónica y recepción física completas se registra CO con el estado 9 «Completado»', (int) ($evt($pv, 'CO')->esso_id_c_estado_solicitud ?? 0) === 9 && app(Tramites::class)->estadoGeneral($pv)['id'] === 9, 'HTTP '.$p['estado'].' '.json_encode($p['flash']['coordinacion_conflicto'] ?? $p['flash']['recepcion_correcta'] ?? null).' integ='.json_encode($docs->integridadElectronica($pv)).' eg='.json_encode(app(Tramites::class)->estadoGeneral($pv)));
require_once getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php';
$conEv = function (int $s, array $d) use ($nac, $json) { $f = lab_xlsx(sys_get_temp_dir()."/h20ev_{$s}_".bin2hex(random_bytes(3)).'.xlsx', [['Folio', 'P'], [$s, mt_rand(1, 99999)]]); $r = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$s/evidencia", [], ['excel' => new Illuminate\Http\UploadedFile($f, 'e.xlsx', null, null, true)], $json); @unlink($f); return arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$s", $d + ['evidencia' => json_decode($r['cuerpo'], true)['evidencia']['token'] ?? null], [], $json); };
$p0 = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$pv", ['confirmacion' => '1'], [], $json);
$ver('H20-A17', 'Primera vez: la puntuación es obligatoria (422 sin valor)', $p0['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $pv)->doesntExist(), (string) $p0['estado']);
$p1 = $conEv($pv, ['puntuacion' => '2100', 'confirmacion' => '1']);
$ver('H20-A18', 'Completada y completa: la evaluación se habilita y persiste con puntuación', $p1['estado'] === 200 && (int) DB::table('evaluacion')->where('eval_id_solicitud', $pv)->value('eval_puntuacion') === 2100, (string) $p1['estado']);

$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$rf/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$pn = $conEv($rf, ['puntuacion' => '1000', 'confirmacion' => '1']);
$ver('H20-A19', 'Refrendo normal: puntuación obligatoria y se guarda', $pn['estado'] === 200 && (int) DB::table('evaluacion')->where('eval_id_solicitud', $rf)->value('eval_puntuacion') === 1000, 'HTTP '.$pn['estado']);

echo "== Refrendo por artículo 13/14: evaluación SIN puntuación (NULL)\n";
$orig = (array) DB::table('solicitud')->where('soli_id_solicitud', $rf)->first(['soli_art13', 'soli_art14', 'soli_id_articulo']);
$art = (int) DB::table('articulo_subindice')->where('arce_subindice', '14.2')->value('arce_id_articulo');
DB::table('evaluacion')->where('eval_id_solicitud', $rf)->delete();   // FIXTURE de laboratorio: se reutiliza el expediente como refrendo por artículo
DB::table('solicitud')->where('soli_id_solicitud', $rf)->update(['soli_art14' => true, 'soli_art13' => false, 'soli_id_articulo' => $art]);
$mod = app(Tramites::class)->porId($rf);
$ver('H20-A20', 'El modelo reconoce el refrendo por artículo y NO exige puntuación', !App\Services\Coordinacion\EvaluacionNumerica::requierePuntuacion($mod) && App\Services\Anfeca\RequisitosArticulo::inciso($mod) === '14.2');
$docsArt = $docs->integridadElectronica($rf);
if (!$docsArt['completa']) {   // se cargan los documentos del inciso con el MISMO servicio de la aplicación (DocumentosPdm::guardar)
    foreach ($docsArt['pendientes'] as $campo2) {
        if ($campo2 === 'link') { continue; }
        $tmp = sys_get_temp_dir().'/h20_'.$campo2.'.pdf'; file_put_contents($tmp, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        DB::transaction(fn () => app(App\Services\Anfeca\DocumentosPdm::class)->guardar($rf, $campo2, new Illuminate\Http\UploadedFile($tmp, $campo2.'.pdf', 'application/pdf', null, true), null));
    }
    $docsArt = $docs->integridadElectronica($rf);
}
$conPuntos = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$rf", ['puntuacion' => '3000', 'confirmacion' => '1'], [], $json);
$ver('H20-A21', 'Artículo 13/14: enviar una puntuación se rechaza (no se inventa aprobación)', in_array($conPuntos['estado'], [409, 422], true) && DB::table('evaluacion')->where('eval_id_solicitud', $rf)->doesntExist(), (string) $conPuntos['estado']);
$sin = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$rf", ['confirmacion' => '1'], [], $json);
$fila = DB::table('evaluacion')->where('eval_id_solicitud', $rf)->first();
$ver('H20-A22', 'Artículo 13/14 con documentación del inciso completa: la evaluación se registra con puntuación NULL y resultado «Pendiente de dictamen»', $docsArt['completa'] && $sin['estado'] === 200 && $fila !== null && $fila->eval_puntuacion === null && str_contains($sin['cuerpo'], 'Pendiente de dictamen'), 'HTTP '.$sin['estado'].' pendientes='.implode(',', $docsArt['pendientes']));
DB::table('solicitud')->where('soli_id_solicitud', $rf)->update($orig);

echo "== Etapa RF por la ruta real (POST /registro/refrendo)\n";
$ur = $px.'_refrendo'; $sr = $sid($ur);
DB::table('estado_solicitud')->where('esso_id_solicitud', $sr)->where('esso_siglas', 'RF')->delete();   // FIXTURE de laboratorio: el helper de la suite había sembrado un RF histórico
$antesRF = DB::table('estado_solicitud')->where('esso_id_solicitud', $sr)->count();
$pr = arnes_llamar($u($ur), 'POST', '/registro/refrendo', ['aplica_articulo_14' => '0']);
$ar = $arch($sr);
$ver('H20-A26', 'Datos de refrendo guardados por HTTP: RF queda como evidencia JSON confirmada (sin fila nueva en ESTADO_SOLICITUD) y el flujo avanza a Formación', in_array($pr['estado'], [302], true) && str_contains((string) $pr['ubicacion'], 'formacion')
    && ($ar['etapas']['RF']['estado'] ?? '') === 'confirmada' && DB::table('estado_solicitud')->where('esso_id_solicitud', $sr)->count() === $antesRF && app(Tramites::class)->porId($sr)->refrendoRegistrado, 'HTTP '.$pr['estado'].' '.$pr['ubicacion'].' '.json_encode($pr['errores']));
$pr2 = arnes_llamar($u($ur), 'POST', '/registro/refrendo', ['aplica_articulo_14' => '0']); $ar2 = $arch($sr);
$ver('H20-A27', 'Repetir el guardado es idempotente: RF conserva fecha y hora originales y no se duplica', ($ar2['etapas']['RF']['fecha'] ?? 1) === ($ar['etapas']['RF']['fecha'] ?? 2) && ($ar2['etapas']['RF']['hora'] ?? 1) === ($ar['etapas']['RF']['hora'] ?? 2) && ($ar2['etapas']['RF']['operacion'] ?? 1) === ($ar['etapas']['RF']['operacion'] ?? 2));

echo "== Compatibilidad histórica y no regresión\n";
$hist = (int) DB::table('estado_solicitud')->where('esso_siglas', 'FA')->where('esso_id_c_estado_solicitud', '<=', 6)->orderBy('esso_id_solicitud')->value('esso_id_solicitud');
$ver('H20-A23', 'Solicitud histórica (BO=5/EN=3, FA/DP/CA con IDs 1-6): se reconoce por sigla y su estado general es correcto', $hist > 0 && $e->tiene($hist, 'FA') && $e->estado($hist, 'FA')['origen'] === 'historica' && in_array(app(Tramites::class)->estadoGeneral($hist)['id'], [7, 8, 9], true));
$ver('H20-A24', 'Ningún evento nuevo (de las solicitudes creadas en esta corrida) usa los IDs 1 al 6', DB::table('estado_solicitud')->whereIn('esso_id_solicitud', [$pv, $rf])->whereIn('esso_siglas', ['FA', 'DP', 'CA', 'BO', 'EN'])->whereIn('esso_id_c_estado_solicitud', [1, 2, 3, 4, 5, 6])->count() === 0);
$ver('H20-A25', 'No se crearon registros de catálogo ni cambios estructurales (c_estado_solicitud sigue con 9 filas)', DB::table('c_estado_solicitud')->count() === 9);

echo "== Diagnóstico, pérdida de archivos y fail-closed\n";
$dg = $e->diagnosticar();
$ver('H20-A28', 'Diagnóstico de un almacén sano: sin problemas graves y con la ubicación y los totales', $dg['graves'] === [] && $dg['resumen']['archivos'] >= 2 && $dg['resumen']['confirmadas'] >= 6, json_encode($dg['graves']).' '.json_encode($dg['resumen']));
$dirE = "$ruta/etapas"; chmod($dirE, 0777); $dg2 = $e->diagnosticar(); chmod($dirE, 0750);
$ver('H20-A29', 'Diagnóstico: permisos abiertos a «otros» se reportan como grave', collect($dg2['graves'])->contains(fn ($g) => str_contains($g, 'Permisos demasiado abiertos')));
$ver('H20-A30', 'Los archivos de evidencia se crean con permisos restringidos (sin acceso de «otros»)', collect(glob("$ruta/etapas/s*.json"))->every(fn ($f) => (fileperms($f) & 0007) === 0) && (fileperms($dirE) & 0007) === 0);
// Pérdida de un archivo de evidencia de una solicitud ENVIADA creada con la 1.0.8 (BO con estado 7)
$copia = file_get_contents("$ruta/etapas/s$pv.json"); unlink("$ruta/etapas/s$pv.json");
$dg3 = $e->diagnosticar(); $rec0 = $e->recuperar(true);
$ver('H20-A31', 'Archivo perdido: el diagnóstico señala «pérdida probable» de la solicitud enviada y NO reconstruye autorizaciones ni fechas', collect($dg3['graves'])->contains(fn ($g) => str_contains($g, "Solicitud $pv ENVIADA sin evidencia")) && !is_file("$ruta/etapas/s$pv.json") && !$e->tiene($pv, 'FA'));
$ver('H20-A32', 'La recuperación tras la pérdida no crea evidencia (no inventa fechas)', !is_file("$ruta/etapas/s$pv.json") && $rec0['confirmadas'] === 0);
file_put_contents("$ruta/etapas/s$pv.json", $copia); chmod("$ruta/etapas/s$pv.json", 0640);   // restauración desde el respaldo
$ver('H20-A33', 'Restablecido el archivo desde el respaldo, vuelve a reconocerse con sus fechas originales', $e->tiene($pv, 'FA') && $e->diagnosticar()['graves'] === []);
// Fail-closed: evidencia corrupta NO desbloquea la formación ni permite una nueva autorización
$urr = $px.'_refrendo'; $sr2 = $sid($urr); $copiaR = file_get_contents("$ruta/etapas/s$sr2.json");
file_put_contents("$ruta/etapas/s$sr2.json", substr($copiaR, 0, 40));
$f1 = arnes_llamar($u($urr), 'POST', '/registro/formacion-academica/autorizar', ['confirmacion_formacion' => '1']);
$ver('H20-A34', 'Evidencia corrupta: NO avanza a Documentos, no se autoriza la formación y no se escribe nada (fail-closed)', in_array($f1['estado'], [302, 422], true) && !str_contains((string) $f1['ubicacion'], 'documentos') && !$e->tiene($sr2, 'FA') && file_get_contents("$ruta/etapas/s$sr2.json") === substr($copiaR, 0, 40), 'HTTP '.$f1['estado'].' '.$f1['ubicacion']);
$d4 = $e->diagnosticar(); file_put_contents("$ruta/etapas/s$sr2.json", $copiaR);
$ver('H20-A35', 'El diagnóstico reporta el archivo corrupto como grave', collect($d4['graves'])->contains(fn ($g) => str_contains($g, "solicitud $sr2") && str_contains($g, 'corrupto')));
// Evidencia ambigua tampoco se sustituye
$m = json_decode($copiaR, true); $m['etapas']['RF']['estado'] = 'ambigua'; $r2 = new ReflectionMethod($e, 'sellar'); $r2->setAccessible(true); $m['etapas']['RF'] = $r2->invoke($e, $m['etapas']['RF']);
file_put_contents("$ruta/etapas/s$sr2.json", json_encode($m));
$bloq = false; try { DB::transaction(fn () => $e->registrar($sr2, 'FA')); } catch (Illuminate\Validation\ValidationException) { $bloq = true; }
$ver('H20-A36', 'Evidencia ambigua: no se crea una autorización nueva (fail-closed) y queda marcada como inconsistente', $bloq && $e->inconsistente($sr2) && !$e->tiene($sr2, 'RF'));
file_put_contents("$ruta/etapas/s$sr2.json", $copiaR);

printf("\nRESUMEN H20-ACEPTACION: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
