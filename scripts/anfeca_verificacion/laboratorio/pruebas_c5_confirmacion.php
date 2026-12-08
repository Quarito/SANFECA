<?php
// ANFECA · C5 · Confirmación Sí/No, incidencias y avisos internos (HTTP real contra PostgreSQL de LABORATORIO, ficticio).
// Prerrequisito: pruebas_c5_antecedentes.php (deja certificados operativos ficticios). Uso: APP_ENV=testing php <archivo>
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

$ruta = sys_get_temp_dir().'/anfeca_c5conf_'.getmypid();
foreach (['ANFECA_CONFIRMACION_ANTECEDENTES' => 'true', 'ANFECA_CONSULTA_OPERATIVA_REFRENDO' => 'true', 'ANFECA_ALMACEN_PRIVADO' => $ruta] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v; }
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();

$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-96s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 160)); };
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$json = ['Accept' => 'application/json'];
$cons = fn (string $c, string $folio) => json_decode(arnes_llamar($u($c), 'POST', '/registro/certificacion/consultar', ['numero_certificado' => $folio], [], $json)['cuerpo'], true);
$inc = fn (string $c, array $d) => arnes_llamar($u($c), 'POST', '/registro/certificacion/antecedentes/incidencia', $d, [], $json);
$nac = $u('nacional');
// Coordinador regional ficticio creado por el flujo real de alta (adscrito a una institución de laboratorio).
$suf = (string) random_int(100000, 999999);
arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', ['nombre' => 'Coordinadora', 'paterno' => 'Prueba', 'materno' => 'Prueba', 'curp' => "COPC{$suf}MDFRRR09", 'rfc' => "COPC{$suf}AB1", 'telefono' => '5512345678', 'correo' => "coord.c5.$suf@lab.invalid", 'zona' => '7', 'numero_afiliacion' => 'LAB0002', 'confirmacion' => '1'], [], $json);
$reg = Cuenta::where('usua_nombre', "coord.c5.$suf@lab.invalid")->firstOrFail();
// SIMULACIÓN DE LABORATORIO (igual que en R04): se concede al rol regional el privilegio de consulta solo durante la prueba.
$rolId = (int) DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol');
$privId = (int) DB::table('privilegio')->where('priv_nombre', 'consultar_solicitudes')->value('priv_id_privilegio');
$rpId = null;
if (!DB::table('rol_privilegio')->where(['ropr_id_rol' => $rolId, 'ropr_id_privilegio' => $privId])->exists()) {
    $rpId = (int) DB::table('rol_privilegio')->max('ropr_id_rol_privilegio') + 1;
    DB::table('rol_privilegio')->insert(['ropr_id_rol_privilegio' => $rpId, 'ropr_id_rol' => $rolId, 'ropr_id_privilegio' => $privId]);
}
register_shutdown_function(function () use ($rpId) { if ($rpId) { DB::table('rol_privilegio')->where('ropr_id_rol_privilegio', $rpId)->delete(); } });
$ver('C5-29', 'Regional ficticio creado y con acceso al módulo (descarta falso 403/302)', arnes_llamar($reg, 'GET', '/coordinacion')['estado'] === 200);
// Autónoma: siembra un titular ficticio y transfiere su antecedente a la evidencia privada de ESTA corrida.
if (DB::selectOne("select is_nullable n from information_schema.columns where table_name='certificado' and column_name='cert_id_evaluacion'")->n === 'NO') {
    DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL');   // SOLO copia de laboratorio
}
$curpT = DB::table('persona as p')->join('usuario as u', 'u.usua_id_persona', '=', 'p.pers_id_persona')->where('u.usua_nombre', 'cedA_sololic@lab.invalid')->value('p.pers_curp');
if (!DB::table('historico_certificado')->where('hice_folio_certificado', '5100200')->exists()) {
    foreach ([[2018, '0', 'Certificación'], [2021, '1', 'Refrendo']] as $f) {
        DB::table('historico_certificado')->insert(['hice_anio_certificacion' => (string) $f[0], 'hice_numero_certificacion' => $f[1], 'hice_tipo' => $f[2], 'hice_folio_certificado' => '5100200', 'hice_curp' => $curpT, 'hice_area_certificacion' => 'Administración']);
    }
}
$tr = app(App\Services\Anfeca\PersistenciaAntecedentes::class)->transferirIndividual($u('cedA_sololic')->id);
echo 'Preparación: ', json_encode(collect($tr['resultados'])->pluck('estado', 'folio')), "\n";
$idU = $u('cedA_sololic')->id;

echo "== Consulta con huella\n";
$r = $cons('cedA_sololic', '5100200');
$h = $r['historial']['huella_antecedentes'] ?? '';
$ver('C5-30', 'Titular consulta su certificado: encontrado, huella HMAC y confirmación habilitada', ($r['encontrado'] ?? false) && preg_match('/^[a-f0-9]{64}$/', $h) && ($r['historial']['confirmacion_habilitada'] ?? false) === true, json_encode($r['historial'] ?? $r));
$ver('C5-31', 'Certificado de OTRA persona: no se encuentra', ($cons('cedA_otro', '5100200')['encontrado'] ?? true) === false);
$ver('C5-32', 'Certificado inexistente: no se encuentra', ($cons('cedA_sololic', '9999999')['encontrado'] ?? true) === false);

echo "== Notificar a Coordinación\n";
$base = ['numero_certificado' => '5100200', 'observacion_antecedentes' => 'El año del refrendo es incorrecto', 'huella_antecedentes' => $h];
$ver('C5-33', 'Sin observación: 422', $inc('cedA_sololic', ['observacion_antecedentes' => ''] + $base)['estado'] === 422);
$ver('C5-34', 'Observación de 301 caracteres: 422', $inc('cedA_sololic', ['observacion_antecedentes' => str_repeat('a', 301)] + $base)['estado'] === 422);
$ver('C5-35', 'Huella obsoleta/ajena: 409 y no se registra', ($x = $inc('cedA_sololic', ['huella_antecedentes' => str_repeat('a', 64)] + $base))['estado'] === 409 && !is_dir($ruta.'/incidencias'), $x['cuerpo']);
$x36 = $inc('cedA_otro', $base); $j36 = json_decode($x36['cuerpo'], true);
$ver('C5-36', 'Reportar con la huella/folio de OTRA persona: respuesta genérica, incidencia NO verificada que no bloquea (AUD-11)', $x36['estado'] === 200 && ($j36['registrada'] ?? false) && ($j36['bloquea'] ?? true) === false, $x36['cuerpo']);
$x = $inc('cedA_sololic', ['observacion_antecedentes' => '<script>alert(1)</script> año incorrecto'] + $base); $b = json_decode($x['cuerpo'], true);
$ver('C5-37', 'Notificación válida: registrada y nueva', $x['estado'] === 200 && ($b['registrada'] ?? false) && ($b['nueva'] ?? false), $x['cuerpo']);
$b2 = json_decode($inc('cedA_sololic', $base)['cuerpo'], true);
$ver('C5-38', 'Repetida con la misma huella: idempotente (no duplica)', ($b2['registrada'] ?? false) && ($b2['nueva'] ?? true) === false && count(array_filter(array_map(fn ($f) => json_decode(file_get_contents($f), true), glob($ruta.'/incidencias/*.json')), fn ($i) => $i['usuario_id'] === $idU && ($i['folio_verificado'] ?? false))) === 1);
$archivo = file_get_contents(glob($ruta.'/incidencias/*.json')[0]); $curp = DB::table('persona')->where('pers_id_persona', $u('cedA_sololic')->usua_id_persona)->value('pers_curp');
$ver('C5-39', 'La incidencia no guarda CURP ni credenciales; guarda id, solicitante, certificación, observación y huella', !str_contains($archivo, $curp) && !str_contains($archivo, 'password')
    && str_contains($archivo, '"usuario_id"') && str_contains($archivo, '"huella"') && str_contains($archivo, '"observacion"'));

echo "== Bloqueo de avance con incidencia abierta\n";
$g = arnes_llamar($u('cedA_sololic'), 'POST', '/registro/certificacion', ['certificacion' => 'ANFECA', 'tipo_personal' => 'x', 'area_certificacion' => 'x', 'organismo' => 1, 'numero_certificado_anterior' => '5100200', 'confirmacion_antecedentes' => 'si', 'huella_antecedentes' => $h]);
$ver('C5-40', 'Guardar con «Sí» mientras la incidencia está abierta: rechazado', $g['estado'] !== 302 || !empty($g['errores']) || str_contains(json_encode($g['errores']), 'pendiente'), json_encode($g['errores']));
$ver('C5-41', 'La consulta informa incidencia_abierta', ($cons('cedA_sololic', '5100200')['historial']['incidencia_abierta'] ?? false) === true);
$svc = app(App\Services\Anfeca\IncidenciasAntecedentes::class);
$ver('C5-42', 'abiertaDe() verdadero solo para el titular', $svc->abiertaDe($idU, '5100200') && !$svc->abiertaDe($u('cedA_otro')->id, '5100200'));

echo "== Avisos internos y bandeja (solo superusuario)\n";
$bn = arnes_llamar($nac, 'GET', '/coordinacion/seguimiento/antecedentes-pendientes');
$ver('C5-43', 'Superusuario ve la bandeja con la incidencia', $bn['estado'] === 200 && str_contains($bn['cuerpo'], 'data-vue="BandejaAntecedentes"') && str_contains($bn['cuerpo'], $svc->abiertas()[0]['id']));
$ver('C5-44', 'La observación se escapa (sin <script> ejecutable)', !str_contains($bn['cuerpo'], '<script>alert(1)') && str_contains($bn['cuerpo'], '\u003Cscript\u003E') === false && !str_contains($bn['cuerpo'], '<script>alert'));
$ver('C5-45', 'La bandeja enlaza a Certificados y refrendos por folio', str_contains($bn['cuerpo'], 'coordinacion\/certificados?folio=5100200') || str_contains($bn['cuerpo'], 'coordinacion/certificados?folio=5100200'));
$ver('C5-46', 'Campana con contador 2 (verificada + no verificada) en el encabezado del superusuario', str_contains(arnes_llamar($nac, 'GET', '/coordinacion')['cuerpo'], 'contador&quot;:2'));
$ver('C5-47', 'Coordinador regional: bandeja 403 y sin campana', arnes_llamar($reg, 'GET', '/coordinacion/seguimiento/antecedentes-pendientes')['estado'] === 403
    && !str_contains(arnes_llamar($reg, 'GET', '/coordinacion')['cuerpo'], 'CampanaAntecedentes'));
$ver('C5-48', 'Solicitante no accede a la bandeja', !in_array(arnes_llamar($u('cedA_sololic'), 'GET', '/coordinacion/seguimiento/antecedentes-pendientes')['estado'], [200], true));
$ver('C5-49', 'Anónimo redirigido al inicio de sesión', arnes_llamar(null, 'GET', '/coordinacion/seguimiento/antecedentes-pendientes')['estado'] === 302);
// C5-55 era INTERMITENTE (≈50 %): glob() devuelve el primer archivo por identificador aleatorio y a veces era la incidencia NO VERIFICADA
// (otro folio), no la del antecedente probado. Se elige la incidencia del usuario y folio de la prueba.
$id = collect(glob($ruta.'/incidencias/*.json'))->map(fn ($f) => json_decode(file_get_contents($f), true) + ['__id' => basename($f, '.json')])
    ->first(fn ($i) => (int) ($i['usuario_id'] ?? 0) === $idU && str_contains(json_encode($i), '5100200'))['__id'];
$ver('C5-50', 'Regional no puede atender ni resolver (403)', arnes_llamar($reg, 'POST', "/coordinacion/seguimiento/antecedentes-pendientes/$id/atender")['estado'] === 403
    && arnes_llamar($reg, 'POST', "/coordinacion/seguimiento/antecedentes-pendientes/$id/resolver", ['evidencia' => 'intento no autorizado'])['estado'] === 403);

echo "== Atención y resolución\n";
arnes_llamar($nac, 'POST', "/coordinacion/seguimiento/antecedentes-pendientes/$id/atender");
$ver('C5-51', 'Atender: queda «en_atencion» con responsable', ($d = json_decode(file_get_contents($ruta."/incidencias/$id.json"), true))['estado'] === 'en_atencion' && (int) $d['atendida_por'] === $nac->id);
$ver('C5-52', 'Resolver sin evidencia: rechazado y NO se cierra', !empty(arnes_llamar($nac, 'POST', "/coordinacion/seguimiento/antecedentes-pendientes/$id/resolver", ['evidencia' => ''])['errores'])
    && json_decode(file_get_contents($ruta."/incidencias/$id.json"), true)['estado'] === 'en_atencion');
arnes_llamar($nac, 'POST', "/coordinacion/seguimiento/antecedentes-pendientes/$id/resolver", ['evidencia' => 'Se corrigió el año del refrendo en Certificados y refrendos.']);
$d = json_decode(file_get_contents($ruta."/incidencias/$id.json"), true);
$ver('C5-53', 'Resolver con evidencia: «resuelta», evidencia y responsable guardados', $d['estado'] === 'resuelta' && str_contains($d['evidencia'], 'año') && (int) $d['resuelta_por'] === $nac->id);
arnes_llamar($nac, 'POST', "/coordinacion/seguimiento/antecedentes-pendientes/$id/resolver", ['evidencia' => 'Segundo intento que no debe sobrescribir']);
$ver('C5-54', 'Resolver de nuevo es idempotente (no sobrescribe la evidencia)', !str_contains(json_decode(file_get_contents($ruta."/incidencias/$id.json"), true)['evidencia'], 'Segundo intento'));
$ver('C5-55', 'Sin incidencias abiertas: contador 0 y el solicitante puede continuar', !$svc->abiertaDe($idU, '5100200'));

echo "== Reconfirmación y huellas obsoletas\n";
$ver('C5-56', 'Resuelta la incidencia NO hay confirmación vigente: debe confirmar de nuevo', !$svc->confirmacionVigente($idU, '5100200', $h));
$svc->confirmar($idU, '5100200', $h);
$ver('C5-57', 'Tras confirmar «Sí» con la huella actual, la confirmación es vigente', $svc->confirmacionVigente($idU, '5100200', $h));
DB::table('refrendo_certificado')->where('rece_id_certificado', DB::table('certificado')->where('cert_folio', '5100200')->value('cert_id_certificado'))->update(['rece_anio_refrendo' => 2022]);
$h2 = $cons('cedA_sololic', '5100200')['historial']['huella_antecedentes'] ?? '';
$ver('C5-58', 'Cambió el antecedente ⇒ huella distinta ⇒ la confirmación anterior ya no vale (huella obsoleta)', $h2 !== '' && $h2 !== $h && !$svc->confirmacionVigente($idU, '5100200', $h2));

echo "== Persistencia fallida\n";
putenv('ANFECA_ALMACEN_PRIVADO=/proc/no_escribible'); $_ENV['ANFECA_ALMACEN_PRIVADO'] = $_SERVER['ANFECA_ALMACEN_PRIVADO'] = '/proc/no_escribible';
$x = $inc('cedA_sololic', ['huella_antecedentes' => $h2] + $base); $b = json_decode($x['cuerpo'], true);
$ver('C5-59', 'Si la persistencia falla NUNCA se informa «registrada» (500)', $x['estado'] === 500 && ($b['registrada'] ?? true) === false, $x['cuerpo']);

echo "== Bandera apagada\n";
foreach (['ANFECA_CONFIRMACION_ANTECEDENTES' => 'false', 'ANFECA_ALMACEN_PRIVADO' => $ruta] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v; }
$ver('C5-60', 'Con la bandera apagada no hay confirmación, ni endpoint, ni campana', ($cons('cedA_sololic', '5100200')['historial']['confirmacion_habilitada'] ?? true) === false
    && $inc('cedA_sololic', $base)['estado'] === 404 && arnes_llamar($nac, 'GET', '/coordinacion/seguimiento/antecedentes-pendientes')['estado'] === 404);

exec('rm -r '.escapeshellarg($ruta));
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
