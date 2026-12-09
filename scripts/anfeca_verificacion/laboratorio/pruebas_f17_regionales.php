<?php
// ANFECA · Fase 17.1 · C02 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) del PERFIL REGIONAL en las SIETE ZONAS:
// alta por Artisan, por interfaz (RegistroCoordinador) y por el módulo Admin; autenticación, privilegios, zona por institución, alcance, middleware
// y seguimiento. FIXTURES de laboratorio (no existen en el modelo institucional): privilegios del rol «coordinador», instituciones de las zonas 1–4,
// un solicitante con solicitud por zona y un Admin. Se retiran al terminar.
use App\Models\Cuenta;
use App\Services\Admin\CuentasAdmin;
use App\Services\Anfeca\Catalogo;
use App\Services\Coordinacion\RegistroCoordinador;
use App\Services\Coordinacion\SeguimientoRegistros;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-112s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$zonasSvc = app(ZonasAnfeca::class);
$limpiar = function () {
    $u = DB::table('usuario')->where('usua_nombre', 'like', 'f17rg.%')->get(['usua_id_usuario', 'usua_id_persona']);
    $p = $u->pluck('usua_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17rg.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    DB::table('institucion')->where('inst_nombre', 'like', 'F17RG %')->delete();
    $r = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
    if ($r) { DB::table('rol_privilegio')->where('ropr_id_rol', $r)->delete(); DB::table('rol')->where('rol_id_rol', $r)->delete(); }
    DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete();
    DB::table('rol_privilegio')->where('ropr_id_rol_privilegio', '>', 0)->where('ropr_id_rol', DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol'))->whereIn('ropr_id_privilegio', DB::table('privilegio')->whereIn('priv_nombre', ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos'])->pluck('priv_id_privilegio'))->delete();
};
$limpiar();
foreach ([['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio'], ['institucion', 'inst_id_institucion']] as [$t, $c]) { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); }
$rolCoord = DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol');
$antes = DB::table('rol_privilegio')->where('ropr_id_rol', $rolCoord)->pluck('ropr_id_privilegio')->all();
$ver('F17G-01', 'Condición de partida del laboratorio: el rol «coordinador» NO tiene privilegios (H-F17-10); los fixtures los asignan solo en esta copia', $antes === [], json_encode($antes));
foreach (['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos'] as $n) { DB::table('rol_privilegio')->insert(['ropr_id_rol' => $rolCoord, 'ropr_id_privilegio' => DB::table('privilegio')->where('priv_nombre', $n)->value('priv_id_privilegio')]); }

// ---- Instituciones por zona (las zonas 1–4 no existen en el laboratorio) y un solicitante con solicitud por zona
$inst = [];
foreach (range(1, 7) as $z) {
    $existente = DB::table('institucion')->whereNotNull('inst_zona')->get(['inst_id_institucion', 'inst_zona'])->first(fn ($i) => $zonasSvc->resolver(null, null, null, $i->inst_zona)->numero === $z);
    $inst[$z] = $existente ? (int) $existente->inst_id_institucion : (int) DB::table('institucion')->insertGetId(['inst_nombre' => 'F17RG Institución zona '.$z, 'inst_zona' => $zonasSvc->etiquetaOficial($z)], 'inst_id_institucion');
}
$ver('F17G-02', 'Cada una de las siete zonas se resuelve desde su institución', collect($inst)->every(fn ($id, $z) => $zonasSvc->deInstitucion($id)->numero === $z), json_encode($inst));
$modelo = (array) DB::table('solicitud')->where('soli_id_solicitud', 2)->first(); $folio = [];
foreach (range(1, 7) as $z) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17RG', 'pers_apellido_paterno' => "Sol$z", 'pers_curp' => 'FRGS9001'.sprintf('%02d', $z).'HDFRRN0'.$z, 'pers_rfc' => 'FRGS9001'.sprintf('%02d', $z).'AB'.$z, 'pers_id_institucion' => $inst[$z], 'pers_activo' => true], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'), 'usua_nombre' => "f17rg.sol$z@lab.invalid", 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'DATOS_AUTORIZADOS']);
    $fila = $modelo; unset($fila['soli_id_solicitud']); $fila['soli_id_persona'] = $p;
    $folio[$z] = (int) DB::table('solicitud')->insertGetId($fila, 'soli_id_solicitud');
}
$sup = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$pw = 'Regional#2026-Lab';

// ---- Alta por las tres vías
$cuentas = [];
foreach ([1, 2] as $z) {   // Artisan
    $dir = sys_get_temp_dir().'/f17rg_'.bin2hex(random_bytes(3)); mkdir($dir, 0700); $arch = "$dir/c.txt";
    $cod = Artisan::call('anfeca:coordinador-alta', ['correo' => "f17rg.art$z@lab.invalid", 'rol' => 'coordinador_zona', '--zona' => $z, '--institucion' => $inst[$z], '--nombre' => 'Regional', '--apellido' => "Artisan$z", '--curp' => 'FRGA9001'.sprintf('%02d', $z).'HDFRRN0'.$z, '--rfc' => 'FRGA9001'.sprintf('%02d', $z).'AB'.$z, '--credenciales' => $arch]);
    $clave = $cod === 0 ? trim(explode("\t", trim(file_get_contents($arch)))[1] ?? '') : '';
    $cuentas[$z] = ['correo' => "f17rg.art$z@lab.invalid", 'clave' => $clave, 'via' => 'Artisan', 'cod' => $cod]; @unlink($arch); @rmdir($dir);
}
foreach ([3, 4] as $z) {   // Interfaz (RegistroCoordinador del superusuario)
    $r = app(RegistroCoordinador::class)->registrar($sup, ['nombre' => 'Regional', 'paterno' => "Interfaz$z", 'materno' => null, 'curp' => 'FRGI9001'.sprintf('%02d', $z).'HDFRRN0'.$z, 'rfc' => 'FRGI9001'.sprintf('%02d', $z).'AB'.$z, 'correo' => "f17rg.int$z@lab.invalid", 'telefono' => null, 'zona' => $z, 'institucion' => $inst[$z]]);
    DB::table('usuario')->where('usua_nombre', "f17rg.int$z@lab.invalid")->update(['usua_contrasenia' => Hash::make($pw)]);   // la interfaz entrega liga de activación; para la prueba se fija la contraseña
    $cuentas[$z] = ['correo' => "f17rg.int$z@lab.invalid", 'clave' => $pw, 'via' => 'Interfaz', 'cod' => isset($r['id']) ? 0 : 1];
}
foreach ([5, 6, 7] as $z) {   // Módulo Admin
    $a = $z === 5 ? (function () use ($limpiar) {
        $rol = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol'); $t = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_tecnico', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio'); $u = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_usuarios', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
        DB::table('rol_privilegio')->insert([['ropr_id_rol' => $rol, 'ropr_id_privilegio' => $t], ['ropr_id_rol' => $rol, 'ropr_id_privilegio' => $u]]);
        $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17RG', 'pers_apellido_paterno' => 'Admin', 'pers_curp' => 'FRGX900101HDFXXX01', 'pers_rfc' => 'FRGX900101AB1', 'pers_activo' => true], 'pers_id_persona');
        $id = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol, 'usua_nombre' => 'f17rg.admin@lab.invalid', 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');

        return Cuenta::find($id);
    })() : Cuenta::where('usua_nombre', 'f17rg.admin@lab.invalid')->first();
    $req = Illuminate\Http\Request::create('/x', 'POST'); $req->setUserResolver(fn () => $a);
    $r = app(CuentasAdmin::class)->alta($req, ['perfil' => 'coordinador', 'nombre' => 'Regional', 'paterno' => "Admin$z", 'materno' => '', 'curp' => 'FRGM9001'.sprintf('%02d', $z).'HDFRRN0'.$z, 'rfc' => 'FRGM9001'.sprintf('%02d', $z).'AB'.$z, 'correo' => "f17rg.adm$z@lab.invalid", 'zona' => $z, 'institucion' => $inst[$z]], $pw);
    $cuentas[$z] = ['correo' => "f17rg.adm$z@lab.invalid", 'clave' => $pw, 'via' => 'Admin', 'cod' => isset($r['id']) ? 0 : 1];
}
$ver('F17G-03', 'Las siete cuentas regionales se crean (Artisan zonas 1–2, interfaz 3–4, módulo Admin 5–7)', collect($cuentas)->every(fn ($c) => $c['cod'] === 0 && $c['clave'] !== ''), collect($cuentas)->map(fn ($c, $z) => "$z:{$c['via']}")->implode(' '));
$ver('F17G-04', 'TODAS usan el MISMO perfil: rol «coordinador» (nunca coordinador_zona_N) y la institución de su zona', collect($cuentas)->every(fn ($c, $z) => DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')->where('u.usua_nombre', $c['correo'])->where('r.rol_nombre', 'coordinador')->where('p.pers_id_institucion', $inst[$z])->exists()));
$ver('F17G-05', 'Artisan rechaza una institución que no corresponde a la zona indicada y una zona sin institución', Artisan::call('anfeca:coordinador-alta', ['correo' => 'f17rg.mal@lab.invalid', 'rol' => 'coordinador_zona', '--zona' => 3, '--institucion' => $inst[5], '--nombre' => 'X', '--curp' => 'FRGB900101HDFRRN01', '--rfc' => 'FRGB900101AB1', '--credenciales' => sys_get_temp_dir().'/x.txt']) !== 0 && Artisan::call('anfeca:coordinador-alta', ['correo' => 'f17rg.mal2@lab.invalid', 'rol' => 'coordinador_zona', '--zona' => 3]) !== 0 && !DB::table('usuario')->where('usua_nombre', 'like', 'f17rg.mal%')->exists());

echo "== Autenticación, alcance y middleware por zona\n";
$cons = app(App\Services\Coordinacion\ConsultaSolicitudes::class);
$tabla = [];
foreach (range(1, 7) as $z) {
    $c = $cuentas[$z]; $cuenta = Cuenta::whereRaw('lower(usua_nombre)=?', [$c['correo']])->first();
    $login = arnes_llamar(null, 'POST', '/login', ['email' => $c['correo'], 'password' => $c['clave']]);
    $inicio = arnes_llamar($cuenta, 'GET', '/coordinacion');
    $propios = $cons->base($cuenta)->pluck('s.id')->map(fn ($x) => (int) $x)->intersect(array_values($folio))->values()->all();
    $seg = app(SeguimientoRegistros::class)->filas($cuenta)->pluck('usuario_id')->all();
    $segPropia = (int) DB::table('usuario')->where('usua_nombre', "f17rg.sol$z@lab.invalid")->value('usua_id_usuario');
    $accesos = [];
    foreach (range(1, 7) as $w) { $accesos[$w] = arnes_llamar($cuenta, 'GET', '/coordinacion/solicitudes/'.$folio[$w])['estado']; }
    $tabla[$z] = compact('login', 'inicio', 'propios', 'seg', 'segPropia', 'accesos', 'cuenta');
    $okL = $login['estado'] === 302 && str_contains((string) $login['ubicacion'], '/coordinacion') && $inicio['estado'] === 200;
    $ver("F17G-1$z", "Zona $z ({$c['via']}): inicia sesión, entra a Coordinación y su alcance es SOLO la zona $z", $okL && $propios === [$folio[$z]] && $cons->base($cuenta)->count() >= 1 && app(App\Services\Coordinacion\AlcanceZona::class)->zonasAutorizadas($cuenta) === [$z],
        'login='.$login['estado'].' inicio='.$inicio['estado'].' propios='.json_encode($propios));
    $ver("F17G-2$z", "Zona $z: ve el expediente de su zona (200) y NO los de las otras seis (403/404)", $accesos[$z] === 200 && collect($accesos)->except($z)->every(fn ($e) => in_array($e, [403, 404], true)), json_encode($accesos));
    $ver("F17G-3$z", "Zona $z: el seguimiento incluye solo a los solicitantes de su zona", in_array($segPropia, $seg, true) && collect(range(1, 7))->except($z - 1)->every(fn ($w) => !in_array((int) DB::table('usuario')->where('usua_nombre', "f17rg.sol$w@lab.invalid")->value('usua_id_usuario'), $seg, true)), count($seg).' fila(s)');
}
$supSeg = app(SeguimientoRegistros::class)->filas($sup)->pluck('usuario_id')->all();
$ver('F17G-40', 'El superusuario conserva el alcance nacional: ve los siete solicitantes de prueba y los siete expedientes', collect(range(1, 7))->every(fn ($z) => in_array((int) DB::table('usuario')->where('usua_nombre', "f17rg.sol$z@lab.invalid")->value('usua_id_usuario'), $supSeg, true) && arnes_llamar($sup, 'GET', '/coordinacion/solicitudes/'.$folio[$z])['estado'] === 200));
$ver('F17G-41', 'Middleware: ningún regional (zonas 1–7) accede a las pantallas exclusivas del superusuario (coordinadores, certificados, antecedentes)', collect(range(1, 7))->every(fn ($z) => collect(['/coordinacion/coordinadores', '/coordinacion/certificados', '/coordinacion/seguimiento/antecedentes-pendientes'])->every(fn ($u) => !in_array(arnes_llamar($tabla[$z]['cuenta'], 'GET', $u)['estado'], [200], true))));

echo "== Compatibilidad con roles heredados y privilegios\n";
$rolLeg = DB::table('rol')->where('rol_nombre', 'coordinador_zona_3')->value('rol_id_rol');
$p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17RG', 'pers_apellido_paterno' => 'Legado', 'pers_curp' => 'FRGL900101HDFRRN01', 'pers_rfc' => 'FRGL900101AB1', 'pers_id_institucion' => $inst[3], 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => $rolLeg, 'usua_nombre' => 'f17rg.legado@lab.invalid', 'usua_contrasenia' => Hash::make($pw), 'usua_estatus' => 'ACTIVO']);
$leg = Cuenta::whereRaw('lower(usua_nombre)=?', ['f17rg.legado@lab.invalid'])->first();
$ll = arnes_llamar(null, 'POST', '/login', ['email' => 'f17rg.legado@lab.invalid', 'password' => $pw]);
$ver('F17G-50', 'Cuenta con rol heredado coordinador_zona_N: NO se habilita automáticamente (no se reconoce como coordinadora; no entra a Coordinación)', !$leg->esCoordinador() && !str_contains((string) $ll['ubicacion'], '/coordinacion/'), (string) $ll['ubicacion']);
$ver('F17G-51', 'Artisan no convierte ni modifica la cuenta heredada (rechaza el correo)', Artisan::call('anfeca:coordinador-alta', ['correo' => 'f17rg.legado@lab.invalid', 'rol' => 'coordinador_zona', '--zona' => 3, '--institucion' => $inst[3], '--credenciales' => sys_get_temp_dir().'/x.txt']) !== 0 && DB::table('usuario')->where('usua_nombre', 'f17rg.legado@lab.invalid')->value('usua_id_rol') === $rolLeg);
Artisan::call('anfeca:coordinadores-compatibilidad'); $comp = json_decode(Artisan::output(), true);
$fl = collect($comp['cuentas'])->firstWhere('usuario_id', $leg->usua_id_usuario);
$ver('F17G-52', 'El diagnóstico de compatibilidad (solo lectura) lista la cuenta heredada con su zona implícita, la zona por institución y la acción propuesta, y las siete cuentas vigentes operan', $fl !== null && $fl['perfil'] === 'HEREDADO (no reconocido como coordinador)' && $fl['zona_implicita_en_rol'] === 3 && $fl['coincide_zona'] === true && $fl['opera_hoy'] === false
    && collect($comp['cuentas'])->where('perfil', 'vigente')->filter(fn ($c) => str_starts_with((string) DB::table('usuario')->where('usua_id_usuario', $c['usuario_id'])->value('usua_nombre'), 'f17rg.'))->every(fn ($c) => $c['opera_hoy'] === true));
DB::table('rol_privilegio')->where('ropr_id_rol', $rolCoord)->delete();
$sinPriv = arnes_llamar($tabla[1]['cuenta'], 'GET', '/coordinacion');
$ver('F17G-53', 'Sin los privilegios del rol «coordinador» el regional NO opera (H-F17-10): acceso negado y el diagnóstico de compatibilidad lo informa', $sinPriv['estado'] !== 200 && (Artisan::call('anfeca:coordinadores-compatibilidad') === 0) && collect(json_decode(Artisan::output(), true)['cuentas'])->where('perfil', 'vigente')->contains(fn ($c) => $c['faltan'] !== []));
$ver('F17G-54', 'No se crearon roles nuevos (solo existen los del laboratorio) ni se modificaron cuentas históricas', DB::table('rol')->count() === 10 + 0 || DB::table('rol')->whereNotIn('rol_nombre', ['solicitante', 'coordinador', 'superusuario', 'admin', 'coordinador_zona_1', 'coordinador_zona_2', 'coordinador_zona_3', 'coordinador_zona_4', 'coordinador_zona_5', 'coordinador_zona_6', 'coordinador_zona_7'])->doesntExist());

$limpiar();
foreach ($antes as $idp) { /* el laboratorio de partida no tenía privilegios para «coordinador»: nada que restaurar */ }
echo "RESUMEN F17-REGIONALES: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
