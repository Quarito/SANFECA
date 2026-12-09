<?php
// ANFECA · Fase 17.1 · C01 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios *@lab.invalid) de la INICIALIZACIÓN del Admin técnico
// desde el navegador: identidad institucional autorizada en el despliegue + titularidad del correo + cierre persistente. Fixtures de laboratorio: filas de catálogo del
// perfil admin (cuando la prueba lo requiere) y cuentas f17in.*; se retiran al terminar. No toca producción.
use App\Models\Cuenta;
use App\Services\Admin\InicializacionAdmin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
const AUT = 'responsable.tecnico@lab.invalid';
$entorno = function (array $kv) { foreach ($kv as $k => $v) { $_ENV[$k] = $_SERVER[$k] = $v; } arnes_arrancar(); };
$token = fn (string $correo) => (function () use ($correo) { $m = new ReflectionMethod(InicializacionAdmin::class, 'emitir'); return $m->invoke(app(InicializacionAdmin::class), $correo); })();

if (($argv[1] ?? '') === 'hijo') {   // proceso concurrente: intenta completar con el mismo enlace
    $entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false']);
    $n = (int) $argv[4];
    $r = app(InicializacionAdmin::class)->completar($argv[2], $argv[3], ['nombre' => 'Hijo', 'apellido' => "Conc$n", 'curp' => 'FICC900101HDFRRN0'.$n, 'rfc' => 'FICC900101AB'.$n, 'password' => 'Concurrente#2026-Lab']);
    echo $r === null ? "ACTIVADA\n" : "RECHAZADA:$r\n";
    exit(0);
}
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-118s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$marca = fn () => rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_inicializacion/cierre.json';
$limpiar = function () use ($marca) {
    $u = DB::table('usuario')->where('usua_nombre', 'like', '%@lab.invalid')->where(fn ($q) => $q->where('usua_nombre', 'like', 'f17in.%')->orWhere('usua_nombre', AUT))->get(['usua_id_usuario', 'usua_id_persona']);
    $p = $u->pluck('usua_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    $r = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
    if ($r) { DB::table('rol_privilegio')->where('ropr_id_rol', $r)->delete(); DB::table('rol')->where('rol_id_rol', $r)->delete(); }
    DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete();
    @unlink($marca());
};
$catalogo = function () {   // fixture de LABORATORIO: lo que registraría la institución (o la activación autorizada)
    $rol = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol');
    foreach ([['admin_tecnico', 'lab'], ['admin_usuarios', 'lab']] as [$n, $d]) { $pr = DB::table('privilegio')->insertGetId(['priv_nombre' => $n, 'priv_descripcion' => $d], 'priv_id_privilegio'); DB::table('rol_privilegio')->insert(['ropr_id_rol' => $rol, 'ropr_id_privilegio' => $pr]); }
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
$sis = ['ANFECA_ADMIN_INICIAL_CORREO' => '', 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false'];
$entorno($sis); $limpiar();
foreach ([['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio'], ['persona', 'pers_id_persona'], ['usuario', 'usua_id_usuario'], ['comunicacion', 'comu_id_comunicacion']] as [$t, $c]) { try { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); } catch (\Throwable) {} }   // laboratorio: secuencias de la plantilla desalineadas (ver docs)
$conteos = fn () => ['rol' => DB::table('rol')->count(), 'privilegio' => DB::table('privilegio')->count(), 'rol_privilegio' => DB::table('rol_privilegio')->count(),
    'persona' => DB::table('persona')->count(), 'usuario' => DB::table('usuario')->count(), 'comunicacion' => DB::table('comunicacion')->count(), 'solicitud' => DB::table('solicitud')->count(), 'estado_solicitud' => DB::table('estado_solicitud')->count()];
$base = $conteos();

echo "== Sin identidad autorizada: la inicialización permanece cerrada\n";
$e = app(InicializacionAdmin::class)->estado();
$ver('F17I-01', 'Sin identidad autorizada en el despliegue la inicialización NO está disponible (no hay acceso oculto)', !$e['abierta'] && $e['motivo'] === 'identidad_no_autorizada_en_el_despliegue', json_encode($e));
$g = arnes_llamar(null, 'GET', '/activacion-admin'); $s1 = arnes_llamar(null, 'POST', '/activacion-admin/solicitar', ['email' => AUT]);
$ver('F17I-02', 'La pantalla informa «no disponible» y la solicitud recibe la misma respuesta pública (302 a «enviada») sin emitir nada', $g['estado'] === 200 && str_contains($g['cuerpo'], 'data-abierta="0"') && $s1['estado'] === 302 && str_contains((string) $s1['ubicacion'], '/activacion-admin/solicitud-recibida'), "GET={$g['estado']} POST={$s1['estado']}");

echo "== Identidad autorizada pero sin catálogo del perfil admin (no se modifican catálogos sin autorización)\n";
$entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false']);
$e = app(InicializacionAdmin::class)->estado(); $t = $token(AUT);
$r = app(InicializacionAdmin::class)->completar($t, AUT, $datos($t));
$ver('F17I-03', 'Sin filas de catálogo y sin autorización expresa la activación se NIEGA y no crea ni modifica nada', !$e['abierta'] && $e['motivo'] === 'catalogo_admin_no_registrado' && $r !== null && $conteos() === $base, json_encode($e).' → '.$r);

echo "== Catálogo registrado por la institución: identidad + titularidad del buzón\n";
$catalogo(); $entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false']);
$e = app(InicializacionAdmin::class)->estado();
$ver('F17I-04', 'Con identidad autorizada y catálogo registrado la activación está ABIERTA', $e['abierta'] && $e['catalogo'] && !$e['cerrada'], json_encode($e));
$otro = app(InicializacionAdmin::class); $t = $token(AUT);
$ver('F17I-05', 'La coincidencia de correo NO basta: un correo distinto al autorizado no obtiene enlace ni token válido (ni falsificando el token del autorizado)', !$otro->enlaceValido($t, 'otra.persona@lab.invalid') && !$otro->enlaceValido('x.y', AUT) && $otro->completar($t, 'otra.persona@lab.invalid', $datos($t, '1', ['email' => 'otra.persona@lab.invalid'])) === 'enlace_invalido' && $conteos() === array_merge($base, ['rol' => $base['rol'] + 1, 'privilegio' => $base['privilegio'] + 2, 'rol_privilegio' => $base['rol_privilegio'] + 2]));
// Correo real: se envía por el transporte «array» y el enlace lleva el token en el FRAGMENTO
config(['mail.default' => 'array']); app('mail.manager')->forgetMailers();
app(InicializacionAdmin::class)->solicitar('otra.persona@lab.invalid'); app(InicializacionAdmin::class)->solicitar(AUT);
app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$msgs = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
$cuerpo = $msgs->count() ? $msgs->last()->getOriginalMessage()->getBody()->bodyToString().$msgs->last()->getOriginalMessage()->getHtmlBody() : '';
preg_match('~activacion-admin/completar#t=([A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43})&(?:amp;)?e=([^"\s<&]+)~', $cuerpo, $mm);
$ver('F17I-06', 'Solo la identidad autorizada recibe el enlace (1 correo de 2 solicitudes); el token viaja en el FRAGMENTO (#t=…), no en la ruta ni en la consulta', $msgs->count() === 1 && !empty($mm) && !str_contains($cuerpo, 'completar?') , 'correos='.$msgs->count());
$tReal = $mm[1] ?? $t;
$h = arnes_llamar(null, 'GET', '/activacion-admin/completar');
$ver('F17I-07', 'La pantalla de activación no recibe ni contiene el token (el GET no lo lleva) y no se almacena en ningún sitio', $h['estado'] === 200 && !str_contains($h['cuerpo'], $tReal) && !str_contains($h['cuerpo'], substr($tReal, 0, 12)));
$v = fn ($tk, $em = AUT) => arnes_llamar(null, 'POST', '/activacion-admin/validar', ['token' => $tk, 'email' => $em]);
$j = fn ($r) => json_decode($r['cuerpo'], true)['valido'] ?? null;
$partes = explode('.', $tReal); $caducado = (function () { $exp = now()->subMinute()->getTimestamp(); $m = new ReflectionMethod(InicializacionAdmin::class, 'firma'); return rtrim(strtr(base64_encode((string) $exp), '+/', '-_'), '=').'.'.$m->invoke(app(InicializacionAdmin::class), $exp, AUT); })();
$ver('F17I-08', 'Validación del enlace: válido solo el auténtico; manipulado, caducado, de otro correo o vacío → inválido', $j($v($tReal)) === true && $j($v($partes[0].'.'.strrev($partes[1]))) === false && $j($v($caducado)) === false && $j($v($tReal, 'otra.persona@lab.invalid')) === false && $j($v('')) === false);

echo "== Activación desde el navegador y perfil resultante\n";
$mal = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($tReal, '1', ['password_confirmation' => 'Distinta#2026-Lab']));
$corta = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($tReal, '1', ['password' => 'corta', 'password_confirmation' => 'corta']));
$curpMala = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($tReal, '1', ['curp' => 'ABC']));
$ver('F17I-09', 'Contraseña distinta, corta o CURP inválida: se rechaza con mensajes de validación y no se crea nada', $mal['estado'] === 302 && $corta['estado'] === 302 && $curpMala['estado'] === 302 && DB::table('usuario')->where('usua_nombre', AUT)->doesntExist());
$act = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($tReal));
$cuenta = Cuenta::whereRaw('lower(usua_nombre)=?', [AUT])->first();
$ver('F17I-10', 'Con enlace válido la activación crea el perfil técnico: rol admin, estatus ACTIVO, persona activa, correo registrado; redirige a inicio de sesión', $act['estado'] === 302 && str_contains((string) $act['ubicacion'], '/login') && $cuenta?->esAdminTecnico() && $cuenta->cuentaHabilitada()
    && DB::table('comunicacion')->where('comu_id_persona', $cuenta->usua_id_persona)->whereRaw('lower(comu_valor)=?', [AUT])->exists(), 'estado='.$act['estado']);
$lg = arnes_llamar(null, 'POST', '/login', ['email' => AUT, 'password' => 'Activacion#2026-Lab']);
$cuenta = Cuenta::whereRaw('lower(usua_nombre)=?', [AUT])->first();
$us = arnes_llamar($cuenta, 'GET', '/admin/usuarios'); $co = arnes_llamar($cuenta, 'GET', '/coordinacion'); $so = arnes_llamar($cuenta, 'GET', '/solicitante/inicio');
$ver('F17I-11', 'El Admin recién activado inicia sesión y llega al módulo técnico; NO entra a Coordinación ni al flujo de solicitantes', $lg['estado'] === 302 && str_contains((string) $lg['ubicacion'], '/admin') && $us['estado'] === 200 && in_array($co['estado'], [302, 403, 404], true) && !str_contains((string) $co['ubicacion'], '/coordinacion/') && $so['estado'] !== 200, "login={$lg['ubicacion']} usuarios={$us['estado']} coord={$co['estado']} solic={$so['estado']}");
$despues = $conteos();
$ver('F17I-12', 'El Admin no tiene solicitudes y la activación solo escribió persona, usuario y comunicación (+1 cada una); sin solicitudes, estados ni catálogos', DB::table('solicitud')->where('soli_id_persona', $cuenta->usua_id_persona)->doesntExist() && $despues['persona'] === $base['persona'] + 1 && $despues['usuario'] === $base['usuario'] + 1
    && $despues['comunicacion'] === $base['comunicacion'] + 1 && $despues['solicitud'] === $base['solicitud'] && $despues['estado_solicitud'] === $base['estado_solicitud'], json_encode($despues));

echo "== Cierre persistente\n";
$e = app(InicializacionAdmin::class)->estado(); $ya = arnes_llamar(null, 'POST', '/activacion-admin/completar', $datos($tReal, '2'));
$ver('F17I-13', 'Uso único: el mismo enlace ya no sirve (validación falsa, activación rechazada) y la inicialización queda CERRADA con marca privada', $e['cerrada'] && !$e['abierta'] && $j($v($tReal)) === false && $ya['estado'] === 302 && DB::table('usuario')->where('usua_nombre', AUT)->count() === 1 && is_file($marca()), 'marca='.(is_file($marca()) ? 'sí' : 'no'));
DB::table('usuario')->where('usua_nombre', AUT)->update(['usua_estatus' => 'INACTIVO']); $e1 = app(InicializacionAdmin::class)->estado();
@unlink($marca()); $e2 = app(InicializacionAdmin::class)->estado();
$ver('F17I-14', 'NO se reabre porque no exista un Admin activo: con el Admin INACTIVO sigue cerrada; sin marca privada sigue cerrada (cuenta admin existente)', $e1['cerrada'] && !$e1['abierta'] && $e2['cerrada'] && !$e2['abierta'], json_encode([$e1['motivo'], $e2['motivo']]));
$u = DB::table('usuario')->where('usua_nombre', AUT)->first(); file_put_contents($marca(), '{}');
DB::table('usuario')->where('usua_nombre', AUT)->delete(); DB::table('comunicacion')->where('comu_id_persona', $u->usua_id_persona)->delete(); DB::table('persona')->where('pers_id_persona', $u->usua_id_persona)->delete(); $e3 = app(InicializacionAdmin::class)->estado();
$ver('F17I-15', 'Sin ninguna cuenta admin pero con la marca privada presente (cierre persistente) la inicialización continúa cerrada', $e3['cerrada'] && !$e3['abierta']);
$tNuevo = $token(AUT);
$ver('F17I-16', 'Un token firmado con la identidad autorizada tampoco activa una inicialización cerrada', app(InicializacionAdmin::class)->completar($tNuevo, AUT, $datos($tNuevo, '3')) !== null && DB::table('usuario')->where('usua_nombre', AUT)->doesntExist());

echo "== Reutilización de cuentas (solo cuando corresponde)\n";
$caso = function (string $id, string $nombre, callable $prepara, bool $espera) use ($limpiar, $catalogo, $entorno, $token, $datos, $ver) {
    $limpiar(); $catalogo(); $entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false']); $prepara();
    $t = $token(AUT); $r = app(InicializacionAdmin::class)->completar($t, AUT, $datos($t, '4', ['curp' => 'FIRU900101HDFRRN04', 'rfc' => 'FIRU900101AB4']));
    $c = Cuenta::whereRaw('lower(usua_nombre)=?', [AUT])->first();
    $ver($id, $nombre, $espera ? ($r === null && $c?->esAdminTecnico() && DB::table('persona')->where('pers_curp', 'FIRU900101HDFRRN04')->count() === 1) : ($r !== null && !$c?->esAdminTecnico()), 'resultado='.($r ?? 'activada').' rol='.($c?->rol ?? '—'));
};
$caso('F17I-17', 'Cuenta de solicitante SIN solicitudes y con la misma CURP: se reutiliza (una sola persona; pasa a admin)', fn () => $cuentaSol(AUT, 'FIRU900101HDFRRN04', 'FIRU900101AB4'), true);
$caso('F17I-18', 'Cuenta de solicitante CON solicitudes: no se convierte (el Admin nunca tiene trámites académicos)', fn () => $cuentaSol(AUT, 'FIRU900101HDFRRN04', 'FIRU900101AB4', true), false);
$caso('F17I-19', 'Cuenta de solicitante con CURP distinta a la declarada: no se convierte', fn () => $cuentaSol(AUT, 'FIRX900101HDFRRN09', 'FIRX900101AB9'), false);
$caso('F17I-20', 'Cuenta de otro perfil (coordinador): no se convierte', fn () => $cuentaSol(AUT, 'FIRU900101HDFRRN04', 'FIRU900101AB4', false, 'coordinador'), false);
$caso('F17I-21', 'CURP o RFC ya registrados en otra persona: se rechaza sin crear duplicados', fn () => $cuentaSol('f17in.otro@lab.invalid', 'FIRU900101HDFRRN04', 'FIRU900101AB4'), false);

echo "== Concurrencia: cuatro procesos con el mismo enlace\n";
$limpiar(); $catalogo(); $entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false']);
$tc = $token(AUT); $pp = [];
foreach (range(1, 4) as $n) { $pp[$n] = proc_open([PHP_BINARY, __FILE__, 'hijo', $tc, AUT, (string) $n], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n], getcwd(), array_merge(getenv(), ['ANFECA_ADMIN_INICIAL_CORREO' => AUT])); }
$sal = []; foreach ($pp as $n => $proc) { $sal[$n] = trim(stream_get_contents($pipes[$n][1])); proc_close($proc); }
$act = count(array_filter($sal, fn ($s) => $s === 'ACTIVADA'));
$ver('F17I-22', 'Cuatro activaciones simultáneas con el mismo enlace: exactamente UNA se activa y queda una sola cuenta admin', $act === 1 && DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'admin')->count() === 1, json_encode(array_values($sal)));

echo "== Catálogo: solo con autorización expresa y exactamente cinco filas\n";
$limpiar(); $entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'true']); $b = $conteos();
$e = app(InicializacionAdmin::class)->estado(); $t = $token(AUT); $r = app(InicializacionAdmin::class)->completar($t, AUT, $datos($t, '5')); $a = $conteos();
$ver('F17I-23', 'Con ANFECA_ADMIN_INICIAL_CATALOGO=true la activación registra EXACTAMENTE 5 filas de catálogo (1 rol, 2 privilegios, 2 asignaciones) y la cuenta', $e['abierta'] && $r === null && $a['rol'] === $b['rol'] + 1 && $a['privilegio'] === $b['privilegio'] + 2 && $a['rol_privilegio'] === $b['rol_privilegio'] + 2
    && $a['persona'] === $b['persona'] + 1 && $a['solicitud'] === $b['solicitud'] && Cuenta::whereRaw('lower(usua_nombre)=?', [AUT])->first()?->esAdminTecnico(), json_encode($a));
$rolAdmin = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
$privs = DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->where('rp.ropr_id_rol', $rolAdmin)->pluck('p.priv_nombre')->sort()->values()->all();
$ver('F17I-24', 'El rol admin queda solo con admin_tecnico y admin_usuarios: sin privilegios académicos', $privs === ['admin_tecnico', 'admin_usuarios'], json_encode($privs));

echo "== Correo simulado en producción y estado sin secretos\n";
$limpiar(); $catalogo(); $entorno(['ANFECA_ADMIN_INICIAL_CORREO' => AUT, 'ANFECA_ADMIN_INICIAL_CATALOGO' => 'false']);
app()->detectEnvironment(fn () => 'production'); config(['mail.default' => 'log']); $ep = app(InicializacionAdmin::class)->estado();
app()->detectEnvironment(fn () => 'testing'); config(['mail.default' => 'array']);
$ver('F17I-25', 'En producción con el transporte de correo simulado (log) la activación NO se abre (el enlace quedaría en un archivo)', !$ep['abierta'] && $ep['motivo'] === 'correo_simulado_en_produccion' && !$ep['correo_real'], json_encode($ep));
$cod = Artisan::call('anfeca:admin-estado'); $sal = Artisan::output();
$ver('F17I-26', 'anfeca:admin-estado (solo lectura) informa el estado sin imprimir el correo autorizado ni secretos', $cod === 0 && !str_contains($sal, AUT) && str_contains($sal, 'ESTADO: ABIERTA'), trim(explode("\n", trim($sal))[count(explode("\n", trim($sal))) - 1]));

$limpiar();
$ver('F17I-27', 'Limpieza: el laboratorio queda como al inicio (sin cuentas ni catálogo de fixtures)', $conteos() === $base, json_encode($conteos()));
echo "\nRESUMEN F17-INICIALIZACION: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
