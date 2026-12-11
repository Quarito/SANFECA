<?php
// ANFECA · Fase 18 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios *@lab.invalid) de la ACTIVACIÓN INICIAL del Admin desde el navegador con
// AUTORIZACIÓN FIRMADA en el paquete (sin .env, SQL ni Artisan para quien despliega): firma, origen, identidad con KDF, ventana de 24 h (inicio, persistencia, vencimiento, no reinicio),
// enlaces de 30 min (uno nuevo invalida el anterior, frecuencia), intentos fallidos que no consumen, alta transaccional, concurrencia y cierre persistente.
// Llaves y autorizaciones FICTICIAS generadas por la herramienta institucional en un directorio temporal. No toca producción ni 8097.
use App\Models\Cuenta;
use App\Services\Admin\InicializacionAdmin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
// Reloj de la prueba anclado a «hace 3 horas» (la ventana de 24 h debe contener también el reloj REAL de los procesos hijos)
define('T0', date('Y-m-d H:00:00', time() - 3 * 3600));
const AUT = 'responsable.tecnico@lab.invalid';
const HERR = 'scripts/operacion/autorizacion_admin/emitir_autorizacion.php';
$TMP = ($argv[1] ?? '') === 'hijo' ? dirname((string) $argv[6]) : sys_get_temp_dir().'/f17in_'.bin2hex(random_bytes(4)); if (($argv[1] ?? '') !== 'hijo') { mkdir($TMP, 0700); }
$entorno = function (array $kv) use ($TMP) { $kv += ['ANFECA_LLAVE_PUBLICA_LAB' => $TMP.'/llave_publica.pem']; foreach ($kv as $k => $v) { $_ENV[$k] = $_SERVER[$k] = $v; } arnes_arrancar(); };
$herr = function (array $args, ?string $stdin = null) { $p = proc_open(array_merge([PHP_BINARY, getcwd().'/'.HERR], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp); fwrite($pp[0], ($stdin ?? '')."\n"); fclose($pp[0]); $o = stream_get_contents($pp[1]).stream_get_contents($pp[2]); return [proc_close($p), $o]; };

if (($argv[1] ?? '') === 'hijo') {   // proceso concurrente: intenta completar con el mismo enlace
    $entorno(['ANFECA_AUTORIZACION_ADMIN_DIR' => $argv[5], 'ANFECA_LLAVE_PUBLICA_LAB' => $argv[6]]);
    $n = (int) $argv[4];
    $r = app(InicializacionAdmin::class)->completar($argv[2], $argv[3], ['nombre' => 'Hijo', 'apellido' => "Conc$n", 'curp' => 'FICC900101HDFRRN0'.$n, 'rfc' => 'FICC900101AB'.$n, 'password' => 'Concurrente#2026-Lab']);
    echo $r === null ? "ACTIVADA\n" : "RECHAZADA:$r\n";
    exit(0);
}
[$cod, $o] = $herr(['claves', "--privada=$TMP/privada.pem", "--publica=$TMP/llave_publica.pem"]); [$cod2] = $herr(['claves', "--privada=$TMP/otra_privada.pem", "--publica=$TMP/otra_publica.pem"]);
$emitir = function (string $nombre, array $extra = [], string $correo = AUT, string $priv = 'privada.pem', string $pub = 'llave_publica.pem') use ($TMP, $herr) {
    $d = "$TMP/$nombre"; $o = ['id' => 'lab-'.$nombre.'-0001', 'ambiente' => 'pruebas-lab', 'puertos' => '8099'];
    $flags = []; foreach ($extra as $x) { if (preg_match('/^--([a-z-]+)=(.*)$/', $x, $m)) { $o[$m[1]] = $m[2]; } else { $flags[] = $x; } }
    $args = ["firmar", "--privada=$TMP/$priv", "--salida=$d"]; $o += ['facultades' => 'tecnico,usuarios']; foreach ($o as $k => $v) { $args[] = "--$k=$v"; }
    [$c, $out] = $herr(array_merge($args, $flags), $correo);

    return [$d, $c, $out];
};
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-120s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$marcas = fn () => rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_inicializacion';
$borrarMarcas = function () use ($marcas) { foreach (glob($marcas().'/*') ?: [] as $f) { @unlink($f); } };
$limpiar = function () use ($borrarMarcas) {
    $u = DB::table('usuario')->where(fn ($q) => $q->where('usua_nombre', 'like', 'f17in.%')->orWhere('usua_nombre', AUT)->orWhere('usua_nombre', 'responsable.tecnico'))->get(['usua_id_persona']);
    $p = $u->pluck('usua_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    DB::table('persona')->whereIn('pers_curp', ['FICC900101HDFRRN01', 'FICC900101HDFRRN02', 'FICC900101HDFRRN03', 'FICC900101HDFRRN04', 'FIRT900101HDFRRN01', 'FIRT900101HDFRRN02', 'FIRU900101HDFRRN04'])->delete();
    foreach (glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/*') ?: [] as $f) { @unlink($f); }
    $borrarMarcas(); Carbon::setTestNow();
};
$cuentaSol = function (string $correo, string $curp, string $rfc, bool $conSolicitud = false, string $rol = 'solicitante') {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17IN', 'pers_apellido_paterno' => 'Previa', 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', $rol)->value('rol_id_rol'), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO']);
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    if ($conSolicitud) { $m = (array) DB::table('solicitud')->where('soli_id_solicitud', 2)->first(); unset($m['soli_id_solicitud']); $m['soli_id_persona'] = $p; DB::table('solicitud')->insert($m); }

    return $p;
};
$datos = fn (string $t, string $n = '1', array $x = []) => $x + ['token' => $t, 'email' => AUT, 'nombre' => 'Responsable', 'apellido' => "Tecnico$n", 'apellido_materno' => 'Lab', 'curp' => 'FIRT900101HDFRRN0'.$n, 'rfc' => 'FIRT900101AB'.$n,
    'password' => 'Activacion#2026-Lab', 'password_confirmation' => 'Activacion#2026-Lab'];
// Captura del correo REAL (transporte «array»): devuelve [token, correo] del último mensaje
$correos = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); };
$enlace = function () use ($correos) { $m = $correos(); if (!$m->count()) { return null; } $c = $m->last()->getOriginalMessage(); $t = str_replace(["=\r\n", "=\n"], '', $c->getBody()->bodyToString().$c->getHtmlBody()); preg_match('~activacion-admin/completar#t=([A-Za-z0-9_-]{43})&(?:amp;)?e=([^"\s<&]+)~', $t, $mm); return $mm ? [$mm[1], urldecode($mm[2])] : null; };
$nuevoCorreo = function () { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); };
$conteos = fn () => ['rol' => DB::table('rol')->count(), 'privilegio' => DB::table('privilegio')->count(), 'rol_privilegio' => DB::table('rol_privilegio')->count(),
    'persona' => DB::table('persona')->count(), 'usuario' => DB::table('usuario')->count(), 'comunicacion' => DB::table('comunicacion')->count(), 'solicitud' => DB::table('solicitud')->count(), 'estado_solicitud' => DB::table('estado_solicitud')->count(), 'evaluacion' => DB::table('evaluacion')->count(), 'certificado' => DB::table('certificado')->count()];
$reinicio = function (string $dir) use ($entorno) { $entorno(['ANFECA_AUTORIZACION_ADMIN_DIR' => $dir]); app()->detectEnvironment(fn () => 'testing'); };
$svc = fn () => app(InicializacionAdmin::class);
$svc = fn () => app(InicializacionAdmin::class);
$ver('F18A-00', 'Llaves ficticias de laboratorio generadas', $cod === 0);
$S = ['ca' => 'FIRT900101HDFRRN01', 'rfc' => 'FIRT900101AB1'];
$completar = fn (string $t, array $x = []) => $svc()->completar($t, AUT, $x + ['nombre' => 'Responsable', 'apellido' => 'Tecnico', 'apellido_materno' => 'Lab', 'curp' => $S['ca'], 'rfc' => $S['rfc'], 'password' => 'Activacion#2026-Lab']);
$archivosTec = fn () => glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/cuenta_*.json') ?: [];
$resguardos = fn () => glob($marcas().'/resguardo/*.json') ?: [];
$recup = fn () => (json_decode((string) @file_get_contents($marcas().'/recuperaciones.json'), true)['eventos'] ?? []);
$abrir = function () use ($limpiar, $reinicio, $svc, &$d, $nuevoCorreo, $enlace) {   // activación abierta con enlace vigente → [token]
    $limpiar(); foreach (glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_inicializacion/resguardo/*') ?: [] as $f) { @unlink($f); } $reinicio($d); Carbon::setTestNow(Carbon::parse(T0)->addMinutes(0)); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $svc()->solicitar(AUT); $l = $enlace();
    return $l[0] ?? null;
};
$rolAdmin = fn () => DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
InicializacionAdmin::$fallaPrueba = null;
[$d] = $emitir('base'); $reinicio($d); $limpiar(); $base = $conteos();

echo "== INC-01 · autorización incorporada en config (sin directorio)\n";
$doc = (string) file_get_contents("$d/autorizacion.json"); $pub = (string) file_get_contents("$TMP/llave_publica.pem");
$reinicio("$TMP/no_existe"); config(['anfeca_institucional.autorizacion_inicial_b64' => base64_encode($doc)]);
$a = $svc()->autorizacion();
$ver('F18A-01', 'Con la autorización incorporada en config y SIN directorio autorizacion_admin/ la autorización es válida (se despliega solo con el código)', $a['ok'] === true && InicializacionAdmin::hayAutorizacion() && InicializacionAdmin::documentoFirmado() !== null, (string) $a['motivo']);
$alt = json_decode($doc, true); $alt['payload']['id'] = 'lab-alterada-0001'; $reinicio("$TMP/no_existe"); config(['anfeca_institucional.autorizacion_inicial_b64' => base64_encode(json_encode($alt))]);
$ver('F18A-02', 'Un documento incorporado con la firma alterada se rechaza (autorizacion_invalida)', $svc()->autorizacion()['motivo'] === 'autorizacion_invalida');
config(['anfeca_institucional.autorizacion_inicial_b64' => '', 'anfeca_admin.llave_publica_laboratorio' => '', 'anfeca_institucional.llave_publica_b64' => base64_encode($pub)]);
$ver('F18A-03', 'La llave pública incorporada en config sustituye al archivo config/institucional (no depende de un directorio excluible)', trim((string) \App\Services\Admin\AutorizacionTecnica::llavePublica()) === trim($pub));
$ver('F18A-04', 'La llave PRIVADA no se acepta en la incorporación (el script rechaza PEM privados)', (function () use ($TMP) { $st = sys_get_temp_dir().'/stage_'.bin2hex(random_bytes(3)); mkdir("$st/config", 0700, true); copy(getcwd().'/config/anfeca_institucional.php', "$st/config/anfeca_institucional.php");
    exec(PHP_BINARY.' '.escapeshellarg(getcwd().'/scripts/operacion/paquete/incorporar_autorizacion.php').' --llave='.escapeshellarg("$TMP/privada.pem").' --sin-autorizacion --destino='.escapeshellarg($st).' 2>&1', $o, $c1);
    exec(PHP_BINARY.' '.escapeshellarg(getcwd().'/scripts/operacion/paquete/incorporar_autorizacion.php').' --llave='.escapeshellarg("$TMP/llave_publica.pem").' --autorizacion='.escapeshellarg("$TMP/base/autorizacion.json").' --destino='.escapeshellarg($st).' 2>&1', $o2, $c2);
    $ok = $c1 !== 0 && $c2 === 0 && str_contains((string) file_get_contents("$st/config/anfeca_institucional.php"), 'autorizacion_inicial_b64') && !str_contains((string) file_get_contents("$st/config/anfeca_institucional.php"), 'PRIVATE');
    exec('rm -rf '.escapeshellarg($st)); return $ok; })());
config(['anfeca_institucional.llave_publica_b64' => '', 'anfeca_institucional.autorizacion_inicial_b64' => '']);
$entorno(['ANFECA_AUTORIZACION_ADMIN_DIR' => $d]);

echo "== INC-03 · fallos durante la activación: compensación y reintento\n";
foreach (['antes_json' => 'F18A-10', 'despues_json' => 'F18A-11', 'verificacion' => 'F18A-12', 'antes_commit' => 'F18A-13'] as $punto => $id) {
    $t = $abrir(); InicializacionAdmin::$fallaPrueba = $punto; $r = $completar($t); InicializacionAdmin::$fallaPrueba = null;
    $usuarios = DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->count(); $abierta = $svc()->estado();
    $ver($id, "Falla «{$punto}»: sin usuario, sin vínculo huérfano activo, la activación SIGUE abierta y el enlace vigente", $r === 'error_de_activacion' && $usuarios === 0 && $archivosTec() === [] && $abierta['abierta'] && $svc()->enlaceVigente($t), "r=$r ab=".json_encode($abierta['motivo']).' arch='.count($archivosTec()));
    $r2 = $completar($t); $ver($id.'b', "Tras «{$punto}» el reintento con el MISMO enlace activa la cuenta", $r2 === null && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->exists() && count($archivosTec()) === 1, (string) $r2);
}
$limpiar(); $reinicio($d);

echo "== INC-03 · huérfano de una activación interrumpida (sin compensación): recuperación segura\n";
$huerfano = function (int $uid, ?string $xid, array $mod = []) use ($d, $TMP) {   // escribe un vínculo como lo haría una activación que murió antes del commit
    $doc = json_decode((string) file_get_contents("$d/autorizacion.json"), true);
    $almacen = app(App\Services\Anfeca\AlmacenPrivado::class);
    $ruta = App\Services\Admin\AutorizacionTecnica::archivoCuenta($uid);
    App\Services\Admin\AutorizacionTecnica::vincular($uid, 987654, $doc, $xid ?? '99999999');
    if ($mod !== []) {
        $almacen->escribir($ruta, $mod + $almacen->leer($ruta));
    }
    App\Services\Admin\AutorizacionTecnica::olvidar();
};
$xidAbortado = function () { DB::beginTransaction(); $x = (string) DB::selectOne('select pg_current_xact_id()::text as x')->x; DB::rollBack(); return $x; };
$t = $abrir(); $huerfano(900001, $xidAbortado()); $e = $svc()->estado();
$ver('F18A-20', 'Un vínculo huérfano INEQUÍVOCO (firma, HMAC, autorización vigente, sin usuario, transacción abortada) se RESGUARDA y la activación vuelve a estar abierta', $e['abierta'] && $archivosTec() === [] && count($resguardos()) === 1 && ($recup()[0]['resultado'] ?? '') === 'recuperada', json_encode($e['motivo']));
$r = $completar($t); $ver('F18A-21', 'Tras la recuperación se activa la cuenta con el mismo enlace; el resguardo se conserva como evidencia', $r === null && count($resguardos()) === 1 && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->exists(), (string) $r);
$ver('F18A-22', 'La evidencia de recuperación no contiene secretos (sin token, contraseña, CURP ni RFC)', !preg_match('/Activacion#|FIRT9001|token/i', (string) file_get_contents($marcas().'/recuperaciones.json')));
$e2 = $svc()->estado(); $r3 = $completar($t);
$ver('F18A-23', 'Una activación legítima concluida NO se reabre (inicializacion_cerrada) aunque se vuelva a intentar', !$e2['abierta'] && $e2['motivo'] === 'inicializacion_cerrada' && $r3 !== null);
foreach ([['F18A-24', 'hmac alterado (vínculo manipulado)', fn () => $huerfano(900002, null, ['hmac' => str_repeat('0', 64)])],
          ['F18A-25', 'firma de la autorización incrustada alterada', function () use ($huerfano, $d) { $doc = json_decode((string) file_get_contents("$d/autorizacion.json"), true); $doc['payload']['ventana_horas'] = 23; $huerfano(900003, null, ['autorizacion' => $doc]); }],
          ['F18A-26', 'vinculado fuera de la ventana de la autorización', fn () => $huerfano(900004, null, ['vinculado' => '2020-01-01T00:00:00+00:00'])],
          ['F18A-27', 'tipo distinto de «vinculo» (autorización individual)', fn () => $huerfano(900005, null, ['tipo' => 'cuenta'])]] as [$id, $nom, $f]) {
    $t = $abrir(); $f(); $e = $svc()->estado();
    $ver($id, "Huérfano AMBIGUO ($nom): NO se recupera, se conserva el archivo y la activación queda cerrada con diagnóstico", !$e['abierta'] && count($archivosTec()) === 1 && $resguardos() === [] && in_array(($recup()[0]['resultado'] ?? ''), ['denegada'], true), json_encode([$e['motivo'], $recup()[0]['motivo'] ?? null]));
}
$t = $abrir(); DB::beginTransaction(); $xEn = (string) DB::selectOne('select pg_current_xact_id()::text as x')->x; $huerfano(900006, $xEn); $e = $svc()->estado(); DB::rollBack();
$ver('F18A-28', 'Un vínculo cuya transacción sigue EN CURSO no se toca (podría ser una activación legítima en vuelo)', !$e['abierta'] && count($archivosTec()) === 1 && ($recup()[0]['motivo'] ?? '') === 'transaccion_en_curso', json_encode($recup()));
$t = $abrir(); $huerfano(900007, $xidAbortado()); app(App\Services\Anfeca\AlmacenPrivado::class)->escribir('admin_inicializacion/cierre.json', ['cerrada' => true]); $e = $svc()->estado();
$ver('F18A-29', 'Con marca de cierre legítima NO se recupera nada: el vínculo se conserva y la activación sigue cerrada', !$e['abierta'] && $e['motivo'] === 'inicializacion_cerrada' && count($archivosTec()) === 1 && $resguardos() === []);
$t = $abrir(); $huerfano(900008, $xidAbortado()); App\Services\Admin\AutorizacionTecnica::revocar(900008, 'prueba'); $e = $svc()->estado();
$ver('F18A-30', 'Una autorización revocada no se reactiva por recuperación', !$e['abierta'] && count($archivosTec()) === 1 && ($recup()[0]['motivo'] ?? '') === 'autorizacion_revocada');

echo "== Falla al escribir la marca de cierre y simultaneidad\n";
$t = $abrir(); InicializacionAdmin::$fallaPrueba = 'marca_cierre'; $r = $completar($t); InicializacionAdmin::$fallaPrueba = null; $e = $svc()->estado();
$ver('F18A-31', 'Si falla la marca de cierre la activación YA confirmada permanece y el cierre se deriva de la base (no queda abierta)', $r === null && !$e['abierta'] && $e['motivo'] === 'inicializacion_cerrada' && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->count() === 1);
$t = $abrir(); Carbon::setTestNow(); $nuevoCorreo(); $svc()->solicitar(AUT); $t = ($enlace())[0]; $salidas = []; $hijos = [];   // los procesos hijos usan el reloj REAL: la liga se emite con él

foreach ([1, 2, 3] as $n) { $hijos[$n] = proc_open([PHP_BINARY, __FILE__, 'hijo', $t, AUT, (string) $n, $d, "$TMP/llave_publica.pem"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp[$n], getcwd()); }
foreach ($hijos as $n => $h) { $salidas[$n] = trim((string) stream_get_contents($pp[$n][1])); proc_close($h); }
$act = count(array_filter($salidas, fn ($x) => $x === 'ACTIVADA'));
$ver('F18A-32', 'Tres activaciones SIMULTÁNEAS con el mismo enlace: exactamente una cuenta, un vínculo, sin huérfanos', $act === 1 && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->count() === 1 && count($archivosTec()) === 1, json_encode($salidas));

echo "== Renovación de ligas (dos vigencias independientes)\n";
$marca = fn () => json_decode((string) @file_get_contents($marcas().'/enlace.json'), true);
$t = $abrir(); $ee0 = $svc()->estadoEnlace($t, AUT);
Carbon::setTestNow(Carbon::parse(T0)->addMinutes(31)); $ee1 = $svc()->estadoEnlace($t, AUT); $e = $svc()->estado(); $rv = $completar($t);
$ver('F18A-50', 'Enlace vigente → a los 31 min «vencido»; la ACTIVACIÓN NO se cierra (la autorización de 24 h sigue abierta) y completar responde enlace_vencido sin consumir nada', $ee0['estado'] === 'vigente' && $ee0['restante'] === 1800 && $ee1['estado'] === 'vencido' && $e['abierta'] && $rv === 'enlace_vencido' && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->doesntExist() && $archivosTec() === []);
$g = arnes_llamar(null, 'POST', '/activacion-admin/validar', ['token' => $t, 'email' => AUT]); $j = json_decode($g['cuerpo'], true);
$ver('F18A-51', 'El endpoint de validación entrega estado y hora del SERVIDOR (ahora/expira) para el contador; sin token no filtra nada', $g['estado'] === 200 && ($j['estado'] ?? '') === 'vencido' && ($j['valido'] ?? true) === false && isset($j['ahora']) && !str_contains($g['cuerpo'], $t));
$nuevoCorreo(); $svc()->solicitar(AUT); $t2 = ($enlace())[0] ?? null; $ee2 = $svc()->estadoEnlace($t2, AUT); $ee3 = $svc()->estadoEnlace($t, AUT);
$ver('F18A-52', 'Solicitar un enlace nuevo tras el vencimiento: el nuevo queda vigente y el anterior, que además estaba vencido, deja de ser utilizable', $t2 !== null && $t2 !== $t && $ee2['estado'] === 'vigente' && in_array($ee3['estado'], ['sustituido', 'vencido'], true) && !$svc()->enlaceVigente($t));
Carbon::setTestNow(Carbon::parse(T0)->addMinutes(33)); $nuevoCorreo(); $svc()->solicitar(AUT); $t3 = ($enlace())[0] ?? null; $ee4 = $svc()->estadoEnlace($t2, AUT); $rs = $completar($t2);
$ver('F18A-53', 'Una liga SUSTITUIDA por otra más reciente se distingue (sustituido) y se rechaza sin consumir la activación', $ee4['estado'] === 'sustituido' && $rs === 'enlace_sustituido' && $t3 !== null && $svc()->estadoEnlace($t3, AUT)['estado'] === 'vigente');
$g2 = arnes_llamar(null, 'POST', '/activacion-admin/solicitar', ['email' => 'nadie@lab.invalid'], [], ['Accept' => 'application/json']); $g3 = arnes_llamar(null, 'POST', '/activacion-admin/solicitar', ['email' => AUT], [], ['Accept' => 'application/json']);
$ver('F18A-54', 'La solicitud de un nuevo enlace responde IGUAL (JSON neutro) para un correo autorizado y uno ajeno: no enumera cuentas', $g2['estado'] === 200 && $g3['estado'] === 200 && json_decode($g2['cuerpo'], true) === json_decode($g3['cuerpo'], true));
Carbon::setTestNow(Carbon::parse(T0)->addMinutes(40)); $rD = (function () use ($completar, $t3, $cuentaSol) { $cuentaSol('responsable.tecnico@otra.lab.invalid', 'FICC900101HDFRRN02', 'FICC900101AB2', false, 'superusuario'); return $completar($t3); })();
$ver('F18A-55', 'Un error de captura/duplicado NO consume ni cierra la activación y el enlace sigue vigente para corregir', $rD !== null && $svc()->estado()['abierta'] && $svc()->enlaceVigente($t3) && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->doesntExist(), (string) $rD);
$pp2 = DB::table('usuario')->where('usua_nombre', 'responsable.tecnico@otra.lab.invalid')->value('usua_id_persona'); if ($pp2) { DB::table('comunicacion')->where('comu_id_persona', $pp2)->delete(); DB::table('usuario')->where('usua_id_persona', $pp2)->delete(); DB::table('persona')->where('pers_id_persona', $pp2)->delete(); }
$rOk = $completar($t3); $ver('F18A-56', 'Tras corregir, la activación se concluye con el mismo enlace y solo entonces se cierra', $rOk === null && !$svc()->estado()['abierta'] && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->exists(), (string) $rOk);
$t = $abrir(); Carbon::setTestNow(Carbon::parse(T0)->addMinutes(1441)); $ev = $svc()->estadoEnlace($t, AUT); $rvv = $completar($t);
$ver('F18A-57', 'Autorización institucional de 24 h vencida: estado «autorizacion_vencida» (distinto de enlace vencido); no se extiende automáticamente', $ev['estado'] === 'autorizacion_vencida' && $rvv === 'ventana_vencida');
$t = $abrir(); Carbon::setTestNow(Carbon::parse(T0)->addMinutes(5)); InicializacionAdmin::$fallaPrueba = 'envio'; $nuevoCorreo(); $n0 = count($marca()['solicitudes'] ?? []); $svc()->solicitar(AUT); $correos(); InicializacionAdmin::$fallaPrueba = null; $m = $marca();
$evs = json_decode((string) @file_get_contents($marcas().'/eventos.json'), true)['eventos'] ?? [];
$ver('F18A-58', 'Un FALLO de envío de correo se registra (Diagnóstico) y NO consume la cuota de solicitudes: se puede pedir otro enlace de inmediato', ($evs[0]['tipo'] ?? '') === 'fallo_correo' && count($m['solicitudes'] ?? []) === $n0, json_encode([$n0, count($m['solicitudes'] ?? []), $evs]));
$t = $abrir(); $a = $marcas().'/enlace.json'; $ant = $svc()->estadoEnlace($t, AUT);
$ver('F18A-59', 'El archivo del enlace guarda solo HASHES (nunca el token) y no contiene datos personales', !str_contains((string) file_get_contents($a), $t) && !str_contains((string) file_get_contents($a), AUT) && $ant['estado'] === 'vigente');
$limpiar(); $reinicio($d);

echo "== INC-02 · rol admin sin privilegio y escenario B (superusuario técnico)\n";
$t = $abrir(); $fila = (array) DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->where('rp.ropr_id_rol', $rolAdmin())->where('p.priv_nombre', 'admin_tecnico')->select('rp.*')->first();
DB::table('rol_privilegio')->where('ropr_id_rol', $fila['ropr_id_rol'])->where('ropr_id_privilegio', $fila['ropr_id_privilegio'])->delete();
try {
    $e = $svc()->estado(); $r = $completar($t);
    $ver('F18A-40', 'Rol admin SIN el privilegio admin_tecnico: se diagnostica (rol_admin_sin_privilegio) y se DENIEGA sin escribir nada ni usar otro rol', !$e['abierta'] && $e['motivo'] === 'rol_admin_sin_privilegio' && $r === 'rol_admin_sin_privilegio' && $archivosTec() === [] && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->doesntExist());
} finally { DB::table('rol_privilegio')->insert($fila); }
$t = $abrir(); $e = $svc()->estado(); $ver('F18A-41', 'Restituida la asignación institucional la activación vuelve a estar abierta (la aplicación nunca inserta asignaciones)', $e['abierta'] && DB::table('rol_privilegio')->count() >= 1);
$limpiar(); $reinicio($d);
$crear = function (string $correo, string $rol, string $curp, string $rfc) { $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F18', 'pers_apellido_paterno' => 'Sup', 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', $rol)->value('rol_id_rol'), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make('Secreta#2026-Lab'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]); return Cuenta::find($u); };
$firmarCuenta = function (Cuenta $c) use ($TMP) { $puerto = (int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: 80);
    $pl = ['version' => 2, 'tipo' => 'cuenta', 'id' => 'lab-f18-'.$c->usua_id_usuario, 'usuario_id' => (int) $c->usua_id_usuario, 'persona_id' => (int) $c->usua_id_persona, 'correo_sha256' => hash('sha256', mb_strtolower((string) $c->usua_nombre)), 'facultades' => ['tecnico', 'usuarios'], 'origen' => ['puertos' => [$puerto]], 'emitido' => gmdate('c')];
    openssl_sign(App\Services\Admin\AutorizacionInicialAdmin::canonico($pl), $f, openssl_pkey_get_private((string) file_get_contents("$TMP/privada.pem")), OPENSSL_ALGO_SHA256);
    app(App\Services\Anfeca\AlmacenPrivado::class)->escribir(App\Services\Admin\AutorizacionTecnica::archivoCuenta((int) $c->usua_id_usuario), ['tipo' => 'cuenta', 'usuario_id' => (int) $c->usua_id_usuario, 'persona_id' => (int) $c->usua_id_persona, 'autorizacion' => ['payload' => $pl, 'firma' => base64_encode($f)]]); App\Services\Admin\AutorizacionTecnica::olvidar(); };
$ord = $crear('f18.coord@lab.invalid', 'superusuario', 'FIRU900101HDFRRN04', 'FIRU900101AB4'); $tec = $crear('f18.tec@lab.invalid', 'superusuario', 'FIRU900101HDFRRN05', 'FIRU900101AB5'); $firmarCuenta($tec); $ord = Cuenta::find($ord->usua_id_usuario); $tec = Cuenta::find($tec->usua_id_usuario);
$ver('F18A-42', 'Escenario B: el superusuario ordinario es coordinación nacional y NUNCA adquiere acceso técnico', $ord->esCoordinadorNacional() && !$ord->esAdminTecnico() && !$ord->esPerfilTecnico());
// 1.1.0/1.1.1 (H-111-08): rol «admin» exclusivo; una autorización individual NO convierte a un superusuario en administrador técnico.
$ver('F18A-43', 'Superusuario con registro técnico: NO es administrador técnico (rol admin exclusivo, sin acceso técnico efectivo) y queda fuera de la coordinación nacional y de capacidades académicas', !$tec->esAdminTecnico() && !$tec->esCoordinadorNacional() && !$tec->puedeConsultarSolicitudes() && !$tec->tieneAlcanceNacional());
App\Services\Admin\AutorizacionTecnica::revocar((int) $tec->usua_id_usuario, 'prueba'); $tec = Cuenta::find($tec->usua_id_usuario);
$ver('F18A-44', 'Una cuenta técnica REVOCADA queda sin acceso y NUNCA se vuelve coordinador nacional', !$tec->esAdminTecnico() && !$tec->esCoordinadorNacional() && !$tec->puedeConsultarSolicitudes());
$m = new ReflectionMethod(App\Services\Admin\CuentasAdmin::class, 'esUltimoSuperusuarioActivo'); $m->setAccessible(true); $cu = app(App\Services\Admin\CuentasAdmin::class);
$otros = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'superusuario')->where('u.usua_id_usuario', '<>', $ord->usua_id_usuario)->where('u.usua_id_usuario', '<>', $tec->usua_id_usuario)->pluck('u.usua_id_usuario')->all();
DB::table('usuario')->whereIn('usua_id_usuario', $otros)->update(['usua_estatus' => 'INACTIVO']);
$ver('F18A-45', 'El conteo del último coordinador nacional activo EXCLUYE las cuentas técnicas (la cuenta ordinaria es la última)', $m->invoke($cu, $ord) === true);
DB::table('usuario')->whereIn('usua_id_usuario', $otros)->update(['usua_estatus' => 'ACTIVO']);
foreach ([$ord, $tec] as $x) { DB::table('comunicacion')->where('comu_id_persona', $x->usua_id_persona)->delete(); DB::table('usuario')->where('usua_id_usuario', $x->usua_id_usuario)->delete(); DB::table('persona')->where('pers_id_persona', $x->usua_id_persona)->delete(); @unlink(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/'.App\Services\Admin\AutorizacionTecnica::archivoCuenta((int) $x->usua_id_usuario)); }
$limpiar(); @unlink(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/revocaciones.json');
$ver('F18A-99', 'Limpieza: el laboratorio queda como al inicio', $conteos() === $base);
echo "\nRESUMEN F18-ACTIVACION: $total verificaciones, $fallos fallas\n";
exec('rm -rf '.escapeshellarg($TMP));
exit($fallos ? 1 : 0);
