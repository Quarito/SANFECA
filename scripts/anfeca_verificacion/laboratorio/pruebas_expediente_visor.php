<?php
// ANFECA · Pruebas HTTP reales (kernel de Laravel + PostgreSQL de LABORATORIO) de autorización, expediente, acuse y visor.
// Solo laboratorio con datos ficticios (sembrar_datos_ficticios.php). Salida: tabla PRUEBA | ESPERADO | OBTENIDO | OK.
use App\Models\Cuenta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
if (!app()->environment('local', 'testing') || !str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);

// ---- preparación de laboratorio: roles/privilegios regionales SOLO para probar el código de aislamiento (no existen en 8097)
DB::transaction(function () {
    foreach ([[10, 'coordinador_zona_5'], [11, 'coordinador_zona_7']] as [$id, $n]) { DB::table('rol')->insertOrIgnore(['rol_id_rol' => $id, 'rol_nombre' => $n]); }
    foreach ([[10, 'alcance_zona_5'], [11, 'alcance_zona_7']] as [$id, $n]) { DB::table('privilegio')->insertOrIgnore(['priv_id_privilegio' => $id, 'priv_nombre' => $n, 'priv_descripcion' => 'laboratorio']); }
    $rp = (int) DB::table('rol_privilegio')->max('ropr_id_rol_privilegio');
    foreach ([[10, 1], [10, 2], [10, 10], [11, 1], [11, 2], [11, 11]] as $i => [$r, $p]) {
        if (!DB::table('rol_privilegio')->where(['ropr_id_rol' => $r, 'ropr_id_privilegio' => $p])->exists()) {
            DB::table('rol_privilegio')->insert(['ropr_id_rol_privilegio' => $rp + 1 + $i, 'ropr_id_rol' => $r, 'ropr_id_privilegio' => $p]);
        }
    }
    foreach (['regZ5' => [10, 'LAB0001'], 'regZ7' => [11, 'LAB0002']] as $k => [$rol, $in]) {
        if (!DB::table('usuario')->where('usua_nombre', "$k@lab.invalid")->exists()) {
            $pid = DB::table('persona')->insertGetId(['pers_id_institucion' => DB::table('institucion')->where('inst_numero_afiliacion', $in)->value('inst_id_institucion'),
                'pers_nombre' => 'Regional', 'pers_apellido_paterno' => $k, 'pers_curp' => strtoupper(substr("RG{$k}00000000000000000", 0, 18)), 'pers_rfc' => strtoupper(substr("RG{$k}0000000000", 0, 13)), 'pers_activo' => true], 'pers_id_persona');
            DB::table('usuario')->insert(['usua_id_persona' => $pid, 'usua_id_rol' => $rol, 'usua_nombre' => "$k@lab.invalid", 'usua_contrasenia' => 'x', 'usua_estatus' => 'DATOS_AUTORIZADOS']);
        }
    }
});
$u = fn (string $n) => Cuenta::where('usua_nombre', "$n@lab.invalid")->firstOrFail();
$sol = fn (string $n) => (int) DB::table('solicitud as s')->join('usuario as u', 'u.usua_id_persona', '=', 's.soli_id_persona')->where('u.usua_nombre', "$n@lab.invalid")->value('s.soli_id_solicitud');
$Z5 = $sol('solZ5'); $Z7 = $sol('solZ7'); $B5 = $sol('borZ5');

// documento real (PDF ficticio) para la solicitud Z5: constancia de antigüedad
$disco = app(App\Services\Anfeca\DocumentosPdm::class)->disco();
if (!DB::table('solicitud_documento')->where('socu_id_solicitud', $Z5)->exists()) {
    $docu = App\Services\Anfeca\Catalogo::documento('constancia_antiguedad_archivo');
    $socu = DB::table('solicitud_documento')->insertGetId(['socu_id_solicitud' => $Z5, 'socu_id_documento' => $docu, 'socu_fecha' => now()->toDateString(), 'socu_hora' => now()->format('H:i:s')], 'socu_id_documentacion');
    DB::table('estado_solicitud_documento')->insert(['esdo_id_documentacion' => $socu, 'esdo_id_estado_documento' => App\Services\Anfeca\Catalogo::estadoDocumento('CARGADO'), 'esdo_observacion' => 'Documento cargado por la persona solicitante.', 'esdo_fecha' => now()->toDateString(), 'esdo_hora' => now()->format('H:i:s')]);
    $disco->put("anfeca/expedientes/$Z5/$socu.pdf", "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
}

$resultados = []; $fallos = 0;
// Una instancia NUEVA de la aplicación por petición: el estado del guard de una petición no afecta a la siguiente.
$llamar = function (?Cuenta $usuario, string $uri) {
    $a = require getcwd().'/bootstrap/app.php';
    $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $a['auth']->shouldUse('web');
    if ($usuario) { $a['auth']->guard('web')->setUser($usuario); }
    $req = Request::create($uri, 'GET');
    if (str_contains($uri, '/api/')) { $req->headers->set('Accept', 'application/json'); }   // las API responden 422/401 JSON, no redirecciones
    $r = $a->make(Illuminate\Contracts\Http\Kernel::class)->handle($req);
    return [$r->getStatusCode(), $r];
};
$prueba = function (string $nombre, ?Cuenta $usuario, string $uri, $esperado, ?callable $extra = null) use (&$resultados, &$fallos, $llamar) {
    [$estado, $r] = $llamar($usuario, $uri);
    $ok = in_array($estado, (array) $esperado, true); $nota = '';
    if ($ok && $extra) { [$ok, $nota] = $extra($r); }
    $fallos += $ok ? 0 : 1;
    printf("%-4s | %-62s | esperado %-8s | obtenido %-4s %s\n", $ok ? 'OK' : 'FALLA', $nombre, implode('/', (array) $esperado), $estado, $nota);
};
$contiene = fn (array $si, array $no = []) => fn ($r) => (function () use ($r, $si, $no) {
    $c = $r->getContent(); foreach ($si as $t) { if (!str_contains($c, $t)) { return [false, "falta «{$t}»"]; } } foreach ($no as $t) { if (str_contains($c, $t)) { return [false, "sobra «{$t}»"]; } } return [true, '']; })();

$nac = $u('nacional'); $coord = $u('coord'); $a = $u('solZ5'); $b = $u('solZ7'); $r5 = $u('regZ5'); $r7 = $u('regZ7');
$socu = (int) DB::table('solicitud_documento')->where('socu_id_solicitud', $Z5)->value('socu_id_documentacion');

echo "== Autenticación y acceso por rol\n";
$prueba('sin sesión → expediente', null, "/coordinacion/solicitudes/$Z5", [302]);
$prueba('solicitante → bandeja de coordinación', $a, '/coordinacion/solicitudes', [403]);
$prueba('solicitante → API de solicitudes', $a, '/coordinacion/api/solicitudes', [403]);
$prueba('solicitante → expediente', $a, "/coordinacion/solicitudes/$Z5", [403]);
$prueba('rol «coordinador» (sin privilegios) → bandeja', $coord, '/coordinacion/solicitudes', [403]);
$prueba('rol «coordinador» (sin privilegios) → expediente', $coord, "/coordinacion/solicitudes/$Z5", [403]);
$prueba('coordinación → /registro/acuse del solicitante (no es suyo)', $nac, "/registro/acuse/$Z5", [403, 404, 302]);
$prueba('solicitante B → acuse del solicitante A (acuse propio ajeno)', $b, "/registro/acuse/$Z5", [404]);

echo "== Expediente (superusuario)\n";
$prueba('expediente enviada (primera vez)', $nac, "/coordinacion/solicitudes/$Z5", [200], $contiene(
    ['Acuse de recepción', 'Teléfono celular', '5500000000', 'Domicilio', 'Calle Ficticia 10 int. 2B', 'Entidad Ficticia', 'Comprobante de pago (digital)', 'Certificado histórico', 'No aplica'],
    ['fase 6.3', 'pendiente de definición']));
$prueba('expediente sin campus: no se muestra la etiqueta Campus', $nac, "/coordinacion/solicitudes/$Z5", [200], $contiene([], ['<dt>Campus</dt>']));
$prueba('expediente borrador: sin enlace de acuse', $nac, "/coordinacion/solicitudes/$B5", [200], $contiene([], ['data-acuse>']));
$prueba('expediente inexistente', $nac, '/coordinacion/solicitudes/999999', [404]);

echo "== Acuse (EXP-02)\n";
$prueba('acuse enviada → PDF', $nac, "/coordinacion/solicitudes/$Z5/acuse", [200], fn ($r) => [str_starts_with($r->getContent(), '%PDF-') && str_contains((string) $r->headers->get('Content-Type'), 'pdf') && str_contains((string) $r->headers->get('Cache-Control'), 'no-store'), 'PDF válido, no-store']);
$prueba('acuse borrador → 403', $nac, "/coordinacion/solicitudes/$B5/acuse", [403]);
$prueba('acuse inexistente → 404', $nac, '/coordinacion/solicitudes/999999/acuse', [404]);
$prueba('acuse sin sesión → login', null, "/coordinacion/solicitudes/$Z5/acuse", [302]);
$prueba('acuse como solicitante → 403', $a, "/coordinacion/solicitudes/$Z5/acuse", [403]);
$prueba('acuse coordinador sin privilegios → 403', $coord, "/coordinacion/solicitudes/$Z5/acuse", [403]);

echo "== Documentos y visor (EXP-07 a EXP-10)\n";
$campo = 'constancia_antiguedad_archivo';
$prueba('documento cargado → PDF en línea con cabeceras', $nac, "/coordinacion/solicitudes/$Z5/documentos/$campo", [200], function ($r) {
    $h = $r->headers; $ok = str_contains((string) $h->get('Content-Type'), 'application/pdf') && $h->get('X-Content-Type-Options') === 'nosniff' && str_contains((string) $h->get('Cache-Control'), 'no-store') && str_contains((string) $h->get('Content-Disposition'), 'inline');
    return [$ok, 'pdf/nosniff/no-store/inline'];
});
$prueba('descarga explícita → attachment', $nac, "/coordinacion/solicitudes/$Z5/documentos/$campo?descargar=1", [200], fn ($r) => [str_contains((string) $r->headers->get('Content-Disposition'), 'attachment'), 'attachment']);
$prueba('documento con token de versión alterado → 409', $nac, "/coordinacion/solicitudes/$Z5/documentos/$campo?v=alterado", [409]);
$prueba('campo inexistente → 404', $nac, "/coordinacion/solicitudes/$Z5/documentos/no_existe", [404]);
$prueba('campo con recorrido de ruta → 404', $nac, "/coordinacion/solicitudes/$Z5/documentos/..%2F..%2Fenv", [404]);
$prueba('documento válido sin archivo → 404', $nac, "/coordinacion/solicitudes/$Z5/documentos/titulo_origen_archivo", [404]);
$prueba('documento de borrador → 403', $nac, "/coordinacion/solicitudes/$B5/documentos/$campo", [403]);
$prueba('documento de la solicitud B con el archivo de A (correspondencia) → 404', $nac, "/coordinacion/solicitudes/$Z7/documentos/$campo", [404]);
$prueba('revisión documental desactivada → 404', $nac, "/coordinacion/solicitudes/$Z5/revision", [404]);

echo "== Aislamiento regional (roles de laboratorio; en 8097 NO existen)\n";
$prueba('regional Z5 → expediente Z5', $r5, "/coordinacion/solicitudes/$Z5", [200]);
$prueba('regional Z5 → expediente Z7 (otra zona)', $r5, "/coordinacion/solicitudes/$Z7", [404]);
$prueba('regional Z5 → documento Z7', $r5, "/coordinacion/solicitudes/$Z7/documentos/$campo", [404]);
$prueba('regional Z5 → acuse Z7', $r5, "/coordinacion/solicitudes/$Z7/acuse", [404]);
$prueba('regional Z7 → documento Z5', $r7, "/coordinacion/solicitudes/$Z5/documentos/$campo", [404]);
$prueba('regional Z7 → acuse Z5', $r7, "/coordinacion/solicitudes/$Z5/acuse", [404]);
$api = function (?Cuenta $x, string $q) use ($llamar) { [$e, $r] = $llamar($x, "/coordinacion/api/solicitudes?$q"); return [$e, json_decode($r->getContent(), true)]; };
foreach ([['regional Z5 ve solo su zona', $r5, '', [$Z5, $B5]], ['regional Z5 con zona=z7 → 403', $r5, 'zona=z7', 403], ['regional Z7 ve solo su zona', $r7, '', [$Z7]],
    ['superusuario ve todas', $nac, '', [$Z5, $Z7, $B5]]] as [$n, $x, $q, $esp]) {
    [$e, $j] = $api($x, $q); $folios = $e === 200 ? array_column($j['datos'], 'folio') : [];
    sort($folios); $ok = is_int($esp) ? $e === $esp : ($e === 200 && $folios === (function ($v) { sort($v); return $v; })($esp));
    $fallos += $ok ? 0 : 1; printf("%-4s | %-62s | obtenido %s %s\n", $ok ? 'OK' : 'FALLA', $n, $e, json_encode($folios));
}
echo "== Filtros de la bandeja (COORD-014/015/018) en PostgreSQL real\n";
foreach ([['área=1 (Contaduría)', 'area=1', [$Z5]], ['área=2', 'area=2', [$Z7]], ['área=3', 'area=3', [$B5]], ['área=4 vacía', 'area=4', []], ['tipo personal=1', 'tipo_personal=1', [$Z5, $Z7]],
    ['tipo personal=2 vacía', 'tipo_personal=2', [$B5]], ['área=1 + tipo=1', 'area=1&tipo_personal=1', [$Z5]], ['área=2 + estado=enviado + organismo ANFECA', 'area=2&estado=enviado&certificacion=ANFECA', [$Z7]],
    ['área=1 + estado=borrador (vacío)', 'area=1&estado=borrador', []], ['búsqueda general «Zona Siete» + área=2', 'q=Zona+Siete&area=2', [$Z7]]] as [$n, $q, $esp]) {
    [$e, $j] = $api($nac, $q); $f = $e === 200 ? array_column($j['datos'], 'folio') : []; sort($f); $s = $esp; sort($s);
    $ok = $e === 200 && $f === $s && $j['meta']['total'] === count($s); $fallos += $ok ? 0 : 1; printf("%-4s | %-62s | %s\n", $ok ? 'OK' : 'FALLA', $n, json_encode($f));
}
foreach ([['área fuera de catálogo → 422', 'area=99'], ['tipo de personal fuera de catálogo → 422', 'tipo_personal=99'], ['área no numérica → 422', "area=1'+or+1=1"]] as [$n, $q]) {
    [$e] = $api($nac, $q); $ok = $e === 422; $fallos += $ok ? 0 : 1; printf("%-4s | %-62s | obtenido %s\n", $ok ? 'OK' : 'FALLA', $n, $e);
}
[$e, $j] = $api($nac, 'area=1&por_pagina=10&orden=nombre&direccion=asc'); $ok = $e === 200 && ($j['datos'][0]['tipo_personal'] ?? null) === 'PTC';
$fallos += $ok ? 0 : 1; printf("%-4s | %-62s | tipo_personal=%s\n", $ok ? 'OK' : 'FALLA', 'siglas PTC en la tabla', $j['datos'][0]['tipo_personal'] ?? '-');
echo "\nRESUMEN: ".($fallos === 0 ? 'TODAS LAS PRUEBAS PASARON' : "$fallos FALLA(S)")."\n";
exit($fallos === 0 ? 0 : 1);
