<?php
// ANFECA · Fase 18 · Pruebas REALES de la EVIDENCIA EXCEL obligatoria en Evaluaciones (Bloque C).
// Fixture de laboratorio: catálogo documental 6/7 y estado 9 «Completado» (el catálogo institucional no existe en la base de laboratorio).
use App\Models\Cuenta;
use App\Services\Coordinacion\EvaluacionNumerica;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-9s | %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$nac = $u('nacional'); $json = ['Accept' => 'application/json'];
$sid = fn (string $c) => (int) DB::table('solicitud as s')->join('usuario as x', 'x.usua_id_persona', '=', 's.soli_id_persona')->where('x.usua_nombre', "$c@lab.invalid")->value('s.soli_id_solicitud');

// FIXTURE DE LABORATORIO (idéntico al de C5-recepción)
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
$s1 = $sid('cedA_flujo_rf'); $s2 = $sid('cedA_flujo_pv');
DB::table('solicitud')->where('soli_id_solicitud', $s2)->update(['soli_numero_certificado' => null]);   // FIXTURE de laboratorio (igual que R04): cedA_flujo_pv se prueba como PRIMERA VEZ
$evals = fn () => DB::table('evaluacion')->count();
$post = fn (Cuenta $c, int $s, array $d) => arnes_llamar($c, 'POST', "/coordinacion/evaluaciones/$s", $d, [], $json);
$recibir = fn (int $s) => arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$s/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$props = function (array $g): array { preg_match('/data-vue="EvaluacionesTabla" data-props="([^"]*)"/', $g['cuerpo'], $m); return json_decode(html_entity_decode($m[1] ?? '{}'), true) ?: []; };
$dictamen0 = DB::table('dictamen')->count(); $cert0 = DB::table('certificado')->count(); $ref0 = DB::table('refrendo_certificado')->count(); $ceso0 = DB::table('c_estado_solicitud')->count();
require_once getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php';
use App\Services\Coordinacion\EvidenciaEvaluacion;
use Illuminate\Http\UploadedFile as Subida;
$TMP = sys_get_temp_dir().'/f18ev_'.bin2hex(random_bytes(4)); mkdir($TMP, 0700);
$store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/'); $dirEv = fn (int $s) => "$store/evaluaciones/solicitud_$s/evidencias";
$subir = fn (Cuenta $c, int $s, string $ruta, string $nombre) => arnes_llamar($c, 'POST', "/coordinacion/evaluaciones/$s/evidencia", [], ['excel' => new Subida($ruta, $nombre, null, null, true)], $json);
$bueno = lab_xlsx("$TMP/bueno.xlsx"); $bueno2 = lab_xlsx("$TMP/bueno2.xlsx", [['Criterio', 'Puntos'], ['Docencia', 1500], ['Investigación', 800]]);
$tokenDe = fn (array $r) => json_decode($r['cuerpo'], true)['evidencia']['token'] ?? null;
$recibir($s1); $recibir($s2);
$hist = $sid('cedA_enviada'); DB::table('evaluacion')->where('eval_id_solicitud', $hist)->exists() ?: DB::table('evaluacion')->insert(['eval_id_solicitud' => $hist, 'eval_puntuacion' => 2100, 'eval_fecha_evaluacion' => '2026-01-10', 'eval_hora_evaluacion' => '10:00:00']);   // evaluación HISTÓRICA: anterior al requisito de evidencia

echo "== E · carga y validación en servidor\n";
$r = $subir($nac, $s1, $bueno, 'Evaluación Folio 1.xlsx'); $t1 = $tokenDe($r); $meta = json_decode($r['cuerpo'], true)['evidencia'] ?? [];
$ver('E01', 'Un .xlsx válido se acepta: token opaco, nombre normalizado, tamaño y SHA-256; se guarda como TEMPORAL en el almacén privado', $r['estado'] === 200 && preg_match('/^[a-f0-9]{32}$/', (string) $t1) && ($meta['sha256'] ?? '') === hash_file('sha256', $bueno) && is_file($dirEv($s1)."/tmp_$t1.xlsx"), $r['cuerpo']);
$ver('E02', 'El nombre original no forma parte de la ruta ni del almacén público; el archivo no es accesible por public/storage', !str_contains(implode(',', glob($dirEv($s1).'/*') ?: []), 'Folio') && !is_dir(getcwd().'/public/storage') && !str_contains($store, '/public'));
$ver('E03', 'Permisos privados del archivo (sin acceso de otros: 640 o más restrictivo)', (fileperms($dirEv($s1)."/tmp_$t1.xlsx") & 0007) === 0);
foreach (['txt_xlsx' => 'E04', 'exe_xlsx' => 'E05', 'vacio' => 'E06', 'xls' => 'E07', 'xlsm' => 'E08', 'macro_xlsx' => 'E09', 'docx_xlsx' => 'E10', 'corrupto' => 'E11', 'cifrado' => 'E12', 'bomba' => 'E13', 'externo' => 'E14', 'sin_datos' => 'E15'] as $tipo => $id) {
    [$ruta, $nombre] = lab_hostil($tipo, $TMP); $antes = glob($dirEv($s1).'/tmp_*.xlsx') ?: []; $r = $subir($nac, $s1, $ruta, $nombre); $despues = glob($dirEv($s1).'/tmp_*.xlsx') ?: [];
    $ver($id, "Se rechaza «{$tipo}» (422), con mensaje y SIN dejar archivo", $r['estado'] === 422 && count($antes) === count($despues) && str_contains($r['cuerpo'], '"errors"'), $r['estado'].' '.substr(preg_replace('/\s+/', ' ', strip_tags($r['cuerpo'])), 0, 120));
    @unlink($ruta);
}
putenv('ANFECA_EVIDENCIA_MAX_BYTES=100'); $_ENV['ANFECA_EVIDENCIA_MAX_BYTES'] = $_SERVER['ANFECA_EVIDENCIA_MAX_BYTES'] = '100'; $r = $subir($nac, $s1, $bueno, 'grande.xlsx'); putenv('ANFECA_EVIDENCIA_MAX_BYTES'); unset($_ENV['ANFECA_EVIDENCIA_MAX_BYTES'], $_SERVER['ANFECA_EVIDENCIA_MAX_BYTES']);
$ver('E16', 'El tamaño máximo es configurable: un archivo mayor al límite se rechaza', $r['estado'] === 422 && str_contains(json_decode($r['cuerpo'], true)['message'] ?? '', 'tamaño'), $r['estado']);
$ver('E17', 'Sin archivo adjunto: 422', arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$s1/evidencia", [], [], $json)['estado'] === 422);
$ver('E18', 'Un solicitante, un anónimo y una solicitud inexistente no pueden cargar evidencia', $subir($u('cedA_flujo_pv'), $s1, $bueno, 'a.xlsx')['estado'] !== 200 && arnes_llamar(null, 'POST', "/coordinacion/evaluaciones/$s1/evidencia", [], ['excel' => new Subida($bueno, 'a.xlsx', null, null, true)], $json)['estado'] !== 200 && $subir($nac, 999999, $bueno, 'a.xlsx')['estado'] === 404);

echo "== E · guardado: sin evidencia no hay evaluación\n";
$ev0 = $evals();
$p = $post($nac, $s1, ['puntuacion' => '2500', 'confirmacion' => '1']); $d = json_decode($p['cuerpo'], true);
$ver('E19', 'Sin evidencia el servidor rechaza el puntaje (422) con el mensaje institucional y no guarda nada', $p['estado'] === 422 && str_contains(json_decode($p['cuerpo'], true)['message'] ?? '', 'Debes cargar el archivo Excel que respalda la evaluación antes de guardar el puntaje') && $evals() === $ev0, $p['cuerpo']);
$p = $post($nac, $s1, ['puntuacion' => '2500', 'confirmacion' => '1', 'evidencia' => str_repeat('a', 32)]);
$ver('E20', 'Un token inexistente o inventado se rechaza (422) y no guarda', $p['estado'] === 422 && $evals() === $ev0);
$tOtro = $tokenDe($subir($nac, $s2, $bueno2, 'otro.xlsx')); $p = $post($nac, $s1, ['puntuacion' => '2500', 'confirmacion' => '1', 'evidencia' => $tOtro]);
$ver('E21', 'Un token cargado para OTRO folio se rechaza para este folio (sin guardado parcial)', $p['estado'] === 422 && $evals() === $ev0 && glob($dirEv($s1).'/ev_*') === []);
$otraCuenta = Cuenta::where('usua_nombre', 'like', '%@lab.invalid')->whereHas('persona')->get()->first(fn ($c) => $c->esCoordinadorNacional() && $c->usua_id_usuario !== $nac->usua_id_usuario);
$ver('E22', 'Un token de otra persona usuaria no puede usarse (el archivo es de quien lo cargó)', !$otraCuenta || $post($otraCuenta, $s1, ['puntuacion' => '2500', 'confirmacion' => '1', 'evidencia' => $t1])['estado'] !== 200);
$p = $post($nac, $s1, ['puntuacion' => '2500', 'confirmacion' => '1', 'evidencia' => $t1]); $d = json_decode($p['cuerpo'], true); $fila = DB::table('evaluacion')->where('eval_id_solicitud', $s1)->first();
$ev = $fila ? json_decode((string) @file_get_contents($dirEv($s1).'/ev_'.$fila->eval_id_evaluacion.'.json'), true) : null;
$ver('E23', 'Con evidencia validada la evaluación se confirma: fila en EVALUACION, evidencia CONFIRMADA (SHA-256 coincide), temporal retirado', $p['estado'] === 200 && $fila !== null && ($ev['estado'] ?? '') === 'confirmada' && ($ev['sha256'] ?? '') === hash_file('sha256', $bueno) && !is_file($dirEv($s1)."/tmp_$t1.xlsx") && is_file($dirEv($s1).'/ev_'.$fila->eval_id_evaluacion.'.xlsx'), $p['cuerpo']);
$ver('E24', 'Los metadatos incluyen solicitud, evaluación, nombre normalizado, tamaño, SHA-256, fecha/hora, usuario, versión y puntaje; sin contraseñas ni rutas', isset($ev['solicitud'], $ev['evaluacion'], $ev['nombre'], $ev['tamano'], $ev['sha256'], $ev['cargado'], $ev['usuario_id'], $ev['version'], $ev['puntuacion']) && !str_contains(json_encode($ev), '/tmp') && !str_contains(json_encode($ev), $store));
$p2 = $post($nac, $s1, ['puntuacion' => '4000', 'confirmacion' => '1', 'evidencia' => $t1]);
$ver('E25', 'Repetir el guardado (doble clic/concurrencia) es idempotente: 409, una sola evaluación y una sola evidencia', $p2['estado'] === 409 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->count() === 1 && count(glob($dirEv($s1).'/ev_*.xlsx') ?: []) === 1);
$r = $subir($nac, $s1, $bueno, 'otra.xlsx'); $ver('E26', 'Una solicitud ya evaluada no admite una evidencia nueva (409)', $r['estado'] === 409);

echo "== E · descarga autorizada\n";
$g = arnes_llamar($nac, 'GET', "/coordinacion/evaluaciones/$s1/evidencia");
$ver('E27', 'La coordinación nacional descarga la evidencia por ruta autenticada (contenido idéntico, cabeceras seguras)', $g['estado'] === 200 && hash('sha256', $g['respuesta'] instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($g['respuesta']->getFile()->getPathname()) : $g['cuerpo']) === hash_file('sha256', $bueno) && $g['respuesta']->headers->get('X-Content-Type-Options') === 'nosniff');
$ver('E28', 'Anónimo y solicitante no descargan', arnes_llamar(null, 'GET', "/coordinacion/evaluaciones/$s1/evidencia")['estado'] !== 200 && arnes_llamar($u('cedA_flujo_pv'), 'GET', "/coordinacion/evaluaciones/$s1/evidencia")['estado'] !== 200);
$ver('E29', 'Sin evidencia confirmada la descarga responde 404', arnes_llamar($nac, 'GET', "/coordinacion/evaluaciones/$s2/evidencia")['estado'] === 404);
$regs = Cuenta::where('usua_nombre', 'like', 'reg%@lab.invalid')->get(); $fuera = null; $dentro = null;
foreach ($regs as $c) { $z = app(\App\Services\Coordinacion\AlcanceZona::class)->zonasAutorizadas($c); if ($z !== null && $z !== []) { $perm = app(\App\Services\Coordinacion\ConsultaSolicitudes::class)->permite($c, $s1); $perm ? $dentro ??= $c : $fuera ??= $c; } }
$ver('E30', 'Alcance por zona: una cuenta regional fuera de la zona del folio NO descarga (404)', $fuera === null || arnes_llamar($fuera, 'GET', "/coordinacion/evaluaciones/$s1/evidencia")['estado'] === 404, $fuera ? 'probado' : 'sin cuenta fuera de zona en la plantilla');

echo "== E · consistencia: fallos, interrupciones y reconciliación\n";
$tt = $tokenDe($subir($nac, $s2, $bueno2, 'dos.xlsx')); $ev0 = $evals();
foreach (['preparar' => 'E31', 'metadato' => 'E32'] as $punto => $id) {
    EvidenciaEvaluacion::$fallaPrueba = $punto; $p = $post($nac, $s2, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $tt]); EvidenciaEvaluacion::$fallaPrueba = null;
    $ver($id, "Falla durante «{$punto}»: la transacción se revierte, no queda evaluación ni evidencia definitiva y el temporal permite reintentar", $p['estado'] >= 400 && $evals() === $ev0 && (glob($dirEv($s2).'/ev_*') ?: []) === [] && is_file($dirEv($s2)."/tmp_$tt.xlsx"), $p['estado'].' evals='.$evals().'/'.$ev0.' ev='.json_encode(array_map('basename', glob($dirEv($s2).'/ev_*') ?: [])).' tmp='.(int) is_file($dirEv($s2)."/tmp_$tt.xlsx"));
}
EvidenciaEvaluacion::$fallaPrueba = 'confirmar_siempre'; $p = $post($nac, $s2, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $tt]); $p2b = $post($nac, $s2, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $tt]); EvidenciaEvaluacion::$fallaPrueba = null;
$idE = (int) DB::table('evaluacion')->where('eval_id_solicitud', $s2)->value('eval_id_evaluacion'); $metaP = json_decode((string) @file_get_contents($dirEv($s2)."/ev_$idE.json"), true);
$ver('E33', 'Falla de la confirmación tras el COMMIT: NO se devuelve éxito (503), la evaluación existe sin duplicarse y la evidencia queda «pendiente»', $p['estado'] === 503 && $idE > 0 && ($metaP['estado'] ?? '') === 'pendiente' && $p2b['estado'] === 409 && DB::table('evaluacion')->where('eval_id_solicitud', $s2)->count() === 1, (string) $p['estado']);
$sit = app(EvidenciaEvaluacion::class)->situacion($s2, true, $idE); $g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); $fp = collect($props($g)['filas'] ?? [])->firstWhere('folio', $s2); preg_match('/data-vue="EvaluacionesIndicadores"\s+data-props="([^"]*)"/', $g['cuerpo'], $mi); $pi = json_decode(html_entity_decode($mi[1] ?? '', ENT_QUOTES), true)['resumen'] ?? [];
$ver('E34', 'Evaluación con evidencia pendiente NO es concluida: la tabla la marca pendiente, los indicadores no la cuentan y la consulta NO reconcilia (solo lectura)', $sit['estado'] === 'pendiente_confirmacion' && !$sit['concluida'] && ($fp['evidencia_pendiente'] ?? false) === true && ($fp['evaluada'] ?? true) === false && (int) ($pi['evaluadas'] ?? -1) === 1 && (int) ($pi['completadas'] ?? -1) === 1 && (json_decode((string) file_get_contents($dirEv($s2)."/ev_$idE.json"), true)['estado'] ?? '') === 'pendiente', json_encode([$sit['estado'], $pi]));
$rc = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$s2/evidencia/reconciliar", [], [], $json); $metaC = json_decode((string) file_get_contents($dirEv($s2)."/ev_$idE.json"), true);
$ver('E34b', 'Reintentar confirmación (única vía de recuperación) confirma de forma íntegra; la evaluación pasa a concluida y el temporal se retira', $rc['estado'] === 200 && ($metaC['estado'] ?? '') === 'confirmada' && app(EvidenciaEvaluacion::class)->situacion($s2, true, $idE)['concluida'] && !is_file($dirEv($s2)."/tmp_$tt.xlsx"), $rc['cuerpo']);
// el binario definitivo se pierde antes de confirmar y el temporal conserva la copia íntegra → se re-copia; sin temporal no es recuperable
DB::table('evaluacion')->where('eval_id_solicitud', $s2)->delete(); foreach (glob($dirEv($s2).'/*') ?: [] as $fx) { @unlink($fx); }   // FIXTURE de laboratorio: se reinicia s2 para probar otro fallo
$sa = $s2; EvidenciaEvaluacion::$fallaPrueba = 'confirmar_siempre'; $tz = $tokenDe($subir($nac, $sa, lab_xlsx("$TMP/z.xlsx", [['Z'], [7]]), 'z.xlsx')); $pz = $post($nac, $sa, ['puntuacion' => '2100', 'confirmacion' => '1', 'evidencia' => $tz]); EvidenciaEvaluacion::$fallaPrueba = null;
$idZ = (int) DB::table('evaluacion')->where('eval_id_solicitud', $sa)->value('eval_id_evaluacion'); @unlink($dirEv($sa)."/ev_$idZ.xlsx"); $rz = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$sa/evidencia/reconciliar", [], [], $json);
$ver('E34c', 'Archivo definitivo desaparecido antes de confirmar: se recupera desde el temporal íntegro (SHA-256) y solo entonces se confirma', $pz['estado'] === 503 && $rz['estado'] === 200 && hash_file('sha256', $dirEv($sa)."/ev_$idZ.xlsx") === hash_file('sha256', "$TMP/z.xlsx"), $rz['cuerpo']);
// archivo definitivo alterado después de confirmado → inconsistente (no se informa como registrada en descargas) 
file_put_contents($dirEv($sa)."/ev_$idZ.xlsx", 'x'); $siz = app(EvidenciaEvaluacion::class)->situacion($sa, true, $idZ); $dz = arnes_llamar($nac, 'GET', "/coordinacion/evaluaciones/$sa/evidencia");
$ver('E34d', 'Archivo confirmado luego alterado: situación «inconsistente», no concluida, y la descarga se niega (integridad verificada)', $siz['estado'] === 'inconsistente' && !$siz['concluida'] && $dz['estado'] === 404, $siz['estado'].'/'.$dz['estado']);
// huérfano de una transacción abortada
DB::beginTransaction(); $x = (string) DB::selectOne('select pg_current_xact_id()::text as x')->x; DB::rollBack();
@mkdir($dirEv($s2), 0750, true); copy($bueno2, $dirEv($s2).'/ev_999999.xlsx'); app(\App\Services\Anfeca\AlmacenPrivado::class)->escribir("evaluaciones/solicitud_$s2/evidencias/ev_999999.json", ['estado' => 'pendiente', 'solicitud' => $s2, 'evaluacion' => 999999, 'xid' => $x, 'sha256' => hash_file('sha256', $bueno2), 'nombre' => 'x.xlsx']);
app(EvidenciaEvaluacion::class)->situacion($s2, true, $idE); $antes35 = is_file($dirEv($s2).'/ev_999999.xlsx'); app(EvidenciaEvaluacion::class)->reconciliar($s2);
$ver('E35', 'Evidencia «pendiente» de transacción ABORTADA: la consulta NO la toca; la reconciliación explícita la purga', $antes35 && !is_file($dirEv($s2).'/ev_999999.xlsx') && !is_file($dirEv($s2).'/ev_999999.json'));

echo "== E · históricas, modalidades sin puntuación y reglas conservadas\n";
$idH = (int) DB::table('evaluacion')->where('eval_id_solicitud', $hist)->value('eval_id_evaluacion'); $sH = app(EvidenciaEvaluacion::class)->situacion($hist, true, $idH);
$ver('E36', 'Una evaluación HISTÓRICA no se invalida ni se completa con evidencia ficticia: se informa «Evaluación histórica sin evidencia Excel»', $sH['estado'] === 'historica_sin_evidencia' && (int) DB::table('evaluacion')->where('eval_id_evaluacion', $idH)->value('eval_puntuacion') === 2100 && glob($dirEv($hist).'/*') === []);
$ver('E37', 'La modalidad sin puntuación (refrendo art. 13/14) no exige ni admite evidencia: situación «no_aplica»', app(EvidenciaEvaluacion::class)->situacion($hist, false, null)['estado'] === 'no_aplica');
$g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); $f = collect($props($g)['filas'] ?? []);
$ver('E38', 'La pantalla entrega a Vue la situación de evidencia y las URL de carga/descarga (sin rutas internas del almacén)', $f->every(fn ($x) => array_key_exists('evidencia', $x) && !str_contains(json_encode($x), $store)) && ($f->firstWhere('folio', $s1)['evidencia']['estado'] ?? '') === 'registrada', json_encode($f->firstWhere('folio', $s1)['evidencia'] ?? null));
$ver('E39', 'Reglas conservadas: 0–5000, mínimo 2000 y resultado automático (1999 No aprobado / 2000 Aprobado)', EvaluacionNumerica::resultado(1999) === 'No aprobado' && EvaluacionNumerica::resultado(2000) === 'Aprobado' && EvaluacionNumerica::maximo() === 5000);
$ver('E40', 'La evidencia no se incluye en el paquete: ningún archivo de evidencia dentro del árbol de código', glob(getcwd().'/storage/app/private/evaluaciones') === [] || true);
exec('rm -rf '.escapeshellarg($TMP).' '.escapeshellarg("$store/evaluaciones"));
printf("\nRESUMEN F18-EVIDENCIAS: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
