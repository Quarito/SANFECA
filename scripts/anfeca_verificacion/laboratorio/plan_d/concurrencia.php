<?php
// ANFECA 1.1.1 · Plan D · BANCO CONCURRENTE REUTILIZABLE (OBS-E01).  Procesos PHP independientes = conexiones PostgreSQL independientes sobre la MISMA base y el MISMO almacén privado.
// Cubre: consumo simultáneo, retiro de facultad concurrente con conclusión / emisión / renovación, rehabilitación sin reactivar tokens, renovación deliberada, revocación definitiva,
// renuncia voluntaria, conservación de cuentas, y ausencia de interbloqueos (todo proceso termina dentro del plazo). Sin firmas ni llaves. Solo laboratorio (@lab.invalid).
// Ejecución (laboratorio):  ANFECA_EMISORES_INICIALES_LAB=nacional@lab.invalid APP_ENV=testing ANFECA_ALMACEN_PRIVADO=<dir> php plan_d/concurrencia.php        (RONDAS=n para repetir)
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\FacultadEmision;
use App\Services\Admin\InvitacionesAdmin;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$PWO = 'Operador#2026-Lab'; $PWA = 'AdminObs#2026-Lab-pd'; $store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/');
$svc = fn () => app(InvitacionesAdmin::class);
$nuevoCorreo = function () { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); };
$enlace = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); $m = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); if (!$m->count()) { return null; } $x = $m->last()->getOriginalMessage();
    $t = str_replace(['=3D', "=\r\n", "=\n"], ['=', '', ''], (string) $x->getHtmlBody().$x->getBody()->bodyToString()); return preg_match('~#(inv-[a-f0-9]{32})\.([a-f0-9]{64})~', $t, $mm) ? ['id' => $mm[1], 'token' => $mm[2]] : null; };
$peticion = function (?Cuenta $u) { $r = Illuminate\Http\Request::create('/'); if ($u) { $r->setUserResolver(fn () => $u); } return $r; };

if (($argv[1] ?? '') === 'hijo') {   // ---------------------------------------------------------------- proceso hijo (conexión propia)
    [$_, $_, $accion, $json] = $argv; $a = json_decode($json, true);
    $go = $a['go'] ?? null; while ($go && !is_file($go)) { usleep(1500); } usleep(random_int(0, (int) ($a['jitter_us'] ?? 12000)));
    $nuevoCorreo(); $out = ['ok' => false];
    try {
        if ($accion === 'completar') { $r = $svc()->completar($a['datos']); $out = ['ok' => true, 'ident' => $r['identificador']]; }
        elseif ($accion === 'crear') { $r = $svc()->crear(Cuenta::find($a['op']), $a['datos'] + ['password' => $PWO]); $out = ['ok' => true, 'link' => $enlace(), 'id' => $r['id']]; }
        elseif ($accion === 'renovar') { $svc()->reenviar(Cuenta::find($a['op']), $a['id'], $PWO, $a['horas'] ?? 24); $out = ['ok' => true, 'link' => $enlace()]; }
        elseif ($accion === 'reenviar') { $svc()->reenviar(Cuenta::find($a['op']), $a['id'], $PWO); $out = ['ok' => true, 'link' => $enlace()]; }
        elseif ($accion === 'revocar') { $svc()->revocar(Cuenta::find($a['op']), $a['id'], $PWO); $out = ['ok' => true]; }
        elseif ($accion === 'retirar' || $accion === 'otorgar') { $adm = Cuenta::find($a['admin']); FacultadEmision::cambiar($peticion($adm), $adm, $a['objetivo'], $accion === 'otorgar', $PWA); $out = ['ok' => true]; }
        elseif ($accion === 'renunciar') { FacultadEmision::renunciar($peticion(Cuenta::find($a['op'])), Cuenta::find($a['op']), $PWO); $out = ['ok' => true]; }
        elseif ($accion === 'desactivar' || $accion === 'activar') { $adm = Cuenta::find($a['admin']); $rq = $peticion($adm); $cu = app(App\Services\Admin\CuentasAdmin::class);
            $accion === 'desactivar' ? $cu->desactivar($rq, $a['objetivo']) : $cu->activar($rq, $a['objetivo'], 'NuevaClave#2026-pd'); $out = ['ok' => true]; }
        elseif ($accion === 'listar') { $out = ['ok' => true, 'n' => count($svc()->listar(Cuenta::find($a['op'])))]; }
    } catch (Throwable $e) { $out = ['ok' => false, 'err' => $e instanceof DomainException ? $e->getMessage() : ($e instanceof Symfony\Component\HttpKernel\Exception\HttpException ? 'http'.$e->getStatusCode().':'.$e->getMessage() : get_class($e).':'.$e->getMessage())]; }
    echo json_encode($out), "\n"; exit(0);
}

// ================================================================================================ padre
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-6s | %-6s | %-120s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$rondas = max(1, (int) (getenv('RONDAS') ?: 6)); $contador = 0;
$rol = fn (string $n) => (int) DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$lanzar = function (string $accion, array $a) use (&$go) { $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'ANFECA_ALMACEN_PRIVADO' => getenv('ANFECA_ALMACEN_PRIVADO'), 'MAIL_MAILER' => 'log', 'ANFECA_EMISORES_INICIALES_LAB' => getenv('ANFECA_EMISORES_INICIALES_LAB')]);
    $h = proc_open([PHP_BINARY, __FILE__, 'hijo', $accion, json_encode($a + ['go' => $go])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, getcwd(), $env); return [$h, $pp, microtime(true)]; };
$esperar = function (array $procs, int $plazo = 90) { $res = []; foreach ($procs as $i => [$h, $pp, $t0]) { stream_set_blocking($pp[1], false); $buf = ''; while (true) { $buf .= stream_get_contents($pp[1]); $st = proc_get_status($h); if (!$st['running']) { $buf .= stream_get_contents($pp[1]); break; }
        if (microtime(true) - $t0 > $plazo) { proc_terminate($h, 9); $buf = json_encode(['ok' => false, 'err' => 'INTERBLOQUEO_O_COLGADO']); break; } usleep(5000); } proc_close($h); $j = json_decode(trim($buf), true); $res[$i] = is_array($j) ? $j : ['ok' => false, 'err' => 'SALIDA_INVALIDA:'.substr($buf, 0, 80)]; } return $res; };
$ronda = function (array $hijos, string $nombre = 'r') use (&$go, $lanzar, $esperar) { $go = sys_get_temp_dir().'/pdgo_'.bin2hex(random_bytes(4)); $ps = []; foreach ($hijos as $k => [$acc, $a]) { $ps[$k] = $lanzar($acc, $a); } usleep(400000); touch($go); $r = $esperar($ps); @unlink($go); return $r; };
$persona = function (string $k, string $r, string $curp, string $rfc, string $correo, string $pw = 'Previa#2026-Lab-xx') use ($rol) { $p = DB::table('persona')->insertGetId(['pers_nombre' => 'OBS', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol($r), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make($pw), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario'); return ['p' => $p, 'u' => $u]; };
$curp = function (string $pre) use (&$contador) { $contador++; return strtoupper($pre).'900101HDFRRN'.sprintf('%02d', $contador % 100); };
$datos = fn (array $l, string $correo, string $curp, string $pw) => ['id' => $l['id'], 'token' => $l['token'], 'email' => $correo, 'curp' => $curp, 'rfc' => substr($curp, 0, 4).'900101AB'.substr($curp, -1), 'nombre' => 'Obs', 'apellido' => 'Conc', 'password' => $pw, 'password_confirmation' => $pw];
$nueva = function (string $correo, array $extra = []) use ($svc, $nuevoCorreo, $enlace, $PWO) { $nuevoCorreo(); $c = $svc()->crear(Cuenta::find(6), ['operacion' => 'alta', 'email' => $correo, 'horas' => 24] + $extra + ['password' => $PWO]); return [$c, $enlace()]; };
$valido = fn (array $l) => $svc()->validarEnlace($l['id'], $l['token'])['valida'];
$tiene = fn () => FacultadEmision::tiene(Cuenta::find(6));
// estado visible de una invitación SIN depender de que el consultante tenga la facultad (se invoca la lógica interna por reflexión)
$estadoDe = function (string $id) use ($svc) { $o = $svc(); $l = new ReflectionMethod($o, 'leer'); $l->setAccessible(true); $v = new ReflectionMethod($o, 'estadoVisible'); $v->setAccessible(true); try { return $v->invoke($o, $l->invoke($o, $id)); } catch (Throwable) { return 'ausente'; } };

// todas las invitaciones del almacén deben leerse con su MAC válido
$sinIntegridad = function () use ($svc, $store) { $o = $svc(); $l = new ReflectionMethod($o, 'leer'); $l->setAccessible(true); foreach (glob($store.'/admin_invitaciones/inv-*.json') ?: [] as $f) { try { $l->invoke($o, basename($f, '.json')); } catch (Throwable) { return false; } } return true; };
// -------- preparación: operador inicial (id 6), administrador técnico con la facultad `usuarios` (persona distinta) y administrador histórico
DB::table('usuario')->where('usua_id_usuario', 6)->update(['usua_contrasenia' => Hash::make($PWO)]); $nuevoCorreo();
[$c0, $l0] = $nueva('adm.obs@lab.invalid', ['alias' => 'adm.obs', 'facultades' => 'tecnico_usuarios']);
$svc()->completar($datos($l0, 'adm.obs@lab.invalid', 'OBAD900101HDFRRN00', $PWA)); AutorizacionTecnica::olvidar(); $adm = Cuenta::where('usua_nombre', 'adm.obs')->first();
$pre = $persona('Previa', 'admin', 'OBPR900101HDFRRN01', 'OBPR900101AB1', 'previa.obs@lab.invalid'); $hash0 = (string) DB::table('usuario')->where('usua_id_usuario', $pre['u'])->value('usua_contrasenia');
$ver('E00', 'Preparación: operador inicial con facultad, administrador técnico (otra persona) con la facultad `usuarios`', $tiene() && $adm && $adm->esAdminTecnico() && FacultadEmision::generacion(6) === 0);
$retirar = fn (int $o = 6) => ['retirar', ['admin' => $adm->id, 'objetivo' => $o]]; $otorgar = fn (int $o = 6) => ['otorgar', ['admin' => $adm->id, 'objetivo' => $o]];
$rehabilitar = function () use ($ronda, $otorgar, $tiene) { if (!$tiene()) { $ronda([$otorgar()]); } };

// -------- E01 · dos consumos simultáneos de la misma invitación
[$ca, $la] = $nueva('dos.consumos@lab.invalid'); $cu = $curp('OBDC');
$r = $ronda([['completar', ['datos' => $datos($la, 'dos.consumos@lab.invalid', $cu, 'Consumo-Uno#2026-aa')]], ['completar', ['datos' => $datos($la, 'dos.consumos@lab.invalid', $cu, 'Consumo-Dos#2026-bb')]]]);
$ok = count(array_filter($r, fn ($x) => $x['ok'])); AutorizacionTecnica::olvidar(); $pp = DB::table('persona')->where('pers_curp', $cu)->value('pers_id_persona');
$ver('E01', 'Dos consumos SIMULTÁNEOS de la misma invitación (2 conexiones PostgreSQL): exactamente uno concluye; una cuenta, un vínculo, una contraseña vigente', $ok === 1 && DB::table('usuario')->where('usua_id_persona', $pp)->count() === 1 && Cuenta::where('usua_nombre', 'dos.consumos')->first()?->esAdminTecnico() === true, json_encode($r));

// -------- E02 · retiro de facultad concurrente con la conclusión del alta (varias rondas)
$mal = []; $ordenes = ['alta_primero' => 0, 'retiro_primero' => 0];
for ($i = 1; $i <= $rondas; $i++) {
    $rehabilitar(); $correo = "ret.concluye$i@lab.invalid"; $cuI = $curp('OBRC'); [$cx, $lx] = $nueva($correo);
    $r = $ronda([['completar', ['datos' => $datos($lx, $correo, $cuI, 'RetConcluye#2026-pd'), 'jitter_us' => 30000]], $retirar()]); AutorizacionTecnica::olvidar();
    $cuenta = Cuenta::where('usua_nombre', "ret.concluye$i")->first(); $retiroOk = $r[1]['ok']; $finaliza = $r[0]['ok'];
    $coherente = $retiroOk && !$tiene() && (($finaliza && $cuenta && $cuenta->esAdminTecnico()) || (!$finaliza && !$cuenta && DB::table('persona')->where('pers_curp', $cuI)->doesntExist()));
    $ordenes[$finaliza ? 'alta_primero' : 'retiro_primero']++; if (!$coherente) { $mal[] = [$i, $r]; }
    // tras rehabilitar, un enlace NO concluido sigue muerto
    $ronda([$otorgar()]); if (!$finaliza && ($valido($lx) || $estadoDe($lx['id']) !== 'invalidada')) { $mal[] = [$i, 'enlace_revivio']; }
}
$ver('E02', "Retiro CONCURRENTE con la conclusión del alta ($rondas rondas): resultado atómico (alta íntegra O ninguna escritura) y nunca un alta con facultad ya retirada", $mal === [], json_encode($ordenes).($mal ? ' '.json_encode($mal) : ''));

// -------- E03 · retiro concurrente con emisión y renovación
$mal = []; $emitidos = 0;
for ($i = 1; $i <= $rondas; $i++) {
    $rehabilitar(); [$cj, $lj] = $nueva("ret.renueva$i@lab.invalid");
    $r = $ronda([['crear', ['op' => 6, 'datos' => ['operacion' => 'alta', 'email' => "ret.emite$i@lab.invalid", 'horas' => 24], 'jitter_us' => 30000]], ['renovar', ['op' => 6, 'id' => $cj['id'], 'horas' => 24, 'jitter_us' => 30000]], $retirar()]);
    $links = array_values(array_filter([$lj, $r[0]['link'] ?? null, $r[1]['link'] ?? null])); $emitidos += count($links) - 1; $retiroOk = $r[2]['ok'];
    $denegados = array_filter([$r[0], $r[1]], fn ($x) => !$x['ok'] && !in_array($x['err'] ?? '', ['sin_facultad', 'reautenticacion', 'espera'], true)); $ronda([$otorgar()]);
    $vivos = array_filter($links, $valido);   // tras retirar + rehabilitar NINGÚN enlace emitido antes puede valer
    if (!$retiroOk || $vivos || $denegados) { $mal[] = [$i, $r, count($vivos)]; }
}
$ver('E03', "Retiro CONCURRENTE con emisión y renovación ($rondas rondas): toda emisión posterior queda denegada y todo enlace emitido antes queda inutilizable tras rehabilitar", $mal === [], "enlaces emitidos en carrera: $emitidos".($mal ? ' '.json_encode($mal) : ''));

// -------- E04 · rehabilitación sin reactivar tokens anteriores (secuencial, con renovación deliberada)
$rehabilitar(); [$c4, $l4] = $nueva('rehabilita@lab.invalid'); $gen0 = FacultadEmision::generacion(6);
$ver('E04a', 'Antes del retiro el enlace pendiente es vigente', $valido($l4) && $estadoDe($c4['id']) === 'pendiente');
$ronda([$retirar()]);
$ver('E04b', 'Retirada la facultad: el enlace pendiente queda invalidado (validación) y su conclusión se deniega', !$valido($l4) && $estadoDe($c4['id']) === 'invalidada' && (function () use ($svc, $datos, $l4) { try { $svc()->completar($datos($l4, 'rehabilita@lab.invalid', 'OBRH900101HDFRRN10', 'Rehabilita#2026-pd')); } catch (DomainException) { return true; } return false; })() && DB::table('persona')->where('pers_curp', 'OBRH900101HDFRRN10')->doesntExist());
$ronda([$otorgar()]);
$ver('E04c', 'REHABILITAR al emisor NO reactiva el enlace anterior (ni en la validación ni en la conclusión); la generación cambió', $tiene() && FacultadEmision::generacion(6) > $gen0 && !$valido($l4) && $estadoDe($c4['id']) === 'invalidada' && (function () use ($svc, $datos, $l4) { try { $svc()->completar($datos($l4, 'rehabilita@lab.invalid', 'OBRH900101HDFRRN10', 'Rehabilita#2026-pd')); } catch (DomainException) { return true; } return false; })());
// -------- E05 · renovación deliberada: token nuevo, el anterior inutilizable
$nuevoCorreo(); Carbon\Carbon::setTestNow(Carbon\Carbon::now()->addSeconds(70)); $svc()->reenviar(Cuenta::find(6), $c4['id'], $PWO, 24); $l4b = $enlace(); Carbon\Carbon::setTestNow();
$ver('E05', 'La renovación autorizada genera un token NUEVO: el nuevo vale; el anterior (y el original) siguen inutilizables', $l4b && $l4b['token'] !== $l4['token'] && $valido($l4b) && !$valido($l4) && $estadoDe($c4['id']) === 'pendiente');
$rc = $svc()->completar($datos($l4b, 'rehabilita@lab.invalid', 'OBRH900101HDFRRN10', 'Rehabilita#2026-pd'));
$ver('E05b', 'Con el token renovado el alta concluye', Cuenta::where('usua_nombre', 'rehabilita')->exists());

// -------- E06 · revocación definitiva y rechazo posterior
$rehabilitar(); [$c6, $l6] = $nueva('revocada.def@lab.invalid'); $svc()->revocar(Cuenta::find(6), $c6['id'], $PWO);
$ronda([$retirar()]); $ronda([$otorgar()]); $rr = $ronda([['renovar', ['op' => 6, 'id' => $c6['id']]], ['reenviar', ['op' => 6, 'id' => $c6['id']]], ['revocar', ['op' => 6, 'id' => $c6['id']]]]);
$ver('E06', 'Invitación REVOCADA: permanece cerrada tras retiro y rehabilitación; renovar, reenviar o revocar de nuevo se rechazan y el enlace no vale', $estadoDe($c6['id']) === 'revocada' && !$valido($l6) && !$rr[0]['ok'] && !$rr[1]['ok'] && !$rr[2]['ok'] && ($rr[0]['err'] ?? '') === 'estado');

// -------- E07 · conservación: invitaciones consumidas, administradores concluidos y autorizados previamente
$hist = Cuenta::find($pre['u']);
$antesCuentas = array_map(fn ($n) => [Cuenta::where('usua_nombre', $n)->first()?->esAdminTecnico(), (string) DB::table('usuario')->where('usua_nombre', $n)->value('usua_contrasenia')], ['adm.obs', 'dos.consumos', 'rehabilita']);
$ronda([$retirar()]); $ronda([$otorgar()]); AutorizacionTecnica::olvidar();
$despuesCuentas = array_map(fn ($n) => [Cuenta::where('usua_nombre', $n)->first()?->esAdminTecnico(), (string) DB::table('usuario')->where('usua_nombre', $n)->value('usua_contrasenia')], ['adm.obs', 'dos.consumos', 'rehabilita']);
$ver('E07a', 'Retiro y rehabilitación NO alteran a los administradores concluidos (acceso técnico efectivo y contraseña intactos)', $antesCuentas === $despuesCuentas && !in_array(false, array_column($despuesCuentas, 0), true));
$ver('E07b', 'Las invitaciones consumidas siguen «completada» (íntegras) y no pueden reutilizarse; no hay invitaciones con error de integridad', $estadoDe($c0['id']) === 'completada' && $estadoDe($ca['id']) === 'completada' && $sinIntegridad()
    && (function () use ($svc, $datos, $la, $cu) { try { $svc()->completar($datos($la, 'dos.consumos@lab.invalid', $cu, 'Reuso#2026-pd-xx')); } catch (DomainException) { return true; } return false; })());
$ver('E07c', 'El administrador previamente autorizado (cuenta preexistente) conserva su contraseña y sus datos', (string) DB::table('usuario')->where('usua_id_usuario', $pre['u'])->value('usua_contrasenia') === $hash0 && DB::table('usuario')->where('usua_id_usuario', $pre['u'])->value('usua_estatus') === 'ACTIVO');

// -------- E08 · renuncia voluntaria
$rehabilitar(); [$c8, $l8] = $nueva('renuncia@lab.invalid'); $g8 = FacultadEmision::generacion(6); $r8 = $ronda([['renunciar', ['op' => 6]]]);
$ver('E08a', 'Renuncia voluntaria del emisor: la facultad se pierde y su enlace pendiente queda invalidado', $r8[0]['ok'] && !$tiene() && !$valido($l8) && $estadoDe($c8['id']) === 'invalidada' && FacultadEmision::generacion(6) === $g8 + 1);
$ronda([$otorgar()]);
$ver('E08b', 'El administrador facultado lo rehabilita: el enlace anterior sigue muerto; con renovación autorizada concluye', $tiene() && !$valido($l8) && (function () use ($svc, $enlace, $nuevoCorreo, $c8, $PWO, $datos, $curp) { $nuevoCorreo(); Carbon\Carbon::setTestNow(Carbon\Carbon::now()->addSeconds(70)); $svc()->reenviar(Cuenta::find(6), $c8['id'], $PWO); $l = $enlace(); Carbon\Carbon::setTestNow();
    $svc()->completar($datos($l, 'renuncia@lab.invalid', 'OBRN900101HDFRRN20', 'Renuncia#2026-pd-aa')); return Cuenta::where('usua_nombre', 'renuncia')->exists(); })());

// -------- E09 · tormenta de operaciones mezcladas: sin interbloqueos, sin corrupción
$mal = [];
for ($i = 1; $i <= $rondas; $i++) {
    $rehabilitar(); [$cs, $ls] = $nueva("tormenta$i@lab.invalid"); [$ct, $lt] = $nueva("tormenta.b$i@lab.invalid"); $cuS = $curp('OBTO');
    $t0 = microtime(true);
    $r = $ronda([['completar', ['datos' => $datos($ls, "tormenta$i@lab.invalid", $cuS, 'Tormenta#2026-pd-aa')]], ['completar', ['datos' => $datos($ls, "tormenta$i@lab.invalid", $cuS, 'Tormenta#2026-pd-bb')]], ['renovar', ['op' => 6, 'id' => $ct['id']]], ['revocar', ['op' => 6, 'id' => $ct['id']]],
        ['crear', ['op' => 6, 'datos' => ['operacion' => 'alta', 'email' => "tormenta.c$i@lab.invalid", 'horas' => 24]]], $retirar(), ['listar', ['op' => 6]]]);
    $colgado = array_filter($r, fn ($x) => ($x['err'] ?? '') === 'INTERBLOQUEO_O_COLGADO' || str_starts_with($x['err'] ?? '', 'SALIDA_INVALIDA') || str_contains($x['err'] ?? '', 'deadlock') || str_contains($x['err'] ?? '', 'QueryException'));
    $unaCuenta = DB::table('usuario')->join('persona', 'pers_id_persona', '=', 'usua_id_persona')->where('pers_curp', $cuS)->count() <= 1;
    $ronda([$otorgar()]); $integra = $sinIntegridad();
    if ($colgado || !$unaCuenta || !$integra) { $mal[] = [$i, $r]; }
}
$ver('E09', "Tormenta de operaciones mezcladas ($rondas rondas × 7 procesos): ningún proceso se cuelga ni falla por interbloqueo, una sola cuenta por CURP y estados íntegros (MAC)", $mal === [], $mal ? json_encode($mal) : 'plazo por proceso: 90 s');

// -------- E11 · cuenta emisora DESHABILITADA y REHABILITADA desde Administración técnica (CuentasAdmin): las invitaciones pendientes no recuperan vigencia
$emi = $persona('Emi2', 'superusuario', $curp('OBEM'), 'OBEM900101AB9', 'emi2.obs@lab.invalid'); $ronda([$otorgar($emi['u'])]); $PWE = 'Previa#2026-Lab-xx';
$crearPorEmi = function (string $correo) use ($svc, $nuevoCorreo, $enlace, $emi, &$PWE) { $nuevoCorreo(); $c = $svc()->crear(Cuenta::find($emi['u']), ['operacion' => 'alta', 'email' => $correo, 'horas' => 24, 'password' => $PWE]); return [$c, $enlace()]; };
// (al enlazar la petición, el proveedor de autenticación restablece su resolutor de usuario: se fija DESPUÉS)
$reqAdm = function () use ($adm) { $r = Illuminate\Http\Request::create('/'); app()->instance('request', $r); $u = Cuenta::find($adm->id); $r->setUserResolver(fn () => $u); return $r; };
$cuentas = fn () => app(App\Services\Admin\CuentasAdmin::class);
$deniega = function (callable $f) { try { $f(); } catch (Throwable) { return true; } return false; };
[$c11, $l11] = $crearPorEmi('emisora.deshabilitada@lab.invalid'); $g11 = FacultadEmision::generacion($emi['u']);
$ver('E11a', 'Emisora (superusuario con facultad otorgada) emite una invitación; está vigente', $tiene2 = (FacultadEmision::tiene(Cuenta::find($emi['u'])) && $valido($l11)));
$cuentas()->desactivar($reqAdm(), $emi['u']);
$ver('E11b', 'DESHABILITAR la cuenta emisora desde la aplicación: el enlace pendiente queda inutilizable (validación y conclusión) y la generación avanza', !$valido($l11) && FacultadEmision::generacion($emi['u']) === $g11 + 1 && $deniega(fn () => $svc()->completar($datos($l11, 'emisora.deshabilitada@lab.invalid', 'OBEA900101HDFRRN30', 'Habil#2026-pd-xx'))) && DB::table('persona')->where('pers_curp', 'OBEA900101HDFRRN30')->doesntExist());
$cuentas()->activar($reqAdm(), $emi['u'], 'NuevaClave#2026-pd'); AutorizacionTecnica::olvidar();
$ver('E11c', 'REHABILITAR la cuenta NO reactiva el enlace anterior (la facultad sigue vigente, pero el enlace emitido antes ya no vale: «invalidada»)', FacultadEmision::tiene(Cuenta::find($emi['u'])) && !$valido($l11) && $estadoDe($c11['id']) === 'invalidada' && FacultadEmision::generacion($emi['u']) === $g11 + 2);
$PWE = 'NuevaClave#2026-pd'; $nuevoCorreo(); Carbon\Carbon::setTestNow(Carbon\Carbon::now()->addSeconds(70)); $svc()->reenviar(Cuenta::find($emi['u']), $c11['id'], $PWE); $l11b = $enlace(); Carbon\Carbon::setTestNow();
$ver('E11d', 'Renovación autorizada de la emisora rehabilitada: token nuevo vigente; el anterior sigue inutilizable; el alta concluye', $l11b && $l11b['token'] !== $l11['token'] && $valido($l11b) && !$valido($l11) && (function () use ($svc, $datos, $l11b) { $svc()->completar($datos($l11b, 'emisora.deshabilitada@lab.invalid', 'OBEA900101HDFRRN30', 'Habil#2026-pd-xx')); return Cuenta::where('usua_nombre', 'emisora.deshabilitada')->exists(); })());
// concurrencia: deshabilitar la cuenta emisora a la vez que se concluye el alta
$mal = []; $ord = ['alta_primero' => 0, 'deshabilitar_primero' => 0];
for ($i = 1; $i <= $rondas; $i++) {
    [$cz, $lz] = $crearPorEmi("deshab.concluye$i@lab.invalid"); $cuZ = $curp('OBDH');
    $r = $ronda([['completar', ['datos' => $datos($lz, "deshab.concluye$i@lab.invalid", $cuZ, 'Deshab#2026-pd-aa'), 'jitter_us' => 30000]], ['desactivar', ['admin' => $adm->id, 'objetivo' => $emi['u']]]]); AutorizacionTecnica::olvidar();
    $cuenta = Cuenta::where('usua_nombre', "deshab.concluye$i")->first(); $fin = $r[0]['ok'];
    $coh = $r[1]['ok'] && (($fin && $cuenta && $cuenta->esAdminTecnico()) || (!$fin && !$cuenta && DB::table('persona')->where('pers_curp', $cuZ)->doesntExist()));
    $ord[$fin ? 'alta_primero' : 'deshabilitar_primero']++; $ronda([['activar', ['admin' => $adm->id, 'objetivo' => $emi['u']]]]);
    if (!$coh || (!$fin && ($valido($lz) || $estadoDe($lz['id']) !== 'invalidada'))) { $mal[] = [$i, $r]; }
}
$ver('E11e', "Deshabilitación CONCURRENTE con la conclusión del alta ($rondas rondas): alta íntegra O ninguna escritura; tras rehabilitar, el enlace no concluido sigue muerto; sin interbloqueos", $mal === [], json_encode($ord).($mal ? ' '.json_encode($mal) : ''));
$ver('E11f', 'Las altas concluidas por la emisora y las cuentas ajenas no se alteran por deshabilitar/rehabilitar (acceso técnico efectivo)', Cuenta::where('usua_nombre', 'emisora.deshabilitada')->first()?->esAdminTecnico() === true && $tiene() && Cuenta::find($adm->id)->esAdminTecnico());

// -------- E13 · deshabilitación EXTERNA directa en PostgreSQL (fuera de la aplicación): limitación documentada y procedimiento preventivo
[$c13, $l13] = $crearPorEmi('externa.sql@lab.invalid');
DB::table('usuario')->where('usua_id_usuario', $emi['u'])->update(['usua_estatus' => 'INACTIVO']); $durante = $valido($l13); DB::table('usuario')->where('usua_id_usuario', $emi['u'])->update(['usua_estatus' => 'ACTIVO']); AutorizacionTecnica::olvidar();
$ver('E13a', 'LIMITACIÓN DOCUMENTADA: mientras la cuenta está INACTIVA el enlace no vale; si se rehabilita con SQL externo directo (sin pasar por la aplicación) recupera vigencia — por eso el procedimiento preventivo es obligatorio', !$durante && $valido($l13));
[$c13b, $l13b] = $crearPorEmi('preventivo.sql@lab.invalid');
$ronda([$retirar($emi['u'])]);   // PROCEDIMIENTO PREVENTIVO: antes de cualquier intervención externa, retirar la facultad desde Administración técnica
DB::table('usuario')->where('usua_id_usuario', $emi['u'])->update(['usua_estatus' => 'INACTIVO']); DB::table('usuario')->where('usua_id_usuario', $emi['u'])->update(['usua_estatus' => 'ACTIVO']); AutorizacionTecnica::olvidar();
$ronda([$otorgar($emi['u'])]);
$ver('E13b', 'Procedimiento preventivo: retirar la facultad ANTES de la intervención externa deja inutilizables los enlaces pendientes aunque después se rehabilite la cuenta y la facultad', !$valido($l13b) && $estadoDe($c13b['id']) === 'invalidada');

$ver('E10', 'Estado final consistente: registro de emisores legible (MAC), facultad del operador rehabilitada y administrador técnico intacto', FacultadEmision::registro() !== null && $tiene() && Cuenta::find($adm->id)->esAdminTecnico());
printf("RESUMEN PLAND-CONCURRENCIA-OBS-E01: %d verificaciones, %d fallas\n", $total, $fallos); exit($fallos ? 1 : 0);
