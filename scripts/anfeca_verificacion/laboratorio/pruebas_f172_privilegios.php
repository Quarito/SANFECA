<?php
// ANFECA · Fase 17.2 (cierre diferencial) · Privilegios institucionales 1–4 integrados a la autorización efectiva (Cuenta::tienePrivilegio), sin sistema paralelo.
// Demuestra: separación admin / superusuario / coordinador; privilegios efectivos por rol; denegación por defecto sin asignación; ausencia de dependencia de `admin_usuarios`;
// solicitante sin dependencia de privilegios; ACTIVO/INACTIVO; persona inactiva; cuentas con el valor histórico DATOS_AUTORIZADOS; catálogos sin escrituras.
// Solo laboratorio (plantilla con privilegios 1–4 y las asignaciones institucionales). Las denegaciones se simulan retirando asignaciones y RESTAURANDO exactamente el catálogo de laboratorio.
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-124s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$cat = fn () => md5(json_encode([DB::table('rol')->orderBy('rol_id_rol')->get(), DB::table('privilegio')->orderBy('priv_id_privilegio')->get(), DB::table('rol_privilegio')->orderBy('ropr_id_rol_privilegio')->get(), DB::table('organismo_accede_certificacion')->count()]));
$cat0 = $cat();
$fin = function () { $p = DB::table('usuario')->where('usua_nombre', 'like', 'f172p.%')->pluck('usua_id_persona')->all(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete(); lab_limpiar_tecnicos(); };
$fin();
$rolId = fn (string $n) => (int) DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$crear = function (string $correo, string $rol, string $estatus = 'ACTIVO', bool $personaActiva = true) use ($rolId) {
    static $n = 0; $n++;
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F172P', 'pers_apellido_paterno' => 'Priv'.$n, 'pers_curp' => 'FPPR'.sprintf('%06d', 700000 + $n).'HDFRRN01', 'pers_rfc' => 'FPPR'.sprintf('%06d', 700000 + $n).'AB1', 'pers_activo' => $personaActiva], 'pers_id_persona');
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rolId($rol), 'usua_nombre' => $correo, 'usua_contrasenia' => password_hash('Secreta#2026-Lab', PASSWORD_BCRYPT), 'usua_estatus' => $estatus], 'usua_id_usuario');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);

    return $u;
};
$fresca = fn (int $u) => (function () use ($u) { AutorizacionTecnica::olvidar(); return Cuenta::find($u); })();
/** Simula (SOLO en la base de laboratorio) la ausencia/presencia de asignaciones: aplica $sql, ejecuta $f y RESTAURA exactamente PRIVILEGIO y ROL_PRIVILEGIO (el arnés HTTP reabre conexiones: una transacción no sirve). */
$simular = function (callable $sql, callable $f) {
    $p = DB::table('privilegio')->orderBy('priv_id_privilegio')->get()->map(fn ($x) => (array) $x)->all(); $rp = DB::table('rol_privilegio')->orderBy('ropr_id_rol_privilegio')->get()->map(fn ($x) => (array) $x)->all();
    try { $sql(); return $f(); } finally {
        DB::table('rol_privilegio')->delete(); DB::table('privilegio')->delete(); DB::table('privilegio')->insert($p); DB::table('rol_privilegio')->insert($rp);
    }
};

echo "== Asignaciones institucionales presentes en la plantilla\n";
$asig = fn (string $rol) => DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->join('rol as r', 'r.rol_id_rol', '=', 'rp.ropr_id_rol')->where('r.rol_nombre', $rol)->orderBy('p.priv_id_privilegio')->pluck('p.priv_nombre')->all();
$ver('F172P-01', 'ROL_PRIVILEGIO: superusuario → 1,2,3; coordinador → 1,2; admin → 4; el solicitante no tiene asignados los privilegios 1–4 (su asignación está pendiente de definición: no se inventa; en la plantilla histórica puede existir una asignación incorporada por el desarrollo, que no interviene)', $asig('superusuario') === ['consultar_solicitudes', 'consultar_expedientes', 'alcance_nacional'] && $asig('coordinador') === ['consultar_solicitudes', 'consultar_expedientes'] && $asig('admin') === ['admin_tecnico'] && array_intersect($asig('solicitante'), ['consultar_solicitudes', 'consultar_expedientes', 'alcance_nacional', 'admin_tecnico']) === []);

$su = $crear('f172p.super@lab.invalid', 'superusuario'); $co = $crear('f172p.coord@lab.invalid', 'coordinador'); $so = $crear('f172p.sol@lab.invalid', 'solicitante');
$adm = lab_admin_tecnico('f172p.admin@lab.invalid');
$S = $fresca($su); $C = $fresca($co); $O = $fresca($so); $A = $fresca($adm->usua_id_usuario);

echo "== Privilegios efectivos por rol\n";
$ver('F172P-02', 'Superusuario: consultar solicitudes, expedientes y alcance nacional (privilegios 1, 2 y 3); no es perfil técnico', $S->puedeConsultarSolicitudes() && $S->puedeConsultarExpedientes() && $S->tieneAlcanceNacional() && !$S->esAdminTecnico() && $S->tienePrivilegio('alcance_nacional'));
$ver('F172P-03', 'Coordinador regional: consultar solicitudes y expedientes (1 y 2) sin alcance nacional ni facultades técnicas', $C->puedeConsultarSolicitudes() && $C->puedeConsultarExpedientes() && !$C->tieneAlcanceNacional() && !$C->esAdminTecnico() && !$C->tienePrivilegio('alcance_nacional'));
$ver('F172P-04', 'Admin: SOLO admin_tecnico (4) con autorización firmada; sin consulta académica, sin alcance nacional y sin Coordinación', $A->esAdminTecnico() && !$A->puedeConsultarSolicitudes() && !$A->puedeConsultarExpedientes() && !$A->tieneAlcanceNacional() && !$A->esCoordinador() && !Gate::forUser($A)->allows('acceder-coordinacion') && arnes_llamar($A, 'GET', '/coordinacion')['estado'] !== 200 && arnes_llamar($A, 'GET', '/admin/usuarios')['estado'] === 200);
$ver('F172P-05', 'Solicitante: sin capacidades de coordinación ni de administración; NO depende de privilegios (su acceso es solo a sus propios registros)', !$O->puedeConsultarSolicitudes() && !$O->esAdminTecnico() && array_intersect($O->privilegios(), ['consultar_solicitudes', 'consultar_expedientes', 'alcance_nacional', 'admin_tecnico']) === [] && arnes_llamar($O, 'GET', '/coordinacion')['estado'] !== 200 && arnes_llamar($O, 'GET', '/admin/usuarios')['estado'] !== 200);

echo "== Denegación por defecto sin la asignación institucional\n";
$sinRol = fn (string $rol, ?string $priv = null) => fn () => DB::table('rol_privilegio')->where('ropr_id_rol', $rolId($rol))->when($priv, fn ($q) => $q->where('ropr_id_privilegio', DB::table('privilegio')->where('priv_nombre', $priv)->value('priv_id_privilegio')))->delete();
$r = $simular($sinRol('superusuario'), function () use ($fresca, $su) { $s = $fresca($su); return [$s->puedeConsultarSolicitudes(), $s->puedeConsultarExpedientes(), $s->tieneAlcanceNacional(), Gate::forUser($s)->allows('acceder-coordinacion'), arnes_llamar($s, 'GET', '/coordinacion')['estado'], app(DiagnosticoAcceso::class)->de('f172p.super@lab.invalid')]; });
$causas = collect($r[5]['causas'] ?? [])->pluck('codigo')->all();
$ver('F172P-06', 'Superusuario SIN asignación de privilegios: sin consulta, sin alcance nacional, sin acceso a Coordinación; el diagnóstico lo explica (SIN_PRIVILEGIO_ASIGNADO)', $r[0] === false && $r[1] === false && $r[2] === false && $r[3] === false && $r[4] !== 200 && in_array('SIN_PRIVILEGIO_ASIGNADO', $causas, true), json_encode($causas));
$r = $simular($sinRol('superusuario', 'alcance_nacional'), function () use ($fresca, $su) { $s = $fresca($su); return [$s->puedeConsultarSolicitudes(), $s->tieneAlcanceNacional()]; });
$ver('F172P-07', 'Superusuario sin alcance_nacional (3): conserva consulta (1 y 2) pero NO alcance nacional', $r === [true, false]);
$r = $simular($sinRol('coordinador', 'consultar_expedientes'), function () use ($fresca, $co) { $c = $fresca($co); return [$c->puedeConsultarSolicitudes(), $c->puedeConsultarExpedientes()]; });
$ver('F172P-08', 'Coordinador sin consultar_expedientes (2): consulta solicitudes pero no expedientes', $r === [true, false]);
$r = $simular($sinRol('admin'), function () use ($fresca, $adm) { $a = $fresca($adm->usua_id_usuario); return [$a->esAdminTecnico(), AutorizacionAdmin::puedeAcceder($a), arnes_llamar($a, 'GET', '/admin/usuarios')['estado']]; });
$ver('F172P-09', 'Admin con autorización firmada vigente pero SIN el privilegio admin_tecnico (4): no es perfil técnico y se le deniega el módulo', $r[0] === false && $r[1] === false && $r[2] !== 200, json_encode($r));
$r = $simular(fn () => DB::table('rol_privilegio')->insert(['ropr_id_rol_privilegio' => 9901, 'ropr_id_rol' => $rolId('admin'), 'ropr_id_privilegio' => 1]), function () use ($fresca, $adm) { $a = $fresca($adm->usua_id_usuario); return [$a->puedeConsultarSolicitudes(), $a->esCoordinador()]; });
$ver('F172P-10', 'Aun asignando un privilegio académico al rol admin, el rol sigue sin consulta académica (el rol institucional manda; el privilegio no lo convierte en coordinador)', $r === [false, false]);

echo "== Sin dependencia de admin_usuarios (privilegio observado, no autorizado)\n";
$hay5 = DB::table('privilegio')->where('priv_nombre', 'admin_usuarios')->exists();
$r = $simular(function () { DB::table('rol_privilegio')->where('ropr_id_privilegio', DB::table('privilegio')->where('priv_nombre', 'admin_usuarios')->value('priv_id_privilegio') ?? -1)->delete(); DB::table('privilegio')->where('priv_nombre', 'admin_usuarios')->delete(); }, function () use ($fresca, $adm) { $a = $fresca($adm->usua_id_usuario); return [AutorizacionAdmin::administraUsuarios($a), AutorizacionAdmin::puedeAcceder($a)]; });
$ver('F172P-11', 'Sin el privilegio admin_usuarios en el catálogo, la gestión de cuentas sigue regida por la facultad «usuarios» de la autorización firmada', $r === [true, true], $hay5 ? 'privilegio 5 presente en la plantilla (retirado dentro de la transacción)' : 'plantilla sin privilegio 5');
$r = $simular(function () use ($rolId) { DB::table('privilegio')->insertOrIgnore(['priv_id_privilegio' => 5, 'priv_nombre' => 'admin_usuarios', 'priv_descripcion' => 'lab']); DB::table('rol_privilegio')->insert([['ropr_id_rol_privilegio' => 9902, 'ropr_id_rol' => $rolId('coordinador'), 'ropr_id_privilegio' => 5], ['ropr_id_rol_privilegio' => 9903, 'ropr_id_rol' => $rolId('superusuario'), 'ropr_id_privilegio' => 5]]); }, function () use ($fresca, $co, $su) { $c = $fresca($co); $s = $fresca($su); return [AutorizacionAdmin::administraUsuarios($c), AutorizacionAdmin::administraUsuarios($s), arnes_llamar($s, 'GET', '/admin/usuarios')['estado']]; });
$ver('F172P-12', 'Asignar admin_usuarios a coordinador/superusuario NO les concede gestión de cuentas ni acceso técnico', $r[0] === false && $r[1] === false && $r[2] !== 200, json_encode($r));
$fuente = ''; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'))) as $f) { if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) { foreach (preg_split('/\R/', (string) file_get_contents($f->getPathname())) as $l) { if (preg_match("/['\"]admin_usuarios['\"]/", $l) && !preg_match('#^\s*(//|\*|/\*)#', $l) && !str_contains($f->getPathname(), 'AuditarCatalogosAnfeca')) { $fuente .= $f->getFilename().':'.trim($l).' | '; } } } }
$ver('F172P-13', 'Ningún código de aplicación (fuera del comando de auditoría de catálogos, solo lectura) consulta o usa admin_usuarios', $fuente === '', $fuente);

echo "== Estado de cuenta, persona inactiva y valor histórico\n";
$i = $fresca($crear('f172p.super2@lab.invalid', 'superusuario', 'INACTIVO')); $pi = $fresca($crear('f172p.super3@lab.invalid', 'superusuario', 'ACTIVO', false)); $h = $fresca($crear('f172p.super4@lab.invalid', 'superusuario', 'DATOS_AUTORIZADOS'));
$ver('F172P-14', 'Cuenta INACTIVA: sin capacidades aunque su rol tenga privilegios', !$i->cuentaHabilitada() && !$i->puedeConsultarSolicitudes() && !$i->tieneAlcanceNacional());
$ver('F172P-15', 'Persona inactiva (PERS_ACTIVO = false): sin capacidades (fail-closed)', $pi->cuentaHabilitada() && !$pi->personaActiva() && !$pi->puedeConsultarSolicitudes() && !$pi->tieneAlcanceNacional());
$ver('F172P-16', 'Cuenta con el valor HISTÓRICO DATOS_AUTORIZADOS: sigue habilitada y con sus capacidades (compatibilidad), sin modificarse', $h->cuentaHabilitada() && $h->puedeConsultarSolicitudes() && $h->tieneAlcanceNacional() && Cuenta::estatusHistorico($h->usua_estatus));
$ver('F172P-17', 'Diagnóstico de la cuenta histórica: informa AUTORIZACION_DATOS_HISTORICA (nivel info; antecedente de autorización de datos) y no la trata como error', (function () { $d = app(DiagnosticoAcceso::class)->de('f172p.super4@lab.invalid'); $x = collect($d['causas'])->firstWhere('codigo', 'AUTORIZACION_DATOS_HISTORICA'); return $x !== null && $x['gravedad'] === 'info' && collect($d['causas'])->where('codigo', 'ESTATUS_FUERA_DE_CATALOGO')->isEmpty(); })());

echo "== Desactivación / reactivación seguras (sin perder la autorización personal histórica)\n";
$sesion = (function () use ($adm) { $a = arnes_arrancar(); $a['cache']->store()->flush(); $a['auth']->shouldUse('web'); $a['auth']->guard('web')->setUser(Cuenta::find($adm->usua_id_usuario)); $s = $a['session']->driver(); $s->setId(Illuminate\Support\Str::random(40)); $s->start(); $s->put('anfeca_admin_credencial', hash_hmac('sha256', (string) Cuenta::find($adm->usua_id_usuario)->getAuthPassword(), (string) config('app.key'))); $s->put(\App\Http\Middleware\ControlInactividad::CLAVE, time()); $s->save(); return $s->getId(); })();
$llamar = function (string $m, string $u, array $d = []) use (&$sesion, $adm) { $a = arnes_arrancar(); $a['cache']->store()->flush(); $a['auth']->shouldUse('web'); $a['auth']->guard('web')->setUser(Cuenta::find($adm->usua_id_usuario)); $s = $a['session']->driver(); $s->setId($sesion); $s->start(); $c = [$s->getName() => $a['encrypter']->encrypt(Illuminate\Cookie\CookieValuePrefix::create($s->getName(), $a['encrypter']->getKey()).$s->getId(), false)]; $resp = $a->make(Illuminate\Contracts\Http\Kernel::class)->handle(Illuminate\Http\Request::create($u, $m, $d, $c, [], ['HTTP_ACCEPT' => 'application/json'])); return ['estado' => $resp->getStatusCode()]; };
$llamar('POST', '/admin/reautenticar', ['password' => 'Secreta#2026-Lab']);
$estatus = fn (int $id) => (string) DB::table('usuario')->where('usua_id_usuario', $id)->value('usua_estatus');
$rh = $llamar('POST', "/admin/usuarios/{$h->usua_id_usuario}/desactivar");
$ver('F172P-18', 'Desactivar una cuenta con el valor histórico DATOS_AUTORIZADOS se RECHAZA (409): el valor no se sobrescribe ni se pierde la evidencia', $rh['estado'] === 409 && $estatus($h->usua_id_usuario) === 'DATOS_AUTORIZADOS', (string) $rh['estado']);
$s2 = $fresca($crear('f172p.super5@lab.invalid', 'superusuario'));
$d1 = $llamar('POST', "/admin/usuarios/{$s2->usua_id_usuario}/desactivar"); $e1 = $estatus($s2->usua_id_usuario);
$a1 = $llamar('POST', "/admin/usuarios/{$s2->usua_id_usuario}/activar", ['password' => 'Tercera#Clave2026z', 'password_confirmation' => 'Tercera#Clave2026z']); $e2 = $estatus($s2->usua_id_usuario);
$ver('F172P-19', 'Desactivar/reactivar una cuenta normal escribe únicamente INACTIVO y ACTIVO', $d1['estado'] === 200 && $e1 === 'INACTIVO' && $a1['estado'] === 200 && $e2 === 'ACTIVO', "$e1 → $e2");
$ver('F172P-20', 'Los únicos valores de USUA_ESTATUS creados por las pruebas son ACTIVO / INACTIVO (más el histórico sembrado a propósito)', DB::table('usuario')->where('usua_nombre', 'like', 'f172p.%')->whereNotIn('usua_estatus', ['ACTIVO', 'INACTIVO', 'DATOS_AUTORIZADOS'])->doesntExist());

echo "== Catálogos sin escrituras\n";
$ver('F172P-21', 'Roles, privilegios, asignaciones y organismos idénticos antes y después (sin altas, cambios ni bajas)', $cat() === $cat0);
$fin();
echo "RESUMEN F172-PRIVILEGIOS: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
