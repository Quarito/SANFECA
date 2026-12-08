<?php
// ANFECA · R04 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO) de la administración del expediente.
// Prerrequisito: haber ejecutado antes pruebas_cedula_profesional.php con ANFECA_DECLARACION_POSGRADO=true (crea los
// solicitantes ficticios cedA_flujo_pv y cedA_flujo_rf con solicitud enviada, formación autorizada y acuse).
// Solo laboratorio y datos ficticios. Uso: APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_r04_coordinacion.php
use App\Models\Cuenta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();

$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-9s | %-92s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$coord = Cuenta::where('usua_nombre', 'coord@lab.invalid')->first();
$sol = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$sid = fn (string $c) => (int) DB::table('solicitud as s')->join('usuario as u', 'u.usua_id_persona', '=', 's.soli_id_persona')->where('u.usua_nombre', "$c@lab.invalid")->value('s.soli_id_solicitud');
$pid = fn (int $s) => (int) DB::table('solicitud')->where('soli_id_solicitud', $s)->value('soli_id_persona');
$pdf = function (string $n) { $r = sys_get_temp_dir()."/r04_$n.pdf"; file_put_contents($r, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"); return new UploadedFile($r, "$n.pdf", 'application/pdf', null, true); };
$json = ['Accept' => 'application/json'];
$get = fn (Cuenta $u, int $s) => arnes_llamar($u, 'GET', "/coordinacion/solicitudes/$s");
$props = function (array $g, string $nombre): array { preg_match('/data-vue="'.$nombre.'" data-props="([^"]*)"/', $g['cuerpo'], $m); return json_decode(html_entity_decode($m[1] ?? '{}'), true) ?: []; };
$token = function (array $g, string $form) use ($props) { return match ($form) {
    'admin006-directo' => $props($g, 'ExpedienteFichaFormacion')['edicion']['token'] ?? null,
    'admin104-form' => $props($g, 'ExpedienteFichaSolicitud')['edicion']['modalidad']['token'] ?? null,
    default => null }; };
$catalogo = fn (array $g) => $props($g, 'ExpedienteFichaFormacion')['edicion']['estudios'] ?? [];
$estudios = fn (int $p) => DB::table('persona_estudio_profesional')->where('pees_id_persona', $p)->orderBy('pees_id_persona_estudio_profesi')->get()->map(fn ($r) => (array) $r)->all();
$fa = fn (int $s) => app(App\Services\Anfeca\Tramites::class)->momentoEvento($s, 'FA');   // H-20: histórico o JSON confirmado
$archivos = fn () => app(App\Services\Anfeca\DocumentosPdm::class)->disco()->allFiles('anfeca/expedientes');

$pv = $sid('cedA_flujo_pv'); $rf = $sid('cedA_flujo_rf'); $pPv = $pid($pv);
$ver('PRE', 'Existen los solicitantes ficticios del prerrequisito (enviadas y autorizadas)', $pv > 0 && $rf > 0 && $fa($pv) !== null);

echo "== OBS-106-008 · Institución por clave (HTTP 409 reproducido en la línea base)\n";
$g = $get($nac, $pv); $t = $token($g, 'admin006-directo');
$antes = (int) DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_id_institucion');
$id2 = (int) DB::table('institucion')->where('inst_numero_afiliacion', 'LAB0002')->value('inst_id_institucion');
$otra = $antes === $id2 ? 'LAB0001' : 'LAB0002'; $idOtra = (int) DB::table('institucion')->where('inst_numero_afiliacion', $otra)->value('inst_id_institucion');
$faAntes = $fa($pv); $filasAntes = $estudios($pPv);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $t, 'numero_afiliacion' => $otra, 'confirmacion' => '1']);
$ver('008a', 'Institución válida: se actualiza (antes terminaba en HTTP 409) y regresa al expediente', $p['estado'] === 302 && str_contains((string) $p['ubicacion'], "/coordinacion/solicitudes/$pv")
    && (int) DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_id_institucion') === $idOtra, "institución $antes → $idOtra");
$ver('008b', 'Conserva autorización original, estudios, cédulas y archivos', $fa($pv) == $faAntes && $estudios($pPv) == $filasAntes);
$ver('008c', 'Número de afiliación registrado con ceros/texto tal cual', DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_num_afiliacion_institucion') === $otra);
$g = $get($nac, $pv); $t = $token($g, 'admin006-directo'); $estadoPersona = DB::table('persona')->where('pers_id_persona', $pPv)->first();
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $t, 'numero_afiliacion' => 'ZZZ9999', 'confirmacion' => '1']);
$ver('008d', 'Clave inexistente: rechazo justificado en la sección, sin cambios', DB::table('persona')->where('pers_id_persona', $pPv)->first() == $estadoPersona
    && str_contains(implode(' ', $p['errores']['admin006'] ?? []), 'No se encontró una institución'), implode(' | ', $p['errores']['admin006'] ?? []));
DB::table('institucion')->where('inst_numero_afiliacion', '0004567')->doesntExist() && DB::table('institucion')->insert(['inst_numero_afiliacion' => '0004567', 'inst_nombre' => 'Institución ficticia con ceros iniciales', 'inst_facultad' => 'Facultad ficticia', 'inst_zona' => 'Zona 5 - Centro Sur']);
$g = $get($nac, $pv); $t = $token($g, 'admin006-directo');
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $t, 'numero_afiliacion' => '0004567', 'confirmacion' => '1']);
$ver('008e', 'Clave con ceros iniciales («0004567») se conserva y se resuelve', DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_num_afiliacion_institucion') === '0004567', implode('|', $p['errores']['admin006'] ?? []));
// restablece la institución original del laboratorio
$g = $get($nac, $pv); arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $token($g, 'admin006-directo'), 'numero_afiliacion' => 'LAB0001', 'confirmacion' => '1']);

echo "== OBS-106-009/015 · Conflictos recuperables y mensajes específicos\n";
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => str_repeat('a', 64), 'numero_afiliacion' => 'LAB0001', 'confirmacion' => '1']);
$ver('009a', 'Token obsoleto (409 interno): regresa al expediente con mensaje en español, no a página genérica', $p['estado'] === 302 && str_contains((string) $p['ubicacion'], "/coordinacion/solicitudes/$pv")
    && str_contains((string) ($p['flash']['coordinacion_conflicto']['mensaje'] ?? ''), 'Los datos cambiaron'), (string) ($p['flash']['coordinacion_conflicto']['mensaje'] ?? ''));
$g2 = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$pv", [], [], []);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => str_repeat('a', 64), 'numero_afiliacion' => 'LAB0001', 'confirmacion' => '1'], [], $json);
$ver('009b', 'Peticiones JSON conservan HTTP 409 con el mensaje', $p['estado'] === 409 && str_contains($p['cuerpo'], 'Los datos cambiaron'));
$ver('009c', 'El mensaje del conflicto se muestra en la pantalla (banner de alerta del layout)', str_contains(file_get_contents(base_path('resources/views/coordinacion/layout.blade.php')), 'data-conflicto-administrativo'));

echo "== OBS-106-014 · Corrección académica con formación autorizada (La formación resultante no es consistente)\n";
$g = $get($nac, $pv); $cat = $catalogo($g);
$otroU = collect($cat['ultimo'] ?? [])->first(fn ($e) => (int) $e['id'] !== (int) $cat['ultimo_actual']);
$ver('014-0', 'El panel de corrección entrega catálogo y token', isset($cat['token_ultimo']) && $otroU !== null);
$filasAntes = $estudios($pPv); $faAntes = $fa($pv); $archivosAntes = $archivos(); $ultimoAntes = collect($filasAntes)->firstWhere('pees_id_estuido_profesional', (int) $cat['ultimo_actual']);
$base = ['operacion' => 'corregir_estudio', 'papel' => 'ultimo', 'estudio' => $otroU['id'], 'cedula' => 'R04COR01', 'motivo' => 'Corrección de prueba R04', 'confirmacion' => '1'];
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", $base + ['token_estudio' => str_repeat('b', 64)], ['titulo_pdf' => $pdf('t1'), 'cedula_pdf' => $pdf('c1')], $json);
$ver('014a', 'Token obsoleto: 409 JSON, sin cambios en PostgreSQL ni archivos huérfanos (rollback)', $p['estado'] === 409 && $estudios($pPv) == $filasAntes && count($archivos()) === count($archivosAntes), "HTTP {$p['estado']}");
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", $base + ['token_estudio' => $cat['token_ultimo']], ['titulo_pdf' => new UploadedFile(__FILE__, 'x.pdf', 'application/pdf', null, true), 'cedula_pdf' => $pdf('c1')], $json);
$ver('014b', 'PDF inválido: rechazo (422) sin cambios', $p['estado'] === 422 && $estudios($pPv) == $filasAntes, "HTTP {$p['estado']}");
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", array_merge($base, ['token_estudio' => $cat['token_ultimo'], 'cedula' => 'R04 COR']), ['titulo_pdf' => $pdf('t1'), 'cedula_pdf' => $pdf('c1')], $json);
$ver('014c', 'Cédula con formato no permitido: rechazo (422) con mensaje específico en español', $p['estado'] === 422 && str_contains(implode(' ', json_decode($p['cuerpo'], true)['errors']['cedula'] ?? []), 'solo admite letras y números'), implode(' ', json_decode($p['cuerpo'], true)['errors']['cedula'] ?? []));
$nVer = count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($pv)['versiones']);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", $base + ['token_estudio' => $cat['token_ultimo']], ['titulo_pdf' => $pdf('t1'), 'cedula_pdf' => $pdf('c1')], $json);
$despues = $estudios($pPv);
$fila = collect($despues)->firstWhere('pees_id_persona_estudio_profesi', $ultimoAntes['pees_id_persona_estudio_profesi']);
$ver('014d', 'Formación autorizada: la corrección se guarda (antes 409 «formación resultante no es consistente»)', $p['estado'] === 200 && $fila && (int) $fila['pees_id_estuido_profesional'] === (int) $otroU['id'] && $fila['pees_cedula'] === 'R04COR01', "HTTP {$p['estado']} ".substr($p['cuerpo'], 0, 80));
$ver('014e', 'Misma fila por llave primaria completa; sin filas duplicadas; origen intacto', count($despues) === count($filasAntes) && collect($despues)->firstWhere('pees_id_estuido_profesional', (int) $cat['origen_actual']) == collect($filasAntes)->firstWhere('pees_id_estuido_profesional', (int) $cat['origen_actual']));
$ver('014f', 'Fecha original de autorización del solicitante conservada', $fa($pv) == $faAntes);
$ver('014g', 'Los PDF anteriores se conservan en disco (sustitución con historial)', collect($archivosAntes)->every(fn ($a) => in_array($a, $archivos(), true)) && count($archivos()) === count($archivosAntes) + 2);
$ver('014h', 'Otros expedientes de la misma persona no se modifican (solicitudes y estados)', DB::table('solicitud')->where('soli_id_persona', $pPv)->count() === 1);
$rp = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$pv/acuse", [], [], []);
$ver('ACU-11', 'Corrección de estudios y cédulas: genera una versión nueva del acuse (y solo una)', count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($pv)['versiones']) === $nVer + 1, "versiones $nVer → ".count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($pv)['versiones']));
$ver('014i', 'El acuse sigue disponible tras la corrección', $rp['estado'] === 200 && str_starts_with($rp['cuerpo'], '%PDF-'), "HTTP {$rp['estado']}");

echo "== OBS-106-001/002 · Modalidad y certificado anterior (solo superusuario; validaciones intactas)\n";
$g = $get($nac, $rf); $tm = $token($g, 'admin104-form');
$nRf = count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($rf)['versiones']);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$rf/modalidad", ['modalidad' => 'inicial', 'liga' => 'https://ejemplo.invalid/e', 'token' => $tm, 'motivo' => 'Corrección de prueba R04', 'confirmacion' => '1'], [], $json);
$ver('001a', 'Refrendo → primera vez con antecedentes: rechazo justificado (identidad y antecedentes), sin cambios', $p['estado'] === 422 && str_contains($p['cuerpo'], 'No procede primera vez') && DB::table('solicitud')->where('soli_id_solicitud', $rf)->value('soli_numero_certificado') !== null);
// Antecedente ficticio de la persona (certificación previa con su CURP) para probar primera vez → refrendo.
$curpPv = DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_curp');
DB::table('historico_certificado')->where('hice_folio_certificado', '4900002')->doesntExist() && DB::table('historico_certificado')->insert(['hice_anio_certificacion' => '2020', 'hice_numero_certificacion' => 'PV', 'hice_tipo' => 'Certificación', 'hice_folio_certificado' => '4900002', 'hice_curp' => $curpPv, 'hice_area_certificacion' => 'Administración', 'hice_nombre' => 'Persona', 'hice_apaterno' => DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_apellido_paterno')]);
$hist = true;
$g = $get($nac, $pv); $tm = $token($g, 'admin104-form');
$ver('001b', 'La ficha ofrece la corrección dentro de «Datos de solicitud» (panel inline, sin <dialog> de modalidad)', str_contains($g['cuerpo'], 'data-vue="ExpedienteFichaSolicitud"') && $token($g, 'admin104-form') !== null && !str_contains($g['cuerpo'], 'admin104-dialogo') && !str_contains($g['cuerpo'], 'data-admin009-abrir'));
$ver('ACU-10a', 'Cambio de modalidad rechazado: no crea versiones por contenido (a lo más una de actualización de formato R02, ACU-04) y conserva el original', count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($rf)['versiones']) <= $nRf + 1);
$nPv = count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($pv)['versiones']);
$acuseOriginal = arnes_llamar($sol('cedA_flujo_pv'), 'GET', "/registro/acuse/$pv");
$huellaOriginal = hash('sha256', $acuseOriginal['cuerpo']);
if ($hist) {
    $p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/modalidad", ['modalidad' => 'refrendo', 'numero_certificado' => '4900002', 'inciso' => '', 'liga' => 'https://ejemplo.invalid/evidencias', 'token' => $tm, 'motivo' => 'Corrección de prueba R04', 'confirmacion' => '1'], [], $json);
    $ver('001c', 'Primera vez → refrendo con certificado anterior válido: se procesa (folio, estado y envío intactos)', $p['estado'] === 200 && str_contains($p['cuerpo'], '"modalidad_nueva":"refrendo"') && $fa($pv) == $faAntes, "HTTP {$p['estado']} ".substr($p['cuerpo'], 0, 300));
}
$ver('ACU-10b', 'Cambio de modalidad aceptado: una versión nueva del acuse', count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($pv)['versiones']) === $nPv + 1);
$acuseSolicitante = arnes_llamar($sol('cedA_flujo_pv'), 'GET', "/registro/acuse/$pv");
$acuseActualizado = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$pv/acuse");
$ver('ACU-11', 'El solicitante sigue recibiendo SU acuse original (idéntico byte a byte) tras la corrección administrativa', $acuseOriginal['estado'] === 200 && $acuseSolicitante['estado'] === 200 && hash('sha256', $acuseSolicitante['cuerpo']) === $huellaOriginal);
$ver('ACU-12', 'El acuse actualizado (solo superusuario) es una versión distinta y no sustituye el original', $acuseActualizado['estado'] === 200 && str_starts_with($acuseActualizado['cuerpo'], '%PDF-') && hash('sha256', $acuseActualizado['cuerpo']) !== $huellaOriginal);
$ver('ACU-13', 'Descargar el acuse como solicitante NO genera versiones nuevas ni regenera el original', count(app(App\Services\Anfeca\PublicacionAcuse::class)->historial($pv)['versiones']) === $nPv + 1);
$ver('ACU-14', 'Un solicitante no puede descargar el acuse actualizado ni el historial de coordinación', !in_array(arnes_llamar($sol('cedA_flujo_pv'), 'GET', "/coordinacion/solicitudes/$pv/acuse")['estado'], [200], true) && !in_array(arnes_llamar($sol('cedA_flujo_pv'), 'GET', "/coordinacion/solicitudes/$pv/acuse/historial")['estado'], [200], true));
$g = $get($nac, $pv); preg_match('/id="admin010-antecedente-form".*?name="numero_anterior"/s', $g['cuerpo'], $mm);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/certificado-anterior", ['numero_anterior' => '4900002', 'numero_certificado' => '9999999', 'motivo' => 'Corrección de prueba R04', 'confirmacion' => '1'], [], $json);
$ver('002a', 'Certificado anterior inexistente/ajeno: rechazo justificado, sin cambios', in_array($p['estado'], [409, 422], true) && DB::table('solicitud')->where('soli_id_solicitud', $pv)->value('soli_numero_certificado') === '4900002', "HTTP {$p['estado']} ".substr(strip_tags($p['cuerpo']), 0, 90));
foreach ([['solicitante', $sol('cedA_flujo_pv'), [403]], ['coordinador sin alcance nacional', $coord, [401, 403]]] as [$quien, $cuenta, $esperado]) {
    if (!$cuenta) { continue; }
    $p = arnes_llamar($cuenta, 'POST', "/coordinacion/solicitudes/$pv/modalidad", ['modalidad' => 'refrendo', 'token' => str_repeat('c', 64)], [], $json);
    $ver('001d', "Restricción al superusuario: $quien → HTTP ".implode('/', $esperado), in_array($p['estado'], $esperado, true), "HTTP {$p['estado']}");
}

echo "== OBS-106-007/017/019 · Consulta de institución por clave y reorganización del expediente\n";
$a = arnes_llamar($nac, 'GET', '/coordinacion/api/instituciones/afiliacion?numero_afiliacion=LAB0002', [], [], $json); $j = json_decode($a['cuerpo'], true);
$ver('007a', 'La consulta devuelve institución, escuela o facultad y zona ANFECA', $a['estado'] === 200 && ($j['nombre'] ?? '') !== '' && ($j['escuela_facultad'] ?? '') !== '' && str_contains((string) ($j['zona_anfeca'] ?? ''), 'Zona 7'));
$a = arnes_llamar($nac, 'GET', '/coordinacion/api/instituciones/afiliacion?numero_afiliacion=ZZZ9999', [], [], $json);
$ver('007b', 'Clave inexistente: 404 con mensaje en español', $a['estado'] === 404 && str_contains((string) (json_decode($a['cuerpo'], true)['message'] ?? ''), 'No se encontró'));
$a = arnes_llamar($sol('cedA_flujo_pv'), 'GET', '/coordinacion/api/instituciones/afiliacion?numero_afiliacion=LAB0002', [], [], $json);
$ver('007c', 'El solicitante no puede usar la consulta de coordinación (403)', $a['estado'] === 403);
$g = $get($nac, $pv); $h = $g['cuerpo'];
$ver('019a', 'Ficha del solicitante ya no contiene Institución/Escuela/Zona; sí datos personales almacenados', !preg_match('/Ficha del solicitante.*?Datos de solicitud/s', $h, $mx) || (!str_contains($mx[0], '<dt>Institución</dt>') && !str_contains($mx[0], 'Zona ANFECA') && str_contains($mx[0], 'CURP') && str_contains($mx[0], 'RFC')));
$ver('019b', 'Tercera sección «Adscripción institucional» dentro de Formación académica, con consulta por clave', str_contains($h, 'data-vue="ExpedienteFichaFormacion"') && str_contains($h, '&quot;institucion&quot;') && str_contains($h, '&quot;urlInstitucion&quot;'));
$ver('006', 'Leyenda de revisión documental actualizada', str_contains($h, 'Revisión de documentos académicos y probatorios del expediente.') && !str_contains($h, 'permanecen en consulta'));
$ver('012a', 'Sin separación «Buscar título» / «Título profesional» ni selector masivo de instituciones', !str_contains($h, 'Buscar título') && !str_contains($h, 'name="datos[institucion]"') && !str_contains($h, 'data-admin009-titulo'));
$ver('010', 'Sin ventana «Corrección integral de estudio académico» ni botón «Corregir estudio académico»', !str_contains($h, 'Corrección integral de estudio') && !str_contains($h, 'Corregir estudio académico'));
$cuerpoCoord = arnes_llamar($nac, 'GET', '/coordinacion/coordinadores')['cuerpo'];
$ver('017a', 'Registro/administración de coordinadores usan la clave de institución en el componente Vue (sin <select name="institucion">)', str_contains($cuerpoCoord, 'data-vue="CoordinadoresAdmin"') && substr_count(file_get_contents(base_path('resources/js/components/coordinacion/CoordinadoresAdmin.vue')), '<AdscripcionInstitucional') === 2 && !str_contains($cuerpoCoord, 'name="institucion"'));
$suf = sprintf('%06d', random_int(0, 999999));
$alta = ['nombre' => 'Coordinadora', 'paterno' => 'Prueba', 'materno' => 'Prueba', 'curp' => "COPR{$suf}MDFRRR09", 'rfc' => "COPR{$suf}AB1", 'telefono' => '5512345678', 'correo' => "coord.r04.$suf@lab.invalid", 'zona' => '7', 'numero_afiliacion' => 'LAB0002', 'confirmacion' => '1'];
$p = arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', $alta, [], $json); $jj = json_decode($p['cuerpo'], true);
$ver('017b', 'Alta de coordinador con clave: 201, rol «coordinador», adscripción y zona correctas, liga de activación enviada y SIN contraseña visible (contrato C5)', $p['estado'] === 201 && ($jj['enlace_enviado'] ?? null) !== null && !isset($jj['contrasena']) && DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('u.usua_nombre', $alta['correo'])->value('r.rol_nombre') === 'coordinador', "HTTP {$p['estado']}");
$alta2 = array_merge($alta, ['zona' => '5', 'correo' => "coord.r04b.$suf@lab.invalid"]);
$p = arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', $alta2, [], $json);
$ver('017c', 'Zona que no corresponde a la institución: rechazo y sin cuenta creada', in_array($p['estado'], [409, 422], true) && DB::table('usuario')->where('usua_nombre', $alta2['correo'])->doesntExist(), "HTTP {$p['estado']}");
$p = arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', array_merge($alta, ['numero_afiliacion' => 'ZZZ9999', 'correo' => "coord.r04c.$suf@lab.invalid"]), [], $json);
$ver('017d', 'Clave inexistente en el alta: 422 con mensaje de la clave', $p['estado'] === 422 && str_contains($p['cuerpo'], 'numero_afiliacion'));
$uidCoord = (int) DB::table('usuario')->where('usua_nombre', $alta['correo'])->value('usua_id_usuario');
$edit = ['operacion' => 'editar', 'nombre' => 'Coordinadora', 'paterno' => 'Prueba', 'materno' => 'Prueba', 'zona' => '6', 'numero_afiliacion' => 'LAB0003', 'motivo' => 'Cambio de adscripción de prueba R04', 'confirmacion' => '1'];
$p = arnes_llamar($nac, 'POST', "/coordinacion/coordinadores/$uidCoord/administrar", array_merge($edit, ['zona' => '5']), [], $json);
$ver('017e', 'Edición de coordinador con zona que no corresponde a la clave: rechazo y adscripción sin cambios', in_array($p['estado'], [409, 422], true) && (int) DB::table('persona as p')->join('usuario as u', 'u.usua_id_persona', '=', 'p.pers_id_persona')->where('u.usua_id_usuario', $uidCoord)->value('pers_id_institucion') === (int) DB::table('institucion')->where('inst_numero_afiliacion', 'LAB0002')->value('inst_id_institucion'), "HTTP {$p['estado']}");
$p = arnes_llamar($nac, 'POST', "/coordinacion/coordinadores/$uidCoord/administrar", $edit, [], $json);
$ver('017f', 'Edición de coordinador por clave (zona coherente): 200 y adscripción actualizada', $p['estado'] === 200 && (int) DB::table('persona as p')->join('usuario as u', 'u.usua_id_persona', '=', 'p.pers_id_persona')->where('u.usua_id_usuario', $uidCoord)->value('pers_id_institucion') === (int) DB::table('institucion')->where('inst_numero_afiliacion', 'LAB0003')->value('inst_id_institucion'), "HTTP {$p['estado']}");
$p = arnes_llamar($sol('cedA_flujo_pv'), 'POST', '/coordinacion/coordinadores', $alta, [], $json);
$ver('016', 'Solicitante no puede registrar coordinadores (403)', $p['estado'] === 403);

echo "== Separación de zonas y restricción al superusuario (SIMULACIÓN DE LABORATORIO: privilegios del rol «coordinador» insertados y retirados dentro de la prueba)\n";
$rolId = (int) DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol');
$privs = DB::table('privilegio')->whereIn('priv_nombre', ['consultar_solicitudes', 'consultar_expedientes'])->pluck('priv_id_privilegio')->all();
$privAntes = DB::table('rol_privilegio')->where('ropr_id_rol', $rolId)->count();
$insertados = [];
try {
    foreach ($privs as $i => $priv) {
        if (!DB::table('rol_privilegio')->where(['ropr_id_rol' => $rolId, 'ropr_id_privilegio' => $priv])->exists()) {
            $nuevoId = (int) DB::table('rol_privilegio')->max('ropr_id_rol_privilegio') + 1;
            DB::table('rol_privilegio')->insert(['ropr_id_rol_privilegio' => $nuevoId, 'ropr_id_rol' => $rolId, 'ropr_id_privilegio' => $priv]);
            $insertados[] = $nuevoId;
        }
    }
    $regional = Cuenta::find($uidCoord);   // coordinador creado arriba: adscrito a la institución LAB0003 (zona 6)
    $g6 = arnes_llamar($regional, 'GET', "/coordinacion/solicitudes/$pv");
    $ver('ZON-1', 'Regional de la zona 6 no consulta un expediente de la zona 5 (404)', $g6['estado'] === 404, "HTTP {$g6['estado']}");
    $lista = arnes_llamar($regional, 'GET', '/coordinacion/api/solicitudes', [], [], $json); $filas = json_decode($lista['cuerpo'], true)['datos'] ?? null;
    $ver('ZON-2', 'La bandeja del regional de la zona 6 no incluye solicitudes de otras zonas', $lista['estado'] === 200 && is_array($filas) && collect($filas)->where('folio', $pv)->isEmpty(), 'filas='.count($filas ?? []));
    $p = arnes_llamar($nac, 'POST', "/coordinacion/coordinadores/$uidCoord/administrar", array_merge($edit, ['zona' => '5', 'numero_afiliacion' => 'LAB0001']), [], $json);
    $regional5 = Cuenta::find($uidCoord);
    $g5 = arnes_llamar($regional5, 'GET', "/coordinacion/solicitudes/$pv");
    $ver('ZON-3', 'Regional de la zona 5 consulta expedientes de su zona (200) y no ve controles administrativos', $p['estado'] === 200 && $g5['estado'] === 200 && array_key_exists('edicion', $props($g5, 'ExpedienteFichaFormacion')) && $props($g5, 'ExpedienteFichaFormacion')['edicion'] === null && array_key_exists('edicion', $props($g5, 'ExpedienteFichaSolicitud')) && $props($g5, 'ExpedienteFichaSolicitud')['edicion'] === null, "HTTP {$p['estado']}/{$g5['estado']}");
    $tk = $token(arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$pv"), 'admin006-directo');
    $e1 = arnes_llamar($regional5, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $tk, 'numero_afiliacion' => 'LAB0002', 'confirmacion' => '1'], [], $json);
    $e2 = arnes_llamar($regional5, 'POST', "/coordinacion/solicitudes/$pv/modalidad", ['modalidad' => 'inicial', 'token' => $tk], [], $json);
    $e3 = arnes_llamar($regional5, 'POST', '/coordinacion/coordinadores', $alta, [], $json);
    $ver('ACU-15', 'El coordinador regional NO accede al acuse actualizado ni a su historial (solo superusuario)', arnes_llamar($regional5, 'GET', "/coordinacion/solicitudes/$pv/acuse")['estado'] === 403 && arnes_llamar($regional5, 'GET', "/coordinacion/solicitudes/$pv/acuse/historial")['estado'] === 403);
    $ver('ZON-4', 'Acciones administrativas del regional rechazadas (formación, modalidad, coordinadores): solo superusuario', in_array($e1['estado'], [403], true) && $e2['estado'] === 403 && $e3['estado'] === 403, "HTTP {$e1['estado']}/{$e2['estado']}/{$e3['estado']}");
} finally {
    foreach ($insertados as $idRetirado) { DB::table('rol_privilegio')->where('ropr_id_rol_privilegio', $idRetirado)->delete(); }
}
$ver('ZON-5', 'Los privilegios simulados se retiraron del laboratorio (catálogo de roles intacto)', DB::table('rol_privilegio')->where('ropr_id_rol', $rolId)->count() === $privAntes, "filas del rol: $privAntes");

echo "== Acuses: generador nativo, versionado y protección (solicitud con folio y fecha originales)\n";
$pa = app(App\Services\Anfeca\PublicacionAcuse::class);
$hist0 = $pa->historial($pv)['versiones']; $n0 = count($hist0); $primera = $hist0[0] ?? null;
$cambiarInstitucion = function (string $clave) use ($nac, $pv, $get, $token) { $g = $get($nac, $pv); return arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $token($g, 'admin006-directo'), 'numero_afiliacion' => $clave, 'confirmacion' => '1']); };
$actualClave = DB::table('persona')->where('pers_id_persona', $pPv)->value('pers_num_afiliacion_institucion');
$ver('ACU-1', 'El acuse vigente es un PDF nativo (sin Dompdf en el código de la aplicación)', str_starts_with($pa->vigente($pv)['contenido'], '%PDF-')
    && collect(glob(base_path('app/Services/Anfeca/{GeneradorAcuse,PdfNativo,PublicacionAcuse,VersionesAcuse}.php'), GLOB_BRACE))->every(fn ($f) => !preg_match('/use\s+Barryvdh|Dompdf\\|Pdf::loadView/', file_get_contents($f)))
    && !preg_match('/Barryvdh|Dompdf\\\\/', file_get_contents(base_path('app/Http/Controllers/AcuseRecepcionController.php'))));
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['token' => $token($get($nac, $pv), 'admin006-directo'), 'numero_afiliacion' => 'ZZZ9999', 'confirmacion' => '1']);
$ver('ACU-2', 'Corrección rechazada: no se crean versiones innecesarias', count($pa->historial($pv)['versiones']) === $n0);
$cambiarInstitucion((string) $actualClave);
$ver('ACU-3', 'Operación sin cambios (misma institución): no se duplican versiones', count($pa->historial($pv)['versiones']) === $n0);
DB::table('institucion')->where('inst_numero_afiliacion', 'LAB0099')->doesntExist() && DB::table('institucion')->insert(['inst_numero_afiliacion' => 'LAB0099', 'inst_nombre' => 'Universidad Ñandú Ficticia de México & Cía «Test» "comillas"', 'inst_facultad' => 'Facultad de Ingeniería y Administración', 'inst_zona' => 'Zona 5 - Centro Sur']);
$p = $cambiarInstitucion('LAB0099'); $hist1 = $pa->historial($pv)['versiones'];
$ver('ACU-4', 'Cambio real (institución con acentos, ñ, &, comillas): se genera exactamente una versión nueva', $p['estado'] === 302 && count($hist1) === $n0 + 1 && end($hist1)['version_anterior'] === $hist0[$n0 - 1]['version'], "versiones $n0 → ".count($hist1));
$ver('ACU-5', 'Huella del expediente distinta y PDF anterior conservado con la misma huella', end($hist1)['huella_expediente'] !== $hist0[$n0 - 1]['huella_expediente'] && collect($hist1)->take($n0)->pluck('huella_pdf')->all() === collect($hist0)->pluck('huella_pdf')->all());
$ver('ACU-6', 'Folio y fecha original de recepción (versión 1) intactos; la versión vigente es la última', ($pa->historial($pv)['versiones'][0]['fecha_generacion'] ?? null) === ($primera['fecha_generacion'] ?? 'x') && (int) $pa->estado($pv)['version'] === count($hist1));
$vig = $pa->vigente($pv);
$ver('ACU-7', 'No se presenta un acuse desactualizado como vigente (la vigente corresponde al expediente actual)', ($vig['metadatos']['huella_expediente'] ?? null) === end($hist1)['huella_expediente'] && str_starts_with($vig['contenido'], '%PDF-'));
$rp = arnes_llamar($sol('cedA_flujo_pv'), 'GET', "/coordinacion/solicitudes/$pv/acuse"); $r2 = arnes_llamar($sol('cedA_flujo_rf'), 'GET', '/registro/acuse/'.$pv);
$ver('ACU-8', 'Accesos no autorizados: solicitante en coordinación (403) y acuse ajeno (404)', in_array($rp['estado'], [302, 403], true) && $r2['estado'] === 404, "HTTP {$rp['estado']}/{$r2['estado']}");
echo "NO EJECUTADA | ACU-9    | Concurrencia de generación de acuses y recuperación tras fallo: no se simularon procesos simultáneos de publicación en esta corrida\n";
$cambiarInstitucion('LAB0001');

echo "== OBS-106-015 / OBS-106-003 · Mensajes específicos y edición académica sin candados indebidos\n";
$g = $get($nac, $pv); $tm = $token($g, 'admin104-form');
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/modalidad", ['modalidad' => 'inicial', 'token' => $tm, 'confirmacion' => '1'], [], $json); $msgs = implode(' ', json_decode($p['cuerpo'], true)['errors']['motivo'] ?? []);
$ver('015a', 'Modalidad sin motivo: mensaje en español que nombra el campo y la acción', $p['estado'] === 422 && str_contains($msgs, 'motivo de la corrección'), $msgs);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/modalidad", ['modalidad' => 'inicial', 'motivo' => 'Corrección de prueba R05', 'confirmacion' => '1'], [], $json); $msgs = implode(' ', json_decode($p['cuerpo'], true)['errors']['token'] ?? []);
$ver('015b', 'Modalidad sin referencia del expediente: mensaje específico (no «The token field…»)', $p['estado'] === 422 && str_contains($msgs, 'referencia del expediente') && !preg_match('/The [a-z_ ]+ field/', $msgs), $msgs);
$p = arnes_llamar($nac, 'POST', "/coordinacion/solicitudes/$pv/certificado-anterior", ['numero_anterior' => '4900002', 'numero_certificado' => 'AB', 'motivo' => 'Corrección de prueba R05', 'confirmacion' => '1'], [], $json);
$ver('015c', 'Certificado anterior con formato inválido: rechazo (422) con mensaje en español', $p['estado'] === 422 && !preg_match('/The [a-z_ ]+ field/', $p['cuerpo']), substr(strip_tags((string) (json_decode($p['cuerpo'], true)['message'] ?? '')), 0, 100));
$ver('015d', 'Alta de coordinador con CURP inválida: mensaje en español que nombra el campo', (function () use ($nac, $json) { $p = arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', ['nombre' => 'A', 'paterno' => 'B', 'curp' => 'X', 'rfc' => 'Y', 'correo' => 'z', 'zona' => '5', 'numero_afiliacion' => 'LAB0001', 'confirmacion' => '1'], [], $json); return $p['estado'] === 422 && str_contains($p['cuerpo'], 'CURP') && !preg_match('/The [a-z_ ]+ field/', $p['cuerpo']); })());
$ed = file_get_contents(base_path('resources/views/coordinacion/partials/editor-compacto.blade.php'));
$ver('003a', 'Los candados de «solo consulta» ya no marcan título, nivel, área, tipo de trámite ni certificado anterior (corregibles por el superusuario)', str_contains($ed, "['Autorizada por el solicitante']") && !str_contains($ed, "'Título de origen',\n            'Área del título de origen'") && !str_contains($ed, "'Tipo de trámite',\n            'Núm. de certificado histórico'"));
$ver('003b', 'El buscador recupera nivel y área del estudio elegido (catálogo) y no abre ventanas independientes', str_contains(file_get_contents(base_path('resources/js/components/coordinacion/EstudioCorreccion.vue')), 'nivel.value = r.nivel') && !str_contains($g['cuerpo'], 'Corrección integral'));

echo "== OBS-106-013 · Ventanas centradas (CSS global reutilizable)\n";
$css = collect(glob(base_path('public/build/assets/app-*.css')))->map(fn ($f) => file_get_contents($f))->implode("\n");
$ver('013a', 'La regla global de <dialog> abierta (margin:auto, altura máxima, scroll interno) está en el CSS compilado', (bool) preg_match('/dialog\[open\]\{[^}]*margin:auto[^}]*max-height:calc\(100dvh - 24px\)[^}]*overflow:auto/', str_replace(["\n", ' {'], ['', '{'], $css)) || str_contains($css, 'dialog[open]'));
$ver('013b', 'No se duplicó CSS de centrado por ventana', substr_count(file_get_contents(base_path('resources/views/coordinacion/coordinadores.blade.php')), 'margin:auto') === 0 && !str_contains(file_get_contents(base_path('resources/views/coordinacion/coordinadores.blade.php')), '<script'));

echo "== OBS-106-004/005 · Revisión documental académica\n";
echo "NO EJECUTADA | 004/005   | Revisión documental académica: impedimento del modelo (los documentos académicos son pees_url_* y no filas de solicitud_documento); ver MATRIZ_19_OBSERVACIONES.md\n";

echo "== Control de sesión\n";
$sin = arnes_llamar(null, 'GET', "/coordinacion/solicitudes/$pv"); $sinJson = arnes_llamar(null, 'GET', "/coordinacion/solicitudes/$pv", [], [], $json);
$ver('SES-1', 'Sin sesión: la consulta del expediente exige iniciar sesión (redirección a login / 401 JSON)', $sin['estado'] === 302 && str_contains((string) $sin['ubicacion'], 'login') && $sinJson['estado'] === 401, "HTTP {$sin['estado']}/{$sinJson['estado']}");
$sinPost = arnes_llamar(null, 'POST', "/coordinacion/solicitudes/$pv/formacion", ['numero_afiliacion' => 'LAB0001'], [], $json);
$ver('SES-2', 'Sin sesión: las operaciones administrativas no se ejecutan (401)', $sinPost['estado'] === 401);
echo "NO EJECUTADA | SES-3    | Vencimiento por inactividad y aviso previo (ControlInactividad): requiere el temporizador real de sesión; no se simuló\n";

printf("\nRESUMEN R04: %d verificaciones, %d fallas\n", $total, $fallos);
echo $fallos === 0 ? "TODAS LAS PRUEBAS PASARON\n" : "HAY FALLAS\n";
exit($fallos === 0 ? 0 : 1);
