<?php
// ANFECA · Fase 18 · Pruebas REALES (HTTP + PostgreSQL de LABORATORIO, datos ficticios) del módulo REPORTES (Bloque B): acceso, alcance nacional/regional, filtros,
// paginación, consistencia pantalla/exportación, XLSX real, protección de fórmulas, ceros iniciales, memoria y ausencia de escrituras.
use App\Models\Cuenta;
use App\Services\Coordinacion\ConsultaSolicitudes;
use App\Services\Coordinacion\ReportesCoordinacion;
use App\Services\Coordinacion\XlsxFlujo;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-5s | %-130s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$nac = $u('nacional'); $reg5 = $u('coord'); $reg7 = $u('coord.r04'); $json = ['Accept' => 'application/json'];
$api = fn (?Cuenta $c, string $tipo, array $q = []) => arnes_llamar($c, 'GET', "/coordinacion/api/reportes/$tipo?".http_build_query($q), [], [], $json);
$dec = fn (array $r) => json_decode($r['cuerpo'], true);
$exp = function (?Cuenta $c, string $tipo, array $q = []) { $r = arnes_llamar($c, 'GET', "/coordinacion/reportes/$tipo/exportar?".http_build_query($q)); $f = $r['respuesta'] instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? $r['respuesta']->getFile()->getPathname() : null; return [$r, $f]; };
$tablas = ['solicitud', 'persona', 'usuario', 'evaluacion', 'estado_solicitud', 'solicitud_documento', 'comunicacion', 'certificado'];
$cuentas = fn () => array_map(fn ($t) => DB::table($t)->count(), $tablas);
$leer = function (string $ruta) { $s = IOFactory::load($ruta); return ['datos' => $s->getSheet(0)->toArray(null, false, false, false), 'contexto' => $s->getSheet(1)->toArray(null, false, false, false), 'hoja' => $s]; };

echo "== R · menú y acceso\n";
$g = arnes_llamar($nac, 'GET', '/coordinacion'); $gr = arnes_llamar($reg5, 'GET', '/coordinacion');
$ver('R01', 'La opción «Reportes» aparece en el menú lateral (nacional y regional) con su icono y sin retirar los demás', str_contains($g['cuerpo'], 'Reportes') && str_contains($gr['cuerpo'], 'Reportes') && substr_count($g['cuerpo'], 'coord-menu-icono') >= 6 && str_contains($g['cuerpo'], 'Evaluaciones') && str_contains($g['cuerpo'], 'Seguimiento'));
$p = arnes_llamar($nac, 'GET', '/coordinacion/reportes');
$ver('R02', 'La pantalla REPORTES carga (encabezado, selector Registros/Solicitudes/Evaluaciones) y monta el componente Vue', $p['estado'] === 200 && str_contains($p['cuerpo'], 'REPORTES') && str_contains($p['cuerpo'], 'data-vue="ReportesCoordinacion"') && str_contains($p['cuerpo'], 'Registros') && str_contains($p['cuerpo'], 'Evaluaciones'));
$solic = $u('cedA_flujo_pv'); $tec = lab_admin_tecnico('r.tecnico@lab.invalid'); $tecB = Cuenta::find($tec->usua_id_usuario);
$den = [];
foreach (['solicitante' => $solic, 'anónimo' => null, 'técnico' => $tecB] as $n => $c) { foreach (['registros', 'solicitudes', 'evaluaciones'] as $t) { $r = $api($c, $t); $e = arnes_llamar($c, 'GET', "/coordinacion/reportes/$t/exportar"); if ($r['estado'] === 200 || $e['estado'] === 200) { $den[] = "$n/$t"; } } }
$antes = $cuentas();
$ver('R03', 'Solicitantes, anónimos y cuentas técnicas NO acceden (consulta, pantalla ni exportación)', $den === [] && arnes_llamar($tecB, 'GET', '/coordinacion/reportes')['estado'] !== 200, json_encode($den));
$ver('R04', 'Una ruta de tipo inexistente responde 404', $api($nac, 'inventado')['estado'] === 404);

echo "== R · alcance nacional / regional (determinado en el servidor)\n";
$cons = app(ConsultaSolicitudes::class);
$esp = ['solicitudes' => $cons->base($nac)->count(), 'registros' => app(\App\Services\Coordinacion\SeguimientoRegistros::class)->filas($nac)->count(), 'evaluaciones' => $cons->base($nac)->where('s.estado', 'enviado')->count()];
$ver('R05', 'Nacional: totales de Registros, Solicitudes y Evaluaciones coinciden con las consultas de origen', collect(['solicitudes', 'registros', 'evaluaciones'])->every(fn ($t) => ($dec($api($nac, $t))['meta']['total'] ?? -1) === $esp[$t]), json_encode($esp));
$esp5 = $cons->base($reg5)->count(); $r5 = $dec($api($reg5, 'solicitudes', ['por_pagina' => 50]));
$zonas5 = collect($r5['filas'] ?? [])->pluck(4)->unique()->values()->all();
$ver('R06', 'Regional (zona 5): solo ve su zona (total = su alcance) y ninguna fila de otra zona', ($r5['meta']['total'] ?? -1) === $esp5 && $esp5 < $esp['solicitudes'] && count($zonas5) <= 1, json_encode([$esp5, $zonas5]));
$ver('R07', 'Regional: filtrar por una zona AJENA o por «sin zona» se rechaza (403); manipular parámetros no amplía el alcance', $api($reg5, 'solicitudes', ['zona' => 'z7'])['estado'] === 403 && $api($reg5, 'solicitudes', ['zona' => 'sin_zona'])['estado'] === 403 && $api($reg5, 'evaluaciones', ['zona' => 'z7'])['estado'] === 403 && $api($reg5, 'registros', ['zona' => 'z7'])['estado'] === 403);
$ajena = $cons->base($nac)->whereNotIn('i.id', $cons->base($reg5)->whereNotNull('i.id')->pluck('i.id')->all() ?: [0])->whereNotNull('i.id')->value('i.id');
$ver('R08', 'Regional: pedir una institución de otra zona devuelve 0 resultados (sin fuga)', $ajena === null || ($dec($api($reg5, 'solicitudes', ['institucion' => $ajena]))['meta']['total'] ?? -1) === 0);
$ver('R09', 'Regional: el catálogo de zonas de la pantalla contiene solo su zona; el nacional incluye «Sin clasificar»', !str_contains(arnes_llamar($reg5, 'GET', '/coordinacion/reportes')['cuerpo'], 'sin_zona') && str_contains($p['cuerpo'], 'sin_zona'));
$regIds = array_column($r5['filas'] ?? [], 1); $ver('R10', 'Sin duplicados: cada folio aparece una sola vez en Solicitudes y en Evaluaciones', count($regIds) === count(array_unique($regIds)) && count(array_unique(array_column($dec($api($nac, 'evaluaciones', ['por_pagina' => 50]))['filas'], 1))) === count($dec($api($nac, 'evaluaciones', ['por_pagina' => 50]))['filas']));

echo "== R · filtros, paginación y consistencia\n";
$base = $dec($api($nac, 'solicitudes', ['por_pagina' => 10])); $fil = $base['filas'][0] ?? null;
$f1 = $dec($api($nac, 'solicitudes', ['folio' => $fil[1]]));
$ver('R11', 'Filtro por folio devuelve exactamente ese folio (consecutivo visual 1, distinto del folio)', ($f1['meta']['total'] ?? 0) === 1 && $f1['filas'][0][1] === $fil[1] && $f1['filas'][0][0] === 1);
$estados = ['borrador', 'enviado', 'completado']; $sumE = 0; foreach ($estados as $e) { $sumE += $dec($api($nac, 'solicitudes', ['estado' => $e]))['meta']['total']; }
$ver('R12', 'Filtro por estado general: la suma de los tres estados es el total (sin traslapes)', $sumE === $esp['solicitudes'], "$sumE/{$esp['solicitudes']}");
$ini = $dec($api($nac, 'solicitudes', ['tipo_tramite' => 'inicial']))['meta']['total']; $ref = $dec($api($nac, 'solicitudes', ['tipo_tramite' => 'refrendo']))['meta']['total'];
$ver('R13', 'Filtro por trámite/modalidad: primera vez + refrendo = total', $ini + $ref === $esp['solicitudes'] && $ini > 0 && $ref > 0, "$ini+$ref");
$ar = DB::table('area_certificacion')->pluck('area_id_area_certificacion')->all(); $sumA = 0; foreach ($ar as $a) { $sumA += $dec($api($nac, 'solicitudes', ['area' => $a]))['meta']['total']; }
$ver('R14', 'Filtro por área de conocimiento: la suma por área es el total', $sumA === $esp['solicitudes']);
$tp = DB::table('tipo_personal_academico')->where('tipa_estado', true)->pluck('tipa_id_tipo_personal_academico')->all(); $sumT = 0; foreach ($tp as $a) { $sumT += $dec($api($nac, 'solicitudes', ['tipo_personal' => $a]))['meta']['total']; }
$ver('R15', 'Filtro por tipo de personal: la suma por tipo es el total', $sumT === $esp['solicitudes']);
$a13 = $dec($api($nac, 'solicitudes', ['articulo' => 'art13']))['meta']['total']; $a14 = $dec($api($nac, 'solicitudes', ['articulo' => 'art14']))['meta']['total']; $an = $dec($api($nac, 'solicitudes', ['articulo' => 'ninguno']))['meta']['total'];
$ver('R16', 'Filtro por artículo: 13 + 14 + sin artículo = total (un expediente no se cuenta dos veces)', $a13 + $a14 + $an === $esp['solicitudes'], "$a13+$a14+$an");
$ver('R17', 'Filtro por institución y por zona restringen sin romper el total nacional', ($d = $dec($api($nac, 'solicitudes', ['institucion' => $cons->base($nac)->whereNotNull('i.id')->value('i.id')])))['meta']['total'] > 0 && $d['meta']['total'] <= $esp['solicitudes']);
$ver('R18', 'Filtro por rango de fechas: un rango futuro devuelve 0; fecha_hasta anterior a fecha_desde se rechaza (422)', $dec($api($nac, 'solicitudes', ['fecha_desde' => '2099-01-01']))['meta']['total'] === 0 && $api($nac, 'solicitudes', ['fecha_desde' => '2026-02-01', 'fecha_hasta' => '2026-01-01'])['estado'] === 422);
$ver('R19', 'Valores inválidos de filtros se rechazan (422): estado, trámite, convocatoria inexistente, por_pagina fuera de lista', $api($nac, 'solicitudes', ['estado' => 'x'])['estado'] === 422 && $api($nac, 'solicitudes', ['tipo_tramite' => 'x'])['estado'] === 422 && $api($nac, 'solicitudes', ['convocatoria' => 999999])['estado'] === 422 && $api($nac, 'solicitudes', ['por_pagina' => 1000])['estado'] === 422);
$pg1 = $dec($api($nac, 'solicitudes', ['por_pagina' => 10, 'pagina' => 1, 'tipo_tramite' => 'inicial'])); $pg2 = $dec($api($nac, 'solicitudes', ['por_pagina' => 10, 'pagina' => 2, 'tipo_tramite' => 'inicial']));
$ver('R20', 'Paginación con filtros conservados: mismo total, páginas distintas, consecutivo continuo y sin repetir folios', ($pg1['meta']['total'] ?? 0) === ($pg2['meta']['total'] ?? -1) && ($pg2['filas'][0][0] ?? 0) === 11 && !array_intersect(array_column($pg1['filas'], 1), array_column($pg2['filas'], 1)));
$ver('R21', 'Sin resultados: estructura vacía con total 0 (el componente muestra el mensaje)', ($z = $dec($api($nac, 'solicitudes', ['folio' => 99999999])))['meta']['total'] === 0 && $z['filas'] === [] && count($z['encabezados']) > 0);
$reg1 = $dec($api($nac, 'registros', ['situacion' => 'enviada']))['meta']['total']; $regT = array_sum(array_map(fn ($s) => $dec($api($nac, 'registros', ['situacion' => $s]))['meta']['total'], array_keys(\App\Services\Coordinacion\SeguimientoRegistros::CLASIFICACIONES)));
$ver('R22', 'Registros: la suma por situación del registro es el total y el filtro de situación funciona', $regT === $esp['registros'] && $reg1 >= 0, "$regT/{$esp['registros']}");

echo "== R · evaluaciones y situación de la evidencia Excel\n";
$env = $cons->base($nac)->where('s.estado', 'enviado')->orderBy('s.id')->pluck('s.id')->all(); [$sa, $sb] = [$env[0], $env[1]];
$store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/'); require_once getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php';
DB::table('evaluacion')->insert([['eval_id_solicitud' => $sa, 'eval_puntuacion' => 2500, 'eval_fecha_evaluacion' => '2026-03-02', 'eval_hora_evaluacion' => '09:30:00'], ['eval_id_solicitud' => $sb, 'eval_puntuacion' => 1500, 'eval_fecha_evaluacion' => '2026-03-03', 'eval_hora_evaluacion' => '10:15:00']]);
$ea = (int) DB::table('evaluacion')->where('eval_id_solicitud', $sa)->value('eval_id_evaluacion');
// 1.1.0: la frontera histórica (evaluaciones sin evidencia Excel) se fija con la base intacta; el banco inserta evaluaciones «anteriores», así que la frontera se coloca después de ellas.
app(\App\Services\Anfeca\AlmacenPrivado::class)->escribir('evaluaciones/corte.json', ['primera_evaluacion' => (int) DB::table('evaluacion')->max('eval_id_evaluacion') + 1, 'fijado' => now()->toIso8601String()]);
@mkdir("$store/evaluaciones/solicitud_$sa/evidencias", 0750, true); $x = lab_xlsx(sys_get_temp_dir().'/rep_ev.xlsx'); copy($x, "$store/evaluaciones/solicitud_$sa/evidencias/ev_$ea.xlsx");
app(\App\Services\Anfeca\AlmacenPrivado::class)->escribir("evaluaciones/solicitud_$sa/evidencias/ev_$ea.json", ['version' => 1, 'estado' => 'confirmada', 'solicitud' => $sa, 'evaluacion' => $ea, 'puntuacion' => 2500, 'nombre' => 'evidencia.xlsx', 'tamano' => filesize($x), 'sha256' => hash_file('sha256', $x), 'cargado' => '2026-03-02T09:30:00-06:00']);
$ev = $dec($api($nac, 'evaluaciones', ['por_pagina' => 50])); $fa = collect($ev['filas'])->firstWhere(1, $sa); $fb = collect($ev['filas'])->firstWhere(1, $sb);
$ver('R23', 'Evaluaciones: folio, puntaje, resultado (≥2000 Aprobado / <2000 No aprobado), fecha y situación de evidencia Excel', $fa[10] === 2500 && $fa[11] === 'Aprobado' && $fa[13] === 'Evidencia registrada' && $fb[10] === 1500 && $fb[11] === 'No aprobado' && $fb[13] === 'Evaluación histórica sin evidencia Excel' && $fa[12] === '02/03/2026 09:30', json_encode([$fa, $fb]));
$pend = collect($ev['filas'])->first(fn ($f) => $f[9] === 'Pendiente de evaluación');
$ver('R24', 'Evaluaciones sin evaluar: «Pendiente», sin puntaje ni consecutivo inventado; el folio nunca se confunde con el consecutivo', $pend !== null && $pend[10] === null && $pend[11] === 'Pendiente' && $pend[0] !== $pend[1] && !str_contains(json_encode($ev), 'folio_evaluacion'));
$ver('R25', 'Filtros de evaluación: estado, resultado y combinaciones (aprobado=1, no aprobado=1, evaluadas=2)', $dec($api($nac, 'evaluaciones', ['resultado' => 'aprobado']))['meta']['total'] === 1 && $dec($api($nac, 'evaluaciones', ['resultado' => 'no_aprobado']))['meta']['total'] === 1 && $dec($api($nac, 'evaluaciones', ['estado_evaluacion' => 'evaluada']))['meta']['total'] === 2 && $dec($api($nac, 'evaluaciones', ['estado_evaluacion' => 'pendiente']))['meta']['total'] === $esp['evaluaciones'] - 2);
$ver('R26', 'La respuesta no incluye rutas privadas, nombres de archivo internos, hashes ni identificadores de autorización', !preg_match('#(/tmp|/var/|evaluaciones/solicitud_|sha256|autorizacion|\.xlsx)#i', json_encode($ev)));

echo "== R · exportación XLSX\n";
[$r, $ruta] = $exp($nac, 'solicitudes', ['tipo_tramite' => 'refrendo']);
$disp = (string) $r['respuesta']->headers->get('Content-Disposition');
$ver('R27', 'Exporta un .xlsx REAL (firma ZIP, tipo MIME de Excel) con nombre ANFECA_Reporte_Solicitudes_AAAAMMDD_HHMMSS.xlsx', $r['estado'] === 200 && $ruta !== null && str_starts_with((string) file_get_contents($ruta, false, null, 0, 4), "PK\x03\x04") && preg_match('/ANFECA_Reporte_Solicitudes_\d{8}_\d{6}\.xlsx/', $disp) && str_contains((string) $r['respuesta']->headers->get('Content-Type'), 'spreadsheetml.sheet'), $disp);
$h = $ruta ? $leer($ruta) : ['datos' => [], 'contexto' => []];
$ver('R28', 'El libro tiene TODAS las filas filtradas (no solo la página), encabezados institucionales con acentos y consecutivo 1..n', count($h['datos']) - 1 === $ref && $h['datos'][0] === ReportesCoordinacion::ENCABEZADOS['solicitudes'] && $h['datos'][1][0] === 1 && end($h['datos'])[0] === $ref, count($h['datos']).' vs '.$ref);
$ctx = array_column($h['contexto'], 1, 0);
$ver('R29', 'Hoja Contexto: tipo de reporte, fecha/hora, alcance nacional, total y filtros aplicados', str_contains((string) ($ctx['Reporte'] ?? ''), 'Solicitudes') && preg_match('#\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}#', (string) ($ctx['Fecha y hora de generación'] ?? '')) && str_contains((string) ($ctx['Alcance'] ?? ''), 'Nacional') && (int) ($ctx['Total de registros exportados'] ?? 0) === $ref && ($ctx['Trámite'] ?? '') === 'Refrendo');
$mismo = $dec($api($nac, 'solicitudes', ['tipo_tramite' => 'refrendo', 'por_pagina' => 50])); $ok = true; foreach ($mismo['filas'] as $i => $fila) { foreach ($fila as $j => $v) { if ((string) ($h['datos'][$i + 1][$j] ?? '') !== (string) ($v ?? '')) { $ok = false; } } }
$ver('R30', 'Mismo criterio pantalla/exportación: las filas de la primera página coinciden celda por celda', $ok);
[$re, $rr] = $exp($reg5, 'solicitudes'); $hr = $rr ? $leer($rr) : ['datos' => []];
$ver('R31', 'Exportación REGIONAL: solo filas de su zona (mismo total que la pantalla) y el contexto indica alcance regional', $re['estado'] === 200 && count($hr['datos']) - 1 === $esp5 && str_contains((string) array_column($hr['contexto'] ?? [], 1, 0)['Alcance'], 'Regional'));
$ver('R32', 'La exportación respeta el control de alcance: zona ajena → 403 y no genera archivo', $exp($reg5, 'solicitudes', ['zona' => 'z7'])[0]['estado'] === 403);
foreach (['registros' => 'R33', 'evaluaciones' => 'R34'] as $t => $id) { [$rt, $fr] = $exp($nac, $t); $ht = $fr ? $leer($fr) : ['datos' => []]; $ver($id, "Exporta el reporte de $t: encabezados propios y todas las filas (".$esp[$t].')', $rt['estado'] === 200 && count($ht['datos']) - 1 === $esp[$t] && $ht['datos'][0] === ReportesCoordinacion::ENCABEZADOS[$t]); }
[, $fe] = $exp($nac, 'evaluaciones'); $he = $leer($fe); $filaA = collect($he['datos'])->first(fn ($f) => ($f[1] ?? null) === $sa);
$ver('R35', 'El Excel de evaluaciones incluye puntaje numérico, resultado y la situación de la evidencia (sin adjuntar archivos ni rutas)', $filaA && $filaA[10] === 2500 && $filaA[13] === 'Evidencia registrada' && !str_contains(json_encode($he['datos']), 'evidencias/'));
$bruto = ''; foreach (['solicitudes', 'registros', 'evaluaciones'] as $t) { [, $fx] = $exp($nac, $t); $bruto .= json_encode($leer($fx)['datos']); }
$ver('R36', 'Los libros NO contienen CURP, RFC, contraseñas, tokens, identificadores de autorización ni rutas privadas', !preg_match('/\b[A-Z]{4}\d{6}[HM][A-Z]{5}[A-Z0-9]\d\b/', $bruto) && !preg_match('/(contrase|password|token|autorizacion_id|\/tmp\/|storage\/app)/i', $bruto));

echo "== R · fórmulas, ceros iniciales, nulos y memoria\n";
$pid = DB::table('solicitud')->where('soli_id_solicitud', $sa)->value('soli_id_persona'); $nom0 = DB::table('persona')->where('pers_id_persona', $pid)->value('pers_nombre');
DB::table('persona')->where('pers_id_persona', $pid)->update(['pers_nombre' => '=HYPERLINK("http://127.0.0.1:9/x","clic")']);
[, $fi] = $exp($nac, 'solicitudes', ['folio' => $sa]); DB::table('persona')->where('pers_id_persona', $pid)->update(['pers_nombre' => $nom0]);
$hi = $leer($fi); $celda = $hi['hoja']->getSheet(0)->getCell('D2'); $zip = new ZipArchive(); $zip->open($fi); $hojaXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml'); $todo = ''; for ($i = 0; $i < $zip->numFiles; $i++) { $todo .= $zip->getNameIndex($i).'|'; }
$ver('R37', 'Protección contra inyección de fórmulas: un nombre que empieza con «=» se guarda como TEXTO (estilo quotePrefix), no como fórmula, sin hipervínculos ni enlaces externos', in_array($celda->getDataType(), ['s', 'inlineStr'], true) && str_starts_with((string) $celda->getValue(), '=HYPERLINK') && !str_contains($hojaXml, '<f>') && !str_contains($todo, 'externalLinks') && !str_contains($todo, 'hyperlink') && preg_match('/<c r="D2" s="3" t="inlineStr">/', $hojaXml) === 1, $celda->getDataType().'|'.substr($hojaXml, strpos($hojaXml, '<row r="2">'), 260));
$tmp = sys_get_temp_dir().'/rep_cero.xlsx'; XlsxFlujo::escribir($tmp, 'Prueba', [['Reporte', 'Ceros']], ['Núm.', 'Certificado', 'Fecha', 'Nulo', 'Puntos'], [[1, '00123', '02/03/2026 09:30', null, 2500], [2, '0045', null, '', 0]]);
$ht = $leer($tmp)['datos'];
$ver('R38', 'Ceros iniciales preservados como texto (00123, 0045), números como números, nulos como celdas vacías y acentos intactos', $ht[1][1] === '00123' && $ht[2][1] === '0045' && $ht[1][4] === 2500 && $ht[2][4] === 0 && ($ht[1][3] ?? null) === null && $ht[0][0] === 'Núm.' && $ht[1][2] === '02/03/2026 09:30');
memory_reset_peak_usage(); $m0 = memory_get_usage(true); $gen = (function () { for ($i = 1; $i <= 20000; $i++) { yield [$i, 'Nombre Largo Apellido '.$i, 'Institución de prueba con nombre extenso '.($i % 97), 'Zona '.($i % 7), 'Refrendo', 'Aprobado', 2000 + $i % 3000, null]; } })();
$big = sys_get_temp_dir().'/rep_grande.xlsx'; $n = XlsxFlujo::escribir($big, 'Grande', [['Reporte', 'Volumen']], ['Núm.', 'Nombre', 'Institución', 'Zona', 'Trámite', 'Resultado', 'Puntaje', 'Nulo'], $gen); $pico = memory_get_peak_usage(true) - $m0;
$info = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->listWorksheetInfo($big);
$ver('R39', 'Volumen: 20 000 filas se escriben en flujo (memoria acotada, < 64 MB) y el libro es legible', $n === 20000 && $pico < 64 * 1048576 && $info[0]['totalRows'] === 20001, 'pico='.round($pico / 1048576, 1).'MB tam='.round(filesize($big) / 1048576, 1).'MB');
$ver('R40', 'Solo lectura: ninguna tabla cambió por consultar y exportar (solo las evaluaciones de prueba insertadas)', array_slice($cuentas(), 0, 3) === array_slice($antes, 0, 3) && array_slice($cuentas(), 4) === array_slice($antes, 4));
DB::table('evaluacion')->whereIn('eval_id_solicitud', [$sa, $sb])->delete(); exec('rm -rf '.escapeshellarg("$store/evaluaciones"));
@unlink($tmp); @unlink($big);
printf("\nRESUMEN F18-REPORTES: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
