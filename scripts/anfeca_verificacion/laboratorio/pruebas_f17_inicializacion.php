<?php
// ANFECA · Fase 17.1 (final) · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios *@lab.invalid) de la ACTIVACIÓN INICIAL del Admin desde el navegador con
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
$ver('F17I-00', 'La herramienta institucional genera dos pares de llaves RSA (la privada 0600, fuera del paquete)', $cod === 0 && $cod2 === 0 && decoct(fileperms("$TMP/privada.pem") & 0777) === '600');

echo "== Autorización en el paquete: ausencia, firma y origen\n";
$entorno(['ANFECA_AUTORIZACION_ADMIN_DIR' => "$TMP/inexistente"]); foreach ([['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio'], ['persona', 'pers_id_persona'], ['usuario', 'usua_id_usuario'], ['comunicacion', 'comu_id_comunicacion']] as [$t, $c]) { try { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); } catch (\Throwable) {} }
$limpiar(); $base = $conteos();
$e = $svc()->estado(); $g = arnes_llamar(null, 'GET', '/activacion-admin'); $s1 = arnes_llamar(null, 'POST', '/activacion-admin/solicitar', ['email' => AUT]);
$ver('F17I-01', 'Sin autorización firmada en el paquete la activación NO existe (no hay acceso oculto); respuesta pública neutra', !$e['abierta'] && $e['motivo'] === 'sin_autorizacion_en_el_paquete' && $g['estado'] === 200 && str_contains($g['cuerpo'], 'data-abierta="0"') && $s1['estado'] === 302 && !is_dir($marcas()), $e['motivo']);
[$d] = $emitir('base'); $reinicio($d);
$ver('F17I-02', 'La herramienta emite una autorización verificable: firma RSA válida con la llave pública INSTITUCIONAL del código, identidad como KDF (el correo NO está en claro), facultades explícitas y sin llave pública junto a la autorización', $svc()->autorizacion()['ok'] === true && !str_contains((string) file_get_contents("$d/autorizacion.json"), 'responsable.tecnico') && !str_contains((string) file_get_contents("$d/autorizacion.json"), '@lab.invalid') && !is_file("$d/llave_publica.pem") && ($svc()->autorizacion()['payload']['facultades'] ?? null) === ['tecnico', 'usuarios']);
$j = json_decode((string) file_get_contents("$d/autorizacion.json"), true); $alterada = $j; $alterada['payload']['ventana_horas'] = 24; $alterada['payload']['id'] = 'lab-otra-id-0001'; mkdir("$TMP/alterada"); file_put_contents("$TMP/alterada/autorizacion.json", json_encode($alterada));
[$dOtra] = $emitir('otrallave', [], AUT, 'otra_privada.pem'); copy("$TMP/otra_publica.pem", "$dOtra/llave_publica.pem");   // firmada con OTRA llave y con SU pública junto a la autorización (debe ignorarse)
$reinicio("$TMP/alterada"); $m1 = $svc()->autorizacion()['motivo']; $reinicio($dOtra); $m2 = $svc()->autorizacion()['motivo'];
$ver('F17I-03', 'Una autorización alterada o firmada con otra llave se rechaza aunque se incluya su llave pública al lado (la confianza es la llave institucional del código)', $m1 === 'autorizacion_invalida' && $m2 === 'autorizacion_invalida', "$m1 | $m2");
[$dP] = $emitir('puerto8097', ['--puertos=8097', '--id=lab-pruebas-8097-0001', '--ambiente=pruebas-8097']); $reinicio($dP); $eo = $svc()->estado();
$ver('F17I-04', 'Una autorización de pruebas del 8097 NO abre otro origen (APP_URL de otro puerto): origen_no_autorizado; no hay ventana ni almacén tocado', $eo['motivo'] === 'origen_no_autorizado' && !is_dir($marcas()) && arnes_llamar(null, 'GET', '/activacion-admin')['estado'] === 200 && !is_file($marcas().'/ventana.json'), json_encode($eo['motivo']));

echo "== Ventana de 24 h: inicio con la primera solicitud web, persistencia y no reinicio\n";
$limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));
$ant = $svc()->estado();
$g = arnes_llamar(null, 'GET', '/activacion-admin'); $v = json_decode((string) @file_get_contents($marcas().'/ventana.json'), true); $e = $svc()->estado();
$ver('F17I-05', 'Antes de cualquier solicitud web la ventana NO está iniciada; la primera petición la inicia (inicio = ahora, vence a las 24 h exactas) y la pantalla muestra el vencimiento', $ant['motivo'] === 'ventana_no_iniciada' && is_array($v) && $v['expira'] - $v['inicio'] === 86400 && $e['abierta'] && str_contains($g['cuerpo'], 'data-vence="11/12/2026'), 'motivo previo='.$ant['motivo']);
Carbon::setTestNow(Carbon::parse('2026-12-10 15:00:00')); $reinicio($d); arnes_llamar(null, 'GET', '/login'); $v2 = json_decode((string) file_get_contents($marcas().'/ventana.json'), true);
$ver('F17I-06', 'Reinicios (aplicación nueva) y peticiones posteriores NO reinician el plazo: inicio y vencimiento idénticos', $v2 === $v);
$d2 = "$TMP/redespliegue"; mkdir($d2); copy("$d/autorizacion.json", "$d2/autorizacion.json"); $reinicio($d2); arnes_llamar(null, 'GET', '/login'); $v3 = json_decode((string) file_get_contents($marcas().'/ventana.json'), true);
$ver('F17I-07', 'Un despliegue posterior con el MISMO paquete (misma autorización) tampoco reinicia el plazo', $v3 === $v);
[$dN] = $emitir('nueva', ['--id=lab-nueva-autorizacion-0002']); $reinicio($dN); Carbon::setTestNow(Carbon::parse('2026-12-10 16:00:00')); arnes_llamar(null, 'GET', '/login'); $v4 = json_decode((string) file_get_contents($marcas().'/ventana.json'), true);
$ver('F17I-08', 'Solo una autorización firmada DISTINTA (recuperación excepcional, otro id) abre una ventana nueva', $v4['autorizacion_id'] === 'lab-nueva-autorizacion-0002' && $v4['inicio'] > $v['inicio']);
$limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login');

echo "== Identidad, titularidad del buzón y enlaces (30 min; uno nuevo invalida el anterior)\n";
$nuevoCorreo(); $svc()->solicitar('otra.persona@lab.invalid'); $c0 = $correos()->count(); $svc()->solicitar(AUT); $l1 = $enlace(); $c1 = $correos()->count();
$ver('F17I-09', 'La coincidencia de correo NO basta y solo la identidad firmada recibe el enlace: un correo ajeno no obtiene nada (1 correo de 2 solicitudes); el token viaja en el FRAGMENTO', $c0 === 0 && $c1 === 1 && $l1 !== null && !$svc()->enlaceValido($l1[0], 'otra.persona@lab.invalid'));
$tReal = $l1[0];
$ver('F17I-10', 'La pantalla de activación no contiene el token; la validación acepta solo el auténtico (manipulado/vacío/otro correo → inválido)', !str_contains(arnes_llamar(null, 'GET', '/activacion-admin/completar')['cuerpo'], $tReal) && $svc()->enlaceValido($tReal, AUT) && !$svc()->enlaceValido(strrev($tReal), AUT) && !$svc()->enlaceValido('', AUT) && !$svc()->enlaceValido($tReal, 'otra.persona@lab.invalid'));
$nuevoCorreo();   // (la petición HTTP anterior crea una aplicación nueva: se vuelve a capturar el transporte de correo; el estado de enlaces vive en el almacén privado)
Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:30')); $svc()->solicitar(AUT); $dentro = $correos()->count();
Carbon::setTestNow(Carbon::parse('2026-12-10 09:01:10')); $svc()->solicitar(AUT); $l2 = $enlace();
$ver('F17I-11', 'Frecuencia: dentro de 1 minuto NO se emite otro enlace; pasado el minuto sí, y el NUEVO enlace INVALIDA el anterior', $dentro === 0 && $correos()->count() === 1 && $l2 !== null && $l2[0] !== $tReal && !$svc()->enlaceValido($tReal, AUT) && $svc()->enlaceValido($l2[0], AUT));
foreach ([2, 3, 4] as $k) { Carbon::setTestNow(Carbon::parse('2026-12-10 09:01:10')->addMinutes($k * 2)); $svc()->solicitar(AUT); } $n5 = $correos()->count(); Carbon::setTestNow(Carbon::parse('2026-12-10 09:12:00')); $svc()->solicitar(AUT);
$ver('F17I-12', 'Límite razonable: máximo 5 enlaces por hora (el sexto se omite) sin bloqueo permanente: pasada la hora se pueden pedir de nuevo', $n5 === 4 && $correos()->count() === 4 && (function () use ($svc, $correos) { Carbon::setTestNow(Carbon::parse('2026-12-10 10:05:00')); $svc()->solicitar(AUT); return $correos()->count() === 5; })(), 'enviados en la hora: 5 (1 previo + 4)');
$lVig = $enlace(); Carbon::setTestNow(Carbon::parse('2026-12-10 10:05:00')->addMinutes(29)); $v29 = $svc()->enlaceValido($lVig[0], AUT); Carbon::setTestNow(Carbon::parse('2026-12-10 10:05:00')->addMinutes(31)); $v31 = $svc()->enlaceValido($lVig[0], AUT);
$ver('F17I-13', 'Vigencia del enlace de 30 minutos: válido a los 29, vencido a los 31; el vencido no activa y se puede pedir otro dentro de las 24 h', $v29 && !$v31 && $svc()->completar($lVig[0], AUT, $datos($lVig[0])) === 'enlace_vencido');   // Fase 18: el vencido se distingue de inválido/sustituido

echo "== Intentos fallidos: sin consumo, reversión transaccional y mensajes\n";
$limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo();
[$dC] = $emitir('concat', ['--id=lab-concat-0001']); $reinicio($dC); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $b = $conteos();
$svc()->solicitar(AUT); $lc = $enlace(); $cuentaSol('f17in.previo@lab.invalid', 'FICC900101HDFRRN02', 'FICC900101AB2');
$r1 = $svc()->completar($lc[0], AUT, $datos($lc[0], '2', ['curp' => 'FICC900101HDFRRN02', 'rfc' => 'FICC900101AB9']));   // misma CURP con RFC distinto: no se toca la persona
$r2 = $svc()->completar($lc[0], AUT, $datos($lc[0], '1', ['nombre' => str_repeat('X', 400)]));   // fuerza error de base de datos DENTRO de la transacción
$despues = $conteos();
$ver('F17I-14', 'Datos duplicados y error de base de datos: se rechazan, la transacción se REVIERTE: sin cuenta, sin vínculo técnico y SIN escrituras en rol/privilegio/rol_privilegio', $r1 === 'datos_duplicados' && $r2 === 'error_de_activacion' && $despues['rol'] === $b['rol'] && $despues['privilegio'] === $b['privilegio'] && $despues['rol_privilegio'] === $b['rol_privilegio'] && $despues['persona'] === $b['persona'] + 1 && !App\Services\Admin\AutorizacionTecnica::existeAlguna() && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->doesntExist(), "$r1 | $r2");
$ver('F17I-15', 'Un intento fallido NO consume la autorización: el enlace y la ventana siguen vigentes y se puede reintentar; la inicialización sigue abierta', $svc()->enlaceValido($lc[0], AUT) && $svc()->estado()['abierta'] && !is_file($marcas().'/cierre.json'));
$cap = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($lc[0], '2', ['curp' => 'FICC900101HDFRRN02', 'rfc' => 'FICC900101AB9']));
$ver('F17I-16', 'Mensaje claro y sin bloqueo permanente: la activación rechazada vuelve a la pantalla con el motivo y la indicación de reintentar mientras el enlace siga vigente', $cap['estado'] === 302 && str_contains(implode(' ', $cap['errores']['default'] ?? $cap['errores']['activacion'] ?? []), 'reintentar'), json_encode($cap['errores']));

echo "== Activación exitosa, perfil resultante y cierre persistente\n";
$mal = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($lc[0], '1', ['password_confirmation' => 'Distinta#2026-Lab'])); $corta = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($lc[0], '1', ['password' => 'corta', 'password_confirmation' => 'corta'])); $curp = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($lc[0], '1', ['curp' => 'ABC']));
$ver('F17I-17', 'Validaciones (contraseñas distintas, corta, CURP inválida): se rechazan con mensajes y no se crea el Admin', $mal['estado'] === 302 && $corta['estado'] === 302 && $curp['estado'] === 302 && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->doesntExist());
$bP = $conteos(); $act = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($lc[0], '1'));
$cuenta = Cuenta::whereRaw('lower(usua_nombre) in (?,?)', [AUT, 'responsable.tecnico'])->first(); $a = $conteos();
$ver('F17I-18', 'Activación desde el navegador: alta administrativa DIRECTA con el rol institucional ADMIN (ID 4, autorizado; la activación NO lo crea) ACTIVO y autorización técnica vinculada; redirige al inicio de sesión habitual', $act['estado'] === 302 && str_contains((string) $act['ubicacion'], '/login') && $cuenta?->esAdminTecnico() && !$cuenta->esCoordinadorNacional() && $cuenta->rol === Cuenta::ROL_ADMIN && !$cuenta->esCoordinador() && $cuenta->cuentaHabilitada());
$ver('F17I-19', 'Impacto exacto: NINGUNA escritura en rol/privilegio/rol_privilegio; solo persona/usuario/comunicación (+1) y el vínculo técnico en el almacén privado; sin solicitudes, estados, evaluaciones ni certificados', $a['rol'] === $bP['rol'] && $a['privilegio'] === $bP['privilegio'] && $a['rol_privilegio'] === $bP['rol_privilegio'] && $a['persona'] === $bP['persona'] + 1 && $a['usuario'] === $bP['usuario'] + 1
    && $a['solicitud'] === $bP['solicitud'] && $a['estado_solicitud'] === $bP['estado_solicitud'] && $a['evaluacion'] === $bP['evaluacion'] && $a['certificado'] === $bP['certificado'] && App\Services\Admin\AutorizacionTecnica::existeAlguna(), json_encode($a));
$lg = arnes_llamar(null, 'POST', '/login', ['email' => AUT, 'password' => 'Activacion#2026-Lab']); $cuenta = Cuenta::whereRaw('lower(usua_nombre) in (?,?)', [AUT, 'responsable.tecnico'])->first();
$us = arnes_llamar($cuenta, 'GET', '/admin/usuarios'); $co = arnes_llamar($cuenta, 'GET', '/coordinacion'); $so = arnes_llamar($cuenta, 'GET', '/solicitante/inicio');
$fac = App\Services\Admin\AutorizacionTecnica::facultades($cuenta);
$ver('F17I-20', 'Inicio de sesión REAL con el login habitual → dashboard Admin; sin acceso a Coordinación ni a Solicitantes; sus facultades son las firmadas (tecnico, usuarios) y no existen privilegios; el Admin no tiene solicitudes', $lg['estado'] === 302 && str_contains((string) $lg['ubicacion'], '/admin') && $us['estado'] === 200 && $co['estado'] !== 200 && $so['estado'] !== 200 && (function ($f) { sort($f); return $f === ['tecnico', 'usuarios']; })($fac) && DB::table('solicitud')->where('soli_id_persona', $cuenta->usua_id_persona)->doesntExist(), json_encode($fac));
$e = $svc()->estado(); $ya = $svc()->completar($lc[0], AUT, $datos($lc[0], '3'));
$ver('F17I-21', 'Cierre anticipado y permanente: marca privada escrita, enlace eliminado, el mismo enlace ya no sirve y no se puede activar de nuevo', $e['cerrada'] && !$e['abierta'] && is_file($marcas().'/cierre.json') && !is_file($marcas().'/enlace.json') && $ya !== null && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->count() === 1);
DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->update(['usua_estatus' => 'INACTIVO']); $e1 = $svc()->estado(); $copia = file_get_contents($marcas().'/cierre.json'); @unlink($marcas().'/cierre.json'); $e2 = $svc()->estado();
$ver('F17I-22', 'NO se reabre porque el Admin quede inactivo: con el Admin INACTIVO sigue cerrada; sin la marca privada sigue cerrada (autorización técnica vinculada)', $e1['cerrada'] && !$e1['abierta'] && $e2['cerrada'] && !$e2['abierta']);
file_put_contents($marcas().'/cierre.json', $copia); $u = DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->first(); DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->delete(); DB::table('comunicacion')->where('comu_id_persona', $u->usua_id_persona)->delete(); DB::table('persona')->where('pers_id_persona', $u->usua_id_persona)->delete();
$e3 = $svc()->estado(); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')->addDays(2)); $e4 = $svc()->estado();
$ver('F17I-23', 'Sin cuenta admin pero con la marca de cierre: sigue cerrada; los reinicios y el paso del tiempo tampoco la reabren', $e3['cerrada'] && !$e3['abierta'] && $e4['cerrada'] && !$e4['abierta']);

echo "== Vencimiento total de la ventana (24 h) y límite absoluto\n";
$limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $svc()->solicitar(AUT); $lv = $enlace();
Carbon::setTestNow(Carbon::parse('2026-12-11 08:59:59')); $antes = $svc()->estado()['abierta'] && $svc()->enlaceValido($lv[0], AUT) === false; Carbon::setTestNow(Carbon::parse('2026-12-10 09:05:00')); $svc()->solicitar(AUT); $l3 = $enlace();
Carbon::setTestNow(Carbon::parse('2026-12-11 08:59:59')); $abiertaA = $svc()->estado()['abierta']; Carbon::setTestNow(Carbon::parse('2026-12-11 09:00:00')); $ev = $svc()->estado(); $pv = arnes_llamar(null, 'GET', '/activacion-admin'); $nn = $correos()->count(); $svc()->solicitar(AUT);
$ver('F17I-24', 'A las 24 h exactas la ventana CIERRA automáticamente: un segundo antes está abierta; después, motivo ventana_vencida, sin nuevos enlaces y con mensaje claro', $abiertaA && $ev['motivo'] === 'ventana_vencida' && !$ev['abierta'] && $correos()->count() === $nn && str_contains($pv['cuerpo'], 'data-motivo="ventana_vencida"'), $ev['motivo']);
$cv = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($l3[0], '1'));
$ver('F17I-25', 'Un enlace emitido dentro de la ventana no activa pasada la ventana; reinicios y despliegues posteriores no la reabren; no se creó nada', $cv['estado'] === 302 && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->doesntExist() && (function () use ($reinicio, $d, $svc) { $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-11 09:30:00')); arnes_llamar(null, 'GET', '/login'); return $svc()->estado()['motivo'] === 'ventana_vencida'; })());
$limpiar(); [$dL] = $emitir('limite', ['--no-despues=2026-12-10T12:00:00Z', '--id=lab-limite-0001']); $reinicio($dL); Carbon::setTestNow(Carbon::parse('2026-12-10T10:00:00Z')); arnes_llamar(null, 'GET', '/login'); $vl = json_decode((string) file_get_contents($marcas().'/ventana.json'), true);
$ver('F17I-26', 'El límite absoluto firmado (no_despues) acorta la ventana: vence a esa hora aunque falten horas de las 24', $vl['expira'] === strtotime('2026-12-10T12:00:00Z'));

echo "== Catálogos institucionales: la activación jamás los escribe y exige el rol superusuario existente\n";
$limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login'); $e = $svc()->estado(); $b = $conteos();
$ver('F17I-27', 'El rol institucional admin (ID 4) ya existe en el catálogo: la activación lo USA (rol_admin=true) y no hay camino que cree roles ni privilegios', $e['rol_admin'] === true && !str_contains((string) file_get_contents(base_path('app/Services/Admin/InicializacionAdmin.php')), "table('rol')->insert") && !str_contains((string) file_get_contents(base_path('app/Services/Admin/InicializacionAdmin.php')), "table('privilegio')->insert"));
$sinCat = false; foreach (['--autoriza-catalogo'] as $flag) { [$cc, $oo] = $herr(['firmar', "--privada=$TMP/privada.pem", "--salida=$TMP/sincat", '--id=lab-sincat-0001', '--ambiente=pruebas-lab', '--puertos=8099', '--facultades=tecnico', $flag], AUT); $sinCat = is_file("$TMP/sincat/autorizacion.json") && !str_contains((string) file_get_contents("$TMP/sincat/autorizacion.json"), 'catalogo'); }
$ver('F17I-28', 'La herramienta institucional ya no emite autorización de catálogo (el payload no contiene «catalogo») y exige facultades explícitas (sin ellas no firma)', $sinCat && ($herr(['firmar', "--privada=$TMP/privada.pem", "--salida=$TMP/sinfac", '--id=lab-sinfac-0001', '--ambiente=pruebas-lab', '--puertos=8099'], AUT)[0] ?? 0) !== 0 && !is_file("$TMP/sinfac/autorizacion.json"));

echo "== Reutilización de cuentas (solo cuando corresponde)\n";
$caso = function (string $id, string $nombre, callable $prepara, callable $evalua) use ($limpiar, $reinicio, $d, $nuevoCorreo, $svc, $correos, $enlace, $datos, $ver, $conteos) {
    $limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $prepara(); $antes = $conteos(); $svc()->solicitar(AUT); $l = $enlace();
    $r = $svc()->completar($l[0], AUT, $datos($l[0], '4', ['curp' => 'FIRU900101HDFRRN04', 'rfc' => 'FIRU900101AB4']));
    $ver($id, $nombre, $evalua($r, $antes, $conteos()), 'resultado='.($r ?? 'activada'));
};
$cuentaPorPersona = fn () => DB::table('usuario as u')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')->where('p.pers_curp', 'FIRU900101HDFRRN04')->count();
$caso('F17I-29', 'Coexistencia: persona de solicitante (misma CURP/RFC, mismo correo) SIN solicitudes → se REUTILIZA la persona y se crea una cuenta superusuario con identificador local; la cuenta de solicitante queda intacta', fn () => $cuentaSol(AUT, 'FIRU900101HDFRRN04', 'FIRU900101AB4'),
    fn ($r, $a, $d2) => $r === null && $d2['persona'] === $a['persona'] && $d2['usuario'] === $a['usuario'] + 1 && $cuentaPorPersona() === 2 && DB::table('usuario')->whereIn('usua_nombre', [AUT, 'responsable.tecnico'])->value('usua_id_rol') === DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol')
        && Cuenta::where('usua_nombre', 'responsable.tecnico')->first()?->esAdminTecnico() === true);
$caso('F17I-30', 'Coexistencia: persona de solicitante CON solicitudes → se reutiliza la persona; las solicitudes no se tocan y no se duplica CURP/RFC', fn () => $cuentaSol(AUT, 'FIRU900101HDFRRN04', 'FIRU900101AB4', true),
    fn ($r, $a, $d2) => $r === null && $d2['solicitud'] === $a['solicitud'] && $d2['persona'] === $a['persona'] && DB::table('persona')->where('pers_curp', 'FIRU900101HDFRRN04')->count() === 1 && DB::table('persona')->where('pers_rfc', 'FIRU900101AB4')->count() === 1);
$caso('F17I-31', 'Ambigüedad: otra cuenta administrativa (coordinador) ya usa ese correo/identificador local → NO se crea una cuenta ambigua (identificador_no_disponible) y nada cambia', fn () => $cuentaSol(AUT, 'FIRU900101HDFRRN04', 'FIRU900101AB4', false, 'coordinador'),
    fn ($r, $a, $d2) => $r === 'identificador_no_disponible' && $d2 === $a && !App\Services\Admin\AutorizacionTecnica::existeAlguna());
$caso('F17I-31b', 'Persona con la misma CURP y RFC distinto: se rechaza (datos_duplicados) sin tocar la persona existente', fn () => $cuentaSol('f17in.otro@lab.invalid', 'FIRU900101HDFRRN04', 'FIRU900101AB9'),
    fn ($r, $a, $d2) => $r === 'datos_duplicados' && $d2 === $a);

echo "== Concurrencia: cuatro procesos con el mismo enlace\n";
$limpiar(); $reinicio($d); Carbon::setTestNow(); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $svc()->solicitar(AUT); $tc = $enlace(); $pp = []; $pipes = [];
foreach (range(1, 4) as $n) { $pp[$n] = proc_open([PHP_BINARY, __FILE__, 'hijo', $tc[0], AUT, (string) $n, $d, "$TMP/llave_publica.pem"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n], getcwd(), array_merge(getenv(), ['ANFECA_AUTORIZACION_ADMIN_DIR' => $d])); }
$sal = []; foreach ($pp as $n => $proc) { $sal[$n] = trim(stream_get_contents($pipes[$n][1])); proc_close($proc); }
$ver('F17I-32', 'Cuatro activaciones simultáneas con el mismo enlace: exactamente UNA se activa y queda una sola cuenta técnica y un solo vínculo', count(array_filter($sal, fn ($s) => $s === 'ACTIVADA')) === 1 && DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', Cuenta::ROL_ADMIN)->whereIn('u.usua_nombre', [AUT, 'responsable.tecnico'])->count() === 1 && count(glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/cuenta_*.json')) === 1, json_encode(array_values($sal)));

echo "== Despliegue sin operaciones, correo simulado y estado\n";
$limpiar(); $reinicio($d); Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login');
app()->detectEnvironment(fn () => 'production'); $sinLlave = (new InicializacionAdmin(app(App\Services\Anfeca\AlmacenPrivado::class)))->estado()['motivo']; config(['mail.default' => 'log', 'anfeca_admin.llave_publica' => "$TMP/llave_publica.pem"]); App\Services\Admin\AutorizacionTecnica::olvidar(); $ep = (new InicializacionAdmin(app(App\Services\Anfeca\AlmacenPrivado::class)))->estado(); app()->detectEnvironment(fn () => 'testing'); $nuevoCorreo();
$ver('F17I-33', 'En producción la llave de laboratorio NO se admite (sin llave institucional la activación está cerrada) y, con la llave institucional, el correo simulado (log) tampoco la abre', !$ep['abierta'] && $ep['motivo'] === 'correo_simulado_en_produccion' && !$ep['correo_real'] && $sinLlave === 'sin_llave_publica_institucional', $ep['motivo'].' | sin llave en producción: '.$sinLlave);
$cod = Artisan::call('anfeca:admin-estado'); $txt = Artisan::output();
$ver('F17I-34', 'El estado (solo lectura) no imprime correo ni secretos; no se usó ninguna variable ANFECA_ADMIN_INICIAL_* ni cambio de .env: la autorización viene del paquete', $cod === 0 && !str_contains($txt, 'lab.invalid') && str_contains($txt, 'ESTADO: ABIERTA') && getenv('ANFECA_ADMIN_INICIAL_CORREO') === false && getenv('ANFECA_ADMIN_INICIAL_CATALOGO') === false);
$limpiar();
$ver('F17I-35', 'Limpieza: el laboratorio queda como al inicio (sin cuentas, vínculos ni marcas de fixtures)', $conteos() === $base, json_encode($conteos()));
echo "\nRESUMEN F17-INICIALIZACION: $total verificaciones, $fallos fallas\n";
exec('rm -rf '.escapeshellarg($TMP));
exit($fallos ? 1 : 0);
