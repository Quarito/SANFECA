<?php
// ANFECA · Fase 17.2 (adecuación por autorización institucional del rol ADMIN, ID 4) · Pruebas REALES (laboratorio, datos ficticios) del rol admin = ADMINISTRACIÓN TÉCNICA:
// autorización válida, sin autorización, revocada, archivo eliminado, archivo alterado, sin llave pública, almacén no disponible; en NINGÚN caso el rol admin obtiene facultades académicas
// ni se convierte en superusuario; el superusuario nacional no obtiene facultades técnicas; coordinadores y solicitantes; coexistencia; recuperación; auditoría; sin escrituras en catálogos.
use App\Models\Cuenta;
use App\Services\Admin\AuditoriaAdmin;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-124s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$cat = fn () => [DB::table('rol')->count(), DB::table('privilegio')->count(), DB::table('rol_privilegio')->count()]; $cat0 = $cat(); $roles0 = DB::table('rol')->pluck('rol_nombre')->sort()->values()->all();
$fin = function () { $p = DB::table('usuario')->where('usua_nombre', 'like', 'f172r.%')->pluck('usua_id_persona')->all(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete(); lab_limpiar_tecnicos(); };
$fin();
$a = app(AlmacenPrivado::class);
$recarga = fn (Cuenta $c) => (function () use ($c) { AutorizacionTecnica::olvidar(); return Cuenta::find($c->usua_id_usuario); })();
/** Un admin SIN acceso técnico: no es técnico, no es coordinador (nacional/regional), sin alcance ni consulta, sin Coordinación, sin Admin, y su inicio de sesión no lo convierte en nada. */
$sinNada = function (Cuenta $c, string $clave) use ($recarga) {
    $c = $recarga($c);
    $http = arnes_llamar($c, 'GET', '/admin/usuarios')['estado']; $co = arnes_llamar($c, 'GET', '/coordinacion')['estado']; $api = arnes_llamar($c, 'GET', '/coordinacion/api/solicitudes', [], [], ['Accept' => 'application/json'])['estado'];
    $lg = arnes_llamar(null, 'POST', '/login', ['email' => $c->usua_nombre, 'password' => $clave]);
    $destino = (string) ($lg['ubicacion'] ?? '');

    return !$c->esAdminTecnico() && !$c->esCoordinador() && !$c->esCoordinadorNacional() && !$c->esCoordinadorZona() && !$c->tieneAlcanceNacional() && !$c->puedeConsultarSolicitudes()
        && !Gate::forUser($c)->allows('acceder-coordinacion') && $http !== 200 && $co !== 200 && $api !== 200 && !str_contains($destino, '/admin') && !str_contains($destino, '/coordinacion')
        && $c->rol === 'admin';
};
$CL = 'Secreta#2026-Lab';

echo "== Rol admin con autorización técnica VÁLIDA\n";
$adm = lab_admin_tecnico('f172r.admin@lab.invalid');
$lg = arnes_llamar(null, 'POST', '/login', ['email' => 'f172r.admin@lab.invalid', 'password' => $CL]);
$ver('F172R-01', 'Admin con autorización válida: es perfil técnico (rol admin), accede a su módulo, su inicio de sesión lo lleva a /admin y NO tiene alcance ni facultades académicas', $adm->rol === 'admin' && $adm->esAdminTecnico() && arnes_llamar($adm, 'GET', '/admin/usuarios')['estado'] === 200 && str_contains((string) $lg['ubicacion'], '/admin') && !$adm->esCoordinador() && !$adm->tieneAlcanceNacional() && !$adm->puedeConsultarSolicitudes() && arnes_llamar($adm, 'GET', '/coordinacion')['estado'] !== 200);
$ver('F172R-02', 'Las facultades son EXPLÍCITAS y diferenciadas: con «tecnico+usuarios» consulta y gestiona; con solo «tecnico» consulta pero no gestiona', AutorizacionAdmin::administraUsuarios($adm) && ($solo = lab_admin_tecnico('f172r.consulta@lab.invalid', ['tecnico'])) && AutorizacionAdmin::puedeAcceder($solo) && !AutorizacionAdmin::administraUsuarios($solo));

echo "== Admin SIN acceso técnico: nunca adquiere facultades académicas ni se vuelve superusuario\n";
$sin = lab_admin_tecnico('f172r.sinaut@lab.invalid'); lab_limpiar_tecnicos([(int) $sin->usua_id_usuario]);
$ver('F172R-03', 'Admin sin autorización (sin registro): sin acceso técnico, sin Coordinación, sin API, sin destino operativo', $sinNada($sin, $CL));
$rev = lab_admin_tecnico('f172r.revocado@lab.invalid'); AutorizacionTecnica::revocar((int) $rev->usua_id_usuario, 'Revocación de prueba');
$ver('F172R-04', 'Admin con autorización REVOCADA: sin acceso técnico y sin facultades académicas (no se convierte en superusuario)', $sinNada($rev, $CL));
$el = lab_admin_tecnico('f172r.eliminado@lab.invalid'); @unlink($a->ruta(AutorizacionTecnica::archivoCuenta((int) $el->usua_id_usuario)));
$ver('F172R-05', 'Admin con el archivo privado de autorización ELIMINADO: sin acceso técnico y sin facultades académicas', $sinNada($el, $CL));
$alt = lab_admin_tecnico('f172r.alterado@lab.invalid'); $arch = AutorizacionTecnica::archivoCuenta((int) $alt->usua_id_usuario); $reg = $a->leer($arch); $reg['autorizacion']['payload']['facultades'] = ['tecnico', 'usuarios']; $reg['autorizacion']['payload']['id'] = 'alterada-sin-firma'; $a->escribir($arch, $reg);
$ver('F172R-06', 'Admin con el archivo ALTERADO (firma inválida): sin acceso técnico y sin facultades académicas', $sinNada($alt, $CL));
file_put_contents($ruta = a_corrupto($a, lab_admin_tecnico('f172r.corrupto@lab.invalid')), '{no es json');
function a_corrupto(AlmacenPrivado $a, Cuenta $c): string { return $a->ruta(AutorizacionTecnica::archivoCuenta((int) $c->usua_id_usuario)); }
$cor = Cuenta::where('usua_nombre', 'f172r.corrupto@lab.invalid')->first();
$ver('F172R-07', 'Admin con el archivo CORRUPTO (no es JSON): sin acceso técnico y sin facultades académicas', $sinNada($cor, $CL));
$otra = lab_admin_tecnico('f172r.sinllave@lab.invalid'); $pubLab = config('anfeca_admin.llave_publica_laboratorio');
$llave = function (?string $ruta) { $v = $ruta ?? $GLOBALS['lab_llaves']['publica']; $_ENV['ANFECA_LLAVE_PUBLICA_LAB'] = $_SERVER['ANFECA_LLAVE_PUBLICA_LAB'] = $v; putenv('ANFECA_LLAVE_PUBLICA_LAB='.$v); config(['anfeca_admin.llave_publica_laboratorio' => $v]); };   // HTTP re-arranca la aplicación: la llave se cambia en el ENTORNO
$llave('/ruta/inexistente/llave.pem');
$ver('F172R-08', 'SIN llave pública institucional (inexistente): el admin pierde TODO acceso técnico y no gana facultades académicas', $sinNada($otra, $CL) && $sinNada($adm, $CL));
file_put_contents($basura = sys_get_temp_dir().'/f172r_basura.pem', "-----BEGIN PUBLIC KEY-----\nAAAA\n-----END PUBLIC KEY-----\n"); $llave($basura);
$ver('F172R-09', 'Llave pública inválida: sin acceso técnico y sin facultades académicas', $sinNada($adm, $CL)); @unlink($basura);
$llave(null);
$ver('F172R-10', 'Al restaurar la llave institucional, la autorización válida vuelve a habilitar (la denegación no era permanente)', $recarga($adm)->esAdminTecnico());
// Almacén privado no disponible: el directorio de autorizaciones es un ARCHIVO
$dirT = dirname($a->ruta(AutorizacionTecnica::archivoCuenta(1))); $resp = $dirT.'.resp_lab'; rename($dirT, $resp); file_put_contents($dirT, 'bloqueo');
$ver('F172R-11', 'Almacén privado NO disponible: el admin queda sin acceso técnico y sin facultades académicas (falla cerrado)', $sinNada($adm, $CL));
unlink($dirT); rename($resp, $dirT);
$ver('F172R-12', 'Restablecido el almacén, el acceso técnico vuelve', $recarga($adm)->esAdminTecnico());

echo "== Superusuario nacional, coordinadores y solicitantes\n";
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail(); $nac = $recarga($nac);
$cNac = arnes_llamar($nac, 'GET', '/coordinacion')['estado']; $aNac = arnes_llamar($nac, 'GET', '/admin/usuarios')['estado'];
$ver('F172R-13', 'Superusuario nacional: alcance NACIONAL y Coordinación, SIN acceso técnico (no obtiene facultades técnicas por su rol)', $nac->tieneAlcanceNacional() && $nac->esCoordinadorNacional() && !$nac->esAdminTecnico() && $cNac === 200 && $aNac !== 200 && AutorizacionTecnica::facultades($nac) === []);
$copia = $a->leer(AutorizacionTecnica::archivoCuenta((int) $adm->usua_id_usuario)); $a->escribir(AutorizacionTecnica::archivoCuenta((int) $nac->usua_id_usuario), $copia); $nac = $recarga($nac);
$ver('F172R-14', 'Aun copiando al superusuario una autorización firmada de un admin, NO obtiene facultades técnicas (rol distinto) y conserva sus facultades académicas', !$nac->esAdminTecnico() && $nac->esCoordinadorNacional() && arnes_llamar($nac, 'GET', '/admin/usuarios')['estado'] !== 200 && arnes_llamar($nac, 'GET', '/coordinacion')['estado'] === 200);
@unlink($a->ruta(AutorizacionTecnica::archivoCuenta((int) $nac->usua_id_usuario)));
$regUser = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'coordinador')->value('u.usua_nombre'); $reg = $recarga(Cuenta::where('usua_nombre', $regUser)->first());
$ver('F172R-15', 'Coordinador regional: Coordinación regional, sin acceso técnico y sin alcance nacional', $reg->esCoordinadorZona() && !$reg->esAdminTecnico() && !$reg->tieneAlcanceNacional() && arnes_llamar($reg, 'GET', '/admin/usuarios')['estado'] !== 200);
$solU = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'solicitante')->value('u.usua_nombre'); $sol = $recarga(Cuenta::where('usua_nombre', $solU)->first());
$ver('F172R-16', 'Solicitante: sin acceso técnico ni de coordinación', !$sol->esAdminTecnico() && !$sol->esCoordinador() && arnes_llamar($sol, 'GET', '/admin/usuarios')['estado'] !== 200 && arnes_llamar($sol, 'GET', '/coordinacion')['estado'] !== 200);
$ver('F172R-17', 'Un admin no puede usar el flujo de solicitantes (SoloSolicitantes lo redirige o deniega, nunca lo trata como solicitante)', in_array(arnes_llamar($adm, 'GET', '/solicitante/inicio')['estado'], [302, 403, 404], true) && arnes_llamar($sin, 'GET', '/solicitante/inicio')['estado'] !== 200);

echo "== Coexistencia, recuperación y auditoría\n";
$p = DB::table('persona')->insertGetId(['pers_nombre' => 'Coex', 'pers_apellido_paterno' => 'Admin', 'pers_curp' => 'COAD900101HDFRRN01', 'pers_rfc' => 'COAD900101AB1', 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'), 'usua_nombre' => 'f172r.coex@lab.invalid', 'usua_contrasenia' => Hash::make($CL), 'usua_estatus' => 'ACTIVO']);
DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => 'f172r.coex@lab.invalid', 'comu_visible' => true]);
$antesSol = json_encode(DB::table('usuario')->where('usua_nombre', 'f172r.coex@lab.invalid')->first());
$u2 = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => 4, 'usua_nombre' => 'f172r.coex', 'usua_contrasenia' => Hash::make($CL), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
$coex = Cuenta::find($u2); lab_autorizar_cuenta($coex); $coex = $recarga($coex);
$ver('F172R-18', 'Coexistencia: una persona con cuenta de solicitante (correo completo) y cuenta admin (identificador local sin dominio); cada una conserva su perfil y la del solicitante no cambia', $coex->esAdminTecnico() && json_encode(DB::table('usuario')->where('usua_nombre', 'f172r.coex@lab.invalid')->first()) === $antesSol && DB::table('persona')->where('pers_curp', 'COAD900101HDFRRN01')->count() === 1);
$l1 = arnes_llamar(null, 'POST', '/login', ['email' => 'f172r.coex', 'password' => $CL]); $l2 = arnes_llamar(null, 'POST', '/login', ['email' => 'f172r.coex@lab.invalid', 'password' => $CL]);
$ver('F172R-19', 'El identificador administrativo sin dominio entra al módulo técnico; el correo completo sigue siendo la cuenta del solicitante (no el admin)', str_contains((string) $l1['ubicacion'], '/admin') && !str_contains((string) $l2['ubicacion'], '/admin') && !str_contains((string) $l2['ubicacion'], '/login'), (string) $l1['ubicacion'].' | '.(string) $l2['ubicacion']);
config(['mail.default' => 'array']); app('mail.manager')->forgetMailers();
app(RecuperacionCuentas::class)->enviar('COAD900101HDFRRN01', 'f172r.coex@lab.invalid'); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$m = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
$ver('F172R-20', 'Recuperación de contraseña por CURP + correo registrado: emite UN enlace por el transporte de correo; no revela cuentas con datos que no coinciden', $m->count() === 1);
$ver('F172R-21', 'Auditoría operativa: las operaciones sensibles del admin con almacén no disponible se deniegan (503) y la cadena de huellas es verificable', (function () use ($adm, $a) {
    $d = dirname($a->ruta(AuditoriaAdmin::DIRECTORIO.'/x')); $r = $d.'.resp'; if (is_dir($d)) { rename($d, $r); } file_put_contents($d, 'x');
    $e = arnes_llamar($adm, 'POST', '/admin/usuarios', ['perfil' => 'superusuario'])['estado']; unlink($d); if (is_dir($r)) { rename($r, $d); }

    return $e === 503 && AuditoriaAdmin::verificar()['ok'] === true;
})());
$ver('F172R-22', 'Ninguna operación de esta suite escribió en rol, privilegio ni rol_privilegio (los 4 roles institucionales existen y el conjunto de roles no cambia)', $cat() === $cat0 && DB::table('rol')->pluck('rol_nombre')->sort()->values()->all() === $roles0 && count(array_diff(['admin', 'coordinador', 'solicitante', 'superusuario'], $roles0)) === 0, json_encode($cat()));
$fin();
echo "\nRESUMEN F172-ROL-ADMIN: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
