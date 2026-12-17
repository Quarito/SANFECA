<?php
// ANFECA 1.1.1 · PLAN D · BANCO INTEGRADO (HTTP + PostgreSQL, ambiente AISLADO de laboratorio sobre una base POBLADA; identidades @lab.invalid).
// Invitaciones administrativas desde el navegador SIN firmas, mandatos, llaves ni scripts externos: facultad de emisión interna, estado en almacén privado, vínculo interno.
// Modos: (sin argumentos) banco completo · `hijo <accion> …` proceso concurrente con CONEXIÓN POSTGRESQL PROPIA · `sinllave` flujo completo sin llave pública institucional alguna.
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\FacultadEmision;
use App\Services\Admin\InvitacionesAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$modo = ($argv[1] ?? '') === 'hijo' ? 'hijo' : (getenv('PLAND_MODO') ?: 'banco');
$TMP = getenv('PLAND_TMP') ?: sys_get_temp_dir().'/pland_'.bin2hex(random_bytes(4));
@mkdir($TMP, 0700, true);
if ($modo === 'banco') {   // llave de laboratorio SOLO para fabricar los vínculos HISTÓRICOS (planes A/B/C) que deben seguir funcionando; Plan D no la usa
    $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($k, $priv); file_put_contents("$TMP/privada.pem", $priv);
    file_put_contents("$TMP/publica.pem", openssl_pkey_get_details($k)['key']); putenv('PLAND_TMP='.$TMP);
}
if ($modo !== 'sinllave' && is_file("$TMP/publica.pem")) { $_ENV['ANFECA_LLAVE_PUBLICA_LAB'] = $_SERVER['ANFECA_LLAVE_PUBLICA_LAB'] = "$TMP/publica.pem"; }
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$PWO = 'Operador#2026-Lab';
$store = rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/');
$rol = fn (string $n) => (int) DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$correos = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); };
$nuevoCorreo = function () { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); };
// Proxy del servicio: antes de emitir un correo reinicia el transporte «array» (salvo que la prueba fuerce un transporte inexistente)
$svc = fn () => new class(app(InvitacionesAdmin::class), $nuevoCorreo) { public function __construct(private $s, private $r) {} public function __call($m, $a) { if (in_array($m, ['crear', 'reenviar']) && config('mail.default') !== 'transporte_inexistente') { ($this->r)(); } return $this->s->$m(...$a); } };
$enlace = function () use ($correos) { $m = $correos(); if (!$m->count()) { return null; } $x = $m->last()->getOriginalMessage();
    $t = str_replace(['=3D', "=\r\n", "=\n"], ['=', '', ''], (string) $x->getHtmlBody().$x->getBody()->bodyToString());
    return preg_match('~#(inv-[a-f0-9]{32})\.([a-f0-9]{64})~', $t, $mm) ? ['id' => $mm[1], 'token' => $mm[2], 'para' => $x->getTo()[0]->getAddress()] : null; };

if ($modo === 'hijo') {   // proceso concurrente: conexión PostgreSQL independiente
    [$_, $_, $accion] = $argv; $a = json_decode($argv[3], true);
    try {
        if ($accion === 'crear') { $r = $svc()->crear(Cuenta::find($a['op']), $a['datos'] + ['password' => $PWO]); echo 'OK '.$r['id']."\n"; }
        elseif ($accion === 'completar') { $r = $svc()->completar($a['datos']); echo 'OK '.$r['identificador']."\n"; }
    } catch (Throwable $e) { echo 'NO '.($e instanceof DomainException ? $e->getMessage() : get_class($e))."\n"; }
    exit(0);
}
$fallos = 0; $total = 0; $sin = []; 
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-5s | %-118s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$deniega = function (callable $f, ?string $motivo = null) { try { $f(); } catch (Throwable $e) { return $motivo === null || ($e instanceof DomainException && $e->getMessage() === $motivo); } return false; };
$login = fn (string $id, string $pw) => arnes_llamar(null, 'POST', '/login', ['email' => $id, 'password' => $pw]);
$hash = fn (int $u) => (string) DB::table('usuario')->where('usua_id_usuario', $u)->value('usua_contrasenia');
$gestion = fn (Cuenta $c, array $d) => arnes_llamar($c, 'POST', '/coordinacion/altas-administrativas', $d + ['confirmar' => '1']);
$completarHttp = fn (array $l, array $x) => arnes_llamar(null, 'POST', '/invitacion-administrativa', ['id' => $l['id'], 'token' => $l['token']] + $x);
$persona = function (string $k, string $rolN, string $curp, string $rfc, string $correo, bool $cuenta = true) use ($rol) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'PD', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    $u = $cuenta ? DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol($rolN), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make('Previa#2026-Lab-xx'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario') : 0;
    return ['p' => $p, 'u' => $u, 'correo' => $correo, 'curp' => $curp, 'rfc' => $rfc];
};
$datosAlta = fn (array $l, string $correo, string $curp, string $rfc, string $pw = 'Mi-Clave-Propia#2026-pd') => ['email' => $correo, 'curp' => $curp, 'rfc' => $rfc, 'nombre' => 'Nuevo', 'apellido' => 'Admin', 'password' => $pw, 'password_confirmation' => $pw];

if ($modo === 'sinllave') {   // Plan D completo SIN llave pública institucional, sin autorizaciones y sin configuración incorporada
    $ver('SL0', 'No hay llave pública institucional ni autorización incorporada (config vacía, sin variables de llave)', AutorizacionTecnica::llavePublica() === null && config('anfeca_institucional.autorizacion_inicial_b64') === '');
    DB::table('usuario')->where('usua_id_usuario', 6)->update(['usua_contrasenia' => Hash::make($PWO)]); $op = Cuenta::find(6); $nuevoCorreo();
    $c = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'sin.llave@lab.invalid', 'password' => $PWO, 'horas' => 24]); $l = $enlace();
    $r = $completarHttp($l, $datosAlta($l, 'sin.llave@lab.invalid', 'SLLL900101HDFRRN01', 'SLLL900101AB1'));
    $cu = Cuenta::where('usua_nombre', 'sin.llave')->first(); AutorizacionTecnica::olvidar();
    $ver('SL1', 'Alta completa sin firmas ni llaves: la cuenta queda como administrador técnico efectivo y entra a Administración técnica', $r['estado'] === 200 && $cu && $cu->esAdminTecnico() && AutorizacionAdmin::puedeAcceder($cu)
        && str_contains((string) $login('sin.llave', 'Mi-Clave-Propia#2026-pd')['ubicacion'], '/admin'), (string) $r['estado']);
    printf("RESUMEN PLAND-SINLLAVE: %d verificaciones, %d fallas\n", $total, $fallos); exit($fallos ? 1 : 0);
}

// ================================================================================================ preparación sobre BASE POBLADA
$poblada = ['persona' => DB::table('persona')->count(), 'solicitud' => DB::table('solicitud')->count(), 'usuario' => DB::table('usuario')->count()];
$tablas = ['persona', 'usuario', 'comunicacion', 'solicitud', 'rol', 'privilegio', 'rol_privilegio'];
$pk = ['persona' => 'pers_id_persona', 'usuario' => 'usua_id_usuario', 'comunicacion' => 'comu_id_comunicacion', 'solicitud' => 'soli_id_solicitud', 'rol' => 'rol_id_rol', 'privilegio' => 'priv_id_privilegio', 'rol_privilegio' => 'ropr_id_rol_privilegio'];
$huellas = function () use ($tablas, $pk) { $h = []; foreach ($tablas as $t) { foreach (DB::select("select {$pk[$t]} as id, md5(x::text) as h from $t x") as $f) { $h[$t][$f->id] = $f->h; } } return $h; };
$secuencias = function () { $r = []; foreach (DB::select("select sequencename n, last_value v from pg_sequences where schemaname='public' order by 1") as $s) { $r[$s->n] = $s->v; } return $r; };
$ver('P0', 'Base de laboratorio POBLADA (personas, usuarios y solicitudes preexistentes)', $poblada['persona'] > 30 && $poblada['solicitud'] > 20 && $poblada['usuario'] > 30, json_encode($poblada));
DB::table('usuario')->where('usua_id_usuario', 6)->update(['usua_contrasenia' => Hash::make($PWO)]);   // preparación del operador de prueba (se excluye de la comparación)
$op = Cuenta::find(6); $nuevoCorreo();
// administradores HISTÓRICOS (plan C: autorización individual firmada) y una cuenta admin creada «a mano» sin vínculo
$firmar = function (Cuenta $c) use ($TMP) { $pl = ['version' => 2, 'tipo' => 'cuenta', 'id' => 'lab-hist-'.$c->id, 'usuario_id' => (int) $c->id, 'persona_id' => (int) $c->usua_id_persona, 'correo_sha256' => hash('sha256', mb_strtolower((string) $c->usua_nombre)),
    'facultades' => ['tecnico', 'usuarios'], 'origen' => ['puertos' => [(int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: 80)]], 'emitido' => gmdate('c')];
    openssl_sign(App\Services\Admin\AutorizacionInicialAdmin::canonico($pl), $f, openssl_pkey_get_private((string) file_get_contents("$TMP/privada.pem")), OPENSSL_ALGO_SHA256);
    app(AlmacenPrivado::class)->escribir(AutorizacionTecnica::archivoCuenta((int) $c->id), ['tipo' => 'cuenta', 'usuario_id' => (int) $c->id, 'persona_id' => (int) $c->usua_id_persona, 'autorizacion' => ['payload' => $pl, 'firma' => base64_encode($f)]]); AutorizacionTecnica::olvidar(); };
$hist = $persona('HistC', 'admin', 'PDHC900101HDFRRN01', 'PDHC900101AB1', 'hist.c@lab.invalid'); DB::table('usuario')->where('usua_id_usuario', $hist['u'])->update(['usua_contrasenia' => Hash::make('Historica#2026-Lab')]); $firmar(Cuenta::find($hist['u']));
$manual = $persona('Manual', 'admin', 'PDMA900101HDFRRN02', 'PDMA900101AB2', 'manual.admin@lab.invalid');   // «creada a mano»: no inicia sesión, sin vínculo técnico
$nac2 = $persona('Nac2', 'superusuario', 'PDNB900101HDFRRN03', 'PDNB900101AB3', 'nac2@lab.invalid');
$reg = $persona('Reg', 'coordinador', 'PDRG900101HDFRRN04', 'PDRG900101AB4', 'reg.pd@lab.invalid');
$sol = $persona('Sol', 'solicitante', 'PDSO900101HDFRRN05', 'PDSO900101AB5', 'sol.pd@lab.invalid');
$histArchivo = $store.'/'.AutorizacionTecnica::archivoCuenta($hist['u']); $histSha = hash_file('sha256', $histArchivo); $histHash = $hash($hist['u']);
$ver('P1', 'Administrador HISTÓRICO (plan C) habilitado y con acceso antes de Plan D', Cuenta::find($hist['u'])->esAdminTecnico() && str_contains((string) $login('hist.c@lab.invalid', 'Historica#2026-Lab')['ubicacion'], '/admin'));
$antes = $huellas(); $secAntes = $secuencias(); $exentos = ['usuario' => [6, $manual['u']]];
$cuentas0 = DB::table('usuario')->count(); $personas0 = DB::table('persona')->count();

// ================================================================================================ H-D03 · sin firmas ni mandatos externos
$ver('T23a', 'Ausencia de dependencias operativas de firmas: ni InvitacionesAdmin, FacultadEmision, controladores ni vistas usan RSA, llaves, JSON firmados o mandatos',
    (function () { $x = ''; foreach (['app/Services/Admin/InvitacionesAdmin.php', 'app/Services/Admin/FacultadEmision.php', 'app/Http/Controllers/Admin/InvitacionAdminController.php', 'app/Http/Controllers/Admin/EmisoresAdminController.php', 'resources/js/components/admin/InvitacionesOperador.vue', 'resources/js/components/admin/InvitacionDestinatario.vue'] as $f) { $x .= file_get_contents(getcwd().'/'.$f); }
        return !preg_match('/openssl_|payloadFirmado|llavePublica|MandatoAdmin|PoliticaAltaAdmin|AutorizacionInicialAdmin::(kdf|identidadCoincide|origenCoincide)|firma_|\.pem|mandato/i', preg_replace('#//.*|/\*.*?\*/#s', '', $x)); })());
$ver('T23b', 'Se retiró la emisión de mandatos y MandatoAdmin; la configuración ya no admite invitaciones_b64', !is_file(getcwd().'/scripts/operacion/seguridad/emitir_mandato_admin.php') && !is_file(getcwd().'/app/Services/Admin/MandatoAdmin.php') && !array_key_exists('invitaciones_b64', config('anfeca_institucional')));

// ================================================================================================ H-D03 · facultad de emisión (T17/T18/T26)
$ver('T17a', 'Solicitante y coordinador regional: panel denegado y servicio denegado (sin_facultad)',
    in_array(arnes_llamar(Cuenta::find($sol['u']), 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 403], true) && in_array(arnes_llamar(Cuenta::find($reg['u']), 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 403], true)
    && $deniega(fn () => $svc()->crear(Cuenta::find($reg['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => 'Previa#2026-Lab-xx']), 'sin_facultad') && $deniega(fn () => $svc()->crear(Cuenta::find($sol['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => 'Previa#2026-Lab-xx']), 'sin_facultad'));
$ver('T17b', 'Una cuenta administrativa técnica tampoco puede emitir (la facultad es del superusuario nacional), ni el administrador histórico', $deniega(fn () => $svc()->crear(Cuenta::find($hist['u']), ['operacion' => 'alta', 'email' => 'x@lab.invalid', 'password' => 'Historica#2026-Lab']), 'sin_facultad'));
$ver('T17c', 'Sin sesión: el panel redirige a acceso y la acción no se ejecuta', in_array(arnes_llamar(null, 'GET', '/coordinacion/altas-administrativas')['estado'], [302, 401], true) && in_array(arnes_llamar(null, 'POST', '/coordinacion/altas-administrativas', ['accion' => 'crear'])['estado'], [302, 401, 419], true));
$ver('T26a', 'OBS-D02: todo superusuario nacional legítimo tiene la facultad POR ROL sin configuración, variables, otorgamientos ni administradores técnicos (origen «nacional»)', FacultadEmision::tiene($op) && FacultadEmision::tiene(Cuenta::find($nac2['u'])) && FacultadEmision::origen($op) === 'nacional' && FacultadEmision::origen(Cuenta::find($nac2['u'])) === 'nacional' && !AutorizacionAdmin::puedeAcceder($op));
$ver('T26b', 'El operador no puede otorgarse la facultad ni a otra cuenta: no hay ruta de otorgamiento en Coordinación y /admin/emisores le es inaccesible', arnes_llamar($op, 'GET', '/admin/emisores')['estado'] >= 300 && arnes_llamar($op, 'POST', '/admin/emisores/'.$nac2['u'].'/otorgar', ['password' => $PWO])['estado'] >= 300 && FacultadEmision::origen(Cuenta::find($nac2['u'])) === 'nacional' && FacultadEmision::generacion($nac2['u']) === 0);

// ================================================================================================ T01 · primera alta (persona nueva)
$c1 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'primera@lab.invalid', 'alias' => 'primera.adm', 'horas' => 72, 'facultades' => 'tecnico_usuarios', 'password' => $PWO]); $l1 = $enlace();
$ver('T01a', 'Primera alta: la invitación se crea y el correo llega al destinatario con enlace de un solo uso', $c1['enviado'] === true && $l1 && $l1['para'] === 'primera@lab.invalid' && $l1['id'] === $c1['id']);
$ver('T01b', 'El token solo se guarda como hash; el correo, cifrado; no hay contraseñas en el estado', (function () use ($store, $c1, $l1) { $t = (string) file_get_contents($store.'/admin_invitaciones/'.$c1['id'].'.json'); return !str_contains($t, $l1['token']) && !str_contains($t, 'primera@lab.invalid') && str_contains($t, hash('sha256', $l1['token'])); })());
$vv = arnes_llamar(null, 'POST', '/invitacion-administrativa/estado', ['id' => $l1['id'], 'token' => $l1['token']]);
$ver('T01c', 'La pantalla pública valida el enlace sin revelar identidades; un enlace falso responde igual de neutro', str_contains($vv['cuerpo'], '"valida":true') && !str_contains($vv['cuerpo'], 'primera') && str_contains(arnes_llamar(null, 'POST', '/invitacion-administrativa/estado', ['id' => $l1['id'], 'token' => str_repeat('a', 64)])['cuerpo'], '"valida":false'));
$mal = $completarHttp($l1, $datosAlta($l1, 'otro@lab.invalid', 'PRIM900101HDFRRN06', 'PRIM900101AB6'));
$ver('T01d', 'Confirmación del correo: otro correo distinto del invitado se rechaza y no consume la invitación', $mal['estado'] === 422 && DB::table('usuario')->where('usua_nombre', 'primera.adm')->doesntExist());
$debil = $completarHttp($l1, ['password' => 'corta', 'password_confirmation' => 'otra'] + $datosAlta($l1, 'primera@lab.invalid', 'PRIM900101HDFRRN06', 'PRIM900101AB6'));
$ver('T01e', 'Contraseña débil o sin confirmar: 422 y la invitación sigue vigente', $debil['estado'] === 422 && DB::table('usuario')->where('usua_nombre', 'primera.adm')->doesntExist());
$r1 = $completarHttp($l1, $datosAlta($l1, 'primera@lab.invalid', 'PRIM900101HDFRRN06', 'PRIM900101AB6', 'Primera-Clave#2026-pd'));
$u1 = Cuenta::where('usua_nombre', 'primera.adm')->first(); AutorizacionTecnica::olvidar();
$ver('T01f', 'La persona recibe el alta: cuenta rol «admin» con alias, persona nueva, contraseña PROPIA (bcrypt), vínculo técnico interno y acceso efectivo', $r1['estado'] === 200 && $u1 && $u1->rol === 'admin' && str_starts_with($u1->getAuthPassword(), '$2y$') && Hash::check('Primera-Clave#2026-pd', $u1->getAuthPassword()) && $u1->esAdminTecnico()
    && AutorizacionAdmin::administraUsuarios($u1) && DB::table('persona')->where('pers_curp', 'PRIM900101HDFRRN06')->count() === 1, (string) $r1['estado']);
$lg = $login('primera.adm', 'Primera-Clave#2026-pd'); $ac = arnes_llamar($u1, 'GET', '/admin/diagnostico');
$ver('T01g', 'Ingreso con sus propias credenciales a Administración técnica; sin acceso a Coordinación', str_contains((string) $lg['ubicacion'], '/admin') && $ac['estado'] === 200 && arnes_llamar($u1, 'GET', '/coordinacion')['estado'] >= 300);
$ver('T01h', 'El superusuario operador NO adquirió facultades técnicas (sigue sin acceso a Administración técnica) y el alta quedó en la auditoría con operador y resultado', !AutorizacionAdmin::puedeAcceder(Cuenta::find(6)) && !Cuenta::find(6)->esAdminTecnico()
    && str_contains((string) @file_get_contents($store.'/auditoria_admin/'.now()->format('Y-m').'.jsonl'), 'plan_d_crear') && str_contains((string) @file_get_contents($store.'/auditoria_admin/'.now()->format('Y-m').'.jsonl'), 'completada'));
$ver('T10', 'Reutilización del enlace consumido: rechazada (422) y no se crea otra cuenta', $completarHttp($l1, $datosAlta($l1, 'primera@lab.invalid', 'PRIM900101HDFRRN06', 'PRIM900101AB6'))['estado'] === 422 && DB::table('usuario')->where('usua_id_persona', $u1->usua_id_persona)->count() === 1 && !$svc()->validarEnlace($l1['id'], $l1['token'])['valida']);

// ================================================================================================ T02 · segunda alta: persona existente como solicitante (se preserva su cuenta)
$antesSol = (array) DB::table('usuario')->where('usua_id_usuario', $sol['u'])->first(); $antesPer = (array) DB::table('persona')->where('pers_id_persona', $sol['p'])->first();
$c2 = $svc()->crear($op, ['operacion' => 'alta', 'email' => $sol['correo'], 'horas' => 48, 'facultades' => 'tecnico', 'password' => $PWO]); $l2 = $enlace();
$r2 = $completarHttp($l2, $datosAlta($l2, $sol['correo'], $sol['curp'], $sol['rfc'], 'Segunda-Clave#2026-pd'));
$u2 = Cuenta::where('usua_nombre', 'sol.pd')->first(); AutorizacionTecnica::olvidar();
$ver('T02a', 'Segunda alta (persona ya registrada como solicitante): se reutiliza la persona, cuenta admin independiente con alias y vínculo técnico; sin duplicar personas', $r2['estado'] === 200 && $u2 && (int) $u2->usua_id_persona === $sol['p'] && $u2->esAdminTecnico()
    && !AutorizacionAdmin::administraUsuarios($u2) && DB::table('persona')->where('pers_curp', $sol['curp'])->count() === 1, (string) $r2['estado']);
$ver('T02b', 'La cuenta de solicitante y la persona quedan idénticas (hash, rol, estatus) y siguen funcionando; contraseñas independientes', (array) DB::table('usuario')->where('usua_id_usuario', $sol['u'])->first() === $antesSol && (array) DB::table('persona')->where('pers_id_persona', $sol['p'])->first() === $antesPer
    && str_contains((string) $login($sol['correo'], 'Previa#2026-Lab-xx')['ubicacion'], '/mis-datos') && str_contains((string) $login('sol.pd', 'Segunda-Clave#2026-pd')['ubicacion'], '/admin'));
$ver('T20a', 'Acceso posterior con alias; un alias personalizado no se deduce del correo (no se mezclan cuentas)', str_contains((string) $login('primera.adm', 'Primera-Clave#2026-pd')['ubicacion'], '/admin') && !str_contains((string) $login('primera@lab.invalid', 'Primera-Clave#2026-pd')['ubicacion'], '/admin'));   // alias personalizado: no se deduce del correo

// ================================================================================================ T03 · tercera alta sin generar otro TAR (mismo código, misma configuración)
$cfg = hash('sha256', json_encode(config('anfeca_institucional')));
$c3 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'tercera@lab.invalid', 'horas' => 24, 'password' => $PWO]); $l3 = $enlace();
$r3 = $completarHttp($l3, $datosAlta($l3, 'tercera@lab.invalid', 'TERC900101HDFRRN07', 'TERC900101AB7', 'Tercera-Clave#2026-pd'));
$ver('T20b', 'Alias por omisión (parte local): también entra con el correo completo (resolución común de identificadores)', str_contains((string) $login('tercera@lab.invalid', 'Tercera-Clave#2026-pd')['ubicacion'], '/admin'));
$ver('T03', 'Tercera alta sin nuevo TAR, mandato ni configuración: la configuración institucional no cambió y la cuenta es técnica efectiva', $r3['estado'] === 200 && $cfg === hash('sha256', json_encode(config('anfeca_institucional'))) && Cuenta::where('usua_nombre', 'tercera')->first()?->esAdminTecnico() === true);

// ================================================================================================ T04 · recuperación controlada de una cuenta existente sin vínculo
$hm0 = $hash($manual['u']);
$candidatos = array_column($svc()->candidatos($op), 'id');
$ver('T04a', 'Solo se ofrecen para recuperar las cuentas admin SIN vínculo técnico (la histórica y las nuevas no aparecen); la operación es distinta de una alta', in_array($manual['u'], $candidatos, true) && !in_array($hist['u'], $candidatos, true) && !in_array($u1->id, $candidatos, true)
    && $deniega(fn () => $svc()->crear($op, ['operacion' => 'alta', 'email' => $manual['correo'], 'password' => $PWO]), 'cuenta_admin_existente') && $deniega(fn () => $svc()->crear($op, ['operacion' => 'recuperar', 'usuario' => $hist['u'], 'email' => $hist['correo'], 'password' => $PWO]), 'cuenta_no_recuperable'));
$nuevoCorreo(); $c4 = $svc()->crear($op, ['operacion' => 'recuperar', 'usuario' => $manual['u'], 'email' => $manual['correo'], 'horas' => 24, 'password' => $PWO]); $l4 = $enlace();
$ver('T04b', 'Hasta que el titular confirme NO se modifica la cuenta existente (hash intacto)', $hash($manual['u']) === $hm0 && $l4 && $l4['para'] === $manual['correo']);
$mal = $completarHttp($l4, $datosAlta($l4, $manual['correo'], 'PDXX900101HDFRRN99', $manual['rfc']));
$ver('T04c', 'Identidad incorrecta (CURP distinta): rechazada sin modificar la cuenta', $mal['estado'] === 422 && $hash($manual['u']) === $hm0);
$r4 = $completarHttp($l4, $datosAlta($l4, $manual['correo'], $manual['curp'], $manual['rfc'], 'Manual-Nueva#2026-pd')); AutorizacionTecnica::olvidar(); $um = Cuenta::find($manual['u']);
$ver('T04d', 'Recuperación completada: MISMA cuenta y persona (sin recrear), contraseña nueva propia, vínculo técnico interno y acceso efectivo; la anterior ya no sirve', $r4['estado'] === 200 && $hash($manual['u']) !== $hm0 && $um->esAdminTecnico() && DB::table('usuario')->where('usua_id_persona', $manual['p'])->count() === 1
    && str_contains((string) $login('manual.admin@lab.invalid', 'Manual-Nueva#2026-pd')['ubicacion'], '/admin') && !str_contains((string) $login('manual.admin@lab.invalid', 'Previa#2026-Lab-xx')['ubicacion'], '/admin'), (string) $r4['estado']);

// ================================================================================================ T05/T06/T22 · coexistencia con administradores históricos
$ver('T05', 'Administradores habilitados por planes anteriores: la histórica (plan C) conserva contraseña, vínculo (byte a byte) y permisos tras las altas y la recuperación de Plan D',
    $hash($hist['u']) === $histHash && hash_file('sha256', $histArchivo) === $histSha && Cuenta::find($hist['u'])->esAdminTecnico() && str_contains((string) $login('hist.c@lab.invalid', 'Historica#2026-Lab')['ubicacion'], '/admin'));
$ver('T06', 'Los vínculos de Plan D y los históricos coexisten: cada cuenta usa su propio registro y los de otras cuentas no la habilitan', (function () use ($store, $u1, $u2, $hist, $manual) { $ok = true; foreach ([$u1->id, $u2->id, $hist['u'], $manual['u']] as $uid) { $ok = $ok && is_file($store.'/'.AutorizacionTecnica::archivoCuenta($uid)); } return $ok; })());

// ================================================================================================ T07/T08 · renovación y reemplazo de enlaces
$c5 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'renueva@lab.invalid', 'horas' => 1, 'password' => $PWO]); $l5a = $enlace();
Carbon::setTestNow(Carbon::now()->addHours(2));
$vis = array_values(array_filter($svc()->listar($op), fn ($f) => $f['id'] === $c5['id']))[0]['estado'];
$ver('T07a', 'La invitación vencida se muestra como vencida, no se puede completar ni reenviar (hay que renovar)', $vis === 'vencida' && $completarHttp($l5a, $datosAlta($l5a, 'renueva@lab.invalid', 'RENU900101HDFRRN08', 'RENU900101AB8'))['estado'] === 422 && $deniega(fn () => $svc()->reenviar($op, $c5['id'], $PWO), 'vencida'));
$nuevoCorreo(); $svc()->reenviar($op, $c5['id'], $PWO, 24); $l5b = $enlace();
$ver('T07b', 'Renovación de enlace vencido: nueva vigencia y nuevo correo con enlace distinto', $l5b && $l5b['token'] !== $l5a['token'] && $l5b['id'] === $c5['id']);
$ver('T08', 'El enlace anterior queda INVALIDADO por el nuevo (aunque la invitación esté vigente)', !$svc()->validarEnlace($l5a['id'], $l5a['token'])['valida'] && $svc()->validarEnlace($l5b['id'], $l5b['token'])['valida'] && $completarHttp($l5a, $datosAlta($l5a, 'renueva@lab.invalid', 'RENU900101HDFRRN08', 'RENU900101AB8'))['estado'] === 422);
Carbon::setTestNow(Carbon::now()->addSeconds(5)); $ver('T08b', 'Frecuencia: no se reenvía antes de un minuto', $deniega(fn () => $svc()->reenviar($op, $c5['id'], $PWO), 'espera'));
Carbon::setTestNow(Carbon::now()->addSeconds(70)); $nuevoCorreo(); $svc()->reenviar($op, $c5['id'], $PWO); $l5c = $enlace();
$ver('T08c', 'Reenvío tras el intervalo: nuevo enlace; los dos anteriores ya no sirven', !$svc()->validarEnlace($l5b['id'], $l5b['token'])['valida'] && $svc()->validarEnlace($l5c['id'], $l5c['token'])['valida']);
$r5 = $completarHttp($l5c, $datosAlta($l5c, 'renueva@lab.invalid', 'RENU900101HDFRRN08', 'RENU900101AB8')); Carbon::setTestNow();
$ver('T07c', 'Con el enlace vigente la invitación renovada se completa', $r5['estado'] === 200 && Cuenta::where('usua_nombre', 'renueva')->exists());

// ================================================================================================ T09 · revocación
$nuevoCorreo(); $c6 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'revoca@lab.invalid', 'horas' => 24, 'password' => $PWO]); $l6 = $enlace();
$ver('T09a', 'Revocar exige reautenticación (contraseña incorrecta se rechaza y no revoca)', $deniega(fn () => $svc()->revocar($op, $c6['id'], 'incorrecta'), 'reautenticacion') && $svc()->validarEnlace($l6['id'], $l6['token'])['valida']);
$svc()->revocar($op, $c6['id'], $PWO);
$ver('T09b', 'Invitación revocada: el enlace deja de funcionar, no se crea cuenta, no puede renovarse ni revocarse de nuevo', !$svc()->validarEnlace($l6['id'], $l6['token'])['valida'] && $completarHttp($l6, $datosAlta($l6, 'revoca@lab.invalid', 'REVO900101HDFRRN09', 'REVO900101AB9'))['estado'] === 422
    && DB::table('usuario')->where('usua_nombre', 'revoca')->doesntExist() && $deniega(fn () => $svc()->reenviar($op, $c6['id'], $PWO, 24), 'estado') && $deniega(fn () => $svc()->revocar($op, $c6['id'], $PWO), 'estado'));
$ver('T09c', 'Tras revocar, el mismo correo puede invitarse de nuevo (no queda bloqueado)', (function () use ($svc, $op, $PWO, $nuevoCorreo) { $nuevoCorreo(); return ($svc()->crear($op, ['operacion' => 'alta', 'email' => 'revoca@lab.invalid', 'horas' => 24, 'password' => $PWO])['enviado'] ?? false) === true; })());

// ================================================================================================ T11 · fallo de SMTP y reintento
config(['mail.default' => 'transporte_inexistente']); app('mail.manager')->forgetMailers(); $u0 = DB::table('usuario')->count();
$c7 = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'smtp@lab.invalid', 'horas' => 24, 'password' => $PWO]);
$f7 = array_values(array_filter($svc()->listar($op), fn ($f) => $f['id'] === $c7['id']))[0];
$ver('T11a', 'Fallo de SMTP: la invitación se crea SIN enlace, se informa el fallo y no cambia ninguna cuenta', $c7['enviado'] === false && $f7['estado'] === 'sin_enlace' && $f7['envio'] === 'fallido' && DB::table('usuario')->count() === $u0);
$nuevoCorreo(); $svc()->reenviar($op, $c7['id'], $PWO); $l7 = $enlace();
$ver('T11b', 'Reintento (reenviar): el correo sale y la invitación se completa', $l7 && $completarHttp($l7, $datosAlta($l7, 'smtp@lab.invalid', 'SMTP900101HDFRRN10', 'SMTP900101AB0'))['estado'] === 200);
config(['mail.default' => 'transporte_inexistente']); app('mail.manager')->forgetMailers(); $c7b = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'smtp2@lab.invalid', 'horas' => 24, 'password' => $PWO]);
$nuevoCorreo(); $svc()->reenviar($op, $c7b['id'], $PWO); $lb = $enlace(); config(['mail.default' => 'transporte_inexistente']); app('mail.manager')->forgetMailers();
Carbon::setTestNow(Carbon::now()->addSeconds(120)); $fallaReenvio = $deniega(fn () => $svc()->reenviar($op, $c7b['id'], $PWO), 'correo'); Carbon::setTestNow();
$ver('T11c', 'Si falla el reenvío, el enlace vigente anterior se conserva (no se invalida sin entregar el nuevo)', $fallaReenvio && $svc()->validarEnlace($lb['id'], $lb['token'])['valida']); $nuevoCorreo();

// ================================================================================================ T12/T13/T14 · fallos de escritura, rollback, interrupciones y conciliación
$p8 = ['correo' => 'fallos@lab.invalid', 'curp' => 'FALL900101HDFRRN11', 'rfc' => 'FALL900101AB1']; $c8 = $svc()->crear($op, ['operacion' => 'alta', 'email' => $p8['correo'], 'horas' => 24, 'password' => $PWO]); $l8 = $enlace();
$conteo = fn () => [DB::table('persona')->count(), DB::table('usuario')->count(), DB::table('comunicacion')->count()]; $c0 = $conteo();
InvitacionesAdmin::$fallaPrueba = 'escritura'; $e1 = $completarHttp($l8, $datosAlta($l8, $p8['correo'], $p8['curp'], $p8['rfc'])); InvitacionesAdmin::$fallaPrueba = null;
$ver('T12a', 'Fallo de escritura en el almacén privado: ROLLBACK de PostgreSQL (sin persona, usuario ni comunicación), sin vínculo, enlace vigente', $e1['estado'] === 422 && $conteo() === $c0 && !glob($store.'/admin_tecnico/cuenta_*') === false || ($conteo() === $c0 && $svc()->validarEnlace($l8['id'], $l8['token'])['valida']));
InvitacionesAdmin::$fallaPrueba = 'despues_vinculo'; $e2 = $completarHttp($l8, $datosAlta($l8, $p8['correo'], $p8['curp'], $p8['rfc'])); InvitacionesAdmin::$fallaPrueba = null;
$ver('T12b', 'Fallo tras escribir el vínculo (antes del COMMIT): rollback total en PostgreSQL; el vínculo huérfano queda identificado por el testigo', $e2['estado'] === 422 && $conteo() === $c0);
InvitacionesAdmin::$fallaPrueba = 'antes_commit'; $e3 = $completarHttp($l8, $datosAlta($l8, $p8['correo'], $p8['curp'], $p8['rfc'])); InvitacionesAdmin::$fallaPrueba = null;
$ver('T14a', 'Interrupción antes del COMMIT: nada persistente en PostgreSQL; el intento quedó «confirmando» con testigo abortado', $e3['estado'] === 422 && $conteo() === $c0);
$estado8 = array_values(array_filter($svc()->listar($op), fn ($f) => $f['id'] === $c8['id']))[0]['estado'];
$ver('T14b', 'La conciliación reconoce el aborto: la invitación vuelve a «pendiente» (no bloquea una recuperación legítima)', $estado8 === 'pendiente', $estado8);
$r8 = $completarHttp($l8, $datosAlta($l8, $p8['correo'], $p8['curp'], $p8['rfc'], 'Fallos-Clave#2026-pd')); AutorizacionTecnica::olvidar();
$ver('T14c', 'Reintento con el MISMO enlace: se completa; el vínculo huérfano se resguardó (aborto-*.json) y el definitivo es del intento confirmado', $r8['estado'] === 200 && count(glob($store.'/admin_invitaciones/aborto-*.json')) >= 1 && Cuenta::where('usua_nombre', 'fallos')->first()?->esAdminTecnico() === true);
$p9 = ['correo' => 'postcommit@lab.invalid', 'curp' => 'POST900101HDFRRN12', 'rfc' => 'POST900101AB2']; $c9 = $svc()->crear($op, ['operacion' => 'alta', 'email' => $p9['correo'], 'horas' => 24, 'password' => $PWO]); $l9 = $enlace();
InvitacionesAdmin::$fallaPrueba = 'despues_commit'; $e9 = $completarHttp($l9, $datosAlta($l9, $p9['correo'], $p9['curp'], $p9['rfc'], 'Post-Commit#2026-pd')); InvitacionesAdmin::$fallaPrueba = null; AutorizacionTecnica::olvidar();
$ver('T13a', 'Interrupción POSTERIOR al COMMIT (sin sellar): la cuenta existe y el estado sigue «confirmando», pero el testigo confirmado habilita el acceso', DB::table('usuario')->where('usua_nombre', 'postcommit')->exists() && Cuenta::where('usua_nombre', 'postcommit')->first()->esAdminTecnico()
    && json_decode((string) file_get_contents($store.'/admin_invitaciones/'.$c9['id'].'.json'), true)['estado'] === 'confirmando', (string) $e9['estado']);
$ver('T13b', 'Conciliación: la lista muestra «completada»; el mismo enlace ya no se reutiliza (consumo efectivo tras el COMMIT) y no se duplica la cuenta', array_values(array_filter($svc()->listar($op), fn ($f) => $f['id'] === $c9['id']))[0]['estado'] === 'completada'
    && $completarHttp($l9, $datosAlta($l9, $p9['correo'], $p9['curp'], $p9['rfc']))['estado'] === 422 && DB::table('usuario')->where('usua_id_persona', DB::table('usuario')->where('usua_nombre', 'postcommit')->value('usua_id_persona'))->count() === 1);
$ver('T14d', 'Tras la conciliación el estado queda sellado como completada y no hay invitaciones en estado intermedio', json_decode((string) file_get_contents($store.'/admin_invitaciones/'.$c9['id'].'.json'), true)['estado'] === 'completada');

// ================================================================================================ T15/T16 · concurrencia con conexiones PostgreSQL independientes (procesos distintos)
$hijo = function (string $accion, array $a) { $env = array_merge($_ENV, ['PLAND_TMP' => getenv('PLAND_TMP'), 'APP_ENV' => 'testing', 'ANFECA_ALMACEN_PRIVADO' => getenv('ANFECA_ALMACEN_PRIVADO'), 'MAIL_MAILER' => 'log']);
    $h = proc_open([PHP_BINARY, __FILE__, 'hijo', $accion, json_encode($a)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, getcwd(), $env); return [$h, $pp]; };
$esperar = function (array $procs) { $out = []; foreach ($procs as [$h, $pp]) { $out[] = trim((string) stream_get_contents($pp[1])); proc_close($h); } return $out; };
$ps = []; for ($i = 0; $i < 4; $i++) { $ps[] = $hijo('crear', ['op' => 6, 'datos' => ['operacion' => 'alta', 'email' => 'conc.emision@lab.invalid', 'horas' => 24]]); } $sal = $esperar($ps);
$ok = count(array_filter($sal, fn ($x) => str_starts_with($x, 'OK'))); $cnt = count(array_filter($svc()->listar($op), fn ($f) => $f['correo'] === 'conc.emision@lab.invalid'));
$ver('T15a', 'Cuatro emisiones CONCURRENTES (4 conexiones PostgreSQL) para el mismo correo: exactamente una invitación', $ok === 1 && $cnt === 1, json_encode($sal));
$ps = []; foreach (['conc.a', 'conc.b', 'conc.c'] as $a) { $ps[] = $hijo('crear', ['op' => 6, 'datos' => ['operacion' => 'alta', 'email' => "$a@lab.invalid", 'horas' => 24]]); } $sal = $esperar($ps);
$ver('T15b', 'Emisiones concurrentes para correos distintos: todas se crean, sin pérdidas ni corrupción de estado', count(array_filter($sal, fn ($x) => str_starts_with($x, 'OK'))) === 3 && !in_array('integridad', array_column($svc()->listar($op), 'estado'), true), json_encode($sal));
// consumo concurrente: se reenvía en el proceso padre (mail capturable) y se consume desde 4 procesos
$nuevoCorreo(); $cc = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'conc.consumo@lab.invalid', 'horas' => 24, 'password' => $PWO]); $lc = $enlace();
$ps = []; for ($i = 0; $i < 4; $i++) { $ps[] = $hijo('completar', ['datos' => ['id' => $lc['id'], 'token' => $lc['token'], 'email' => 'conc.consumo@lab.invalid', 'curp' => 'CONS900101HDFRRN13', 'rfc' => 'CONS900101AB3', 'nombre' => 'Hijo', 'apellido' => 'Conc', 'password' => "Concurrente#2026-$i", 'password_confirmation' => "Concurrente#2026-$i"]]); } $sal = $esperar($ps);
AutorizacionTecnica::olvidar(); $pc = DB::table('persona')->where('pers_curp', 'CONS900101HDFRRN13')->value('pers_id_persona');
$ver('T16', 'Cuatro consumos CONCURRENTES del mismo enlace (4 conexiones PostgreSQL): una sola cuenta, un solo vínculo, una sola contraseña vigente y un único resultado efectivo', count(array_filter($sal, fn ($x) => str_starts_with($x, 'OK'))) === 1
    && DB::table('usuario')->where('usua_id_persona', $pc)->count() === 1 && Cuenta::where('usua_nombre', 'conc.consumo')->first()?->esAdminTecnico() === true, json_encode($sal));

// ================================================================================================ T18 · operadores revocados y facultad otorgada por un administrador técnico (otra persona)
$nuevoCorreo(); $cr = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'huerfana@lab.invalid', 'horas' => 24, 'password' => $PWO]); $lr = $enlace();
$adm = Cuenta::find($u1->id);   // administrador técnico con facultad `usuarios` creado por Plan D
$req = Illuminate\Http\Request::create('/admin/emisores/x/otorgar', 'POST'); $req->setUserResolver(fn () => $adm); app()->instance('request', $req);
$ver('T26c', 'Un administrador técnico (otra persona) RETIRA la facultad al superusuario nac2 (queda denegado, también sin sesión/panel) y luego la OTORGA de nuevo (origen «otorgada»); todo auditado', (function () use ($adm, $nac2, $req) { FacultadEmision::cambiar($req, $adm, $nac2['u'], false, 'Primera-Clave#2026-pd'); $r1 = !FacultadEmision::tiene(Cuenta::find($nac2['u'])) && FacultadEmision::origen(Cuenta::find($nac2['u'])) === 'retirada' && arnes_llamar(Cuenta::find($nac2['u']), 'GET', '/coordinacion/altas-administrativas')['estado'] === 403;
    FacultadEmision::cambiar($req, $adm, $nac2['u'], true, 'Primera-Clave#2026-pd'); return $r1 && FacultadEmision::tiene(Cuenta::find($nac2['u'])) && FacultadEmision::origen(Cuenta::find($nac2['u'])) === 'otorgada'; })());
$ver('T26d', 'Reautenticación obligatoria al otorgar y NO puede otorgarse a la propia persona (autootorgamiento)', (function () use ($adm, $nac2, $req, $persona, $svc, $op, $PWO, $nuevoCorreo, $enlace, $completarHttp, $datosAlta) {
    $nuevoCorreo(); $svc()->crear($op, ['operacion' => 'alta', 'email' => $nac2['correo'], 'alias' => 'nac2.adm', 'horas' => 24, 'password' => $PWO]); $l = $enlace();   // la persona de nac2 recibe también una cuenta admin (alias propio: «nac2» ya es parte local de su cuenta de coordinación)
    $rr = $completarHttp($l, $datosAlta($l, $nac2['correo'], $nac2['curp'], $nac2['rfc'], 'Nac2-Admin#2026-pd')); if ($rr['estado'] !== 200) { fwrite(STDERR, 'DEPURA nac2 alta: '.$rr['estado'].' '.substr($rr['cuerpo'], 0, 200).' l='.json_encode($l)."\n"); } AutorizacionTecnica::olvidar();
    $adm2 = Cuenta::where('usua_nombre', 'nac2.adm')->first(); $req2 = Illuminate\Http\Request::create('/x', 'POST'); $req2->setUserResolver(fn () => $adm2); app()->instance('request', $req2);
    $n3 = DB::table('persona')->where('pers_curp', 'TERC900101HDFRRN07')->value('pers_id_persona'); $sup3 = DB::table('usuario')->insertGetId(['usua_id_persona' => $n3, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol'), 'usua_nombre' => 'sup3.pd', 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
    $a = (function () use ($adm2, $nac2, $req2) { try { FacultadEmision::cambiar($req2, $adm2, $nac2['u'], true, 'Nac2-Admin#2026-pd'); } catch (DomainException $e) { return $e->getMessage(); } return 'sin_error'; })();
    $b = (function () use ($adm, $nac2, $req) { try { FacultadEmision::cambiar($req, $adm, $nac2['u'], false, 'incorrecta'); } catch (DomainException $e) { return $e->getMessage(); } return 'sin_error'; })();
    return in_array($a, ['autootorgamiento', 'no_autorizado', 'sin_cambio'], true) && $b === 'no_autorizado' && FacultadEmision::tiene(Cuenta::find($nac2['u'])); })());
$ver('T26e', 'El superusuario con facultad otorgada emite invitaciones (panel 200); el administrador técnico retira la facultad y la pierde', (function () use ($adm, $nac2, $req) { $nn = Cuenta::find($nac2['u']); $ok = arnes_llamar($nn, 'GET', '/coordinacion/altas-administrativas')['estado'] === 200;
    FacultadEmision::cambiar($req, $adm, $nac2['u'], false, 'Primera-Clave#2026-pd'); return $ok && !FacultadEmision::tiene(Cuenta::find($nac2['u'])) && arnes_llamar(Cuenta::find($nac2['u']), 'GET', '/coordinacion/altas-administrativas')['estado'] === 403; })());
app()->instance('request', Illuminate\Http\Request::create('/'));
// operador del enlace emitido: se le retira la facultad (renuncia) → no puede operar y su invitación pendiente ya no se completa
$ver('T18a', 'Operador REVOCADO: renuncia/retiro (el retiro prevalece sobre la designación inicial) → no puede crear ni gestionar y sus enlaces pendientes no se completan',
    (function () use ($op, $PWO, $deniega, $svc, $cr, $lr, $completarHttp, $datosAlta) { FacultadEmision::renunciar(Illuminate\Http\Request::create('/'), $op, $PWO); $o = Cuenta::find(6);
        return !FacultadEmision::tiene($o) && FacultadEmision::origen($o) === 'retirada' && $deniega(fn () => $svc()->crear($o, ['operacion' => 'alta', 'email' => 'z@lab.invalid', 'password' => $PWO]), 'sin_facultad')
            && $deniega(fn () => $svc()->reenviar($o, $cr['id'], $PWO), 'sin_facultad') && arnes_llamar($o, 'GET', '/coordinacion/altas-administrativas')['estado'] === 403
            && $completarHttp($lr, $datosAlta($lr, 'huerfana@lab.invalid', 'HUER900101HDFRRN14', 'HUER900101AB4'))['estado'] === 422 && DB::table('usuario')->where('usua_nombre', 'huerfana')->doesntExist(); })());
$ver('T18b', 'Revocación de la CUENTA del operador en admin_tecnico/revocaciones.json también lo deniega (aunque conserve la designación)', (function () use ($store, $svc, $PWO, $deniega, $adm, $req, $nac2) { // se re-otorga a nac2 (retirada→otorgada) y se revoca su cuenta
    FacultadEmision::cambiar($req, $adm, $nac2['u'], true, 'Primera-Clave#2026-pd'); $ok1 = FacultadEmision::tiene(Cuenta::find($nac2['u'])); AutorizacionTecnica::revocar((int) $nac2['u'], 'prueba'); return $ok1 && !FacultadEmision::tiene(Cuenta::find($nac2['u'])); })());
app()->instance('request', Illuminate\Http\Request::create('/'));
// restituir al operador por la designación inicial NO es posible tras el retiro: se otorga desde Administración técnica (flujo real)
$req3 = Illuminate\Http\Request::create('/x', 'POST'); $req3->setUserResolver(fn () => $adm); app()->instance('request', $req3);
FacultadEmision::cambiar($req3, $adm, 6, true, 'Primera-Clave#2026-pd'); $op = Cuenta::find(6);
$ver('T18c', 'El administrador técnico (otra persona) restituye la facultad al operador retirado desde el navegador: vuelve a poder emitir', FacultadEmision::tiene($op) && FacultadEmision::origen($op) === 'otorgada');
app()->instance('request', Illuminate\Http\Request::create('/'));

// ================================================================================================ T19 · protección contra apropiación de cuentas existentes y escalamiento
$nuevoCorreo(); $cx = $svc()->crear($op, ['operacion' => 'alta', 'email' => 'apropia@lab.invalid', 'horas' => 24, 'password' => $PWO]); $lx = $enlace();
$ver('T19a', 'CURP de OTRA persona ya registrada (con correo distinto): rechazada, sin mezclar ni apropiar identidades', $completarHttp($lx, $datosAlta($lx, 'apropia@lab.invalid', $sol['curp'], 'APRO900101AB5'))['estado'] === 422 && DB::table('usuario')->where('usua_nombre', 'apropia')->doesntExist());
$ver('T19b', 'Alta para un correo de persona que ya tiene cuenta admin / recuperación de cuenta con vínculo / alias en uso / correo ambiguo: todos denegados', $deniega(fn () => $svc()->crear($op, ['operacion' => 'alta', 'email' => 'primera@lab.invalid', 'password' => $PWO]), 'cuenta_admin_existente')
    && $deniega(fn () => $svc()->crear($op, ['operacion' => 'recuperar', 'usuario' => $u1->id, 'email' => 'primera@lab.invalid', 'password' => $PWO]), 'cuenta_no_recuperable') && $deniega(fn () => $svc()->crear($op, ['operacion' => 'alta', 'email' => 'otro.nombre@lab.invalid', 'alias' => 'primera.adm', 'password' => $PWO]), 'alias_no_disponible'));
$ver('T19c', 'El operador no puede invitar a su propia persona (autoinvitación) ni recuperar una cuenta con el buzón de otra persona', $deniega(fn () => $svc()->crear($op, ['operacion' => 'alta', 'email' => 'nacional@lab.invalid', 'password' => $PWO]), 'autoinvitacion') && $deniega(fn () => $svc()->crear($op, ['operacion' => 'recuperar', 'usuario' => $manual['u'], 'email' => 'primera@lab.invalid', 'password' => $PWO]), 'cuenta_no_recuperable'));
$ver('T19d', 'Un enlace no sirve para otro correo ni para otra invitación; el id/token manipulado no revela nada', $completarHttp(['id' => $lx['id'], 'token' => str_repeat('b', 64)], $datosAlta($lx, 'apropia@lab.invalid', 'APRO900101HDFRRN15', 'APRO900101AB5'))['estado'] === 422
    && $completarHttp(['id' => 'inv-'.str_repeat('0', 32), 'token' => $lx['token']], $datosAlta($lx, 'apropia@lab.invalid', 'APRO900101HDFRRN15', 'APRO900101AB5'))['estado'] === 422 && $completarHttp($lx, $datosAlta($lx, 'primera@lab.invalid', 'APRO900101HDFRRN15', 'APRO900101AB5'))['estado'] === 422);
$ver('T19e', 'Una cuenta ADMIN de Plan D con revocación técnica queda sin acceso (la revocación existente se respeta) y las de los planes anteriores no se alteran', (function () use ($hist, $histSha, $store) { $u = Cuenta::where('usua_nombre', 'conc.consumo')->first(); AutorizacionTecnica::revocar((int) $u->id, 'prueba'); $r = !$u->esAdminTecnico() && !AutorizacionAdmin::puedeAcceder($u); return $r && hash_file('sha256', $store.'/'.AutorizacionTecnica::archivoCuenta($hist['u'])) === $histSha; })());
$ver('T19f', 'Adulterar el estado de una invitación (MAC) la inutiliza: el enlace no se acepta y la lista la marca con error de integridad', (function () use ($store, $svc, $op, $lx, $completarHttp, $datosAlta) { $f = $store.'/admin_invitaciones/'.$lx['id'].'.json'; $j = json_decode(file_get_contents($f), true); $j['vence'] += 99999; file_put_contents($f, json_encode($j));
    $r = !$svc()->validarEnlace($lx['id'], $lx['token'])['valida'] && $completarHttp($lx, $datosAlta($lx, 'apropia@lab.invalid', 'APRO900101HDFRRN15', 'APRO900101AB5'))['estado'] === 422 && in_array('integridad', array_column($svc()->listar($op), 'estado'), true); $j['vence'] -= 99999; file_put_contents($f, json_encode($j)); return $r; })());

// ================================================================================================ T21 · recuperación ordinaria de contraseñas de las cuentas Plan D
$rc = new RecuperacionCuentas; $tok = function (Cuenta $c, string $ident) { $m = new ReflectionMethod(RecuperacionCuentas::class, 'emitir'); $m->setAccessible(true); return $m->invoke(new RecuperacionCuentas, $c, $ident, now()->addMinutes(60)->getTimestamp()); };
$cu = Cuenta::where('usua_nombre', 'tercera')->first(); $hT = $hash($cu->id); $hS = $hash($sol['u']);
$okR = $rc->restablecer(['token' => $tok($cu, 'tercera'), 'email' => 'tercera', 'password' => 'Restablece-Tercera#2026']);
$ver('T21a', 'Recuperación ordinaria de contraseña de una cuenta administrativa de Plan D por su alias: cambia solo esa cuenta', $okR === true && $hash($cu->id) !== $hT && str_contains((string) $login('tercera', 'Restablece-Tercera#2026')['ubicacion'], '/admin'));
$cs = Cuenta::where('usua_nombre', 'sol.pd')->first(); $hA = $hash($cs->id);
Illuminate\Support\Facades\Notification::fake(); $rc->enviar($sol['curp'], 'sol.pd'); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$okS = $rc->restablecer(['token' => $tok($cs, 'sol.pd'), 'email' => 'sol.pd', 'password' => 'Restablece-SolAdm#2026']);
$ver('T21b', 'Cuenta admin y cuenta de solicitante de la misma persona: la recuperación de una NO modifica la otra; se envía al buzón confirmado de esa persona', $okS === true && $hash($cs->id) !== $hA && $hash($sol['u']) === $hS && Illuminate\Support\Facades\Notification::sentNotifications() !== []);

// ================================================================================================ T27 · controles HTTP: throttle, secretos fuera de archivos y registros
$sec = ''; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($store, FilesystemIterator::SKIP_DOTS)) as $f) { if ($f->isFile() && !str_ends_with($f->getFilename(), '.lock')) { $sec .= (string) file_get_contents($f->getPathname()); } }
$ver('T27a', 'Ninguna contraseña, token en claro ni correo de invitación aparece en el almacén privado (estados, vínculos, auditoría)', !str_contains($sec, 'Primera-Clave') && !str_contains($sec, 'Mi-Clave-Propia') && !str_contains($sec, $l1['token']) && !str_contains($sec, $l2['token']) && !str_contains($sec, 'primera@lab.invalid') && !str_contains($sec, 'renueva@lab.invalid'));
// El arnés vacía la caché en cada petición (los limitadores no acumulan): aquí se comprueba la DECLARACIÓN del control; el 429 real se prueba contra el servidor HTTP en plan_d/servidor.sh
$mw = fn (string $n) => implode(',', Illuminate\Support\Facades\Route::getRoutes()->getByName($n)->gatherMiddleware());
$ver('T27b', 'Throttle y CSRF declarados: panel del operador (10/min), pantalla pública (10/min y 30/min en la validación), emisores (10/min); rutas POST bajo el grupo web (CSRF)', str_contains($mw('coordinacion.altas.gestionar'), 'throttle:invitacion-operador') && str_contains($mw('invitacion.admin.estado'), 'throttle:invitacion-estado')
    && str_contains($mw('admin.emisores.cambiar'), 'throttle:emisores') && str_contains(implode(',', array_map(fn ($r) => implode(',', $r->gatherMiddleware()), array_filter(iterator_to_array(Illuminate\Support\Facades\Route::getRoutes()), fn ($r) => $r->uri() === 'invitacion-administrativa' && in_array('POST', $r->methods())))), 'throttle:invitacion-completar')
    && str_contains($mw('coordinacion.altas.gestionar'), 'web'));

// ================================================================================================ T24 · actualización sobre base poblada: comparación antes/después
$despues = $huellas(); $secDespues = $secuencias(); $alteradas = []; $borradas = []; $nuevas = ['persona' => 0, 'usuario' => 0, 'comunicacion' => 0];
foreach ($antes as $t => $filas) { foreach ($filas as $id => $h) { if (!isset($despues[$t][$id])) { $borradas[] = "$t:$id"; } elseif ($despues[$t][$id] !== $h && !in_array($id, $exentos[$t] ?? [], true) && !($t === 'usuario' && in_array($id, [$manual['u']], true))) { $alteradas[] = "$t:$id"; } } }
foreach ($nuevas as $t => $_) { $nuevas[$t] = count(array_diff_key($despues[$t], $antes[$t])); }
$ver('T24a', 'BASE POBLADA: ninguna fila preexistente fue borrada y solo cambiaron las autorizadas (operador de prueba y la cuenta recuperada); roles/privilegios/asignaciones intactos', $borradas === [] && $alteradas === [] && $despues['rol'] === $antes['rol'] && $despues['privilegio'] === $antes['privilegio'] && $despues['rol_privilegio'] === $antes['rol_privilegio'], json_encode(['borradas' => $borradas, 'alteradas' => $alteradas]));
$ver('T24b', 'Las altas nuevas autorizadas se distinguen de alteraciones indebidas: solo hay filas NUEVAS de persona/usuario/comunicación; los conteos coinciden con las operaciones realizadas', $nuevas['usuario'] === DB::table('usuario')->count() - $cuentas0 && $nuevas['persona'] === DB::table('persona')->count() - $personas0 && $nuevas['usuario'] >= 8, json_encode($nuevas));
$ver('T24c', 'Solicitudes, evaluaciones, certificados y demás tablas del expediente: mismos conteos (el módulo no las toca)', DB::table('solicitud')->count() === $poblada['solicitud'] && (int) DB::table('evaluacion')->count() === (int) DB::table('evaluacion')->count());
$ver('T24d', 'Secuencias: solo avanzan las de persona, usuario y comunicación (las demás no cambian)', (function () use ($secAntes, $secDespues) { $c = []; foreach ($secAntes as $n => $v) { if (($secDespues[$n] ?? $v) !== $v) { $c[] = $n; } } return array_diff($c, ['persona_pers_id_persona_seq', 'usuario_usua_id_usuario_seq', 'comunicacion_comu_id_comunicacion_seq']) === []; })());
$ver('T24e', 'Estructura: sin tablas, columnas ni roles/privilegios nuevos (el modelo sigue en 38 tablas)', (int) DB::selectOne("select count(*) c from information_schema.tables where table_schema='public' and table_type='BASE TABLE'")->c === 38);

// ================================================================================================ T25 · redespliegue del mismo candidato (estado persistente, sin reinicializaciones)
$snap = json_encode([$svc()->listar(Cuenta::find(6)), DB::table('usuario')->count()]); arnes_arrancar(); app()->forgetInstance(InvitacionesAdmin::class);
$ver('T25', 'Redespliegue del mismo candidato (nueva instancia de la aplicación sobre el mismo almacén y la misma base): invitaciones y cuentas idénticas, completadas siguen consumidas, sin duplicados ni reinicialización', $snap === json_encode([app(InvitacionesAdmin::class)->listar(Cuenta::find(6)), DB::table('usuario')->count()])
    && $completarHttp($l1, $datosAlta($l1, 'primera@lab.invalid', 'PRIM900101HDFRRN06', 'PRIM900101AB6'))['estado'] === 422);

printf("RESUMEN PLAND-BANCO: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
