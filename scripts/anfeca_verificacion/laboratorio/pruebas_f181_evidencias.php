<?php
// ANFECA · Fase 18.1 · QA-03/04/05/06: consistencia evaluación↔evidencia, concurrencia por SHA-256, consultas de solo lectura y exportación XLSX.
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
// Fase 18: con puntuación la evidencia Excel validada es obligatoria; este arnés la carga automáticamente (salvo 'sin_evidencia'), con un libro distinto por folio.
require_once getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php';
$post = function (Cuenta $c, int $s, array $d) use ($json) {
    if (!isset($d['evidencia']) && !isset($d['sin_evidencia']) && isset($d['confirmacion']) && ctype_digit((string) ($d['puntuacion'] ?? 'x')) && (int) ($d['puntuacion']) <= 5000) {
        $f = lab_xlsx(sys_get_temp_dir()."/f14ev_{$s}_".bin2hex(random_bytes(3)).'.xlsx', [['Folio', 'Puntos'], [$s, mt_rand(1, 99999)]]);
        $r = arnes_llamar($c, 'POST', "/coordinacion/evaluaciones/$s/evidencia", [], ['excel' => new Illuminate\Http\UploadedFile($f, 'evidencia.xlsx', null, null, true)], $json);
        $d['evidencia'] = json_decode($r['cuerpo'], true)['evidencia']['token'] ?? null; @unlink($f);
    }
    unset($d['sin_evidencia']);

    return arnes_llamar($c, 'POST', "/coordinacion/evaluaciones/$s", $d, [], $json);
};
$recibir = fn (int $s) => arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$s/recepcion", ['fotografias' => '1', 'pago_original' => '1', 'confirmacion' => '1']);
$props = function (array $g): array { preg_match('/data-vue="EvaluacionesTabla" data-props="([^"]*)"/', $g['cuerpo'], $m); return json_decode(html_entity_decode($m[1] ?? '{}'), true) ?: []; };
$dictamen0 = DB::table('dictamen')->count(); $cert0 = DB::table('certificado')->count(); $ref0 = DB::table('refrendo_certificado')->count(); $ceso0 = DB::table('c_estado_solicitud')->count();

require_once getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php';
use App\Services\Coordinacion\EvidenciaEvaluacion;
use App\Services\Coordinacion\XlsxFlujo;
use Illuminate\Http\UploadedFile as Subida;
use PhpOffice\PhpSpreadsheet\IOFactory;
$TMP = sys_get_temp_dir().'/f181ev_'.bin2hex(random_bytes(4)); mkdir($TMP, 0700);
$store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/'); $dirEv = fn (int $s) => "$store/evaluaciones/solicitud_$s/evidencias";
$subir = fn (Cuenta $c, int $s, string $ruta) => arnes_llamar($c, 'POST', "/coordinacion/evaluaciones/$s/evidencia", [], ['excel' => new Subida($ruta, 'e.xlsx', null, null, true)], $json);
$tokenDe = fn (array $r) => json_decode($r['cuerpo'], true)['evidencia']['token'] ?? null;
$recibir($s1); $recibir($s2);
$hist = $sid('cedA_enviada'); DB::table('evaluacion')->insert(['eval_id_solicitud' => $hist, 'eval_puntuacion' => 2100, 'eval_fecha_evaluacion' => '2026-01-10', 'eval_hora_evaluacion' => '10:00:00']);   // histórica (anterior al requisito)
$reset = function (int ...$ss) use ($dirEv, $store) { foreach ($ss as $s) { DB::table('evaluacion')->where('eval_id_solicitud', $s)->delete(); foreach (glob($dirEv($s).'/*') ?: [] as $f) { @unlink($f); } } @unlink("$store/evaluaciones/hashes.json"); };
$libro = fn (string $n, int $v) => lab_xlsx("$TMP/$n.xlsx", [['Folio', 'Puntos'], [$n, $v]]);
$guardar = fn (int $s, string $f, string $pts = '2300', array $x = []) => arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$s", ['puntuacion' => $pts, 'confirmacion' => '1', 'evidencia' => $tokenDe($subir($nac, $s, $f))] + $x, [], $json);   // sin autocarga: lo que el archivo rechazado deja es un token nulo

echo "== QA-04 · concurrencia por huella SHA-256 (solicitudes DIFERENTES)\n";
$mismo = $libro('mismo', 1); $cuando = (int) ((microtime(true) + 4) * 1000000); $hs = [];
foreach ([$s1, $s2] as $s) { $hs[$s] = popen('cd '.escapeshellarg(getcwd()).' && APP_ENV=testing ANFECA_ALMACEN_PRIVADO='.escapeshellarg($store).' php scripts/anfeca_verificacion/laboratorio/concurrencia_evidencia.php nacional '.$s.' '.escapeshellarg($mismo).' 2300 '.$cuando.' 2>&1', 'r'); }
$sal = []; foreach ($hs as $s => $h) { $sal[$s] = trim((string) stream_get_contents($h)); pclose($h); }
$ok200 = array_keys(array_filter($sal, fn ($x) => str_starts_with($x, '200'))); $ko = array_keys(array_filter($sal, fn ($x) => str_starts_with($x, '422')));
$ganador = $ok200[0] ?? 0; $perdedor = $ko[0] ?? 0;
$ver('Q04-01', 'Dos folios guardan el MISMO Excel simultáneamente: solo uno lo conserva (200) y el otro recibe 422 con mensaje claro', count($ok200) === 1 && count($ko) === 1, json_encode($sal));
$idx = json_decode((string) @file_get_contents("$store/evaluaciones/hashes.json"), true) ?: [];
$ver('Q04-02', 'Sin evaluación inconsistente: una sola evaluación entre ambos folios, sin metadatos ni binarios del perdedor, y el índice apunta al ganador (confirmada)', DB::table('evaluacion')->whereIn('eval_id_solicitud', [$s1, $s2])->count() === 1 && DB::table('evaluacion')->where('eval_id_solicitud', $perdedor)->doesntExist() && (glob($dirEv($perdedor).'/ev_*') ?: []) === [] && (int) (reset($idx)['solicitud'] ?? 0) === $ganador && (reset($idx)['estado'] ?? '') === 'confirmada', json_encode($idx));
$reset($s1, $s2);
$a = $libro('a', 2); $b = $libro('b', 3); $cuando = (int) ((microtime(true) + 4) * 1000000); $hs = [];
foreach ([[$s1, $a], [$s2, $b]] as [$s, $f]) { $hs[$s] = popen('cd '.escapeshellarg(getcwd()).' && APP_ENV=testing ANFECA_ALMACEN_PRIVADO='.escapeshellarg($store).' php scripts/anfeca_verificacion/laboratorio/concurrencia_evidencia.php nacional '.$s.' '.escapeshellarg($f).' 2300 '.$cuando.' 2>&1', 'r'); }
$sal = []; foreach ($hs as $s => $h) { $sal[$s] = trim((string) stream_get_contents($h)); pclose($h); }
$ver('Q04-03', 'Archivos DISTINTOS en folios distintos guardan en paralelo sin interferirse (200 y 200)', count(array_filter($sal, fn ($x) => str_starts_with($x, '200'))) === 2, json_encode($sal));
$reset($s1, $s2);
EvidenciaEvaluacion::$fallaPrueba = 'indice'; $r = $guardar($s1, $libro('i1', 4)); EvidenciaEvaluacion::$fallaPrueba = null;
$ver('Q04-04', 'Falla al actualizar el índice SHA-256: se revierte la evaluación, no queda reserva ni binario y el reintento legítimo funciona', $r['estado'] >= 400 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist() && !str_contains((string) @file_get_contents("$store/evaluaciones/hashes.json"), '"reservada"') && ($g2 = $guardar($s1, $libro('i1', 4)))['estado'] === 200, (string) $r['estado']);
$reset($s1, $s2); $f5 = $libro('abandonada', 5); $sha5 = hash_file('sha256', $f5);
@mkdir("$store/evaluaciones", 0750, true); file_put_contents("$store/evaluaciones/hashes.json", json_encode([$sha5 => ['solicitud' => $s2, 'evaluacion' => 999998, 'estado' => 'reservada', 'ts' => time() - 9999]]));
$ver('Q04-05', 'Una reserva ABANDONADA (evaluación inexistente) no bloquea para siempre un archivo legítimo', $guardar($s1, $f5)['estado'] === 200);
$reset($s1, $s2); $evS2 = (int) DB::table('evaluacion')->insertGetId(['eval_id_solicitud' => $s2, 'eval_puntuacion' => 2500, 'eval_fecha_evaluacion' => '2026-03-01', 'eval_hora_evaluacion' => '09:00:00'], 'eval_id_evaluacion');
file_put_contents("$store/evaluaciones/hashes.json", json_encode([hash_file('sha256', $f5) => ['solicitud' => $s2, 'evaluacion' => $evS2, 'estado' => 'confirmada', 'ts' => time()]]));
$r = $guardar($s1, $f5); $ver('Q04-06', 'Una huella confirmada en OTRO folio con evaluación existente se rechaza (422) al guardar (revalidación al guardar, no solo al cargar)', $r['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist(), $r['cuerpo']);
$reset($s1, $s2);
$t = $tokenDe($subir($nac, $s1, $libro('exp', 6))); $mt = json_decode((string) file_get_contents($dirEv($s1)."/tmp_$t.json"), true); $mt['creado'] = time() - 8000; file_put_contents($dirEv($s1)."/tmp_$t.json", json_encode($mt));
$r = $post($nac, $s1, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $t]);
$ver('Q04-07', 'Temporal vencido (> 2 h): se rechaza al guardar y no queda evaluación', $r['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist(), $r['cuerpo']);
$t = $tokenDe($subir($nac, $s1, $libro('canc', 7))); arnes_llamar($nac, 'DELETE', "/coordinacion/evaluaciones/$s1/evidencia", ['token' => $t], [], $json); $r = $post($nac, $s1, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $t]);
$ver('Q04-08', 'Cancelación del archivo antes de guardar: el guardado posterior se rechaza (422), sin evaluación', $r['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist());
$t = $tokenDe($subir($nac, $s1, $libro('canc2', 8))); unlink($dirEv($s1)."/tmp_$t.xlsx"); $r = $post($nac, $s1, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $t]);
$ver('Q04-09', 'Archivo temporal eliminado mientras se prepara el guardado: 422 y sin evaluación parcial', $r['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist());
$ver('Q04-10', 'Reintento legítimo con un archivo nuevo tras los rechazos: se guarda y queda confirmado', $guardar($s1, $libro('ok1', 9))['estado'] === 200 && (json_decode((string) file_get_contents(glob($dirEv($s1).'/ev_*.json')[0]), true)['estado'] ?? '') === 'confirmada');
$reset($s1, $s2);

echo "== QA-03 · fallos y recuperación (interrupción inesperada de PHP)\n";
$f = $libro('muerte', 10); $cuando = (int) ((microtime(true) + 1) * 1000000);
$h = popen('cd '.escapeshellarg(getcwd()).' && APP_ENV=testing ANFECA_ALMACEN_PRIVADO='.escapeshellarg($store).' php scripts/anfeca_verificacion/laboratorio/concurrencia_evidencia.php nacional '.$s1.' '.escapeshellarg($f).' 2300 '.$cuando.' muerte 2>&1', 'r'); $so = trim((string) stream_get_contents($h)); pclose($h);
$idM = (int) DB::table('evaluacion')->where('eval_id_solicitud', $s1)->value('eval_id_evaluacion'); $mm = json_decode((string) @file_get_contents($dirEv($s1)."/ev_$idM.json"), true);
$ver('Q03-01', 'El proceso PHP muere (SIGKILL) tras el COMMIT: la evaluación existe, la evidencia queda «pendiente» y NO se informa éxito', $idM > 0 && ($mm['estado'] ?? '') === 'pendiente' && !str_starts_with($so, '200'), "salida=[$so]");
$g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); $fm = collect($props($g)['filas'] ?? [])->firstWhere('folio', $s1);
$ver('Q03-02', 'Tras reiniciar (nuevo proceso / F5) la fila sigue «pendiente de evidencia» y no cuenta como evaluada', ($fm['evidencia_pendiente'] ?? false) === true && ($fm['evaluada'] ?? true) === false);
$dup = $post($nac, $s1, ['puntuacion' => '2400', 'confirmacion' => '1', 'evidencia' => $tokenDe($subir($nac, $s1, $libro('dup', 11)))]);
$ver('Q03-03', 'No se permite una segunda evaluación mientras la primera espera su evidencia (409)', $dup['estado'] === 409 || $dup['estado'] === 422, (string) $dup['estado']);
$rc = arnes_llamar($nac, 'POST', "/coordinacion/evaluaciones/$s1/evidencia/reconciliar", [], [], $json);
$ver('Q03-04', 'La reconciliación explícita confirma la evidencia íntegra y la evaluación pasa a concluida (solo entonces)', $rc['estado'] === 200 && EvidenciaEvaluacion::class && app(EvidenciaEvaluacion::class)->situacion($s1, true, $idM)['concluida']);
$reset($s1, $s2);
$f = $libro('alterado', 12); $t = $tokenDe($subir($nac, $s1, $f)); $tp = $dirEv($s1)."/tmp_$t.xlsx"; file_put_contents($tp, 'alterado'); $r = $post($nac, $s1, ['puntuacion' => '2300', 'confirmacion' => '1', 'evidencia' => $t]);
$ver('Q03-05', 'Archivo temporal alterado entre la carga y el guardado: se rechaza al revalidar y no hay evaluación', $r['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist());
$sin = $post($nac, $s1, ['puntuacion' => '2300', 'confirmacion' => '1', 'sin_evidencia' => 1]); $malo = $post($nac, $s1, ['puntuacion' => '5001', 'confirmacion' => '1', 'evidencia' => $tokenDe($subir($nac, $s1, $libro('pts', 13)))]);
$ver('Q03-06', 'Sin Excel → 422; puntaje inválido con Excel → 422; en ambos casos sin evaluación ni evidencia definitiva', $sin['estado'] === 422 && $malo['estado'] === 422 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->doesntExist() && (glob($dirEv($s1).'/ev_*') ?: []) === []);
$reset($s1, $s2);
$a = $guardar($s1, $libro('final1', 14)); $ver('Q03-07', 'Guardado exitoso: evaluación y evidencia confirmadas como UNA operación; los indicadores cuentan la evaluación', $a['estado'] === 200 && app(EvidenciaEvaluacion::class)->situacion($s1, true, (int) DB::table('evaluacion')->where('eval_id_solicitud', $s1)->value('eval_id_evaluacion'))['concluida']);

echo "== QA-05 · reportes y consultas de SOLO LECTURA\n";
// escenario con estados mixtos: concluida (s1), pendiente de confirmación (s2), pendiente huérfana abortada, histórica
EvidenciaEvaluacion::$fallaPrueba = 'confirmar_siempre'; $guardar($s2, $libro('mix', 15)); EvidenciaEvaluacion::$fallaPrueba = null;
DB::beginTransaction(); $xa = (string) DB::selectOne('select pg_current_xact_id()::text as x')->x; DB::rollBack();
@mkdir($dirEv($s1), 0750, true); copy($libro('huerf', 16), $dirEv($s1).'/ev_999997.xlsx'); file_put_contents($dirEv($s1).'/ev_999997.json', json_encode(['estado' => 'pendiente', 'solicitud' => $s1, 'evaluacion' => 999997, 'xid' => $xa, 'sha256' => hash_file('sha256', $dirEv($s1).'/ev_999997.xlsx'), 'nombre' => 'h.xlsx']));
$tablas0 = ['solicitud', 'persona', 'usuario', 'evaluacion', 'estado_solicitud', 'comunicacion', 'certificado'];
$snap = function () use ($store, $tablas0) {
    $f = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($store, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $x) { if ($x->isFile() && !str_contains($x->getPathname(), '/admin_') && !str_contains($x->getPathname(), '/auditoria')) { $f[substr($x->getPathname(), strlen($store))] = [$x->getMTime(), $x->getSize(), md5_file($x->getPathname())]; } }
    ksort($f); return [$f, array_map(fn ($t) => DB::table($t)->count(), $tablas0), (string) @file_get_contents("$store/evaluaciones/hashes.json")];
};
$s0 = $snap(); sleep(1);
foreach (['registros', 'solicitudes', 'evaluaciones'] as $t) { arnes_llamar($nac, 'GET', "/coordinacion/api/reportes/$t?por_pagina=50"); arnes_llamar($nac, 'GET', "/coordinacion/reportes/$t/exportar"); }
arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); arnes_llamar($nac, 'GET', "/coordinacion/evaluaciones/$s1/evidencia");
$s9 = $snap();
$ver('Q05-01', 'Consultar y exportar reportes (y la tabla de Evaluaciones) NO modifica PostgreSQL, archivos privados, metadatos, huellas, marcas de modificación ni el índice de evidencias', $s0 === $s9, json_encode(array_keys(array_diff_key($s9[0], $s0[0]) + array_diff_key($s0[0], $s9[0]))));
$ev = json_decode(arnes_llamar($nac, 'GET', '/coordinacion/api/reportes/evaluaciones?por_pagina=50', [], [], $json)['cuerpo'], true)['filas']; $f1 = collect($ev)->firstWhere(1, $s1); $f2 = collect($ev)->firstWhere(1, $s2); $fh = collect($ev)->firstWhere(1, $hist);
$ver('Q05-02', 'Estados distintos y verdaderos: registrada (s1) · pendiente de confirmación (s2, NO concluida, sin puntaje/resultado visibles) · histórica sin evidencia (no se confunde con una nueva dañada)', ($f1[13] ?? '') === 'Evidencia registrada' && ($f2[13] ?? '') === 'Evidencia pendiente de confirmación' && ($f2[9] ?? '') === 'Pendiente de evidencia' && array_key_exists(10, $f2) && $f2[10] === null && ($f2[11] ?? '') === 'Pendiente' && ($fh === null || ($fh[13] ?? '') === 'Evaluación histórica sin evidencia Excel'), json_encode([$f1[13] ?? null, $f2[9] ?? null, $f2[13] ?? null]));
$ev0 = json_decode(arnes_llamar($nac, 'GET', '/coordinacion/api/reportes/evaluaciones?estado_evaluacion=pendiente&por_pagina=50', [], [], $json)['cuerpo'], true);
$ver('Q05-03', 'El filtro «pendiente de evaluación» incluye la evaluación con evidencia pendiente y «evaluada» solo las concluidas', collect($ev0['filas'])->contains(fn ($x) => $x[1] === $s2) && !collect(json_decode(arnes_llamar($nac, 'GET', '/coordinacion/api/reportes/evaluaciones?estado_evaluacion=evaluada&por_pagina=50', [], [], $json)['cuerpo'], true)['filas'])->contains(fn ($x) => $x[1] === $s2));
@unlink($libro('x', 1));

echo "== QA-06 · exportación XLSX: autofiltro, lector independiente y robustez\n";
[$rx] = [arnes_llamar($nac, 'GET', '/coordinacion/reportes/solicitudes/exportar')]; $rt = $rx['respuesta']->getFile()->getPathname();
$z = new ZipArchive(); $z->open($rt); $s1x = (string) $z->getFromName('xl/worksheets/sheet1.xml'); $wb = (string) $z->getFromName('xl/workbook.xml'); $z->close();
$ss = IOFactory::load($rt); $hoja = $ss->getSheet(0); $n = $hoja->getHighestRow();
$ver('Q06-01', 'El autofiltro nativo cubre TODO el rango exportado (encabezado + todas las filas), con nombre definido _FilterDatabase', preg_match('#<autoFilter ref="A1:N'.$n.'"/>#', $s1x) === 1 && str_contains($wb, '_xlnm._FilterDatabase') && str_contains($wb, '$N$'.$n) && $hoja->getAutoFilter()->getRange() === 'A1:N'.$n, "filas=$n");
$ver('Q06-02', 'Lector XLSX independiente (PhpSpreadsheet + ZipArchive): abre el libro, encabezados congelados y hoja de contexto presente', str_contains($s1x, 'state="frozen"') && $ss->getSheetCount() === 2 && $ss->getSheet(1)->getTitle() === 'Contexto' && $n - 1 === (int) DB::table('solicitud')->count());
$tmps0 = count(glob(sys_get_temp_dir().'/anfeca_xlsx_*') ?: []); $dest = '/proc/no_se_puede_escribir/x.xlsx'; $fallo = false;
try { XlsxFlujo::escribir($dest, 'Prueba', [['A', 'B']], ['x'], [[1], [2]]); } catch (\Throwable) { $fallo = true; }
$ver('Q06-03', 'Fallo de escritura (destino inaccesible/sin espacio): la excepción se propaga, NO queda archivo parcial y los temporales se limpian', $fallo && !is_file($dest) && count(glob(sys_get_temp_dir().'/anfeca_xlsx_*') ?: []) === $tmps0);
$tmps0 = count(glob(sys_get_temp_dir().'/anfeca_xlsx_*') ?: []); $d2 = sys_get_temp_dir().'/f181_exc.xlsx'; $fallo = false;
try { XlsxFlujo::escribir($d2, 'Prueba', [['A', 'B']], ['x'], (function () { yield [1]; throw new RuntimeException('falla a mitad del flujo'); })()); } catch (\Throwable) { $fallo = true; }
$ver('Q06-04', 'Excepción a mitad de la exportación: no se entrega un libro incompleto y se limpian los temporales', $fallo && !is_file($d2) && count(glob(sys_get_temp_dir().'/anfeca_xlsx_*') ?: []) === $tmps0);

exec('rm -rf '.escapeshellarg($TMP).' '.escapeshellarg("$store/evaluaciones"));
printf("\nRESUMEN F181-EVIDENCIAS: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
