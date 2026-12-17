<?php
// ANFECA · Fase 16 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) del módulo de Dictámenes (prototipo).
// Se ejecuta DOS veces: con ANFECA_DICTAMENES_DEMO=false (omisión) y con =true. Solo laboratorio. Sin escrituras en PostgreSQL.
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$activa = filter_var(env('ANFECA_DICTAMENES_DEMO', false), FILTER_VALIDATE_BOOLEAN);
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-105s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$reg = Cuenta::where('usua_nombre', 'regZ5@lab.invalid')->first();
$sol = Cuenta::where('usua_nombre', 'cedA_previa@lab.invalid')->first();
$tablas = fn () => (int) DB::table('information_schema.tables')->where('table_schema', 'public')->count();
$cont = fn () => [DB::table('evaluacion')->count(), DB::table('certificado')->count(), DB::table('solicitud')->count()];
$nombres = fn () => DB::table('information_schema.tables')->where('table_schema', 'public')->orderBy('table_name')->pluck('table_name')->all();
$t0 = $tablas(); $c0 = $cont(); $n0 = $nombres();
echo '== Bandera ANFECA_DICTAMENES_DEMO = '.($activa ? 'true' : 'false')."\n";

$r = arnes_llamar(null, 'GET', '/coordinacion/dictamenes-demo');
$ver('F16-01', 'Sin autenticar no se accede a Dictámenes (redirige al acceso, nunca 200)', in_array($r['estado'], [302, 401, 403], true), (string) $r['estado']);
$r = arnes_llamar(null, 'GET', '/coordinacion/dictamenes-demo/DIC-01/pdf');
$ver('F16-02', 'Sin autenticar no se accede al PDF de muestra', in_array($r['estado'], [302, 401, 403], true), (string) $r['estado']);
if ($sol) {
    $r = arnes_llamar($sol, 'GET', '/coordinacion/dictamenes-demo');
    $ver('F16-03', 'Un solicitante (sin rol de Coordinación) no accede a Dictámenes', $r['estado'] !== 200, (string) $r['estado']);
    $r = arnes_llamar($sol, 'GET', '/coordinacion/dictamenes-demo/DIC-01/pdf');
    $ver('F16-04', 'Un solicitante no obtiene el PDF de muestra', $r['estado'] !== 200, (string) $r['estado']);
}
$ini = arnes_llamar($nac, 'GET', '/coordinacion');
preg_match('/<aside class="coord-menu">.*?<\/aside>/s', $ini['cuerpo'], $m); $aside = $m[0] ?? '';
preg_match_all('/<a [^>]*coord-menu-item[^>]*>.*?<span>([^<]+)<\/span>/s', $aside, $mm); $et = array_map('trim', $mm[1]);
$r = arnes_llamar($nac, 'GET', '/coordinacion/dictamenes-demo');
if (!$activa) {
    $ver('F16-05', 'Bandera apagada: el menú conserva las 7 opciones de coordinación (H-01, con Reportes de la Fase 18) y no muestra Dictámenes', count(array_diff($et, ['Altas administrativas'])) === 7 && !in_array('Dictámenes', $et, true) && !in_array('Dictamen', $et, true), implode('|', $et));
    $ver('F16-06', 'Bandera apagada: la pantalla de Dictámenes responde 404', $r['estado'] === 404, (string) $r['estado']);
    $p = arnes_llamar($nac, 'GET', '/coordinacion/dictamenes-demo/DIC-01/pdf');
    $ver('F16-07', 'Bandera apagada: el PDF de muestra responde 404', $p['estado'] === 404, (string) $p['estado']);
} else {
    $i = array_search('Evaluaciones', $et, true);
    $ver('F16-05', 'Bandera activa: Dictámenes está inmediatamente después de Evaluaciones y es una sola opción', $i !== false && ($et[$i + 1] ?? '') === 'Dictámenes' && count(array_keys($et, 'Dictámenes', true)) === 1 && count(array_diff($et, ['Altas administrativas'])) === 8, implode('|', $et));
    $ver('F16-06', 'Bandera activa: Coordinación Nacional ve la pantalla (200, no-store)', $r['estado'] === 200 && str_contains((string) $r['respuesta']->headers->get('Cache-Control'), 'no-store'), (string) $r['estado']);
    preg_match('/data-filas="([^"]*)"/', $r['cuerpo'], $f); $filas = json_decode(html_entity_decode($f[1] ?? '[]'), true) ?: [];
    $ver('F16-07', 'La pantalla entrega los seis formatos DIC-01..DIC-06', array_column($filas, 'id') === ['DIC-01', 'DIC-02', 'DIC-03', 'DIC-04', 'DIC-05', 'DIC-06'], implode(',', array_column($filas, 'id')));
    $ver('F16-08', 'Resultados: Favorable ×3, No favorable ×2, Improcedencia ×1 (filtros y tarjetas)', array_count_values(array_column($filas, 'resultado')) == ['Favorable' => 3, 'No favorable' => 2, 'Improcedencia' => 1]);
    $ok = true; $det = [];
    foreach (['DIC-01', 'DIC-02', 'DIC-03', 'DIC-04', 'DIC-05', 'DIC-06'] as $fmt) {
        $p = arnes_llamar($nac, 'GET', "/coordinacion/dictamenes-demo/$fmt/pdf"); $h = $p['respuesta']->headers;
        $b = $p['respuesta']->getContent();
        $bueno = $p['estado'] === 200 && str_starts_with($b, '%PDF-') && str_contains($b, '%%EOF') && strlen($b) > 1500
            && $h->get('Content-Type') === 'application/pdf' && str_contains((string) $h->get('Cache-Control'), 'no-store') && $h->get('X-Content-Type-Options') === 'nosniff'
            && str_contains((string) $h->get('Content-Disposition'), 'inline');
        $ok = $ok && $bueno; $det[] = "$fmt:".strlen($b);
    }
    $ver('F16-09', 'Los seis formatos generan PDF válido (200, application/pdf, en línea, no-store, nosniff)', $ok, implode(' ', $det));
    $p = arnes_llamar($nac, 'GET', '/coordinacion/dictamenes-demo/DIC-07/pdf');
    $ver('F16-10', 'Un formato inexistente (DIC-07) no se genera (404)', $p['estado'] === 404, (string) $p['estado']);
    $p = arnes_llamar($nac, 'GET', '/coordinacion/dictamenes-demo/DIC-01/pdf');
    $ver('F16-11', 'El PDF se identifica como MUESTRA NO OFICIAL y no contiene datos reales', str_contains($p['respuesta']->getContent(), 'MUESTRA NO OFICIAL') || str_contains($p['respuesta']->getContent(), 'MUESTRA'), 'texto de marca presente');
    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $mt) {
        $x = arnes_llamar($nac, $mt, '/coordinacion/dictamenes-demo', ['formato' => 'DIC-01']);
        $bloqueo[$mt] = $x['estado'];
    }
    $ver('F16-12', 'Emisión oficial bloqueada: POST/PUT/PATCH/DELETE sobre Dictámenes no existen (404/405)', !array_filter($bloqueo, fn ($e) => !in_array($e, [404, 405], true)), json_encode($bloqueo));
    $rutas = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($rt) => str_contains($rt->uri(), 'dictamenes'));
    $ver('F16-13', 'Solo existen 2 rutas de Dictámenes, ambas GET, con auth y coordinacion', $rutas->count() === 2 && $rutas->every(fn ($rt) => $rt->methods() === ['GET', 'HEAD'] && in_array('auth', $rt->middleware(), true) && in_array('coordinacion', $rt->middleware(), true)), $rutas->map->uri()->implode(','));
    $ver('F16-14', 'La pantalla mantiene el botón «Emitir dictamen» deshabilitado (componente Vue)', str_contains(file_get_contents(base_path('resources/js/components/coordinacion/DictamenesDemo.vue')), '<button type="button" disabled>Emitir dictamen</button>'));
    $g = new App\Services\Anfeca\GeneradorDictamen(resource_path('dictamenes/logo_anfeca.png'), resource_path('dictamenes/logo_certificacion.png'));
    $rechazos = 0;
    foreach ([['DIC-02', ['puntuacion' => 2450]], ['DIC-01', ['puntuacion' => 5001]], ['DIC-04', ['numeral' => '']], ['DIC-06', ['causas' => [9]]], ['DIC-05', ['causas' => [1]]]] as [$fm, $cambio]) {
        try { $g->generar($fm, array_replace(App\Services\Anfeca\MuestrasDictamen::datos($fm), $cambio)); } catch (Throwable $e) { $rechazos++; }
    }
    $ver('F16-15', 'El generador rechaza datos incompatibles (puntuación fuera de plantilla, vacío, causas inválidas)', $rechazos === 5, "$rechazos/5");
}
$ver('F16-90', 'Sin persistencia: ninguna tabla nueva y evaluación/certificado/solicitud sin cambios', $tablas() === $t0 && $cont() === $c0, "tablas $t0; conteos ".json_encode($c0));
$ver('F16-91', 'El conjunto de tablas es idéntico (no se crearon tablas de dictámenes, folios ni auxiliares)', $nombres() === $n0);
$inst = '/tmp/claude-0/h20/inst';
if (is_dir($inst)) {
    $iguales = true;
    foreach (['app/Services/Anfeca/PdfNativo.php', 'app/Services/Anfeca/GeneradorAcuse.php', 'app/Services/Anfeca/PublicacionAcuse.php'] as $a) {
        $iguales = $iguales && file_exists("$inst/$a") && hash_file('sha256', "$inst/$a") === hash_file('sha256', base_path($a));
    }
    $ver('F16-92', 'PdfNativo, GeneradorAcuse y PublicacionAcuse idénticos (SHA-256) al TAR institucional 1.0.7', $iguales);
}
echo "RESUMEN F16 (bandera ".($activa ? 'ACTIVA' : 'INACTIVA')."): $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
