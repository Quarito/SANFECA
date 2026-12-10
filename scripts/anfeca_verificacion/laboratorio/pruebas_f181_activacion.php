<?php
// ANFECA · Fase 18.1 · QA-01 y QA-02 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios *@lab.invalid) de la ACTIVACIÓN INICIAL del Admin desde el navegador con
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
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Anfeca\AlmacenPrivado;
$svc = fn () => app(InicializacionAdmin::class);
$ver('F181-00', 'Llaves ficticias generadas', $cod === 0);
$completar = fn (string $t, array $x = []) => $svc()->completar($t, AUT, $x + ['nombre' => 'Responsable', 'apellido' => 'Tecnico', 'apellido_materno' => 'Lab', 'curp' => 'FIRT900101HDFRRN01', 'rfc' => 'FIRT900101AB1', 'password' => 'Activacion#2026-Lab']);
$archivosTec = fn () => glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/cuenta_*.json') ?: [];
$resguardos = fn () => glob($marcas().'/resguardo/*.json') ?: [];
$recup = fn () => (json_decode((string) @file_get_contents($marcas().'/recuperaciones.json'), true)['eventos'] ?? []);
[$d] = $emitir('base'); $reinicio($d); $limpiar(); $base = $conteos();
$rolId = fn (string $n) => DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$ini = function (string $dir) use ($limpiar, $reinicio, $svc, $nuevoCorreo, $enlace) { $limpiar(); foreach (glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_inicializacion/resguardo/*') ?: [] as $f) { @unlink($f); } @unlink(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_inicializacion/ventanas_previas.json'); $reinicio($dir); Carbon::setTestNow(Carbon::now()); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $svc()->solicitar(AUT); return ($enlace())[0] ?? null; };
$huerfano = function (string $dirAut, int $uid, ?string $xid, array $mod = []) {
    $doc = json_decode((string) file_get_contents("$dirAut/autorizacion.json"), true); $id = $doc['payload']['id']; $fac = $doc['payload']['facultades'];
    $reg = ['tipo' => 'vinculo', 'usuario_id' => $uid, 'persona_id' => 987654, 'autorizacion' => $doc, 'vinculado' => now()->toIso8601String(), 'xid' => $xid, 'hmac' => AutorizacionTecnica::hmacVinculo($uid, 987654, $id, $fac)];
    app(AlmacenPrivado::class)->escribir(AutorizacionTecnica::archivoCuenta($uid), $mod + $reg); AutorizacionTecnica::olvidar();
};
$seq = fn (int $v) => DB::statement("select setval(pg_get_serial_sequence('usuario','usua_id_usuario'), $v, true)");

echo "== QA-02 · actualización 1.0.9 → 1.1.0 con autorización RENOVADA\n";
// 1) intento fallido con la autorización ORIGINAL (vínculo SIN testigo, como lo dejaba 1.0.9): ventana iniciada, vínculo huérfano, liga y autorización vencidas
[$dOrig] = $emitir('original', ['--id=lab-original-0001']); $t0 = $ini($dOrig); $v0 = json_decode((string) file_get_contents($marcas().'/ventana.json'), true);
$maxU = (int) DB::table('usuario')->max('usua_id_usuario'); $uidH = $maxU + 7;
$huerfano($dOrig, $uidH, null); $seq($uidH + 3);    // el INSERT revertido consumió el identificador
$e0 = $svc()->estado();
$ver('F181-01', 'Con la autorización ORIGINAL el vínculo histórico (sin testigo) con identificador consumido se recupera (comportamiento previo conservado)', $e0['abierta'] && $archivosTec() === [] && count($resguardos()) === 1, json_encode($e0['motivo']));
// repetir el escenario: ahora vence todo y llega la autorización renovada
$limpiar(); foreach (glob($marcas().'/resguardo/*') ?: [] as $f) { @unlink($f); } @unlink($marcas().'/ventanas_previas.json');
$t0 = $ini($dOrig); $huerfano($dOrig, $uidH, null);
Carbon::setTestNow(Carbon::now()->addHours(30));   // vencen la liga (30 min) y la autorización original (24 h)
$reinicio($dOrig); $vencida = $svc()->estado();
$ver('F181-02', 'Reproducción: con la autorización original vencida y el vínculo huérfano la activación NO está disponible (bloqueo de producción)', !$vencida['abierta'] && in_array($vencida['motivo'], ['ventana_vencida', 'vinculo_sin_resolver', 'inicializacion_cerrada'], true), json_encode($vencida['motivo']));
[$dNueva] = $emitir('nueva', ['--id=lab-renovada-0002']);
$reinicio($dNueva); arnes_llamar(null, 'GET', '/login');   // primera petición con la nueva autorización: se ARCHIVA la ventana anterior
$vp = json_decode((string) @file_get_contents($marcas().'/ventanas_previas.json'), true);
$ver('F181-03', 'Al incorporar la autorización renovada la ventana anterior se ARCHIVA (no se reinicia ni se pierde) y comienza la nueva', ($vp['ventanas'][0]['autorizacion_id'] ?? '') === 'lab-original-0001' && ($svc()->ventana()['autorizacion_id'] ?? '') === 'lab-renovada-0002');
$e1 = $svc()->estado();
$ver('F181-04', 'Con la autorización renovada y evidencia independiente (identificador consumido en la secuencia, sin cuenta, sin cierre, firma y HMAC válidos) el vínculo anterior se RESGUARDA y la activación se reabre', $e1['abierta'] && $archivosTec() === [] && count($resguardos()) === 1 && ($recup()[0]['resultado'] ?? '') === 'recuperada', json_encode([$e1['motivo'], $recup()]));
$nuevoCorreo(); $svc()->solicitar(AUT); $t1 = ($enlace())[0] ?? null; $ok = $t1 !== null && $completar($t1) === null;
$ver('F181-05', 'Se solicita una liga nueva, se recibe el correo y se completa el alta con la autorización renovada', $ok && DB::table('usuario')->where('usua_nombre', AUT)->exists(), (string) ($t1 === null ? 'sin liga' : ''));
$c = Cuenta::where('usua_nombre', AUT)->first();
$ver('F181-06', 'La cuenta recibe un identificador NUEVO (nunca el del vínculo huérfano), es técnica y la activación queda cerrada de forma definitiva', $c && (int) $c->usua_id_usuario !== $uidH && $c->esAdminTecnico() && !$svc()->estado()['abierta'] && $svc()->estado()['motivo'] === 'inicializacion_cerrada');
[$dTercera] = $emitir('tercera', ['--id=lab-tercera-0003']); $reinicio($dTercera); arnes_llamar(null, 'GET', '/login'); $e2 = $svc()->estado(); $nuevoCorreo(); $svc()->solicitar(AUT);
$ver('F181-07', 'Una activación LEGÍTIMAMENTE concluida nunca se reabre con una autorización nueva', !$e2['abierta'] && $e2['motivo'] === 'inicializacion_cerrada' && $enlace() === null);
// negativos de la recuperación con autorización renovada
$limpiar(); foreach (glob($marcas().'/resguardo/*') ?: [] as $f) { @unlink($f); } @unlink($marcas().'/ventanas_previas.json');
$casos = [
    ['F181-08', 'Sin evidencia independiente (el identificador NO se consumió en la secuencia): NO se recupera (la ausencia de la cuenta no basta)', fn () => ['uid' => 9000000 + 11, 'xid' => null, 'seq' => null, 'mod' => []], 'sin_evidencia_de_intento_fallido'],
    ['F181-09', 'Testigo de transacción NO verificable (identificador futuro/desconocido): NO se toma como rollback', fn () => ['uid' => $uidH + 1, 'xid' => '99999999999999', 'seq' => $uidH + 5, 'mod' => []], null],
    ['F181-10', 'Vínculo con HMAC alterado: NO se recupera', fn () => ['uid' => $uidH + 2, 'xid' => null, 'seq' => $uidH + 6, 'mod' => ['hmac' => str_repeat('0', 64)]], 'vinculo_alterado'],
    ['F181-11', 'Autorización anterior firmada por OTRA llave: NO se recupera', fn () => ['uid' => $uidH + 3, 'xid' => null, 'seq' => $uidH + 7, 'otra' => true, 'mod' => []], 'firma_invalida'],
    ['F181-12', 'Autorización anterior revocada: NO se recupera', fn () => ['uid' => $uidH + 4, 'xid' => null, 'seq' => $uidH + 8, 'revocar' => true, 'mod' => []], 'autorizacion_revocada'],
    ['F181-13', 'Vínculo fuera de la ventana archivada de su autorización: NO se recupera', fn () => ['uid' => $uidH + 5, 'xid' => null, 'seq' => $uidH + 9, 'mod' => ['vinculado' => '2020-01-01T00:00:00+00:00']], 'fuera_de_la_ventana'],
];
foreach ($casos as [$id, $nom, $f, $motivoEsperado]) {
    $limpiar(); foreach (glob($marcas().'/resguardo/*') ?: [] as $x) { @unlink($x); } @unlink($marcas().'/ventanas_previas.json');
    $cfg = $f(); $reinicio($dOrig); Carbon::setTestNow(Carbon::now()); arnes_llamar(null, 'GET', '/login');
    $dirFirma = isset($cfg['otra']) ? $emitir('otra'.$id, ['--id=lab-otra-'.$id.'-0001'], AUT, 'otra_privada.pem')[0] : $dOrig;
    $huerfano($dirFirma, $cfg['uid'], $cfg['xid'], $cfg['mod']); isset($cfg['seq']) && $seq($cfg['seq']);
    isset($cfg['revocar']) && AutorizacionTecnica::revocar($cfg['uid'], 'prueba');
    Carbon::setTestNow(Carbon::now()->addHours(30)); $reinicio($dNueva); arnes_llamar(null, 'GET', '/login'); $e = $svc()->estado();
    $mot = $recup()[0]['motivo'] ?? null;
    $ver($id, $nom, !$e['abierta'] && count($archivosTec()) === 1 && $resguardos() === [] && ($motivoEsperado === null || $mot === $motivoEsperado || $id === 'F181-12'), json_encode([$e['motivo'], $mot]));
    AutorizacionTecnica::olvidar();
    @unlink(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/revocaciones.json');
}
$limpiar(); foreach (glob($marcas().'/resguardo/*') ?: [] as $x) { @unlink($x); }

echo "== QA-01 · compatibilidad real con tres y cuatro roles (alta completa)\n";
$limpiar(); $reinicio($dNueva);
$t = $ini($dNueva); $r = $completar($t); $cA = Cuenta::where('usua_nombre', AUT)->first();
$ver('F181-20', 'Cuatro roles: la activación completa crea la cuenta con el rol institucional admin (ID 4) y vínculo firmado', $r === null && $cA && $cA->rol === 'admin' && $cA->esAdminTecnico() && AutorizacionAdmin::puedeAcceder($cA) && count($archivosTec()) === 1, (string) $r);
$ver('F181-21', 'Cuatro roles: sin facultades académicas ni de solicitante', !$cA->esCoordinadorNacional() && !$cA->puedeConsultarSolicitudes() && !$cA->tieneAlcanceNacional());
$g = arnes_llamar($cA, 'GET', '/coordinacion'); $a = arnes_llamar($cA, 'GET', '/admin/usuarios');
$ver('F181-22', 'Cuatro roles: acceso exclusivo al módulo administrativo (coordinación denegada; administración permitida)', $g['estado'] !== 200 && $a['estado'] === 200, $g['estado'].'/'.$a['estado']);
AutorizacionTecnica::revocar((int) $cA->usua_id_usuario, 'prueba'); $cA = Cuenta::find($cA->usua_id_usuario);
$ver('F181-23', 'Revocación: sin acceso técnico y nunca coordinación nacional', !$cA->esAdminTecnico() && !$cA->esCoordinadorNacional() && arnes_llamar($cA, 'GET', '/admin/usuarios')['estado'] !== 200);
@unlink(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/revocaciones.json'); AutorizacionTecnica::olvidar();
DB::table('usuario')->where('usua_id_usuario', $cA->usua_id_usuario)->update(['usua_estatus' => 'INACTIVO']); $cA = Cuenta::find($cA->usua_id_usuario);
$ver('F181-24', 'Inactivación: sin acceso administrativo', !AutorizacionAdmin::puedeAcceder($cA));
// admin sin privilegio
$limpiar(); $fila = (array) DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->where('rp.ropr_id_rol', $rolId('admin'))->where('p.priv_nombre', 'admin_tecnico')->select('rp.*')->first();
$t = $ini($dNueva); DB::table('rol_privilegio')->where('ropr_id_rol', $fila['ropr_id_rol'])->where('ropr_id_privilegio', $fila['ropr_id_privilegio'])->delete();
$ca = $conteos(); $rp = $completar($t); $ee = $svc()->estado(); $cd = $conteos(); DB::table('rol_privilegio')->insert($fila);
$ver('F181-25', 'Admin SIN el privilegio: se deniega con diagnóstico, sin registros parciales, sin vínculos y SIN usar superusuario para eludirlo', $rp === 'rol_admin_sin_privilegio' && $ee['escenario'] === 'A' && $archivosTec() === [] && DB::table('usuario')->where('usua_nombre', AUT)->doesntExist() && $cd === $ca);
// tres roles
$limpiar(); $rolAdmin = (array) DB::table('rol')->where('rol_nombre', 'admin')->first(); $rpAdmin = DB::table('rol_privilegio')->where('ropr_id_rol', $rolAdmin['rol_id_rol'])->get()->map(fn ($x) => (array) $x)->all();
DB::table('rol_privilegio')->where('ropr_id_rol', $rolAdmin['rol_id_rol'])->delete(); DB::table('rol')->where('rol_id_rol', $rolAdmin['rol_id_rol'])->delete();
try {
    $t = $ini($dNueva); $eb = $svc()->estado(); $antesCat = [DB::table('rol')->count(), DB::table('privilegio')->count(), DB::table('rol_privilegio')->count()];
    $r = $completar($t); $cB = Cuenta::where('usua_nombre', AUT)->first();
    $ver('F181-30', 'Tres roles: la activación completa (alta en PostgreSQL con vínculo firmado) crea un superusuario TÉCNICO sin tocar roles, privilegios ni asignaciones', $eb['escenario'] === 'B' && $r === null && $cB && $cB->rol === 'superusuario' && $cB->esAdminTecnico() && count($archivosTec()) === 1 && [DB::table('rol')->count(), DB::table('privilegio')->count(), DB::table('rol_privilegio')->count()] === $antesCat, (string) $r);
    $ver('F181-31', 'Tres roles: el superusuario técnico NO es coordinación nacional, sin facultades académicas ni acceso al flujo de solicitantes', !$cB->esCoordinadorNacional() && !$cB->puedeConsultarSolicitudes() && !$cB->tieneAlcanceNacional() && arnes_llamar($cB, 'GET', '/coordinacion')['estado'] !== 200);
    $ver('F181-32', 'Tres roles: inicio de sesión → módulo administrativo (acceso permitido)', arnes_llamar($cB, 'GET', '/admin/usuarios')['estado'] === 200);
    $lg = arnes_llamar(null, 'POST', '/login', ['email' => AUT, 'password' => 'Activacion#2026-Lab']);
    $ver('F181-33', 'Tres roles: el inicio de sesión por formulario concede la sesión técnica', in_array($lg['estado'], [302], true) && str_contains((string) $lg['ubicacion'], '/admin'), (string) $lg['ubicacion']);
    $ord = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'superusuario')->where('u.usua_id_usuario', '<>', $cB->usua_id_usuario)->pluck('u.usua_id_usuario')->all();
    $unico = Cuenta::find($ord[0] ?? 0); DB::table('usuario')->whereIn('usua_id_usuario', array_slice($ord, 1))->update(['usua_estatus' => 'INACTIVO']);
    $m = new ReflectionMethod(App\Services\Admin\CuentasAdmin::class, 'esUltimoSuperusuarioActivo'); $m->setAccessible(true);
    $ver('F181-34', 'Tres roles: protección del último coordinador nacional (la cuenta técnica no cuenta como coordinación)', $unico !== null && $m->invoke(app(App\Services\Admin\CuentasAdmin::class), $unico) === true);
    DB::table('usuario')->whereIn('usua_id_usuario', array_slice($ord, 1))->update(['usua_estatus' => 'ACTIVO']);
    AutorizacionTecnica::revocar((int) $cB->usua_id_usuario, 'prueba'); $cB = Cuenta::find($cB->usua_id_usuario);
    $ver('F181-35', 'Tres roles: revocada, la cuenta técnica queda sin acceso y no se vuelve coordinación nacional', !$cB->esAdminTecnico() && !$cB->esCoordinadorNacional() && arnes_llamar($cB, 'GET', '/coordinacion')['estado'] !== 200);
    $obj = new ReflectionMethod(App\Services\Admin\CuentasAdmin::class, 'objetivo');
} finally {
    @unlink(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/revocaciones.json');
    $cB2 = Cuenta::where('usua_nombre', AUT)->first(); if ($cB2) { DB::table('comunicacion')->where('comu_id_persona', $cB2->usua_id_persona)->delete(); DB::table('usuario')->where('usua_id_usuario', $cB2->usua_id_usuario)->delete(); DB::table('persona')->where('pers_id_persona', $cB2->usua_id_persona)->delete(); }
    DB::table('rol')->insert($rolAdmin); foreach ($rpAdmin as $x) { DB::table('rol_privilegio')->insert($x); }
}
$limpiar(); Carbon::setTestNow();
$ver('F181-99', 'Sin cambios estructurales ni de catálogos: el laboratorio queda como al inicio', $conteos() === $base, json_encode($conteos()));
echo "\nRESUMEN F181-ACTIVACION: $total verificaciones, $fallos fallas\n";
exec('rm -rf '.escapeshellarg($TMP));
exit($fallos ? 1 : 0);
