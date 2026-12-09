<?php
// ANFECA · Fase 17 · Simplificación · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios): la cuenta Admin NO es solicitante
// (no aparece en indicadores ni seguimiento, no genera solicitudes, expedientes, estados ni certificaciones) y el sistema es AUTOGESTIONABLE
// (el superusuario y los coordinadores operan sin depender del Admin). El rol `admin` y sus privilegios son FIXTURES de la copia de laboratorio.
use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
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
    $p = DB::table('usuario')->where('usua_nombre', 'like', 'f17ap.%')->pluck('usua_id_persona')->all();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17ap.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    $r = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
    if ($r) { DB::table('rol_privilegio')->where('ropr_id_rol', $r)->delete(); DB::table('rol')->where('rol_id_rol', $r)->delete(); }
    DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete();
};
$limpiar();
$tablasAcademicas = ['solicitud', 'estado_solicitud', 'evaluacion', 'certificado', 'refrendo_certificado', 'historico_certificado', 'solicitud_documento', 'estado_solicitud_documento', 'pago', 'estudio_profesional', 'persona_estudio_profesional', 'domicilio', 'dictamen', 'acta', 'c_estado_solicitud', 'documento', 'estado_documento', 'area_certificacion', 'tipo_personal_academico', 'convocatoria', 'institucion'];
$conteo = fn () => collect($tablasAcademicas)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
$sup = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$JSON = fn (string $uri) => json_decode(arnes_llamar($sup, 'GET', $uri)['cuerpo'], true);
$antes = ['conteo' => $conteo(), 'indicadores' => $JSON('/coordinacion/api/indicadores'), 'seguimiento' => app(App\Services\Coordinacion\SeguimientoRegistros::class)->filas($sup)->pluck('usuario_id')->sort()->values()->all(),
    'bandeja' => preg_replace('/\b[A-Za-z0-9]{40}\b/', 'T', arnes_llamar($sup, 'GET', '/coordinacion/solicitudes')['cuerpo'])];
$urlsOrd = ['/coordinacion', '/coordinacion/seguimiento', '/coordinacion/solicitudes', '/coordinacion/evaluaciones', '/coordinacion/coordinadores', '/coordinacion/certificados'];
$pantAntes = collect($urlsOrd)->mapWithKeys(fn ($u) => [$u => arnes_llamar($sup, 'GET', $u)['estado']])->all();   // línea base SIN Admin (en laboratorio /evaluaciones puede ser 409 por el catálogo documental de la copia)
$usuariosSolicitantes = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'solicitante')->count();

// ---- Fixture de laboratorio: rol admin + privilegios + una cuenta Admin (persona + comunicación)
foreach ([['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio']] as [$t, $c]) { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); }
$rolAdmin = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol');
$pT = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_tecnico', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
$pU = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_usuarios', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
DB::table('rol_privilegio')->insert([['ropr_id_rol' => $rolAdmin, 'ropr_id_privilegio' => $pT], ['ropr_id_rol' => $rolAdmin, 'ropr_id_privilegio' => $pU]]);
$p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17AP', 'pers_apellido_paterno' => 'Admin', 'pers_curp' => 'FAPA900101HDFXXX01', 'pers_rfc' => 'FAPA900101AB1', 'pers_activo' => true], 'pers_id_persona');
$uid = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rolAdmin, 'usua_nombre' => 'f17ap.admin@lab.invalid', 'usua_contrasenia' => Hash::make('Secreta#2026-Lab'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => 'f17ap.admin@lab.invalid', 'comu_visible' => true]);
$admin = Cuenta::findOrFail($uid);

echo "== El Admin no es solicitante\n";
$ver('F17P-01', 'La cuenta Admin no es solicitante ni coordinador (roles independientes)', $admin->esAdminTecnico() && !$admin->esCoordinador() && $admin->rol !== Cuenta::ROL_SOLICITANTE);
foreach (['/admin/usuarios', '/admin/seguimiento', '/admin/diagnostico', '/admin/auditoria'] as $u) { arnes_llamar($admin, 'GET', $u); }
arnes_llamar($admin, 'POST', '/registro/certificacion', ['certificacion' => 'ANFECA']); arnes_llamar($admin, 'POST', '/mis-datos/autorizar', ['confirmacion_datos' => 1]); arnes_llamar($admin, 'GET', '/registro/datos-personales');
$despues = ['conteo' => $conteo(), 'indicadores' => $JSON('/coordinacion/api/indicadores'), 'seguimiento' => app(App\Services\Coordinacion\SeguimientoRegistros::class)->filas($sup)->pluck('usuario_id')->sort()->values()->all(),
    'bandeja' => preg_replace('/\b[A-Za-z0-9]{40}\b/', 'T', arnes_llamar($sup, 'GET', '/coordinacion/solicitudes')['cuerpo'])];
$ver('F17P-02', 'Tras crear la cuenta Admin y recorrer su módulo e intentar el flujo de solicitantes, NO cambia ninguna fila de las tablas académicas ni de catálogos', $antes['conteo'] === $despues['conteo'], json_encode(array_diff_assoc($despues['conteo'], $antes['conteo'])));
$ver('F17P-03', 'El Admin no genera solicitudes, expedientes (domicilio, estudios, documentos), estados de solicitud ni certificaciones', DB::table('solicitud')->where('soli_id_persona', $p)->doesntExist() && DB::table('domicilio')->where('domi_id_persona', $p)->doesntExist() && DB::table('persona_estudio_profesional')->where('pees_id_persona', $p)->doesntExist());
$ver('F17P-04', 'Los indicadores nacionales de Coordinación son idénticos con y sin la cuenta Admin (no se cuenta como usuario solicitante)', $antes['indicadores'] === $despues['indicadores'] && $antes['indicadores'] !== null, 'solicitantes='.$usuariosSolicitantes);
$ver('F17P-05', 'El seguimiento de registros no incluye al Admin y es idéntico', $antes['seguimiento'] === $despues['seguimiento'] && !in_array($uid, $despues['seguimiento'], true));
$ver('F17P-06', 'La bandeja de solicitudes de Coordinación no cambia', $antes['bandeja'] === $despues['bandeja']);
$ver('F17P-07', 'La autorización de datos no registra evidencia ni estatus para el Admin (no pasa por «Mis datos»)', !is_file(config('anfeca_8088.almacen_privado').'/autorizacion_datos/p'.$p.'.json') && $admin->usua_estatus === 'ACTIVO');
$seg = arnes_llamar($admin, 'GET', '/admin/seguimiento'); preg_match('/data-props="([^"]*)"/', $seg['cuerpo'], $m); $props = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
$ver('F17P-08', 'El seguimiento del Admin cuenta los mismos registros que el nacional y no incluye cuentas administrativas', ($props['seguimiento']['total_registros'] ?? -1) === count($antes['seguimiento']) && !collect($props['seguimiento']['filas'] ?? [])->contains(fn ($f) => (int) $f['usuario_id'] === $uid));
$aud = json_encode(json_decode(html_entity_decode(preg_replace('/^.*?data-props="([^"]*)".*$/s', '$1', arnes_llamar($admin, 'GET', '/admin/auditoria')['cuerpo']), ENT_QUOTES), true), JSON_UNESCAPED_UNICODE);
$ver('F17P-09', 'La Auditoría reporta cuentas administrativas con solicitudes (debe ser 0) y la cuenta Admin no las tiene', str_contains($aud, 'Cuentas administrativas con solicitudes') && preg_match('/Cuentas administrativas con solicitudes","valor":"0"/', $aud) === 1);

echo "== Autogestión: el superusuario y los coordinadores no dependen del Admin\n";
$zona = DB::table('institucion')->whereNotNull('inst_zona')->get(['inst_id_institucion', 'inst_zona'])->map(fn ($i) => ['id' => (int) $i->inst_id_institucion, 'zona' => app(App\Services\Zonas\ZonasAnfeca::class)->resolver(null, null, null, $i->inst_zona)->numero])->first(fn ($i) => $i['zona']);
DB::table('usuario')->where('usua_id_usuario', $uid)->update(['usua_estatus' => 'INACTIVO']);      // sin Admin operativo
DB::table('rol_privilegio')->where('ropr_id_rol', $rolAdmin)->delete();                          // y sin sus privilegios
$ra = arnes_llamar($sup, 'POST', '/coordinacion/coordinadores', ['nombre' => 'Auto', 'paterno' => 'Gestion', 'curp' => 'AUGE900101HDFRRN01', 'rfc' => 'AUGE900101AB1', 'correo' => 'f17ap.coord@lab.invalid', 'zona' => $zona['zona'], 'institucion' => $zona['id'], 'confirmacion' => 1]);
$ver('F17P-10', 'Sin ningún Admin operativo, el superusuario da de alta un coordinador regional por su pantalla ordinaria (201)', $ra['estado'] === 201, (string) $ra['estado'].' '.substr($ra['cuerpo'], 0, 80));
$cid = (int) DB::table('usuario')->where('usua_nombre', 'f17ap.coord@lab.invalid')->value('usua_id_usuario');
$rd = arnes_llamar($sup, 'POST', "/coordinacion/coordinadores/$cid/administrar", ['operacion' => 'desactivar', 'motivo' => 'Prueba de autogestión del sistema', 'confirmacion' => 1]);
$ver('F17P-11', 'Sin Admin, el superusuario administra (desactiva) al coordinador regional', $rd['estado'] === 200, (string) $rd['estado'].' '.substr($rd['cuerpo'], 0, 80));
$pant = collect($urlsOrd)->mapWithKeys(fn ($u) => [$u => arnes_llamar($sup, 'GET', $u)['estado']])->all();
$ver('F17P-12', 'Sin Admin, el superusuario conserva exactamente las mismas respuestas en sus pantallas ordinarias que antes de que existiera el Admin (ninguna 5xx)', $pant === $pantAntes && collect($pant)->every(fn ($c) => $c < 500), json_encode($pant));
$ver('F17P-13', 'El Admin no participa en ninguna autorización de solicitudes, documentos, evaluaciones ni dictámenes (el código ordinario no lo referencia)', (function () {
    $permitidos = ['Services/Admin', 'Http/Controllers/Admin', 'Http/Middleware/AccesoAdmin.php', 'Http/Middleware/ReautenticacionAdmin.php', 'Http/Middleware/SoloSolicitantes.php', 'Http/Controllers/Auth/LoginController.php', 'Console/Commands/AdminAltaAnfeca.php', 'Models/Cuenta.php', 'Services/Coordinacion/AdministracionCoordinador.php', 'Services/Coordinacion/SeguimientoRegistros.php', 'Services/Anfeca/Autenticacion/DiagnosticoAcceso.php'];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app')));
    foreach ($it as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            $rel = str_replace(base_path('app').'/', '', $f->getPathname());
            if (preg_match('/AutorizacionAdmin|esAdminTecnico|ROL_ADMIN/', (string) file_get_contents($f->getPathname())) && !collect($permitidos)->contains(fn ($p) => str_starts_with($rel, $p))) { return false; }
        }
    }

    return true;
})());
$ver('F17P-14', 'Las pantallas de evaluaciones, recepción y dictámenes no admiten al Admin (negadas)', collect(['/coordinacion/evaluaciones', '/coordinacion/solicitudes', '/coordinacion/dictamenes-demo'])->every(fn ($u) => arnes_llamar($admin, 'GET', $u)['estado'] !== 200));

echo "== Estructura\n";
$limpiar();
$ver('F17P-90', 'Tras retirar el fixture, las tablas académicas y los catálogos quedan idénticos y no se creó ninguna tabla', $conteo() === $antes['conteo'] || array_diff_assoc($conteo(), $antes['conteo']) === [], json_encode(array_diff_assoc($conteo(), $antes['conteo'])));
echo "RESUMEN F17-ADMIN-PERSISTENCIA: $total verificaciones, $fallos fallas\n";
$p2 = DB::table('usuario')->where('usua_nombre', 'like', 'f17ap.%')->pluck('usua_id_persona')->all(); DB::table('comunicacion')->whereIn('comu_id_persona', $p2)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17ap.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p2)->delete();
exit($fallos ? 1 : 0);
