<?php
// ANFECA 1.1.1 · RC4 · BANCO PHP (HTTP + PostgreSQL) del escenario de CERO administradores técnicos: autorización del superusuario (Bloque B), primera alta concurrente (D09) e integridad (D10).
// Sin variables de entorno de emisores, sin configuración, sin administradores previos. Procesos hijos = conexiones PostgreSQL independientes. Solo laboratorio (@lab.invalid).
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\FacultadEmision;
use App\Services\Admin\InvitacionesAdmin;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$PWO = 'Superusuario#2026-Lab'; $store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/'); $svc = fn () => app(InvitacionesAdmin::class);
$nuevoCorreo = function () { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); };
$enlace = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); $m = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); if (!$m->count()) { return null; } $x = $m->last()->getOriginalMessage();
    $t = str_replace(['=3D', "=\r\n", "=\n"], ['=', '', ''], (string) $x->getHtmlBody().$x->getBody()->bodyToString()); return preg_match('~#(inv-[a-f0-9]{32})\.([a-f0-9]{64})~', $t, $mm) ? ['id' => $mm[1], 'token' => $mm[2]] : null; };
if (($argv[1] ?? '') === 'hijo') {
    $a = json_decode($argv[3], true); while (!is_file($a['go'])) { usleep(1500); } usleep(random_int(0, 15000)); $nuevoCorreo();
    try { if ($argv[2] === 'completar') { $r = $svc()->completar($a['datos']); $o = ['ok' => true, 'ident' => $r['identificador']]; } else { $r = $svc()->crear(Cuenta::find($a['op']), $a['datos'] + ['password' => $PWO]); $o = ['ok' => true, 'link' => $enlace()]; } }
    catch (Throwable $e) { $o = ['ok' => false, 'err' => $e instanceof DomainException ? $e->getMessage() : get_class($e)]; } echo json_encode($o), "\n"; exit(0);
}
$fallos = 0; $total = 0; $ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-5s | %-125s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$rol = fn (string $n) => (int) DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$persona = function (string $k, string $r, string $curp, string $rfc, string $correo, string $login, string $estatus = 'ACTIVO') use ($rol, $PWO) { $p = DB::table('persona')->insertGetId(['pers_nombre' => 'RC4', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    return ['p' => $p, 'u' => DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol($r), 'usua_nombre' => $login, 'usua_contrasenia' => Hash::make($PWO), 'usua_estatus' => $estatus], 'usua_id_usuario')]; };
$go = null; $lanzar = function (string $acc, array $a) use (&$go) { $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'ANFECA_ALMACEN_PRIVADO' => getenv('ANFECA_ALMACEN_PRIVADO'), 'MAIL_MAILER' => 'log']); $h = proc_open([PHP_BINARY, __FILE__, 'hijo', $acc, json_encode($a + ['go' => $go])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, getcwd(), $env); return [$h, $pp, microtime(true)]; };
$ronda = function (array $hijos) use (&$go, $lanzar) { $go = sys_get_temp_dir().'/rc4go_'.bin2hex(random_bytes(4)); $ps = []; foreach ($hijos as $k => [$acc, $a]) { $ps[$k] = $lanzar($acc, $a); } usleep(400000); touch($go); $res = [];
    foreach ($ps as $k => [$h, $pp, $t0]) { stream_set_blocking($pp[1], false); $b = ''; while (true) { $b .= stream_get_contents($pp[1]); if (!proc_get_status($h)['running']) { $b .= stream_get_contents($pp[1]); break; } if (microtime(true) - $t0 > 90) { proc_terminate($h, 9); $b = '{"ok":false,"err":"COLGADO"}'; break; } usleep(5000); } proc_close($h); $res[$k] = json_decode(trim($b), true) ?: ['ok' => false, 'err' => 'SALIDA']; } @unlink($go); return $res; };
$datos = fn (array $l, string $correo, string $curp, string $pw) => ['id' => $l['id'], 'token' => $l['token'], 'email' => $correo, 'curp' => $curp, 'rfc' => substr($curp, 0, 4).'900101AB'.substr($curp, -1), 'nombre' => 'Primer', 'apellido' => 'Admin', 'password' => $pw, 'password_confirmation' => $pw];
$deniega = function (callable $f, ?string $m = null) { try { $f(); } catch (Throwable $e) { return $m === null || ($e instanceof DomainException && $e->getMessage() === $m); } return false; };
$peticion = function (?Cuenta $u) { $r = Illuminate\Http\Request::create('/'); app()->instance('request', $r); if ($u) { $r->setUserResolver(fn () => $u); } return $r; };

// -------- escenario: superusuario operativo, CERO administradores, CERO facultades/emisores
DB::table('usuario')->where('usua_id_usuario', 6)->update(['usua_contrasenia' => Hash::make($PWO)]); $nuevoCorreo();
$admins = fn () => DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'admin')->count();
$sup2 = $persona('Sup2', 'superusuario', 'RCSA900101HDFRRN01', 'RCSA900101AB1', 'sup2.rc4@lab.invalid', 'sup2.rc4'); $sup3 = $persona('Sup3', 'superusuario', 'RCSB900101HDFRRN02', 'RCSB900101AB2', 'sup3.rc4@lab.invalid', 'sup3.rc4');
$reg = $persona('Reg', 'coordinador', 'RCRG900101HDFRRN03', 'RCRG900101AB3', 'reg.rc4@lab.invalid', 'reg.rc4'); $sol = $persona('Sol', 'solicitante', 'RCSO900101HDFRRN04', 'RCSO900101AB4', 'sol.rc4@lab.invalid', 'sol.rc4@lab.invalid');
$ver('Z0', 'Escenario de producción: 0 administradores técnicos, 0 vínculos, sin registro de emisores, sin variables ni configuración de emisores', $admins() === 0 && !is_dir($store.'/admin_tecnico') && !is_file($store.'/admin_invitaciones/emisores.json') && getenv('ANFECA_EMISORES_INICIALES_LAB') === false && !array_key_exists('emisores_iniciales_b64', config('anfeca_institucional')));
$op = Cuenta::find(6);
$h = arnes_llamar($op, 'GET', '/coordinacion/altas-administrativas');
$ver('B01', 'Superusuario nacional activo: tiene la facultad por rol y abre Altas administrativas SIN administrador previo (panel 200, origen «nacional»)', FacultadEmision::tiene($op) && FacultadEmision::origen($op) === 'nacional' && $h['estado'] === 200 && !is_file($store.'/admin_invitaciones/emisores.json'), (string) $h['estado']);
$ver('B02', 'Coordinador regional denegado (panel y servicio)', in_array(arnes_llamar(Cuenta::find($reg['u']), 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 403], true) && $deniega(fn () => $svc()->crear(Cuenta::find($reg['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => $PWO]), 'sin_facultad'));
$ver('B03', 'Solicitante denegado (panel y servicio)', in_array(arnes_llamar(Cuenta::find($sol['u']), 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 403], true) && $deniega(fn () => $svc()->crear(Cuenta::find($sol['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => $PWO]), 'sin_facultad'));
$ver('B04', 'Usuario no autenticado denegado (panel y acción)', in_array(arnes_llamar(null, 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 401], true) && in_array(arnes_llamar(null, 'POST', '/coordinacion/altas-administrativas', ['accion' => 'crear'])['estado'], [302, 401, 419], true));
DB::table('usuario')->where('usua_id_usuario', $sup3['u'])->update(['usua_estatus' => 'INACTIVO']);
$ver('B05', 'Superusuario INACTIVO denegado (sin facultad por rol; el servicio y el panel lo rechazan)', !FacultadEmision::tiene(Cuenta::find($sup3['u'])) && $deniega(fn () => $svc()->crear(Cuenta::find($sup3['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => $PWO]), 'sin_facultad') && in_array(arnes_llamar(Cuenta::find($sup3['u']), 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 403], true));
$n0 = count(glob($store.'/admin_invitaciones/inv-*.json') ?: []);
$ver('B06', 'Contraseña incorrecta denegada (reautenticación): no se crea invitación', $deniega(fn () => $svc()->crear($op, ['operacion' => 'alta', 'email' => 'mala.clave@lab.invalid', 'password' => 'incorrecta']), 'reautenticacion') && count(glob($store.'/admin_invitaciones/inv-*.json') ?: []) === $n0);
$ver('B07', 'Autoinvitación denegada (la persona del operador)', $deniega(fn () => $svc()->crear($op, ['operacion' => 'alta', 'email' => 'nacional@lab.invalid', 'password' => $PWO]), 'autoinvitacion'));
$ver('B10', 'El superusuario NO adquiere privilegios técnicos (ni acceso a /admin ni administrador técnico) por tener la facultad de emisión', !AutorizacionAdmin::puedeAcceder($op) && !$op->esAdminTecnico() && in_array(arnes_llamar($op, 'GET', '/admin/usuarios')['estado'], [302, 403], true));

// -------- B08/B09 · revocaciones: la ausencia de administradores NO permite eludirlas
$rq = $peticion(Cuenta::find($sup2['u'])); $g0 = FacultadEmision::generacion($sup2['u']);
FacultadEmision::renunciar($rq, Cuenta::find($sup2['u']), $PWO); app()->forgetInstance(InvitacionesAdmin::class);
$ver('B08', 'Revocación expresa respetada: tras RENUNCIAR (o retiro), el superusuario queda denegado en panel y servicio y la generación avanza', !FacultadEmision::tiene(Cuenta::find($sup2['u'])) && FacultadEmision::origen(Cuenta::find($sup2['u'])) === 'retirada' && FacultadEmision::generacion($sup2['u']) === $g0 + 1 && $deniega(fn () => $svc()->crear(Cuenta::find($sup2['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => $PWO]), 'sin_facultad') && in_array(arnes_llamar(Cuenta::find($sup2['u']), 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 403], true));
// «reinicio» (nueva instancia de la aplicación) y ausencia de administrador facultado para restituir: la facultad por rol NO reaparece
$ceroAdmin = $admins() === 0; arnes_arrancar(); $ver('B09', 'Con CERO administradores técnicos: la AUSENCIA de un administrador que restituya no permite eludir la revocación: tras reiniciar la aplicación sigue denegado y no existe ruta para restituirse; el otro superusuario no se afecta', $ceroAdmin && !FacultadEmision::tiene(Cuenta::find($sup2['u'])) && FacultadEmision::origen(Cuenta::find($sup2['u'])) === 'retirada' && in_array(arnes_llamar(Cuenta::find($sup2['u']), 'POST', '/admin/emisores/'.$sup2['u'].'/otorgar', ['password' => $PWO])['estado'], [302, 403, 404, 405], true) && FacultadEmision::tiene(Cuenta::find(6)));
// -------- D09 · primera alta concurrente SIN administradores existentes
$nuevoCorreo(); $cs = []; $ls = []; foreach (['pa', 'pb', 'pc'] as $k) { $c = $svc()->crear($op, ['operacion' => 'alta', 'email' => "$k.rc4@lab.invalid", 'horas' => 24, 'password' => $PWO]); $cs[$k] = $c; $ls[$k] = $enlace(); }
$r = $ronda([['completar', ['datos' => $datos($ls['pa'], 'pa.rc4@lab.invalid', 'RCPA900101HDFRRN11', 'Primera-Pa#2026-pd')]], ['completar', ['datos' => $datos($ls['pb'], 'pb.rc4@lab.invalid', 'RCPB900101HDFRRN12', 'Primera-Pb#2026-pd')]], ['completar', ['datos' => $datos($ls['pc'], 'pc.rc4@lab.invalid', 'RCPC900101HDFRRN13', 'Primera-Pc#2026-pd')]]]); AutorizacionTecnica::olvidar();
$tec = array_map(fn ($k) => Cuenta::where('usua_nombre', "$k.rc4")->first()?->esAdminTecnico(), ['pa', 'pb', 'pc']);
$ver('D09a', 'Tres PRIMERAS altas concurrentes sin administradores existentes (3 conexiones PostgreSQL): las tres concluyen, cada una con su cuenta técnica efectiva y sin cruces', count(array_filter($r, fn ($x) => $x['ok'])) === 3 && $tec === [true, true, true] && $admins() === 3, json_encode($r));
$nuevoCorreo(); $c1 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'mismo.a@lab.invalid', 'horas' => 24, 'password' => $PWO]); $l1 = $enlace(); $c2 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'mismo.b@lab.invalid', 'horas' => 24, 'password' => $PWO]); $l2 = $enlace();
$r = $ronda([['completar', ['datos' => $datos($l1, 'mismo.a@lab.invalid', 'RCMM900101HDFRRN14', 'Mismo-A#2026-pd-aa')]], ['completar', ['datos' => $datos($l2, 'mismo.b@lab.invalid', 'RCMM900101HDFRRN14', 'Mismo-B#2026-pd-bb')]]]);
$ver('D09b', 'Dos invitaciones a correos distintos con la MISMA CURP concluidas a la vez: una sola persona y una sola cuenta (sin duplicar identidad)', count(array_filter($r, fn ($x) => $x['ok'])) === 1 && DB::table('persona')->where('pers_curp', 'RCMM900101HDFRRN14')->count() === 1, json_encode($r));
$nuevoCorreo(); $c3 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'unico@lab.invalid', 'horas' => 24, 'password' => $PWO]); $l3 = $enlace();
$r = $ronda([['completar', ['datos' => $datos($l3, 'unico@lab.invalid', 'RCUN900101HDFRRN15', 'Unico-1#2026-pd-aa')]], ['completar', ['datos' => $datos($l3, 'unico@lab.invalid', 'RCUN900101HDFRRN15', 'Unico-2#2026-pd-bb')]]]);
$ver('D01', 'Dos consumos simultáneos de la misma invitación: exactamente uno concluye', count(array_filter($r, fn ($x) => $x['ok'])) === 1 && DB::table('usuario')->join('persona', 'pers_id_persona', '=', 'usua_id_persona')->where('pers_curp', 'RCUN900101HDFRRN15')->count() === 1, json_encode($r));
$r = $ronda([['crear', ['op' => 6, 'datos' => ['operacion' => 'alta', 'email' => 'dos.emisiones@lab.invalid', 'horas' => 24]]], ['crear', ['op' => 6, 'datos' => ['operacion' => 'alta', 'email' => 'dos.emisiones@lab.invalid', 'horas' => 24]]]]);
$ver('D02', 'Dos invitaciones simultáneas para el mismo destinatario: se crea exactamente una', count(array_filter($r, fn ($x) => $x['ok'])) === 1, json_encode($r));

$sup4 = $persona('Sup4', 'superusuario', 'RCSD900101HDFRRN05', 'RCSD900101AB5', 'sup4.rc4@lab.invalid', 'sup4.rc4'); $okAntes = FacultadEmision::tiene(Cuenta::find($sup4['u'])); AutorizacionTecnica::revocar((int) $sup4['u'], 'prueba');
$ver('B08b', 'Revocación de la cuenta en admin_tecnico/revocaciones.json (mecanismo existente) deniega al superusuario aunque tenga el rol nacional', $okAntes && !FacultadEmision::tiene(Cuenta::find($sup4['u'])));
$ver('C10', 'Rehabilitar al superusuario NO reactiva enlaces anteriores (generaciones OBS-E01 conservadas en el escenario sin administradores)', (function () use ($persona, $svc, $PWO, $nuevoCorreo, $enlace, $peticion) { $s = $persona('Sup5', 'superusuario', 'RCSE900101HDFRRN06', 'RCSE900101AB6', 'sup5.rc4@lab.invalid', 'sup5.rc4'); $nuevoCorreo(); $c = $svc()->crear(Cuenta::find($s['u']), ['operacion' => 'alta', 'email' => 'viejo.enlace@lab.invalid', 'horas' => 24, 'password' => $PWO]); $l = $enlace();
    $v0 = $svc()->validarEnlace($l['id'], $l['token'])['valida']; $cu = app(App\Services\Admin\CuentasAdmin::class); $adm = Cuenta::where('usua_nombre', 'pa.rc4')->first(); $rq = $peticion($adm);
    $cu->desactivar($rq, $s['u']); $cu->activar($rq, $s['u'], 'NuevaClave#2026-pd'); return $v0 && !$svc()->validarEnlace($l['id'], $l['token'])['valida']; })());

// -------- D10 · integridad
$sin = true; $rf = new ReflectionMethod($svc(), 'leer'); $rf->setAccessible(true); foreach (glob($store.'/admin_invitaciones/inv-*.json') as $f) { try { $rf->invoke($svc(), basename($f, '.json')); } catch (Throwable) { $sin = false; } }
$ver('D10', 'Integridad: todas las invitaciones y el registro de emisores se leen con su MAC; los vínculos técnicos son los de las altas concluidas', $sin && FacultadEmision::registro() !== null && count(glob($store.'/admin_tecnico/cuenta_*.json')) === $admins());
printf("RESUMEN RC4-CERO-ADMIN: %d verificaciones, %d fallas\n", $total, $fallos); exit($fallos ? 1 : 0);
