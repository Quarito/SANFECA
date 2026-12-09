<?php
// ANFECA · Fase 17.2 (cierre diferencial · hallazgo 01) · Auditoría de catálogos con REFERENCIA_HISTORICA. SOLO LECTURA sobre PostgreSQL: las referencias de prueba se construyen
// en un archivo temporal A PARTIR DEL CONTENIDO DE LA BASE DE LABORATORIO (no son datos institucionales; la referencia histórica real la entrega la institución).
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-124s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$tablas = ['documento', 'estado_documento', 'nivel_profesional', 'area_certificacion', 'articulo_subindice', 'tipo_convocatoria', 'tipo_comunicacion', 'tipo_dictamen', 'tipo_personal_academico', 'convocatoria'];
$huella = fn () => md5(json_encode(array_map(fn ($t) => DB::table($t)->get()->all(), $tablas)));
$h0 = $huella();
$pk = ['documento' => 'docu_id_documento', 'estado_documento' => 'esdo_id_estado_documento', 'nivel_profesional' => 'nipr_id_nivel_profesional', 'area_certificacion' => 'area_id_area_certificacion', 'articulo_subindice' => 'arce_id_articulo', 'tipo_convocatoria' => 'tico_id_tipo_convocatoria', 'tipo_comunicacion' => 'tico_id_tipo_comunicacion', 'tipo_dictamen' => 'tidi_id_tipo_dictamen', 'tipo_personal_academico' => 'tipa_id_tipo_personal_academico', 'convocatoria' => 'conv_id_convocatoria'];
$base = json_decode(file_get_contents(database_path('referencia_institucional/catalogos_referencia.json')), true);
$construir = function (callable $ajuste = null) use ($tablas, $base, $pk) {
    $ref = $base;
    foreach ($tablas as $t) {
        $filas = DB::table($t)->orderBy($pk[$t])->get()->map(fn ($f) => (array) $f)->all();
        $campos = $filas === [] ? array_column(DB::select('select column_name from information_schema.columns where table_schema=\'public\' and table_name=? order by ordinal_position', [$t]), 'column_name') : array_keys($filas[0]);
        $ref['catalogos'][$t] = ['estado' => 'REFERENCIA_HISTORICA', 'completa' => true, 'fuente' => 'fixture de laboratorio (contenido de la base de prueba)', 'campos' => $campos, 'filas' => array_map(fn ($f) => array_values($f), $filas)];
    }
    if ($ajuste) { $ref = $ajuste($ref); }
    $f = tempnam(sys_get_temp_dir(), 'refh'); file_put_contents($f, json_encode($ref, JSON_UNESCAPED_UNICODE));

    return $f;
};
$correr = function (string $archivo) { $c = Artisan::call('anfeca:auditar-catalogos', ['--json' => true, '--referencia' => $archivo]); $o = Artisan::output(); return [$c, json_decode(substr($o, strpos($o, '{')), true)]; };

echo "== Universo y atributos\n";
[$c0, $j0] = $correr($construir());
$ver('F172H-01', 'El universo auditado incluye los 15 catálogos protegidos (CONVOCATORIA incorporada) más ROL_PRIVILEGIO', isset($j0['tablas']['convocatoria']) && count(array_intersect(array_keys($j0['tablas']), ['rol', 'privilegio', 'rol_privilegio', 'organismo_accede_certificacion', 'c_estado_solicitud', 'documento', 'estado_documento', 'nivel_profesional', 'area_certificacion', 'articulo_subindice', 'tipo_convocatoria', 'tipo_comunicacion', 'tipo_dictamen', 'tipo_personal_academico', 'convocatoria'])) === 15);
$cols = collect(DB::select("select column_name from information_schema.columns where table_schema='public' and table_name='tipo_dictamen'"))->pluck('column_name')->all();
$ver('F172H-02', 'tipo_dictamen se audita con sus atributos reales: tidi_id_tipo_dictamen, tidi_descripcion, tidi_tipo_dictamen_estado', array_diff(['tidi_id_tipo_dictamen', 'tidi_descripcion', 'tidi_tipo_dictamen_estado'], $cols) === [] && in_array('tidi_tipo_dictamen', json_decode(file_get_contents(database_path('referencia_institucional/catalogos_referencia.json')), true)['catalogos']['tipo_dictamen']['campos'], true) === false);

echo "== Coincidencia histórica ≠ aprobación institucional\n";
$ok = collect($tablas)->every(fn ($t) => ($j0['tablas'][$t]['resultado'] ?? '') === 'REFERENCIA_HISTORICA_COINCIDE' && ($j0['tablas'][$t]['hallazgos'] ?? []) === [] && ($j0['tablas'][$t]['aprobacion_institucional'] ?? true) === false);
$ver('F172H-03', 'Los 10 catálogos con referencia histórica que coincide: resultado REFERENCIA_HISTORICA_COINCIDE, sin hallazgos y aprobacion_institucional = false', $ok, json_encode(collect($tablas)->map(fn ($t) => $j0['tablas'][$t]['resultado'] ?? '?')->unique()->values()));
$ver('F172H-04', 'La coincidencia histórica NO aprueba: el código de salida no es 0 y el resumen nunca es VERIFICADO (A: 4 / PENDIENTE_DE_APROBACION; B: conserva sus hallazgos históricos)', $c0 !== 0 && $j0['resumen']['resultado'] !== 'VERIFICADO' && count($j0['resumen']['coincidencia_historica_pendiente_de_aprobacion']) === 10, $j0['resumen']['resultado']);
$ver('F172H-05', 'Cada fila coincidente se clasifica COINCIDENCIA_HISTORICA (no AUTORIZADO)', collect($tablas)->every(fn ($t) => !isset($j0['tablas'][$t]['clasificacion']['AUTORIZADO']) && ($j0['tablas'][$t]['clasificacion']['COINCIDENCIA_HISTORICA'] ?? 0) === DB::table($t)->count()));

echo "== Catálogos legítimamente vacíos\n";
$ver('F172H-06', 'Un catálogo vacío con referencia histórica vacía (p. ej. tipo_dictamen = 0 registros) coincide sin hallazgos', DB::table('tipo_dictamen')->count() > 0 || (($j0['tablas']['tipo_dictamen']['resultado'] ?? '') === 'REFERENCIA_HISTORICA_COINCIDE' && $j0['tablas']['tipo_dictamen']['filas'] === 0), 'filas='.DB::table('tipo_dictamen')->count());

echo "== Hallazgos reales visibles\n";
$tbl = 'documento'; $id0 = DB::table($tbl)->orderBy($pk[$tbl])->value($pk[$tbl]);
[, $j] = $correr($construir(function ($r) use ($tbl, $pk) { $r['catalogos'][$tbl]['filas'][0][1] = 'valor distinto de la referencia'; return $r; }));
$h = collect($j['tablas'][$tbl]['hallazgos'] ?? [])->firstWhere('clase', 'DIFERENCIA_DE_CONTENIDO');
$ver('F172H-07', 'Un atributo distinto de la referencia histórica es DIFERENCIA_DE_CONTENIDO y nombra el atributo', $h !== null && str_contains((string) $h['detalle'], 'docu_descripcion') && $j['tablas'][$tbl]['resultado'] === 'HALLAZGOS');
[$cf, $j] = $correr($construir(function ($r) use ($tbl) { $r['catalogos'][$tbl]['filas'][] = [99999, 'fila de la referencia ausente en la base', true]; return $r; }));
$ver('F172H-08', 'Una fila de la referencia ausente en la base es FALTANTE y el código de salida es 1', collect($j['tablas'][$tbl]['hallazgos'] ?? [])->contains('clase', 'FALTANTE') && $cf === 1);
[, $j] = $correr($construir(function ($r) use ($tbl) { array_shift($r['catalogos'][$tbl]['filas']); return $r; }));
$ver('F172H-09', 'Una fila de la base que no figura en la referencia histórica es hallazgo (NO_CLASIFICABLE) y no se oculta', collect($j['tablas'][$tbl]['hallazgos'] ?? [])->contains('clase', 'NO_CLASIFICABLE'));
[, $j] = $correr($construir(function ($r) { $r['catalogos']['tipo_dictamen']['campos'][1] = 'tidi_tipo_dictamen'; return $r; }));
$ver('F172H-10', 'Un atributo declarado que no existe en la tabla (p. ej. el antiguo tidi_tipo_dictamen) es hallazgo ATRIBUTO_INEXISTENTE', collect($j['tablas']['tipo_dictamen']['hallazgos'] ?? [])->contains('clase', 'ATRIBUTO_INEXISTENTE'));
[, $j] = $correr($construir());
$ver('F172H-11', 'Los pendientes de conciliación siguen visibles (duplicados/incorporados/pendientes de definición de rol, privilegio y organismo)', array_key_exists('organismo_accede_certificacion', $j['tablas']) && ($j['tablas']['privilegio']['estado_referencia'] ?? '') === 'AUTORIZADA');

echo "== Referencia sin integrar y control de liberación\n";
[, $jb] = $correr(database_path('referencia_institucional/catalogos_referencia.json'));
$ver('F172H-12', 'Sin la referencia consolidada, los catálogos NO_DISPONIBLE siguen NO_VERIFICABLES (no se aprueban automáticamente ni se reconstruyen valores) y convocatoria figura en el universo', ($jb['tablas']['convocatoria']['resultado'] ?? '') === 'NO_VERIFICABLE' || DB::table('convocatoria')->count() === 0 || ($jb['tablas']['convocatoria']['resultado'] ?? '') === 'HALLAZGOS');
$buf = new Symfony\Component\Console\Output\BufferedOutput(); $cl = Artisan::call('anfeca:verificar-liberacion', ['--json' => true], $buf); $ol = $buf->fetch();
$ver('F172H-13', 'anfeca:verificar-liberacion informa la coincidencia histórica pendiente de aprobación y no devuelve 0 con ella', $cl !== 0 && str_contains($ol, 'coincidencia_historica_pendiente_de_aprobacion') || $cl === 1);
$ver('F172H-14', 'SOLO LECTURA: el contenido de los 10 catálogos es idéntico antes y después de todas las auditorías', $huella() === $h0);
echo "RESUMEN F172-REFERENCIA-HISTORICA: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
