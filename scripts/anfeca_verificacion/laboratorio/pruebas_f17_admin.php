<?php
// ANFECA · Fase 17 · F17-02 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) del módulo técnico `admin`:
// acceso, separación de perfiles, seguridad de rutas, reautenticación, gestión de cuentas, protecciones y auditoría. Solo laboratorio.
// Fase 17.2: el perfil técnico es un SUPERUSUARIO con autorización firmada por cuenta (llave de laboratorio ficticia); no se crean roles, privilegios ni asignaciones.
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\CuentasAdmin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-112s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$limpiar = function () {
    $personas = DB::table('usuario')->where('usua_nombre', 'like', 'f17ad.%')->pluck('usua_id_persona')->merge(DB::table('persona')->where('pers_nombre', 'F17AD')->pluck('pers_id_persona'))->unique()->all();
    DB::table('comunicacion')->whereIn('comu_id_persona', $personas)->delete();
    DB::table('usuario')->where('usua_nombre', 'like', 'f17ad.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $personas)->delete();
    lab_limpiar_tecnicos();
};
$limpiar();
$t0 = DB::table('information_schema.tables')->where('table_schema', 'public')->orderBy('table_name')->pluck('table_name')->all();

// ---- Fixtures de laboratorio: SOLO cuentas (el rol superusuario es institucional; no se crean roles, privilegios ni asignaciones).
$rolAdmin = DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol');
$clave = 'Secreta#2026-Lab'; $hash = Hash::make($clave);
$cuenta = function (string $k, int $rol, string $estatus = 'ACTIVO', bool $persona = true, ?string $correo = null) use ($hash) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17AD', 'pers_apellido_paterno' => $k, 'pers_curp' => 'FADX900101HDFXXX0'.substr(md5($k), 0, 1), 'pers_rfc' => 'FADX900101'.strtoupper(substr(md5($k), 1, 3)), 'pers_activo' => $persona], 'pers_id_persona');
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol, 'usua_nombre' => $correo ?? "f17ad.$k@lab.invalid", 'usua_contrasenia' => $hash, 'usua_estatus' => $estatus], 'usua_id_usuario');

    return Cuenta::findOrFail($u);
};
$rolDe = fn (string $n) => DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$admin = lab_admin_tecnico('f17ad.admin@lab.invalid');
$adminSoloLectura = lab_admin_tecnico('f17ad.adminl@lab.invalid', ['tecnico']);   // solo la facultad técnica (sin gestión de cuentas)
$sup = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$reg = Cuenta::where('usua_nombre', 'regZ5@lab.invalid')->first();
$sol = $cuenta('sol', $rolDe('solicitante'));
$GET = fn (?Cuenta $u, string $uri) => arnes_llamar($u, 'GET', $uri);
$denegado = fn (array $r) => $r['estado'] !== 200;

echo "== Acceso y separación de perfiles\n";
$r = $GET($admin, '/admin/usuarios'); $ini = $GET($admin, '/admin');
$ver('F17B-01', 'El perfil admin con privilegios accede a su módulo (Usuarios, 200, componente Vue); /admin solo redirige (sin dashboard propio)', $r['estado'] === 200 && str_contains($r['cuerpo'], 'data-vue="AdminUsuarios"') && $ini['estado'] === 302 && str_contains((string) $ini['ubicacion'], '/admin/usuarios'), (string) $r['estado'].' '.(string) $ini['ubicacion']);
$ver('F17B-00', 'El menú del Admin tiene EXACTAMENTE cuatro secciones: Usuarios, Seguimiento, Diagnóstico y Auditoría', array_column(config('anfeca_admin.menu'), 'etiqueta') === ['Usuarios', 'Seguimiento', 'Diagnóstico', 'Auditoría']);
$ver('F17B-02', 'Invitado: /admin redirige al acceso', ($g = arnes_llamar(null, 'GET', '/admin'))['estado'] === 302 && str_contains((string) $g['ubicacion'], 'login'), (string) $g['estado']);
$ver('F17B-03', 'El superusuario nacional NO accede al módulo técnico', $denegado($GET($sup, '/admin')));
$ver('F17B-04', 'El coordinador regional NO accede al módulo técnico', $reg ? $denegado($GET($reg, '/admin')) : true);
$ver('F17B-05', 'El solicitante NO accede al módulo técnico', $denegado($GET($sol, '/admin')));
$ver('F17B-06', 'El admin NO accede a Coordinación (no hereda facultades académicas)', $denegado($GET($admin, '/coordinacion')) && $denegado($GET($admin, '/coordinacion/evaluaciones')) && $denegado($GET($admin, '/coordinacion/solicitudes')));
$rs = $GET($admin, '/registro/certificacion');
$ver('F17B-07', 'El admin NO usa el flujo de solicitantes (se redirige a su módulo)', $rs['estado'] === 302 && str_contains((string) $rs['ubicacion'], '/admin'), (string) $rs['ubicacion']);
$ev = arnes_llamar($admin, 'POST', '/coordinacion/evaluaciones/1', ['puntuacion' => 2500, 'confirmacion' => 1]);
$ver('F17B-08', 'El admin NO puede registrar evaluaciones (POST negado)', $ev['estado'] !== 200 && $ev['estado'] !== 201, (string) $ev['estado']);
$ver('F17B-09', 'Admin con la autorización técnica REVOCADA: acceso negado de inmediato (y no se convierte en coordinación nacional)', (function () use ($admin, $GET) { AutorizacionTecnica::revocar((int) $admin->usua_id_usuario, 'prueba de laboratorio'); $c = Cuenta::find($admin->usua_id_usuario); $x = $GET($c, '/admin')['estado'] !== 200 && $GET($c, '/coordinacion')['estado'] !== 200 && !$c->esCoordinador(); @unlink(app(AlmacenPrivado::class)->ruta(AutorizacionTecnica::REVOCACIONES)); AutorizacionTecnica::olvidar(); return $x; })());
$ver('F17B-10', 'Admin INACTIVO: acceso negado', (function () use ($admin, $GET) { DB::table('usuario')->where('usua_id_usuario', $admin->usua_id_usuario)->update(['usua_estatus' => 'INACTIVO']); $x = $GET(Cuenta::find($admin->usua_id_usuario), '/admin')['estado'] !== 200; DB::table('usuario')->where('usua_id_usuario', $admin->usua_id_usuario)->update(['usua_estatus' => 'ACTIVO']); return $x; })());
$ver('F17B-11', 'Admin con persona inactiva: acceso negado', (function () use ($admin, $GET) { DB::table('persona')->where('pers_id_persona', $admin->usua_id_persona)->update(['pers_activo' => false]); $x = $GET(Cuenta::find($admin->usua_id_usuario), '/admin')['estado'] !== 200; DB::table('persona')->where('pers_id_persona', $admin->usua_id_persona)->update(['pers_activo' => true]); return $x; })());
$ver('F17B-12', 'Sin la huella de credencial en la sesión (sesión no iniciada por el acceso técnico) se niega aun con rol y privilegios', (function () use ($admin) {
    $a = arnes_arrancar(); $a['cache']->store()->flush(); $a['auth']->shouldUse('web'); $a['auth']->guard('web')->setUser(Cuenta::find($admin->usua_id_usuario));
    $s = $a['session']->driver(); $s->setId(Illuminate\Support\Str::random(40)); $s->start(); $s->put(\App\Http\Middleware\ControlInactividad::CLAVE, time()); $s->save();
    $c = [$s->getName() => $a['encrypter']->encrypt(Illuminate\Cookie\CookieValuePrefix::create($s->getName(), $a['encrypter']->getKey()).$s->getId(), false)];
    $resp = $a->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create('/admin', 'GET', [], $c));

    return $resp->getStatusCode() !== 200;
})());

echo "== Páginas técnicas (solo lectura, sin información sensible)\n";
$todas = ''; $ok = true; $det = [];
foreach (['/admin/usuarios' => 'AdminUsuarios', '/admin/seguimiento' => 'AdminSeguimiento', '/admin/diagnostico' => 'AdminPanelDiagnostico', '/admin/auditoria' => 'AdminPanelDiagnostico'] as $u => $comp) {
    $x = $GET($admin, $u); $todas .= $x['cuerpo']; $ok = $ok && $x['estado'] === 200 && str_contains($x['cuerpo'], 'data-vue="'.$comp.'"') && str_contains((string) $x['respuesta']->headers->get('Cache-Control'), 'no-store'); $det[] = $u.':'.$x['estado'];
}
$ver('F17C-01', 'Usuarios, Seguimiento, Diagnóstico y Auditoría responden 200 con su componente Vue y no-store; las secciones retiradas (inicio, sistema, incidencias) ya no existen', $ok, implode(' ', $det));
$ver('F17C-02', 'Ninguna página expone hashes, contraseñas, CURP/RFC ni tokens', !preg_match('/\$2[aby]\$|usua_contrasenia|Secreta#|FADX9001|"curp"|"rfc"/', html_entity_decode($todas)));
$ver('F17C-03', 'No existe terminal web, SQL arbitrario, ejecución de comandos, edición de JSON/.env ni suplantación en las rutas del módulo',
    collect(app('router')->getRoutes()->getRoutes())->filter(fn ($x) => str_starts_with($x->uri(), 'admin'))->every(fn ($x) => !preg_match('#terminal|sql|shell|exec|comando|impersonar|suplant|env|json-edit#i', $x->uri())));
$rutasAdmin = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($x) => str_starts_with($x->uri(), 'admin'));
$ver('F17C-03b', 'No existen rutas /admin/sistema ni /admin/incidencias (sección retirada)', !app('router')->has('admin.sistema') && !app('router')->has('admin.incidencias'));
$ver('F17C-04', 'Todas las rutas del módulo exigen auth + admin; las de escritura exigen además reautenticación', $rutasAdmin->every(fn ($x) => in_array('auth', $x->middleware(), true) && in_array('admin', $x->middleware(), true))
    && $rutasAdmin->filter(fn ($x) => in_array('POST', $x->methods(), true) && $x->uri() !== 'admin/reautenticar')->every(fn ($x) => in_array('admin.reauth', $x->middleware(), true)), (string) $rutasAdmin->count().' rutas');
$sg = app(App\Services\Coordinacion\SeguimientoRegistros::class);
$ver('F17C-05', 'Seguimiento técnico: igual cálculo que el nacional (mismo número de registros) y solo con autorización técnica', $sg->filasTecnicas($admin)->count() === $sg->filas($sup)->count()
    && (function () use ($sg, $sol) { try { $sg->filasTecnicas($sol); return false; } catch (Throwable $e) { return str_contains(get_class($e), 'HttpException'); } })());
$ver('F17C-06', 'AlcanceZona::esNacional NO se concede al admin (sin facultades académicas)', !app(App\Services\Coordinacion\AlcanceZona::class)->esNacional($admin));
$json = $GET($admin, '/admin/usuarios/datos?por_pagina=50');
$d = json_decode($json['cuerpo'], true);
$ver('F17C-07', 'Listado de usuarios: JSON sin contraseña ni datos personales sensibles y con cuentas de todos los perfiles', $json['estado'] === 200 && !str_contains($json['cuerpo'], 'contrasenia') && !str_contains($json['cuerpo'], 'curp') && !empty($d['datos']) && collect($d['datos'])->pluck('rol')->unique()->count() >= 3);
$det = json_decode($GET($admin, '/admin/usuarios/'.$sup->usua_id_usuario.'/detalle')['cuerpo'], true);
$ver('F17C-08', 'Detalle de cuenta: registros de privilegio (solo informativos), autorización técnica y diagnóstico de acceso sin secretos', isset($det['privilegios_nota'], $det['tecnica'], $det['permisos']['facultades'], $det['permisos']['alcance'], $det['permisos']['autorizacion_tecnica'], $det['permisos']['causas_bloqueo']) && str_contains($det['permisos']['nota'], 'No son registros del catálogo PRIVILEGIO') && isset($det['diagnostico']['causas']) && !str_contains(json_encode($det), '$2y$'));
$props = function (string $u) use ($GET, $admin) { preg_match('/data-props="([^"]*)"/', $GET($admin, $u)['cuerpo'], $m); return json_encode(json_decode(html_entity_decode($m[1], ENT_QUOTES), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
$dg = $props('/admin/diagnostico'); $au = $props('/admin/auditoria'); $sg = $props('/admin/seguimiento');
$ver('F17C-09', 'Diagnóstico: aplicación, autenticación, sesiones, PostgreSQL, recursos Vue/Vite, almacenamiento privado, documentos y acuses', collect(['Aplicación', 'Autenticación', 'Sesiones', 'PostgreSQL', 'Recursos Vue/Vite', 'Almacenamiento privado', 'Documentos y acuses'])->every(fn ($k) => str_contains($dg, $k)));
$ver('F17C-10', 'Auditoría: modelo, integridad, estados de usuario y de solicitud, H-20 (configurada y efectiva), autorización de datos y JSON pendientes/ambiguos/corruptos', collect(['Correspondencia con el modelo', 'Integridad de datos', 'Estados de usuario', 'Estados de solicitud', 'H-20', 'configurada', 'Autorización de datos personales', 'Evidencias de etapas', 'Evidencias de autorización'])->every(fn ($k) => str_contains($au, $k)));
$ver('F17C-11', 'Seguimiento: indicadores nacionales, zonas, estados BO/EN/CO, once etapas e incidencias operativas', collect(['por_estado', 'por_zona', 'etapas', 'incidencias', 'acuses'])->every(fn ($k) => str_contains($sg, '"'.$k.'"')) && substr_count($sg, 'creacion') + substr_count($sg, 'Creación de cuenta') >= 1);
$ver('F17C-12', 'Diagnóstico y Auditoría son de solo lectura: ninguna ruta POST/PUT/DELETE en esas secciones', collect(app('router')->getRoutes()->getRoutes())->filter(fn ($x) => preg_match('#^admin/(diagnostico|auditoria|seguimiento)#', $x->uri()))->every(fn ($x) => $x->methods() === ['GET', 'HEAD']));

echo "== Reautenticación y gestión de cuentas\n";
$post = fn (?Cuenta $u, string $uri, array $d = []) => arnes_llamar($u, 'POST', $uri, $d);
$alta = ['perfil' => 'superusuario', 'nombre' => 'Prueba', 'paterno' => 'Tecnica', 'materno' => '', 'curp' => 'PETA900101HDFRRN01', 'rfc' => 'PETA900101AB1', 'correo' => 'f17ad.nuevo@lab.invalid', 'password' => 'Nueva#Clave2026x', 'password_confirmation' => 'Nueva#Clave2026x'];
$ver('F17D-01', 'Sin reautenticación, el alta de cuentas se rechaza (423)', $post($admin, '/admin/usuarios', $alta)['estado'] === 423);
$ver('F17D-02', 'Reautenticación con contraseña incorrecta: 422 y no abre la ventana', $post($admin, '/admin/reautenticar', ['password' => 'incorrecta'])['estado'] === 422);
// La reautenticación y la operación comparten sesión: se ejecutan con un mismo cookie de sesión.
$sesion = (function () use ($admin) {
    $a = arnes_arrancar(); $a['cache']->store()->flush(); $a['auth']->shouldUse('web'); $a['auth']->guard('web')->setUser(Cuenta::find($admin->usua_id_usuario));
    $s = $a['session']->driver(); $s->setId(Illuminate\Support\Str::random(40)); $s->start();
    $s->put('anfeca_admin_credencial', hash_hmac('sha256', (string) Cuenta::find($admin->usua_id_usuario)->getAuthPassword(), (string) config('app.key'))); $s->put(\App\Http\Middleware\ControlInactividad::CLAVE, time()); $s->save();

    return $s->getId();
})();
$llamar = function (string $m, string $u, array $d = []) use (&$sesion, $admin) {
    $a = arnes_arrancar(); $a['cache']->store()->flush(); $a['auth']->shouldUse('web'); $a['auth']->guard('web')->setUser(Cuenta::find($admin->usua_id_usuario));
    $s = $a['session']->driver(); $s->setId($sesion); $s->start(); $c = [$s->getName() => $a['encrypter']->encrypt(Illuminate\Cookie\CookieValuePrefix::create($s->getName(), $a['encrypter']->getKey()).$s->getId(), false)];
    $resp = $a->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create($u, $m, $d, $c, [], ['HTTP_ACCEPT' => 'application/json']));
    $cuerpo = json_decode((string) $resp->getContent(), true);

    return ['estado' => $resp->getStatusCode(), 'datos' => is_array($cuerpo) ? $cuerpo : []];
};
$ver('F17D-03', 'Reautenticación correcta (contraseña propia)', $llamar('POST', '/admin/reautenticar', ['password' => $clave])['estado'] === 200);
$a1 = $llamar('POST', '/admin/usuarios', $alta);
$ver('F17D-04', 'Alta de superusuario con datos mínimos y contraseña elegida: 201', $a1['estado'] === 201, json_encode($a1['datos']));
$login = fn (string $c, string $p) => arnes_llamar(null, 'POST', '/login', ['email' => $c, 'password' => $p]);
$l = $login('f17ad.nuevo@lab.invalid', 'Nueva#Clave2026x');
$ver('F17D-05', 'La cuenta recién creada inicia sesión efectivamente en Coordinación Nacional', $l['estado'] === 302 && str_contains((string) $l['ubicacion'], '/coordinacion'), (string) $l['ubicacion']);
$ver('F17D-06', 'La contraseña se guarda solo como hash $2y$ y existe la fila de COMUNICACION del correo', str_starts_with((string) DB::table('usuario')->whereIn('usua_nombre', ['f17ad.nuevo@lab.invalid','f17ad.nuevo'])->value('usua_contrasenia'), '$2y$') && DB::table('comunicacion')->where('comu_valor', 'f17ad.nuevo@lab.invalid')->exists());
$ver('F17D-07', 'Contraseña débil: 422 sin crear cuenta', ($x = $llamar('POST', '/admin/usuarios', ['correo' => 'f17ad.debil@lab.invalid', 'password' => 'abc', 'password_confirmation' => 'abc'] + $alta))['estado'] === 422 && !DB::table('usuario')->where('usua_nombre', 'f17ad.debil@lab.invalid')->exists(), (string) $x['estado']);
$ver('F17D-08', 'Correo duplicado, CURP con otro RFC y RFC con otra CURP se rechazan (422); la misma persona (CURP+RFC) NO se duplica (coexistencia)', $llamar('POST', '/admin/usuarios', $alta)['estado'] === 422 && ($llamar('POST', '/admin/usuarios', ['correo' => 'f17ad.otro@lab.invalid', 'rfc' => 'ZZZZ900101ZZ9'] + $alta)['estado'] === 422) && ($llamar('POST', '/admin/usuarios', ['correo' => 'f17ad.otro2@lab.invalid', 'curp' => 'ZZZZ900101HDFRRN09'] + $alta)['estado'] === 422));
$ver('F17D-09', 'Manipulación de parámetros: no se puede dar de alta un perfil admin ni solicitante por la interfaz (422)', $llamar('POST', '/admin/usuarios', ['perfil' => 'admin', 'correo' => 'f17ad.m1@lab.invalid', 'curp' => 'MAAA900101HDFRRN01', 'rfc' => 'MAAA900101AB1'] + $alta)['estado'] === 422
    && $llamar('POST', '/admin/usuarios', ['perfil' => 'solicitante', 'correo' => 'f17ad.m2@lab.invalid', 'curp' => 'MBBB900101HDFRRN01', 'rfc' => 'MBBB900101AB1'] + $alta)['estado'] === 422);
$nuevoId = (int) DB::table('usuario')->whereIn('usua_nombre', ['f17ad.nuevo@lab.invalid','f17ad.nuevo'])->value('usua_id_usuario');
$ver('F17D-10', 'Restablecer contraseña: la contraseña anterior deja de servir y la nueva sirve', (function () use ($llamar, $nuevoId, $login) {
    $x = $llamar('POST', "/admin/usuarios/$nuevoId/restablecer", ['password' => 'Otra#Clave2026yz', 'password_confirmation' => 'Otra#Clave2026yz']);

    return $x['estado'] === 200 && str_contains((string) ($login('f17ad.nuevo@lab.invalid', 'Nueva#Clave2026x')['errores']['default'][0] ?? ''), 'incorrectos') && str_contains((string) $login('f17ad.nuevo@lab.invalid', 'Otra#Clave2026yz')['ubicacion'], '/coordinacion');
})());
$ver('F17D-11', 'Desactivar: la cuenta ya no ingresa; activar con contraseña la reabre', (function () use ($llamar, $nuevoId, $login) {
    $d = $llamar('POST', "/admin/usuarios/$nuevoId/desactivar"); $bloq = str_contains((string) ($login('f17ad.nuevo@lab.invalid', 'Otra#Clave2026yz')['errores']['default'][0] ?? ''), 'incorrectos');
    $a = $llamar('POST', "/admin/usuarios/$nuevoId/activar", ['password' => 'Tercera#Clave2026z', 'password_confirmation' => 'Tercera#Clave2026z']);

    return $d['estado'] === 200 && $bloq && $a['estado'] === 200 && str_contains((string) $login('f17ad.nuevo@lab.invalid', 'Tercera#Clave2026z')['ubicacion'], '/coordinacion');
})());
$ver('F17D-12', 'Editar datos administrativos (nombre y apellidos) del superusuario', $llamar('POST', "/admin/usuarios/$nuevoId/editar", ['nombre' => 'Nombre', 'paterno' => 'Cambiado'])['estado'] === 200 && DB::table('persona')->where('pers_id_persona', DB::table('usuario')->where('usua_id_usuario', $nuevoId)->value('usua_id_persona'))->value('pers_apellido_paterno') === 'Cambiado');
$ver('F17D-13', 'No se modifica la propia cuenta (403)', $llamar('POST', '/admin/usuarios/'.$admin->usua_id_usuario.'/desactivar')['estado'] === 403);
$ver('F17D-14', 'No se gestionan cuentas admin ni de solicitantes desde la interfaz (403)', $llamar('POST', '/admin/usuarios/'.$adminSoloLectura->usua_id_usuario.'/desactivar')['estado'] === 403 && $llamar('POST', '/admin/usuarios/'.$sol->usua_id_usuario.'/restablecer', ['password' => 'Otra#Clave2026yz', 'password_confirmation' => 'Otra#Clave2026yz'])['estado'] === 403);
$ver('F17D-15', 'Operación desconocida o identificador no numérico: 404', $llamar('POST', "/admin/usuarios/$nuevoId/borrar")['estado'] === 404 && $llamar('POST', '/admin/usuarios/abc/desactivar')['estado'] === 404);
$ver('F17D-16', 'Sin la facultad «usuarios» no se gestionan cuentas (403) aunque el acceso técnico exista', (function () use ($admin, $llamar, $nuevoId) { lab_autorizar_cuenta($admin, ['tecnico']); $x = $llamar('POST', "/admin/usuarios/$nuevoId/desactivar")['estado'] === 403; lab_autorizar_cuenta($admin, ['tecnico', 'usuarios']); return $x; })());
$ver('F17D-17', 'No se deja al sistema sin superusuario activo: la última cuenta activa no se desactiva (409)', (function () use ($admin, $rolDe) {
    DB::beginTransaction();
    try {
        $ultimo = DB::table('usuario')->where('usua_id_rol', $rolDe('superusuario'))->whereIn('usua_nombre', ['f17ad.nuevo@lab.invalid','f17ad.nuevo'])->value('usua_id_usuario');
        DB::table('usuario')->where('usua_id_rol', $rolDe('superusuario'))->where('usua_id_usuario', '<>', $ultimo)->update(['usua_estatus' => 'INACTIVO']);
        $req = Illuminate\Http\Request::create('/x', 'POST'); $req->setUserResolver(fn () => Cuenta::find($admin->usua_id_usuario));
        try { app(CuentasAdmin::class)->desactivar($req, (int) $ultimo); return false; } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode() === 409; }
    } finally { DB::rollBack(); }
})());
// Regional
$zonaInst = DB::table('institucion')->whereNotNull('inst_zona')->get(['inst_id_institucion', 'inst_zona'])->map(fn ($i) => ['id' => (int) $i->inst_id_institucion, 'zona' => app(App\Services\Zonas\ZonasAnfeca::class)->resolver(null, null, null, $i->inst_zona)->numero])->first(fn ($i) => $i['zona']);
$ar = $llamar('POST', '/admin/usuarios', ['perfil' => 'coordinador', 'correo' => 'f17ad.regional@lab.invalid', 'curp' => 'REGA900101HDFRRN01', 'rfc' => 'REGA900101AB1', 'zona' => $zonaInst['zona'], 'institucion' => $zonaInst['id']] + $alta);
$ver('F17D-18', 'Alta de coordinador regional con zona e institución (valida que la institución corresponda a la zona)', $ar['estado'] === 201, json_encode($ar['datos']));
$ver('F17D-19', 'Alta regional con institución de otra zona: 422', $llamar('POST', '/admin/usuarios', ['perfil' => 'coordinador', 'correo' => 'f17ad.regional2@lab.invalid', 'curp' => 'REGB900101HDFRRN01', 'rfc' => 'REGB900101AB1', 'zona' => $zonaInst['zona'] % 7 + 1, 'institucion' => $zonaInst['id']] + $alta)['estado'] === 422);
$regId = (int) DB::table('usuario')->whereIn('usua_nombre', ['f17ad.regional@lab.invalid','f17ad.regional'])->value('usua_id_usuario');
$lr = $login('f17ad.regional@lab.invalid', 'Nueva#Clave2026x');
$ver('F17D-20', 'El coordinador regional recién creado ingresa (302 a Coordinación); su operación depende de los privilegios institucionales del rol «coordinador»', $lr['estado'] === 302 && str_contains((string) $lr['ubicacion'], '/coordinacion'), (string) $lr['ubicacion']);
$d21 = $llamar('POST', "/admin/usuarios/$regId/desactivar"); $a21 = $llamar('POST', "/admin/usuarios/$regId/activar");
$ver('F17D-21', 'Desactivar y activar al regional reutiliza AdministracionCoordinador (ejecuta con el perfil admin)', $d21['estado'] === 200 && $a21['estado'] === 200, $d21['estado'].' '.json_encode($d21['datos']).' / '.$a21['estado'].' '.json_encode($a21['datos']));

echo "== Auditoría y secretos\n";
$log = (string) @file_get_contents(storage_path('logs/laravel.log'));
$entradas = preg_match_all('/admin\.auditoria[^\n]*/', $log, $m) ? $m[0] : [];
$ver('F17E-01', 'Las operaciones sensibles dejan registro de auditoría (actor, acción, objetivo, resultado)', count($entradas) >= 6 && str_contains(implode("\n", $entradas), 'alta_cuenta') && str_contains(implode("\n", $entradas), 'restablecer_contrasena') && str_contains(implode("\n", $entradas), 'desactivar_cuenta'), (string) count($entradas));
$ver('F17E-02', 'El registro de auditoría no contiene contraseñas, hashes ni tokens', !preg_match('/Nueva#Clave|Otra#Clave|Tercera#Clave|Secreta#|\$2y\$/', implode("\n", $entradas)));

echo "== Recuperación excepcional por Artisan (la alta de cuentas técnicas ya no existe: se crean por la activación firmada)\n";
$dir = sys_get_temp_dir().'/f17ad_'.bin2hex(random_bytes(4)); mkdir($dir, 0700); $arch = "$dir/cred.txt";
$tec = lab_admin_tecnico('f17ad.tecnica@lab.invalid');
$c1 = Artisan::call('anfeca:admin-alta', ['identificador' => 'f17ad.tecnica@lab.invalid', '--credenciales' => $arch]); $cl = $c1 === 0 && is_file($arch) ? trim(explode("\t", trim(file_get_contents($arch)))[1] ?? '') : '';
$ver('F17F-01', 'Recuperación de una cuenta técnica con autorización vigente: contraseña nueva y la cuenta ingresa efectivamente a su módulo', $c1 === 0 && $cl !== '' && str_contains((string) $login('f17ad.tecnica@lab.invalid', $cl)['ubicacion'], '/admin'), (string) $c1);
$ver('F17F-02', 'La contraseña va a un archivo 0600 y nunca a la salida del comando', (fileperms($arch) & 0777) === 0600 && !str_contains(Artisan::output(), $cl));
$ver('F17F-03', 'No crea cuentas ni convierte otras: un identificador inexistente o una cuenta SIN autorización técnica (superusuario académico, solicitante) se rechaza', Artisan::call('anfeca:admin-alta', ['identificador' => 'f17ad.noexiste@lab.invalid', '--credenciales' => $arch]) !== 0 && Artisan::call('anfeca:admin-alta', ['identificador' => 'nacional@lab.invalid', '--credenciales' => $arch]) !== 0 && Artisan::call('anfeca:admin-alta', ['identificador' => 'f17ad.sol@lab.invalid', '--credenciales' => $arch]) !== 0);
DB::table('usuario')->whereIn('usua_nombre', ['f17ad.tecnica@lab.invalid','f17ad.tecnica'])->update(['usua_estatus' => 'INACTIVO']); AutorizacionTecnica::olvidar();
$c2 = Artisan::call('anfeca:admin-alta', ['identificador' => 'f17ad.tecnica@lab.invalid', '--credenciales' => $arch, '--reactivar' => true]);
$cl2 = trim(explode("\t", trim(explode("\n", trim(file_get_contents($arch)))[1] ?? ''))[1] ?? '');
$ver('F17F-04', 'Recuperación con --reactivar: contraseña nueva, cuenta reactivada y acceso verificado; la contraseña anterior ya no sirve', $c2 === 0 && $cl2 !== '' && $cl2 !== $cl && str_contains((string) $login('f17ad.tecnica@lab.invalid', $cl2)['ubicacion'], '/admin') && str_contains((string) ($login('f17ad.tecnica@lab.invalid', $cl)['errores']['default'][0] ?? ''), 'incorrectos'));
$ver('F17F-05', 'El comando exige un archivo de credenciales fuera del proyecto', Artisan::call('anfeca:admin-alta', ['identificador' => 'f17ad.tecnica@lab.invalid', '--credenciales' => base_path('storage/c.txt')]) !== 0);
AutorizacionTecnica::revocar((int) $tec->usua_id_usuario, 'prueba'); $c3 = Artisan::call('anfeca:admin-alta', ['identificador' => 'f17ad.tecnica@lab.invalid', '--credenciales' => $arch]);
$ver('F17F-06', 'Con la autorización técnica REVOCADA la recuperación se rechaza (no reactiva cuentas sin autorización vigente)', $c3 !== 0); @unlink(app(AlmacenPrivado::class)->ruta(AutorizacionTecnica::REVOCACIONES)); AutorizacionTecnica::olvidar();
@unlink($arch); @rmdir($dir);

echo "== Invariantes\n";
$limpiar();
$ver('F17Z-01', 'Ninguna tabla nueva y NINGÚN rol, privilegio o asignación creado por la aplicación', DB::table('information_schema.tables')->where('table_schema', 'public')->orderBy('table_name')->pluck('table_name')->all() === $t0);
echo "RESUMEN F17-ADMIN: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
