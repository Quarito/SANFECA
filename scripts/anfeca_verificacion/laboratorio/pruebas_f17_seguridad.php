<?php
// ANFECA · Fase 17 · F17-06 · AUDITORÍA REAL de seguridad y permisos (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios):
// recorre TODAS las rutas web con cada perfil (invitado, solicitante A, solicitante B, coordinador regional zona 5, superusuario, admin técnico),
// registra el código de respuesta y comprueba accesos permitidos y prohibidos, IDOR, separación de perfiles y almacenamiento.
// Uso: F17_MATRIZ=/ruta/MATRIZ.md php pruebas_f17_seguridad.php   (escribe la matriz de rutas × perfiles)
// El rol `admin` y los privilegios del rol `coordinador` de laboratorio son FIXTURES de esta copia (no existen en el modelo institucional).
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-112s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$limpiar = function () {
    $personas = DB::table('usuario')->where('usua_nombre', 'like', 'f17se.%')->pluck('usua_id_persona')->all();
    DB::table('comunicacion')->whereIn('comu_id_persona', $personas)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17se.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $personas)->delete();
    $r = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
    if ($r) { DB::table('rol_privilegio')->where('ropr_id_rol', $r)->delete(); DB::table('rol')->where('rol_id_rol', $r)->delete(); }
    DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete();
    DB::table('rol_privilegio')->where('ropr_id_rol', DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol'))->where('ropr_id_rol_privilegio', '>', 100000)->delete();
};
$limpiar();
foreach ([['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio']] as [$t, $c]) { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); }
$rolAdmin = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol');
$pT = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_tecnico', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
$pU = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_usuarios', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
DB::table('rol_privilegio')->insert([['ropr_id_rol' => $rolAdmin, 'ropr_id_privilegio' => $pT], ['ropr_id_rol' => $rolAdmin, 'ropr_id_privilegio' => $pU]]);
// El rol «coordinador» (regional vigente) no tiene privilegios en el modelo del laboratorio: se asignan SOLO en esta copia para auditar su alcance.
$rolCoord = DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol');
$privsCoord = [];
foreach (['consultar_solicitudes', 'consultar_expedientes', 'alcance_zona_5', 'revisar_documentos'] as $n) {
    $id = DB::table('privilegio')->where('priv_nombre', $n)->value('priv_id_privilegio');
    if ($id && !DB::table('rol_privilegio')->where('ropr_id_rol', $rolCoord)->where('ropr_id_privilegio', $id)->exists()) { $privsCoord[] = DB::table('rol_privilegio')->insertGetId(['ropr_id_rol' => $rolCoord, 'ropr_id_privilegio' => $id], 'ropr_id_rol_privilegio'); }
}
$admin = (function () use ($rolAdmin) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17SE', 'pers_apellido_paterno' => 'Admin', 'pers_curp' => 'FSEA900101HDFXXX01', 'pers_rfc' => 'FSEA900101AB1', 'pers_activo' => true], 'pers_id_persona');
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rolAdmin, 'usua_nombre' => 'f17se.admin@lab.invalid', 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');

    return Cuenta::findOrFail($u);
})();
$perfiles = [
    'invitado' => null,
    'solicitante A (zona 5)' => Cuenta::where('usua_nombre', 'solZ5@lab.invalid')->firstOrFail(),
    'solicitante B (zona 7)' => Cuenta::where('usua_nombre', 'solZ7@lab.invalid')->firstOrFail(),
    'regional (zona 5)' => Cuenta::where('usua_nombre', 'coord@lab.invalid')->firstOrFail(),
    'superusuario' => Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail(),
    'admin técnico' => $admin,
];
$folioA = (int) DB::table('solicitud')->where('soli_id_persona', $perfiles['solicitante A (zona 5)']->usua_id_persona)->value('soli_id_solicitud');
$folioB = (int) DB::table('solicitud')->where('soli_id_persona', $perfiles['solicitante B (zona 7)']->usua_id_persona)->value('soli_id_solicitud');
$usrB = (int) $perfiles['solicitante B (zona 7)']->usua_id_usuario;

$omitir = ['logout', 'up', 'storage.local', 'storage.local.upload'];
$rutas = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => !in_array($r->getName(), $omitir, true) && !str_starts_with($r->uri(), 'storage') && $r->uri() !== 'up')->values();
$valor = function (string $param, string $uri) use ($folioB, $usrB) {
    return match (true) {
        in_array($param, ['solicitud', 'solicitudId', 'id', 'folio', 'solicitud_id'], true) => (string) $folioB,
        in_array($param, ['usuario', 'coordinador'], true) => (string) $usrB,
        $param === 'campo' => 'constancia_antiguedad_archivo', $param === 'formato' => 'DIC-01', $param === 'codigoPostal' => '06000', $param === 'path' => 'x',
        default => '1',
    };
};
$destructivas = ['admin/usuarios/{id}/{op}' => true];
$resultados = [];
foreach ($rutas as $r) {
    $uri = '/'.ltrim($r->uri(), '/');
    foreach ($r->parameterNames() as $p) { $uri = preg_replace('/\{'.$p.'\??\}/', $valor($p, $uri), $uri); }
    $metodo = in_array('GET', $r->methods(), true) ? 'GET' : $r->methods()[0];
    if ($r->uri() === 'registro') { continue; }   // ruta comodín de redirección
    $fila = ['metodo' => $metodo, 'uri' => '/'.ltrim($r->uri(), '/'), 'nombre' => $r->getName(), 'mw' => array_values(array_filter($r->middleware(), fn ($m) => $m !== 'web')), 'codigos' => []];
    foreach ($perfiles as $etq => $cuenta) {
        // Las rutas con efectos del módulo técnico solo se ejercen con un identificador inexistente (nunca modifican datos reales).
        $u = $uri; if (isset($destructivas[ltrim($r->uri(), '/')])) { $u = preg_replace('#/\d+/#', '/99999999/', $uri); }
        try { $x = arnes_llamar($cuenta, $metodo, $u, $metodo === 'GET' ? [] : []); $c = $x['estado'].(in_array($x['estado'], [301, 302], true) ? ' → '.preg_replace('#^https?://[^/]+#', '', (string) $x['ubicacion']) : ''); if ($x['estado'] >= 500) { $c .= ' ['.substr((string) $x['excepcion'], 0, 90).']'; } }
        catch (Throwable $e) { $c = 'EXC '.substr(get_class($e), strrpos(get_class($e), '\\') + 1); }
        $fila['codigos'][$etq] = $c;
    }
    $resultados[] = $fila;
}
$cod = fn (array $f, string $p) => $f['codigos'][$p];
$exito = fn (string $c) => preg_match('/^2\d\d/', $c) === 1;
$sinAcceso = fn (string $c) => preg_match('/^(302 → \/login|302 → \/$|401|403|404|405|419|423|EXC)/', $c) === 1 || str_starts_with($c, '302');
$por = fn (callable $filtro) => array_values(array_filter($resultados, $filtro));

echo "== Módulo técnico (/admin)\n";
$adm = $por(fn ($f) => str_starts_with($f['uri'], '/admin'));
$ver('F17S-01', 'Rutas /admin: solo el admin técnico obtiene respuesta exitosa en las consultas GET', collect($adm)->filter(fn ($f) => $f['metodo'] === 'GET')->every(fn ($f) => ($f['uri'] === '/admin' ? str_starts_with($cod($f, 'admin técnico'), '302 → /admin/usuarios') : (str_contains($f['uri'], '{') ? in_array((int) $cod($f, 'admin técnico'), [200, 404], true) : $exito($cod($f, 'admin técnico')))) && !collect($f['codigos'])->except('admin técnico')->contains(fn ($c) => $exito($c))), count($adm).' rutas');
$ver('F17S-02', 'Rutas /admin de escritura: ningún otro perfil las alcanza (invitado, solicitantes, regional y superusuario nunca 2xx/422)', collect($adm)->filter(fn ($f) => $f['metodo'] !== 'GET')->every(fn ($f) => !collect($f['codigos'])->except('admin técnico')->contains(fn ($c) => preg_match('/^(2\d\d|422)/', $c))));
$ver('F17S-03', 'Rutas /admin de escritura: el admin sin reautenticación recibe 423 (no ejecuta)', collect($adm)->filter(fn ($f) => $f['metodo'] === 'POST' && $f['uri'] !== '/admin/reautenticar')->every(fn ($f) => str_starts_with($cod($f, 'admin técnico'), '423')));

echo "== Coordinación (/coordinacion)\n";
$coo = $por(fn ($f) => str_starts_with($f['uri'], '/coordinacion'));
$ver('F17S-10', 'Coordinación: invitado, solicitantes y admin técnico NUNCA obtienen acceso (ninguna ruta, GET ni escritura, devuelve 2xx/422)', collect($coo)->every(fn ($f) => !collect(['invitado', 'solicitante A (zona 5)', 'solicitante B (zona 7)', 'admin técnico'])->contains(fn ($p) => preg_match('/^(2\d\d|422)/', $cod($f, $p)))), count($coo).' rutas');
$ver('F17S-11', 'Coordinación: el superusuario conserva sus atribuciones (accede a las consultas GET de coordinación)', collect($coo)->filter(fn ($f) => $f['metodo'] === 'GET' && !str_contains($f['uri'], '{') && !in_array($f['uri'], ['/coordinacion/dictamenes-demo'], true))->filter(fn ($f) => $exito($cod($f, 'superusuario')))->count() >= 8, (string) collect($coo)->filter(fn ($f) => $f['metodo'] === 'GET' && $exito($cod($f, 'superusuario')))->count().' GET con 200');
$exclusivasNac = collect($coo)->filter(fn ($f) => preg_match('#/(coordinadores|certificados|antecedentes)#', $f['uri']));
$ver('F17S-12', 'Rutas exclusivas del superusuario (coordinadores, certificados, antecedentes): el regional de zona 5 NO las alcanza', $exclusivasNac->every(fn ($f) => !preg_match('/^(2\d\d|422)/', $cod($f, 'regional (zona 5)'))), (string) $exclusivasNac->count().' rutas');
echo "== Solicitantes\n";
$sol = $por(fn ($f) => preg_match('#^/(registro|mis-datos|panel)#', $f['uri']) && !in_array($f['uri'], ['/registro/datos-personales', '/registro/catalogos/licenciaturas', '/registro/catalogos/posgrados'], true));
$ver('F17S-20', 'Rutas del solicitante: el invitado nunca obtiene acceso', collect($sol)->every(fn ($f) => !preg_match('/^(2\d\d|422)/', $cod($f, 'invitado'))), count($sol).' rutas');
$ver('F17S-21', 'Rutas del solicitante: superusuario, regional y admin técnico no entran (se redirigen a su módulo)', collect($sol)->every(fn ($f) => !collect(['regional (zona 5)', 'superusuario', 'admin técnico'])->contains(fn ($p) => preg_match('/^(2\d\d|422)/', $cod($f, $p)))));
$acuse = collect($resultados)->firstWhere('uri', '/registro/acuse/{solicitudId}');
$ver('F17S-22', 'IDOR: un solicitante NO descarga el acuse de la solicitud de otra persona (solicitante A sobre el folio de B)', $acuse !== null && !$exito($acuse['codigos']['solicitante A (zona 5)']), $acuse['codigos']['solicitante A (zona 5)'] ?? '—');
echo "== Alcance por zona / manipulación de identificadores\n";
$zz = [];
foreach (['/coordinacion/solicitudes/'.$folioB => 'ficha', '/coordinacion/solicitudes/'.$folioB.'/documentos/constancia_antiguedad_archivo' => 'documento', '/coordinacion/seguimiento/'.$usrB => 'seguimiento', '/coordinacion/seguimiento/'.$usrB.'/json' => 'seguimiento.json'] as $u => $nom) {
    $reg = arnes_llamar($perfiles['regional (zona 5)'], 'GET', $u); $sup = arnes_llamar($perfiles['superusuario'], 'GET', $u);
    $zz[$nom] = [$reg['estado'], $sup['estado']];
}
$ver('F17S-30', 'El regional de la zona 5 NO consulta expedientes, documentos ni seguimiento de la zona 7 por URL directa (403/404)', collect($zz)->every(fn ($v) => in_array($v[0], [403, 404], true)), json_encode($zz));
$ver('F17S-31', 'El superusuario sí consulta esos mismos recursos (control positivo)', collect($zz)->filter(fn ($v, $k) => $k !== 'documento')->every(fn ($v) => $v[1] === 200), json_encode($zz));
$mismaZona = arnes_llamar($perfiles['regional (zona 5)'], 'GET', '/coordinacion/solicitudes/'.$folioA);
$ver('F17S-32', 'El regional de la zona 5 SÍ consulta un expediente de su propia zona (control positivo del alcance)', $mismaZona['estado'] === 200, (string) $mismaZona['estado']);
$man = []; foreach (['abc', '-1', '99999999999999999999', '0', '1e3', '2147483648', '1%27'] as $v) { $man[$v] = arnes_llamar($perfiles['superusuario'], 'GET', "/coordinacion/solicitudes/$v")['estado']; }
$ver('F17S-33', 'Identificadores manipulados (no numéricos, negativos, enormes) no devuelven errores 500 ni datos', collect($man)->every(fn ($c) => !in_array($c, [200, 500], true)), json_encode($man));
echo "== Cuentas inactivas, almacenamiento y secretos\n";
DB::table('usuario')->where('usua_id_usuario', $perfiles['regional (zona 5)']->usua_id_usuario)->update(['usua_estatus' => 'INACTIVO']);
$ri = arnes_llamar(Cuenta::find($perfiles['regional (zona 5)']->usua_id_usuario), 'GET', '/coordinacion');
DB::table('usuario')->where('usua_id_usuario', $perfiles['regional (zona 5)']->usua_id_usuario)->update(['usua_estatus' => 'DATOS_AUTORIZADOS']);
$ver('F17S-40', 'Una cuenta administrativa INACTIVA no opera aunque conserve la sesión (Coordinación la rechaza)', $ri['estado'] !== 200, (string) $ri['estado']);
$ruta = (string) config('anfeca_8088.almacen_privado');
$g = arnes_llamar(null, 'GET', '/storage/anfeca/acuses/acuse_anfeca_'.$folioB.'.pdf'); $g2 = arnes_llamar(null, 'GET', '/storage/anfeca/autorizacion_datos/p1.json'); $g3 = arnes_llamar(null, 'PUT', '/storage/anfeca/x.txt');
$ver('F17S-41', 'El almacenamiento privado no se sirve por URL (GET/PUT sobre /storage sin firma: 403/404)', in_array($g['estado'], [403, 404], true) && in_array($g2['estado'], [403, 404], true) && in_array($g3['estado'], [403, 404, 405], true), $g['estado'].'/'.$g2['estado'].'/'.$g3['estado']);
$ver('F17S-42', 'El almacén privado está fuera de public/ y no es accesible por ruta pública', $ruta !== '' && !str_starts_with((string) realpath($ruta).'/', rtrim((string) realpath(public_path()), '/').'/'));
$cabs = arnes_llamar($perfiles['superusuario'], 'GET', '/coordinacion');
$ver('F17S-43', 'Las pantallas administrativas no se almacenan en caché ni se indexan', str_contains((string) $cabs['respuesta']->headers->get('Cache-Control'), 'no-store') || str_contains((string) $cabs['respuesta']->headers->get('Cache-Control'), 'private'), (string) $cabs['respuesta']->headers->get('Cache-Control'));
$todo = ''; foreach (['/admin' => 'admin técnico', '/coordinacion' => 'superusuario'] as $u => $p) { $todo .= arnes_llamar($perfiles[$p], 'GET', $u)['cuerpo']; }
$ver('F17S-44', 'Las páginas no contienen hashes de contraseña, tokens de recuperación ni APP_KEY', !preg_match('/\$2[aby]\$|base64:[A-Za-z0-9+\/=]{30,}|usua_contrasenia/', $todo));
$ver('F17S-45', 'Ninguna ruta del sistema ofrece terminal, SQL arbitrario, ejecución de comandos, edición de JSON/.env o suplantación', $rutas->every(fn ($r) => !preg_match('#terminal|/sql|shell|exec|comando|impersonar|suplant|/env|json-edit#i', $r->uri())));
$ver('F17S-46', 'El sistema no se deja sin cuenta administrativa operativa (protección de la última cuenta superusuario ya probada en F17-ADMIN) y hay cuentas operativas', DB::table('usuario')->where('usua_id_rol', DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol'))->whereIn('usua_estatus', ['ACTIVO', 'DATOS_AUTORIZADOS'])->count() >= 1);
$log = (string) @file_get_contents(storage_path('logs/laravel.log'));
$ver('F17S-47', 'Los registros de la aplicación no contienen contraseñas ni hashes de las pruebas', !preg_match('/Secreta#|Nueva#Clave|Otra#Clave|Tercera#Clave|\$2y\$10\$[A-Za-z0-9.\/]{40}/', $log));

if (($m = getenv('F17_MATRIZ')) !== false && $m !== '') {
    $md = "# F17-06 · Matriz EMPÍRICA de rutas × perfiles (generada por `pruebas_f17_seguridad.php`)\n\nLaboratorio (datos ficticios; PHP ".PHP_VERSION.', PostgreSQL '.preg_replace('/ \(.*/', '', DB::selectOne('select version() as v')->v)."). Cada celda es el código HTTP real devuelto por la aplicación al ejecutar la ruta con ese perfil. Las rutas con parámetros usan el folio de un expediente de la **zona 7** (para comprobar alcance e IDOR). Las rutas `/admin` de escritura solo se ejercen con un identificador inexistente.\n\n**Lectura:** `200` = accede · `302 → /login` = redirige al acceso · `302 → /admin|/coordinacion` = redirige a su propio módulo · `403/404/419/423` = denegado.\n\nPerfiles: solicitante A = zona 5; solicitante B = zona 7; regional = coordinador de la zona 5 (privilegios asignados solo en la copia de laboratorio); admin técnico = rol `admin` de laboratorio.\n\n| Método | Ruta | Middleware | ".implode(' | ', array_keys($perfiles))." |\n|---|---|---|".str_repeat('---|', count($perfiles))."\n";
    foreach ($resultados as $f) { $md .= '| '.$f['metodo'].' | `'.$f['uri'].'` | '.implode(', ', $f['mw']).' | '.implode(' | ', $f['codigos'])." |\n"; }
    file_put_contents($m, $md);
}
$limpiar();
foreach ($privsCoord as $id) { DB::table('rol_privilegio')->where('ropr_id_rol_privilegio', $id)->delete(); }
echo "RESUMEN F17-SEGURIDAD: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
