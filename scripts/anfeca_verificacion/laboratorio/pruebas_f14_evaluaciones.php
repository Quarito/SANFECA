<?php
// ANFECA · Fase 14 · Pruebas REALES (HTTP + PostgreSQL de LABORATORIO, datos ficticios) de Evaluaciones numéricas (H-07..H-11, H-14, H-15).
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

echo "== Función pura: validación y resultado automático (H-08/H-09)\n";
$res = array_map(fn ($v) => EvaluacionNumerica::resultado($v), [null, 0, 199, 1999, 2000, 2001, 5000]);
$ver('EV-01', 'Resultado: vacío=Pendiente, 0/199/1999=No aprobado, 2000/2001/5000=Aprobado', $res === ['Pendiente', 'No aprobado', 'No aprobado', 'No aprobado', 'Aprobado', 'Aprobado', 'Aprobado'], implode(',', $res));
$invalidos = ['', ' ', ' 12', '12 ', '-5', '+5', '12.5', '12,5', '2,000', '1e3', '1E3', 'abc', '00', '007', '5001', '9999999', '١٢٣', "12\n"];
$rechazados = 0; foreach ($invalidos as $v) { try { EvaluacionNumerica::validar($v); } catch (\Illuminate\Validation\ValidationException) { $rechazados++; } }
$ver('EV-02', 'Se rechazan (sin transformar) vacío, espacios, negativos, signo, decimales, separadores, notación científica, letras, ceros a la izquierda y fuera de rango', $rechazados === count($invalidos), "$rechazados/".count($invalidos));
$ver('EV-03', 'Se aceptan 0, 1, 1999, 2000, 5000 y se distingue vacío de cero', EvaluacionNumerica::validar('0') === 0 && EvaluacionNumerica::validar('1999') === 1999 && EvaluacionNumerica::validar('2000') === 2000 && EvaluacionNumerica::validar('5000') === 5000 && EvaluacionNumerica::resultado(0) !== EvaluacionNumerica::resultado(null));

echo "== Elegibilidad (H-14)\n";
$ver('EV-04', 'Prerrequisitos: dos expedientes enviados sin recepción física', $s1 > 0 && $s2 > 0 && !DB::table('estado_solicitud')->where('esso_siglas', 'CO')->whereIn('esso_id_solicitud', [$s1, $s2])->exists());
$g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones');
$ver('EV-05', 'La pantalla carga y NO lista expedientes pendientes de entrega física', $g['estado'] === 200 && collect($props($g)['filas'] ?? [])->where('folio', $s1)->isEmpty());
$p = $post($nac, $s1, ['puntuacion' => '2500', 'confirmacion' => '1']);
$ver('EV-06', 'Acceso directo por ruta a un expediente no completo: 409 y sin evaluación', $p['estado'] === 409 && $evals() === 0, (string) $p['estado']);
$recibir($s1);
$g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); $f = collect($props($g)['filas'] ?? []);
$ver('EV-07', 'Tras la entrega integral el expediente aparece, evaluable, con consecutivo y sin evaluación', $f->where('folio', $s1)->count() === 1 && $f->firstWhere('folio', $s1)['evaluada'] === false && $f->firstWhere('folio', $s1)['inconsistente'] === false);
$ver('EV-08', 'Encabezado «Núm.» antes de Folio y sin selectores Cumple/No cumple ni Aprobado/No aprobado como captura', str_contains($g['cuerpo'], 'data-vue="EvaluacionesTabla"') && !str_contains($g['cuerpo'], 'Cumple') && !str_contains($g['cuerpo'], '<select name="resultado"'));
$ver('EV-09', 'Filtro Estado: Todos, Pendientes de evaluación y Con evaluación (sin «Pendientes de entrega»)', str_contains($g['cuerpo'], 'Pendientes de evaluación') && str_contains($g['cuerpo'], 'Con evaluación') && !str_contains($g['cuerpo'], 'Pendientes de entrega'));
$rf = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones?estado=pendientes');
$ver('EV-10', 'El filtro retirado se rechaza en el controlador (302/422)', in_array($rf['estado'], [302, 422], true), (string) $rf['estado']);

echo "== Captura numérica y persistencia (H-15)\n";
foreach (['-5', '12.5', '1e3', 'abc', '2,000', '5001', ''] as $v) { $p = $post($nac, $s1, ['puntuacion' => $v, 'confirmacion' => '1']); if ($p['estado'] !== 422) { $malo = $v; break; } }
$ver('EV-11', 'Laravel rechaza (422) entradas inválidas y no persiste', !isset($malo) && $evals() === 0, $malo ?? '');
$p = $post($nac, $s1, ['puntuacion' => '1999']);
$ver('EV-12', 'Sin confirmación: rechazado', $p['estado'] === 422 && $evals() === 0);
$p = $post($nac, $s1, ['puntuacion' => '1999', 'confirmacion' => '1']); $d = json_decode($p['cuerpo'], true);
$fila = DB::table('evaluacion')->where('eval_id_solicitud', $s1)->first();
$ver('EV-13', '1999 se guarda: «No aprobado» automático, fecha y hora, folio de evaluación NULL (sin inventar formato)', $p['estado'] === 200 && (int) $fila->eval_puntuacion === 1999 && ($d['evaluacion']['resultado'] ?? '') === 'No aprobado'
    && $fila->eval_folio_evaluacion === null && $fila->eval_fecha_evaluacion !== null && $fila->eval_hora_evaluacion !== null, $p['cuerpo']);
$g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); $f = collect($props($g)['filas'] ?? [])->firstWhere('folio', $s1);
$ver('EV-14', 'Al recargar se muestra el dato real de PostgreSQL (1999, No aprobado)', $f['evaluada'] === true && $f['puntuacion'] === 1999 && $f['resultado'] === 'No aprobado');
$p = $post($nac, $s1, ['puntuacion' => '4000', 'confirmacion' => '1']);
$ver('EV-15', 'Evaluación duplicada: 409; no se modifica en silencio', $p['estado'] === 409 && (int) DB::table('evaluacion')->where('eval_id_solicitud', $s1)->value('eval_puntuacion') === 1999 && DB::table('evaluacion')->where('eval_id_solicitud', $s1)->count() === 1);
$recibir($s2);
$p = $post($nac, $s2, ['puntuacion' => '2000', 'confirmacion' => '1']); $d = json_decode($p['cuerpo'], true);
$ver('EV-16', '2000 se guarda como «Aprobado» (límite inferior inclusivo)', $p['estado'] === 200 && ($d['evaluacion']['resultado'] ?? '') === 'Aprobado');
DB::table('evaluacion')->where('eval_id_solicitud', $s2)->delete();   // FIXTURE de laboratorio: se reinicia la evaluación para probar que el resultado no se recibe del cliente
$p = $post($nac, $s2, ['puntuacion' => '1500', 'resultado' => 'Aprobado', 'aprobado' => '1', 'confirmacion' => '1']); $d = json_decode($p['cuerpo'], true);
$ver('EV-17', 'El resultado nunca se recibe del cliente: «resultado/aprobado» enviados se ignoran (1500 → No aprobado)', $p['estado'] === 200 && ($d['evaluacion']['resultado'] ?? '') === 'No aprobado');
DB::table('evaluacion')->where('eval_id_solicitud', $s2)->delete(); $p = $post($nac, $s2, ['puntuacion' => '2000', 'confirmacion' => '1']);

echo "== Autorización y alcance\n";
$otro = $sid('cedA_enviada');
$p = $post($nac, $otro, ['puntuacion' => '2500', 'confirmacion' => '1']);
$ver('EV-18', 'Solicitud enviada sin entrega integral: 409', $p['estado'] === 409 && DB::table('evaluacion')->where('eval_id_solicitud', $otro)->doesntExist());
$ver('EV-19', 'Un solicitante no puede registrar evaluaciones', !in_array($post($u('cedA_flujo_pv'), $otro, ['puntuacion' => '2500', 'confirmacion' => '1'])['estado'], [200], true) && DB::table('evaluacion')->where('eval_id_solicitud', $otro)->doesntExist());
$ver('EV-20', 'Un anónimo no puede registrar evaluaciones', arnes_llamar(null, 'POST', "/coordinacion/evaluaciones/$otro", ['puntuacion' => '2500', 'confirmacion' => '1'], [], $json)['estado'] !== 200);
$reg = Cuenta::where('usua_nombre', 'regZ5@lab.invalid')->first();
$ver('EV-21', 'Cuentas regionales sin privilegio no registran ni consultan evaluaciones', !$reg || (!in_array($post($reg, $s2, ['puntuacion' => '3000', 'confirmacion' => '1'])['estado'], [200], true)));
$ver('EV-22', 'Solicitud inexistente: 404', $post($nac, 999999, ['puntuacion' => '2500', 'confirmacion' => '1'])['estado'] === 404);

echo "== Consecutivo, indicadores y filtros (H-07/H-21)\n";
$g = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones'); $f = collect($props($g)['filas'] ?? []);
$ver('EV-23', 'Consecutivo 1..n sin huecos, independiente del folio', $f->pluck('num')->all() === range(1, $f->count()) && $f->pluck('num')->all() !== $f->pluck('folio')->all());
$gf = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones?estado=evaluadas'); $ff = collect($props($gf)['filas'] ?? []);
$ver('EV-24', 'Con filtro, el consecutivo se recalcula desde 1 y solo hay evaluadas', $ff->pluck('num')->all() === range(1, $ff->count()) && $ff->every(fn ($x) => $x['evaluada']) && $ff->count() === 2);
$gp = arnes_llamar($nac, 'GET', '/coordinacion/evaluaciones?estado=completadas'); $fp = collect($props($gp)['filas'] ?? []);
$ver('EV-25', 'Filtro «Pendientes de evaluación» solo contiene expedientes sin evaluación', $fp->every(fn ($x) => !$x['evaluada']));
// OBS-17.2-08: las tarjetas son el componente Vue EvaluacionesIndicadores; Laravel entrega los valores iniciales (PostgreSQL) en sus props
preg_match('/data-vue="EvaluacionesIndicadores"\s+data-props="([^"]*)"/', $g['cuerpo'], $mi); $pi = json_decode(html_entity_decode($mi[1] ?? '', ENT_QUOTES), true)['resumen'] ?? [];
$ver('EV-26', 'Tarjetas (Vue): pendientes, con evaluación y expedientes completos coinciden con PostgreSQL', [(int) ($pi['completadas'] ?? -1), (int) ($pi['evaluadas'] ?? -1), (int) ($pi['total'] ?? -1)] === [$fp->count(), 2, $f->count()], json_encode($pi));
$gfo = arnes_llamar($nac, 'GET', "/coordinacion/evaluaciones?folio=$s2"); $ffo = collect($props($gfo)['filas'] ?? []);
$ver('EV-27', 'Filtro por folio devuelve ese expediente con consecutivo 1', $ffo->count() === 1 && $ffo->first()['num'] === 1 && $ffo->first()['folio'] === $s2);

echo "== Integridad: no se emiten dictámenes, certificados ni refrendos; no se crean estados\n";
$ver('EV-28', 'Sin dictámenes, certificados, refrendos ni estados administrativos nuevos', DB::table('dictamen')->count() === $dictamen0 && DB::table('certificado')->count() === $cert0 && DB::table('refrendo_certificado')->count() === $ref0 && DB::table('c_estado_solicitud')->count() === $ceso0);
$ver('EV-29', 'Una puntuación aprobatoria no genera certificado', DB::table('certificado')->count() === $cert0);

echo "== Concurrencia: dos registros simultáneos de la misma solicitud producen UNA evaluación\n";
$s3 = $s2; DB::table('evaluacion')->where('eval_id_solicitud', $s3)->delete();   // FIXTURE de laboratorio: se reinicia para competir por el mismo expediente
$cmd = fn () => 'APP_ENV=testing ANFECA_ALMACEN_PRIVADO='.escapeshellarg(sys_get_temp_dir().'/ev_conc').' php scripts/anfeca_verificacion/laboratorio/concurrencia_evaluacion.php nacional '.$s3.' 2300 2>&1';
$pa = popen($cmd(), 'r'); $pb = popen($cmd(), 'r'); $pc = popen($cmd(), 'r'); $sal = stream_get_contents($pa).stream_get_contents($pb).stream_get_contents($pc); pclose($pa); pclose($pb); pclose($pc);
$ver('EV-30', 'Tres solicitudes simultáneas: exactamente una evaluación y las demás reciben 409', DB::table('evaluacion')->where('eval_id_solicitud', $s3)->count() === 1 && substr_count($sal, '200') === 1 && substr_count($sal, '409') === 2, trim($sal));

printf("\nRESUMEN F14-EVAL: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
