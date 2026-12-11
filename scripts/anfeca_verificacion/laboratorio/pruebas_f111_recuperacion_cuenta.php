<?php
// ANFECA · 1.1.1 · Escenario C (H-111-01/02/03/04): RECUPERACIÓN WEB de una cuenta administrativa EXISTENTE con autorización individual firmada e incorporada. HTTP + PostgreSQL de LABORATORIO,
// llaves, firmas e identidades SINTÉTICAS (@lab.invalid). Grupos: A (alta/recuperación), B (seguridad). No toca producción ni 8097.
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\RecuperacionCuentaAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$TMP = sys_get_temp_dir().'/f111_'.bin2hex(random_bytes(4)); mkdir($TMP, 0700);
// llave RAÍZ sintética (solo laboratorio): se publica por ANFECA_LLAVE_PUBLICA_LAB (la aplicación solo la admite en local/testing)
$k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($k, $privPem); file_put_contents("$TMP/privada.pem", $privPem); chmod("$TMP/privada.pem", 0600);
file_put_contents("$TMP/publica.pem", openssl_pkey_get_details($k)['key']);
$k2 = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($k2, $privOtra); file_put_contents("$TMP/otra.pem", $privOtra); chmod("$TMP/otra.pem", 0600);
$_ENV['ANFECA_LLAVE_PUBLICA_LAB'] = $_SERVER['ANFECA_LLAVE_PUBLICA_LAB'] = "$TMP/publica.pem";
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-7s | %-135s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/');
$origen = ['hosts' => [mb_strtolower((string) parse_url(config('app.url'), PHP_URL_HOST))], 'puertos' => [(int) (parse_url(config('app.url'), PHP_URL_PORT) ?: 80)]];
$rolAdmin = (int) DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
$cat = fn () => ['rol' => DB::table('rol')->count(), 'priv' => DB::table('privilegio')->count(), 'rp' => DB::table('rol_privilegio')->count(), 'persona' => DB::table('persona')->count(), 'usuario' => DB::table('usuario')->count(),
    'solicitud' => DB::table('solicitud')->count(), 'comunicacion' => DB::table('comunicacion')->count()];

/** Cuenta administrativa EXISTENTE (creada «a mano» por la institución): hash de OTRA contraseña (no sirve), sin autorización técnica. */
$crearAdmin = function (string $alias, string $curp, string $rfc, string $correo, ?string $nombreUsuario = null) use ($rolAdmin) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'Tec', 'pers_apellido_paterno' => 'Lab'.substr($curp, -3), 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rolAdmin, 'usua_nombre' => $nombreUsuario ?? $alias, 'usua_contrasenia' => Hash::make('Otra-persona#2026-xx'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);

    return [$u, $p];
};
$emitir = function (array $in, string $priv = 'privada.pem') use ($TMP, $origen) {
    $f = "$TMP/in_".bin2hex(random_bytes(3)).'.json'; $o = "$TMP/aut_".bin2hex(random_bytes(3)).'.json';
    file_put_contents($f, json_encode($in + ['origen_lab' => $origen]));
    exec('php '.escapeshellarg(getcwd().'/scripts/operacion/seguridad/emitir_recuperacion_cuenta.php').' recuperacion-sintetica '.escapeshellarg($f).' '.escapeshellarg("$TMP/$priv").' '.escapeshellarg($o).' 2>&1', $sal, $cod);

    return $cod === 0 ? json_decode((string) file_get_contents($o), true) : null;
};
$incorporar = function (array $docs) { $b = base64_encode(json_encode(array_values($docs))); $_ENV['ANFECA_RECUPERACIONES_CUENTA_LAB_B64'] = $_SERVER['ANFECA_RECUPERACIONES_CUENTA_LAB_B64'] = $b; putenv('ANFECA_RECUPERACIONES_CUENTA_LAB_B64='.$b); arnes_arrancar(); };
$svc = fn () => app(RecuperacionCuentaAdmin::class);
$nuevoCorreo = function () { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); };
$correos = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); };
$liga = function () use ($correos) { $m = $correos(); if (!$m->count()) { return null; } $c = $m->last()->getOriginalMessage(); $t = str_replace(["=\r\n", "=\n"], '', $c->getBody()->bodyToString().$c->getHtmlBody()); $t = str_replace('=3D', '=', $t);
    preg_match('~recuperar-cuenta/completar#t=([a-f0-9]{64})&(?:amp;)?e=([^"\s<&]+)~', $t, $mm); return $mm ? [$mm[1], urldecode($mm[2])] : null; };
$pedir = function (string $correo) use ($svc, $nuevoCorreo, $liga) { $nuevoCorreo(); $svc()->solicitar($correo); return $liga(); };
$completar = fn (string $t, string $e, string $pw = 'Mi-Contrasena#2026-Lab', array $x = []) => arnes_llamar(null, 'POST', '/activacion-admin/recuperar-cuenta/completar', ['token' => $t, 'email' => $e, 'password' => $pw, 'password_confirmation' => $pw] + $x);
$archivosTec = fn () => glob("$store/admin_tecnico/cuenta_*.json") ?: [];
$limpiarEstado = function () use ($store) { foreach (['admin_recuperacion_cuenta', 'admin_tecnico', 'admin_inicializacion'] as $d) { exec('rm -rf '.escapeshellarg("$store/$d")); } };
$borrar = function (int $u, int $p) { DB::table('comunicacion')->where('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_id_usuario', $u)->delete(); DB::table('persona')->where('pers_id_persona', $p)->delete(); };
$base = $cat();
$limpiarEstado();
$mail = 'resp.tec@lab.invalid'; $ident = 'resp.tec';
[$uid, $pid] = $crearAdmin($ident, 'RECT900101HDFRRN01', 'RECT900101AB1', $mail);
$hashAntes = (string) DB::table('usuario')->where('usua_id_usuario', $uid)->value('usua_contrasenia'); $filaAntes = (array) DB::table('usuario')->where('usua_id_usuario', $uid)->first(); $perAntes = (array) DB::table('persona')->where('pers_id_persona', $pid)->first();
// huellas de cierres históricos del Plan A (deben conservarse intactos)
@mkdir("$store/admin_inicializacion", 0750, true); file_put_contents("$store/admin_inicializacion/cierre.json", json_encode(['cerrada' => true, 'momento' => '2026-01-01T00:00:00Z', 'autorizacion_id' => 'hist-0001'])); $cierreSha = hash_file('sha256', "$store/admin_inicializacion/cierre.json");
$in = ['usuario_id' => $uid, 'persona_id' => $pid, 'identificador' => $ident, 'correo' => $mail, 'facultades' => ['tecnico', 'usuarios'], 'horas' => 72];

echo "== A · recuperación de la cuenta administrativa existente (Escenario C)\n";
$doc = $emitir($in); $ver('A00', 'La herramienta institucional emite una autorización individual (firma de la raíz sintética; correo y persona por KDF, no en claro)', $doc !== null && !str_contains(json_encode($doc), $mail) && ($doc['payload']['proposito'] ?? '') === 'recuperar_cuenta_admin');
$g0 = arnes_llamar(null, 'GET', '/activacion-admin/recuperar-cuenta'); $incorporar([]); $g1 = arnes_llamar(null, 'GET', '/activacion-admin/recuperar-cuenta'); $incorporar([$doc]); $g2 = arnes_llamar(null, 'GET', '/activacion-admin/recuperar-cuenta');
$ver('A01', 'La ruta existe y SOLO se habilita (data-abierta="1") cuando el paquete incorpora una autorización válida; sin ella informa «no habilitada»', str_contains($g1['cuerpo'], 'data-abierta="0"') && str_contains($g2['cuerpo'], 'data-abierta="1"') && $g2['estado'] === 200 && $g0['estado'] === 200);
$ver('A02', 'La pantalla pública no contiene identidades, ids, correos ni la autorización', !str_contains($g2['cuerpo'], $mail) && !str_contains($g2['cuerpo'], (string) $doc['payload']['id']) && !str_contains($g2['cuerpo'], $ident));
$r1 = arnes_llamar(null, 'POST', '/activacion-admin/recuperar-cuenta/solicitar', ['email' => 'nadie@lab.invalid']); $r2 = arnes_llamar(null, 'POST', '/activacion-admin/recuperar-cuenta/solicitar', ['email' => $mail]);
$ver('A03', 'Respuesta pública NEUTRA: un correo ajeno y el autorizado reciben exactamente la misma respuesta (sin enumeración)', $r1['estado'] === $r2['estado'] && $r1['ubicacion'] === $r2['ubicacion'], $r1['estado'].'/'.$r2['estado']);
@unlink("$store/admin_recuperacion_cuenta/{$doc['payload']['id']}/enlace.json"); $l = $pedir($mail);
$ver('A04', 'Con la identidad autorizada se emite UNA liga (un solo uso, 30 min) y se envía al buzón; solo se guarda su hash', $l !== null && strlen($l[0]) === 64 && !str_contains((string) file_get_contents("$store/admin_recuperacion_cuenta/{$doc['payload']['id']}/enlace.json"), $l[0]));
$v = json_decode(arnes_llamar(null, 'POST', '/activacion-admin/recuperar-cuenta/validar', ['token' => $l[0], 'email' => $l[1]])['cuerpo'], true);
$ver('A05', 'La validación entrega estado y hora del SERVIDOR; el token del enlace no vuelve en la respuesta', ($v['estado'] ?? '') === 'vigente' && ($v['restante'] ?? 0) > 1700 && isset($v['ahora']));
$ca = $cat(); $rc = $completar($l[0], $l[1]); $c = Cuenta::find($uid); $filaDespues = (array) DB::table('usuario')->where('usua_id_usuario', $uid)->first();
$ver('A04b', 'Establece su contraseña PROPIA: redirige al inicio de sesión con mensaje; la cuenta y la persona son LAS MISMAS (no se crean ni duplican; solo cambia el hash)', $rc['estado'] === 302 && str_contains((string) $rc['ubicacion'], '/login') && (int) $c->usua_id_usuario === $uid && array_diff_assoc($filaDespues, $filaAntes) === ['usua_contrasenia' => $filaDespues['usua_contrasenia']] && (array) DB::table('persona')->where('pers_id_persona', $pid)->first() === $perAntes && $cat() === $ca, (string) $rc['ubicacion']);
$ver('A06', 'La contraseña se guarda con hash compatible (bcrypt de Laravel/proveedor de cuentas), distinto del anterior, y nunca aparece en archivos ni registros', Hash::check('Mi-Contrasena#2026-Lab', (string) $filaDespues['usua_contrasenia']) && $filaDespues['usua_contrasenia'] !== $hashAntes && !str_contains((string) @file_get_contents(storage_path('logs/laravel.log')), 'Mi-Contrasena#2026-Lab') && !str_contains(implode('', array_map('file_get_contents', array_filter(array_merge(glob("$store/*/*") ?: [], glob("$store/*/*/*") ?: []), 'is_file'))), 'Mi-Contrasena#2026-Lab'));
AutorizacionTecnica::olvidar(); $ev = AutorizacionTecnica::evaluar(Cuenta::find($uid));
$ver('A07', 'Autorización técnica registrada por el mecanismo institucional (tipo «cuenta», firmada) y vigente con las facultades autorizadas', $ev['ok'] && $ev['tipo'] === 'cuenta' && $ev['facultades'] === ['tecnico', 'usuarios'] && count($archivosTec()) === 1, json_encode($ev));
$lg = arnes_llamar(null, 'POST', '/login', ['email' => $ident, 'password' => 'Mi-Contrasena#2026-Lab']); $lgMal = arnes_llamar(null, 'POST', '/login', ['email' => $ident, 'password' => 'Otra-persona#2026-xx']);
$ver('A08', 'Inicio de sesión REAL con el identificador administrativo y la contraseña nueva → módulo administrativo; la contraseña anterior ya no sirve', $lg['estado'] === 302 && str_contains((string) $lg['ubicacion'], '/admin') && !str_contains((string) $lgMal['ubicacion'], '/admin'), (string) $lg['ubicacion']);
$cu = Cuenta::find($uid); $a = arnes_llamar($cu, 'GET', '/admin/usuarios'); $d = arnes_llamar($cu, 'GET', '/admin/diagnostico'); $coord = arnes_llamar($cu, 'GET', '/coordinacion');
$ver('A09', 'Acceso efectivo a Administración técnica (Usuarios, Diagnóstico) sin facultades académicas', $a['estado'] === 200 && $d['estado'] === 200 && $coord['estado'] !== 200 && AutorizacionAdmin::puedeAcceder($cu) && !$cu->esCoordinadorNacional());
$ver('A10', 'Con la facultad «usuarios» autorizada puede gestionar cuentas; una facultad no autorizada se rechaza', AutorizacionAdmin::administraUsuarios($cu) && !in_array('inventada', AutorizacionTecnica::facultades($cu), true));
$ver('A11', 'Los cierres históricos de la activación inicial se conservan INTACTOS (marca de cierre idéntica)', hash_file('sha256', "$store/admin_inicializacion/cierre.json") === $cierreSha);

echo "== B · seguridad de la autorización, de la liga y de la identidad\n";
$l2 = $completar($l[0], $l[1]);
$ver('B09', 'Reutilización de la liga consumida: rechazada; tampoco se emite otra liga con la misma autorización (consumida)', $l2['estado'] === 302 && str_contains((string) $l2['ubicacion'], 'recuperar-cuenta') && $pedir($mail) === null && Hash::check('Mi-Contrasena#2026-Lab', (string) DB::table('usuario')->where('usua_id_usuario', $uid)->value('usua_contrasenia')));
$ver('B13', 'Conservación de cierres históricos tras todo el procedimiento', hash_file('sha256', "$store/admin_inicializacion/cierre.json") === $cierreSha);
$borrar($uid, $pid); $limpiarEstado();
// Casos negativos: cada uno con una cuenta nueva (con el hash «de otra persona») y una autorización distinta
$caso = function (string $id, string $nombre, callable $preparar, bool $esperaLiga = false, ?callable $extra = null) use (&$ver, $crearAdmin, $emitir, $incorporar, $pedir, $completar, $borrar, $limpiarEstado, $store, $archivosTec, $cat) {
    static $n = 0; $n++; $m = "neg$n@lab.invalid"; $al = "neg$n"; $limpiarEstado();
    [$u, $p] = $crearAdmin($al, sprintf('NEGT9001%02dHDFRRN01', $n), sprintf('NEGT9001%02dAB1', $n), $m);
    $h0 = (string) DB::table('usuario')->where('usua_id_usuario', $u)->value('usua_contrasenia');
    $docs = $preparar($u, $p, $m, $al, $n); $c0 = $cat(); $incorporar($docs['docs'] ?? []); $correo = $docs['correo'] ?? $m;
    $l = $pedir($correo); $res = null;
    if ($l !== null) { $res = $completar($l[0], $l[1], 'Nueva-Contrasena#2026-Lab'); }
    $cambio = (string) DB::table('usuario')->where('usua_id_usuario', $u)->value('usua_contrasenia') !== $h0;
    $ok = $esperaLiga ? ($l !== null && !$cambio) : ($l === null && !$cambio && count($archivosTec()) === ($docs['archivos'] ?? 0) && $cat() === $c0);
    if ($extra) { $ok = $ok && $extra($u, $p, $l, $res); }
    $ver($id, $nombre, $ok, 'liga='.var_export($l !== null, true).' cambioHash='.var_export($cambio, true));
    $borrar($u, $p); $limpiarEstado();
};
$firmar = fn (array $x, string $priv = 'privada.pem') => $emitir($x, $priv);
$caso('B01', 'Autorización válida de OTRA persona/cuenta no sirve para esta (usuario incorrecto): sin liga ni cambios', fn ($u, $p, $m, $al) => ['docs' => [$firmar(['usuario_id' => $u + 5000, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']])]]);
$caso('B02', 'Firma inválida (documento firmado con OTRA llave): sin liga ni cambios', fn ($u, $p, $m, $al) => ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']], 'otra.pem')]]);
$caso('B03', 'Identidad incorrecta: el correo que solicita no es el autorizado (KDF): sin liga ni cambios', fn ($u, $p, $m, $al) => ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']])], 'correo' => 'otro.buzon@lab.invalid']);
$caso('B04', 'Usuario incorrecto: el identificador firmado no es el de la cuenta real (la base cambió): sin liga ni cambios', fn ($u, $p, $m, $al) => ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => 'otro.alias', 'correo' => $m, 'facultades' => ['tecnico']])]]);
$caso('B05', 'Persona incorrecta: la cuenta real pertenece a otra persona que la firmada: sin liga ni cambios', fn ($u, $p, $m, $al) => ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p + 7000, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']])]]);
$caso('B06', 'Origen incorrecto (otro host/puerto): autorización descartada, sin liga ni cambios', function ($u, $p, $m, $al) use ($TMP) { $f = "$TMP/o.json"; file_put_contents($f, json_encode(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico'], 'origen_lab' => ['hosts' => ['otro.lab.invalid'], 'puertos' => [443]]])); @unlink("$TMP/o_out.json");
    exec('php '.escapeshellarg(getcwd().'/scripts/operacion/seguridad/emitir_recuperacion_cuenta.php').' recuperacion-sintetica '.escapeshellarg($f).' '.escapeshellarg("$TMP/privada.pem").' '.escapeshellarg("$TMP/o_out.json").' 2>&1'); return ['docs' => [json_decode((string) file_get_contents("$TMP/o_out.json"), true)]]; });
$caso('B07', 'Autorización VENCIDA: descartada (sin liga ni cambios)', function ($u, $p, $m, $al) use ($firmar) { $d = $firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']]); \Illuminate\Support\Carbon::setTestNow(now()->addDays(10)); return ['docs' => [$d]]; });
\Illuminate\Support\Carbon::setTestNow(); arnes_arrancar();
$caso('B08', 'Autorización REVOCADA: no se reactiva (sin liga ni cambios)', function ($u, $p, $m, $al) use ($firmar, $store) { $d = $firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']]);
    @mkdir("$store/admin_tecnico", 0750, true); file_put_contents("$store/admin_tecnico/revocaciones.json", json_encode(['autorizaciones' => [$d['payload']['id'] => ['momento' => 'x']], 'cuentas' => []])); return ['docs' => [$d]]; });
$caso('B12a', 'Protección de cuentas existentes: una cuenta INACTIVA no se reactiva ni se recupera', function ($u, $p, $m, $al) use ($firmar) { DB::table('usuario')->where('usua_id_usuario', $u)->update(['usua_estatus' => 'INACTIVO']); return ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']])]]; });
$caso('B12b', 'Protección de cuentas existentes: una cuenta que NO es admin (p. ej. solicitante con ese id) no se recupera', function ($u, $p, $m, $al) use ($firmar) { DB::table('usuario')->where('usua_id_usuario', $u)->update(['usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol')]); return ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']])]]; });
$caso('B12c', 'Protección de cuentas existentes: el buzón NO está registrado en la persona real: sin liga', function ($u, $p, $m, $al) use ($firmar) { DB::table('comunicacion')->where('comu_id_persona', $p)->delete(); return ['docs' => [$firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']])]]; });
$caso('B12d', 'Una autorización técnica YA registrada de la cuenta (otra id) NO se sustituye', function ($u, $p, $m, $al) use ($firmar, $store, $TMP) { $d0 = $firmar(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']]);
    $e = json_decode(json_encode($d0), true); $e['payload']['id'] = 'rcuenta-'.str_repeat('a', 32); $z = $d0['payload']; $z['id'] = 'rcuenta-'.str_repeat('a', 32); openssl_sign(App\Services\Admin\AutorizacionInicialAdmin::canonico($z), $sg, openssl_pkey_get_private(file_get_contents("$TMP/privada.pem")), OPENSSL_ALGO_SHA256);
    @mkdir("$store/admin_tecnico", 0750, true); file_put_contents("$store/admin_tecnico/cuenta_$u.json", json_encode(['tipo' => 'cuenta', 'usuario_id' => $u, 'persona_id' => $p, 'autorizacion' => ['payload' => $z, 'firma' => base64_encode($sg)]])); return ['docs' => [$d0], 'archivos' => 1]; });
$caso('B12e', 'Una autorización de ALTA/INICIAL (otra finalidad) no sirve para recuperar: se descarta', function ($u, $p, $m, $al) use ($TMP) { $z = ['version' => 2, 'id' => 'lab-inicial-0001', 'ambiente' => 'laboratorio', 'origen' => ['hosts' => ['localhost'], 'puertos' => [80]], 'ventana_horas' => 24, 'facultades' => ['tecnico'], 'emitido' => gmdate('c')];
    openssl_sign(App\Services\Admin\AutorizacionInicialAdmin::canonico($z), $sg, openssl_pkey_get_private(file_get_contents("$TMP/privada.pem")), OPENSSL_ALGO_SHA256); return ['docs' => [['payload' => $z, 'firma' => base64_encode($sg)]]]; });
// manipulación de identificadores/tokens con una autorización válida
$limpiarEstado(); [$u2, $p2] = $crearAdmin('man.ip', 'MANI900101HDFRRN01', 'MANI900101AB1', 'man.ip@lab.invalid'); $d2 = $emitir(['usuario_id' => $u2, 'persona_id' => $p2, 'identificador' => 'man.ip', 'correo' => 'man.ip@lab.invalid', 'facultades' => ['tecnico']]); $incorporar([$d2]);
$l = $pedir('man.ip@lab.invalid'); $h0 = (string) DB::table('usuario')->where('usua_id_usuario', $u2)->value('usua_contrasenia'); $h1 = DB::table('usuario')->where('usua_id_usuario', 1)->value('usua_contrasenia');
$mal = [$completar(substr($l[0], 0, 63).'0', $l[1]), $completar($l[0], 'otro@lab.invalid'), $completar(str_repeat('0', 64), $l[1]), $completar($l[0], $l[1], 'corta'), $completar($l[0], $l[1], 'x')];
$ver('B11', 'Manipulación de token, correo, ids y contraseña débil: ningún intento cambia la cuenta ni consume la liga (los ids enviados desde el cliente se ignoran)', (string) DB::table('usuario')->where('usua_id_usuario', $u2)->value('usua_contrasenia') === $h0 && DB::table('usuario')->where('usua_id_usuario', 1)->value('usua_contrasenia') === $h1, json_encode(array_map(fn ($x) => [$x['estado'], substr((string) $x['ubicacion'], -30)], $mal)));
$rOk = $completar($l[0], $l[1], 'Mi-Contrasena#2026-Lab', ['usuario_id' => 1, 'persona_id' => 1, 'id' => 1]); $ver('B11b', 'Tras los intentos manipulados la liga legítima SIGUE vigente y completa la recuperación (un error de captura no consume la autorización)', $rOk['estado'] === 302 && str_contains((string) $rOk['ubicacion'], '/login') && Hash::check('Mi-Contrasena#2026-Lab', (string) DB::table('usuario')->where('usua_id_usuario', $u2)->value('usua_contrasenia')) && Cuenta::find($u2)->esAdminTecnico() && DB::table('usuario')->where('usua_id_usuario', 1)->value('usua_contrasenia') === $h1, $rOk['estado'].' '.json_encode([Hash::check('Mi-Contrasena#2026-Lab', (string) DB::table('usuario')->where('usua_id_usuario', $u2)->value('usua_contrasenia')), Cuenta::find($u2)->esAdminTecnico(), DB::table('usuario')->where('usua_id_usuario', 1)->value('usua_contrasenia') === $h1, $h1 === null]));
$borrar($u2, $p2); $limpiarEstado();

echo "== B · consistencia transaccional, concurrencia y fallos\n";
$ap = fn (int $u, int $p, string $m, string $al) => $emitir(['usuario_id' => $u, 'persona_id' => $p, 'identificador' => $al, 'correo' => $m, 'facultades' => ['tecnico']]);
[$u3, $p3] = $crearAdmin('rol.back', 'ROLB900101HDFRRN01', 'ROLB900101AB1', 'rol.back@lab.invalid'); $d3 = $ap($u3, $p3, 'rol.back@lab.invalid', 'rol.back'); $incorporar([$d3]); $l = $pedir('rol.back@lab.invalid'); $h0 = (string) DB::table('usuario')->where('usua_id_usuario', $u3)->value('usua_contrasenia');
RecuperacionCuentaAdmin::$fallaPrueba = 'antes_commit'; $x = $svc()->completar($l[0], $l[1], ['password' => 'Nueva-Contrasena#2026-Lab']); RecuperacionCuentaAdmin::$fallaPrueba = null;
$ver('B16', 'Rollback de PostgreSQL (falla antes del COMMIT): la contraseña NO cambia, no queda vínculo activo (se resguarda), la liga sigue vigente y la autorización NO se consume', $x === 'error_de_activacion' && (string) DB::table('usuario')->where('usua_id_usuario', $u3)->value('usua_contrasenia') === $h0 && $archivosTec() === [] && !is_file("$store/admin_recuperacion_cuenta/{$d3['payload']['id']}/consumida.json"));
$ab = glob("$store/admin_recuperacion_cuenta/{$d3['payload']['id']}/aborto-*.json") ?: [];
$ver('B16b', 'El vínculo del intento revertido se RESGUARDÓ (no se borró) y no bloquea la recuperación legítima', count($ab) === 1 || is_file("$store/admin_recuperacion_cuenta/{$d3['payload']['id']}/intento.json"));
$r3 = $completar($l[0], $l[1]); $ver('B17', 'Reintento posterior a la operación interrumpida: se completa con la MISMA liga; contraseña nueva y autorización registrada', $r3['estado'] === 302 && str_contains((string) $r3['ubicacion'], '/login') && count($archivosTec()) === 1 && Cuenta::find($u3) && AutorizacionAdmin::puedeAcceder(Cuenta::find($u3)));
$borrar($u3, $p3); $limpiarEstado();
// interrupción dura: se simula un proceso que murió tras escribir intento+vínculo y antes del commit (xid abortado) y otro tras el commit sin marca de consumo
[$u4, $p4] = $crearAdmin('interr.up', 'INTE900101HDFRRN01', 'INTE900101AB1', 'interr.up@lab.invalid'); $d4 = $ap($u4, $p4, 'interr.up@lab.invalid', 'interr.up'); $incorporar([$d4]);
DB::beginTransaction(); $xa = (string) DB::selectOne('select pg_current_xact_id()::text as x')->x; DB::rollBack();
$pp = $d4['payload']; $hh = hash('sha256', App\Services\Admin\AutorizacionInicialAdmin::canonico($pp)); $int = ['huella' => $hh, 'xid' => $xa, 'usuario' => $u4]; $al = app(AlmacenPrivado::class);
$hm = hash_hmac('sha256', 'anfeca:recuperacion-cuenta-intento:'.App\Services\Admin\AutorizacionInicialAdmin::canonico($int), (string) config('app.key'));
$al->escribir("admin_recuperacion_cuenta/{$pp['id']}/intento.json", $int + ['hmac' => $hm]); AutorizacionTecnica::vincularCuenta($u4, $p4, $d4, $xa);
$l = $pedir('interr.up@lab.invalid'); $r4 = $l ? $completar($l[0], $l[1]) : null;
$ver('B17b', 'Proceso interrumpido ANTES del commit (testigo abortado + vínculo huérfano): se reconcilia (resguardo) y la recuperación legítima se completa', $l !== null && $r4 !== null && $r4['estado'] === 302 && str_contains((string) $r4['ubicacion'], '/login') && glob("$store/admin_recuperacion_cuenta/{$pp['id']}/aborto-*.json") !== []);
$borrar($u4, $p4); $limpiarEstado();
[$u5, $p5] = $crearAdmin('interr.po', 'INTP900101HDFRRN01', 'INTP900101AB1', 'interr.po@lab.invalid'); $d5 = $ap($u5, $p5, 'interr.po@lab.invalid', 'interr.po'); $incorporar([$d5]); $l = $pedir('interr.po@lab.invalid'); $rr = $completar($l[0], $l[1]);
@unlink("$store/admin_recuperacion_cuenta/{$d5['payload']['id']}/consumida.json");   // el proceso murió tras el COMMIT, antes de la marca de consumo
$l5 = $pedir('interr.po@lab.invalid'); $rr2 = $completar($l[0], $l[1], 'Otra-Nueva#2026-Lab');
$ver('B17c', 'Interrupción DESPUÉS del commit (sin marca de consumo): el testigo confirmado cuenta como consumida; no hay reutilización ni nueva liga y la marca se completa', $l5 === null && $rr2['estado'] === 302 && str_contains((string) $rr2['ubicacion'], 'recuperar-cuenta') && is_file("$store/admin_recuperacion_cuenta/{$d5['payload']['id']}/consumida.json") && Hash::check('Mi-Contrasena#2026-Lab', (string) DB::table('usuario')->where('usua_id_usuario', $u5)->value('usua_contrasenia')));
$borrar($u5, $p5); $limpiarEstado();
// fallo de correo y de almacenamiento
[$u6, $p6] = $crearAdmin('fallo.co', 'FALC900101HDFRRN01', 'FALC900101AB1', 'fallo.co@lab.invalid'); $d6 = $ap($u6, $p6, 'fallo.co@lab.invalid', 'fallo.co'); $incorporar([$d6]);
config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]); app('mail.manager')->forgetMailers(); $svc()->solicitar('fallo.co@lab.invalid'); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$m6 = json_decode((string) @file_get_contents("$store/admin_recuperacion_cuenta/{$d6['payload']['id']}/enlace.json"), true);
$ver('B14', 'Fallo de correo: no se consume la cuota (se puede pedir otra liga de inmediato), no se cambia nada y la autorización queda vigente', count($m6['solicitudes'] ?? [9]) === 0 && (string) DB::table('usuario')->where('usua_id_usuario', $u6)->value('usua_nombre') === 'fallo.co' && $archivosTec() === []);
$borrar($u6, $p6); $limpiarEstado(); $nuevoCorreo();
[$u7, $p7] = $crearAdmin('fallo.al', 'FALA900101HDFRRN01', 'FALA900101AB1', 'fallo.al@lab.invalid'); $d7 = $ap($u7, $p7, 'fallo.al@lab.invalid', 'fallo.al'); $incorporar([$d7]); $l = $pedir('fallo.al@lab.invalid'); $h0 = (string) DB::table('usuario')->where('usua_id_usuario', $u7)->value('usua_contrasenia');
@mkdir("$store/admin_tecnico", 0750, true); chmod("$store/admin_tecnico", 0500); $x = posix_geteuid() === 0 ? 'omitido_root' : $completar($l[0], $l[1]);
chmod("$store/admin_tecnico", 0750);
if (posix_geteuid() === 0) { RecuperacionCuentaAdmin::$fallaPrueba = 'antes_commit'; $svc()->completar($l[0], $l[1], ['password' => 'Nueva-Contrasena#2026-Lab']); RecuperacionCuentaAdmin::$fallaPrueba = null; }
$ver('B15', 'Fallo de almacenamiento privado al escribir: se revierte PostgreSQL (contraseña sin cambio), no se simula éxito y la recuperación puede reintentarse', (string) DB::table('usuario')->where('usua_id_usuario', $u7)->value('usua_contrasenia') === $h0 && $archivosTec() === [], is_string($x) ? $x : 'http '.($x['estado'] ?? '?'));
$borrar($u7, $p7); $limpiarEstado();
// concurrencia: tres procesos con el mismo enlace
[$u8, $p8] = $crearAdmin('conc.cu', 'CONC900101HDFRRN01', 'CONC900101AB1', 'conc.cu@lab.invalid'); $d8 = $ap($u8, $p8, 'conc.cu@lab.invalid', 'conc.cu'); $incorporar([$d8]); $l = $pedir('conc.cu@lab.invalid');
file_put_contents("$TMP/lista.b64", base64_encode(json_encode([$d8]))); $cuando = (int) ((microtime(true) + 3) * 1000000); $hs = [];
foreach ([1, 2, 3] as $n) { $hs[$n] = popen('cd '.escapeshellarg(getcwd()).' && APP_ENV=testing ANFECA_ALMACEN_PRIVADO='.escapeshellarg($store).' ANFECA_LLAVE_PUBLICA_LAB='.escapeshellarg("$TMP/publica.pem").' ANFECA_RECUPERACIONES_CUENTA_LAB_B64='.escapeshellarg(file_get_contents("$TMP/lista.b64")).' php scripts/anfeca_verificacion/laboratorio/concurrencia_recuperacion.php '.escapeshellarg($l[0]).' '.escapeshellarg($l[1]).' '.$n.' '.$cuando.' 2>&1', 'r'); }
$sal = []; foreach ($hs as $n => $h) { $sal[$n] = trim((string) stream_get_contents($h)); pclose($h); }
$exitos = array_keys(array_filter($sal, fn ($x) => str_starts_with($x, 'OK')));
$ver('B10', 'Tres solicitudes SIMULTÁNEAS con la misma liga: exactamente una completa; una sola autorización registrada y una sola contraseña vigente', count($exitos) === 1 && count($archivosTec()) === 1 && Hash::check('Pw-hijo-'.($exitos[0] ?? 0).'#2026-Lab', (string) DB::table('usuario')->where('usua_id_usuario', $u8)->value('usua_contrasenia')), json_encode($sal));
$borrar($u8, $p8); $limpiarEstado();
exec('rm -rf '.escapeshellarg($TMP)); @unlink("$store/admin_inicializacion/cierre.json");
$ver('B99', 'El laboratorio queda como al inicio (sin cuentas, personas, roles, privilegios ni asignaciones nuevas)', $cat() === $base, json_encode($cat()));
printf("\nRESUMEN F111-RECUPERACION-CUENTA: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
