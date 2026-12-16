<?php
// ANFECA · Fase 17.2 · Revisión FINAL de seguridad (laboratorio, datos ficticios): separación superusuario nacional / administrador técnico, ausencia de escalamiento y de autoasignación,
// revocación efectiva, validación de la firma contra una llave pública institucional confiable (inexistente, inválida o sustituida NO habilitan), ausencia de llaves privadas/secretos/
// autorizaciones de laboratorio en el repositorio empaquetable, coexistencia no destructiva y altas CONCURRENTES sin duplicados. Sin accesos especiales ni restablecimiento de hashes.
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\CuentasAdmin;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();

if (($argv[1] ?? '') === 'hijo') {   // proceso concurrente: alta administrativa de la MISMA identidad
    $actor = Cuenta::findOrFail((int) $argv[2]); $r = Request::create('/admin/usuarios', 'POST'); $r->setUserResolver(fn () => $actor);
    try {
        app(CuentasAdmin::class)->alta($r, ['perfil' => 'superusuario', 'nombre' => 'Conc', 'paterno' => 'Alta', 'materno' => '', 'curp' => 'COAL900101HDFRRN01', 'rfc' => 'COAL900101AB1', 'correo' => $argv[3]], 'Concurrente#2026-Lab');
        echo "CREADA\n";
    } catch (\Throwable $e) { echo 'RECHAZADA:'.class_basename($e)."\n"; }
    exit(0);
}
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-118s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$limpiar = function () {
    $p = DB::table('usuario')->where('usua_nombre', 'like', 'f172s.%')->orWhere('usua_nombre', 'like', 'conc.alta%')->pluck('usua_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    DB::table('persona')->where('pers_curp', 'COAL900101HDFRRN01')->delete(); lab_limpiar_tecnicos();
};
$limpiar();
$cat = fn () => [DB::table('rol')->count(), DB::table('privilegio')->count(), DB::table('rol_privilegio')->count()];
$cat0 = $cat();
$almacen = app(AlmacenPrivado::class);
$tec = lab_admin_tecnico('f172s.tecnico@lab.invalid');                                   // técnico con tecnico+usuarios
$solo = lab_admin_tecnico('f172s.consulta@lab.invalid', ['tecnico']);                    // técnico solo consulta
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();               // superusuario nacional: nunca obtiene facultades técnicas

echo "== Separación de perfiles (rol admin = Administración técnica; rol superusuario = Coordinación nacional)\n";
$ver('F172S-01', 'El administrador técnico usa el rol institucional «admin» (ID 4, solo Administración técnica; no coincide con superusuario) y su autorización firmada está vigente', $tec->rol === 'admin' && $tec->esAdminTecnico() && AutorizacionTecnica::vigente($tec) && (int) DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol') === 4 && !$tec->esCoordinadorNacional());
$ver('F172S-02', 'El superusuario nacional NO obtiene facultades técnicas (ni siquiera si se le copiara un registro firmado de otra cuenta): sin facultades, no es perfil técnico, sin acceso al módulo', !$nac->esAdminTecnico() && AutorizacionTecnica::facultades($nac) === [] && !AutorizacionAdmin::puedeAcceder($nac) && $nac->esCoordinadorNacional());
$ver('F172S-03', 'El administrador técnico NO obtiene facultades académicas (no coordinador nacional, sin alcance nacional, sin consulta de solicitudes, Gate de Coordinación denegado)', !$tec->esCoordinadorNacional() && !$tec->tieneAlcanceNacional() && !$tec->puedeConsultarSolicitudes() && !Gate::forUser($tec)->allows('acceder-coordinacion'));
$c = arnes_llamar($tec, 'GET', '/coordinacion'); $c2 = arnes_llamar($tec, 'GET', '/coordinacion/api/solicitudes', [], [], ['Accept' => 'application/json']);
$ver('F172S-04', 'Por HTTP, el técnico no obtiene Coordinación ni su API (nunca 200)', $c['estado'] !== 200 && $c2['estado'] !== 200, $c['estado'].'/'.$c2['estado']);

echo "== Sin escalamiento ni autoasignación\n";
$regional = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'coordinador')->value('u.usua_nombre'); $reg = Cuenta::where('usua_nombre', $regional)->firstOrFail();
$ver('F172S-05', 'Un coordinador regional, un solicitante y un técnico «solo consulta» no administran cuentas ni acceden a la gestión (la facultad se valida en el backend)', !AutorizacionAdmin::administraUsuarios($reg) && !AutorizacionAdmin::administraUsuarios($solo) && AutorizacionAdmin::administraUsuarios($tec) && !AutorizacionAdmin::puedeAcceder($reg));
$antes = glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/cuenta_*.json') ?: [];
$op = fn (Cuenta $u, string $uri, array $d = []) => arnes_llamar($u, 'POST', $uri, $d, [], ['Accept' => 'application/json']);
$self = $op($tec, '/admin/usuarios/'.$tec->usua_id_usuario.'/editar', ['nombre' => 'X', 'paterno' => 'Y']); $selfD = $op($tec, '/admin/usuarios/'.$tec->usua_id_usuario.'/desactivar');
$otroTec = $op($tec, '/admin/usuarios/'.$solo->usua_id_usuario.'/restablecer', ['password' => 'Nueva#Clave2026x', 'password_confirmation' => 'Nueva#Clave2026x']);
$ver('F172S-06', 'Autoasignación y gestión de cuentas técnicas imposibles: el técnico no puede editar/desactivar su propia cuenta ni restablecer otra cuenta técnica (rechazo, sin cambios)', !in_array($self['estado'], [200, 201], true) && !in_array($selfD['estado'], [200, 201], true) && !in_array($otroTec['estado'], [200, 201], true) && Cuenta::find($tec->usua_id_usuario)->usua_estatus === 'ACTIVO', $self['estado'].'/'.$selfD['estado'].'/'.$otroTec['estado']);
$sinRol = $op($solo, '/admin/usuarios', ['perfil' => 'superusuario', 'nombre' => 'A', 'paterno' => 'B', 'curp' => 'ABCD900101HDFRRN01', 'rfc' => 'ABCD900101AB1', 'correo' => 'f172s.x@lab.invalid', 'password' => 'Nueva#Clave2026x', 'password_confirmation' => 'Nueva#Clave2026x']);
$ver('F172S-07', 'Un técnico sin la facultad «usuarios» no puede crear cuentas (403) y ninguna operación del módulo crea autorizaciones técnicas (no hay archivos nuevos en admin_tecnico)', in_array($sinRol['estado'], [403, 423], true) && DB::table('usuario')->where('usua_nombre', 'f172s.x@lab.invalid')->doesntExist() && (glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/cuenta_*.json') ?: []) === $antes, (string) $sinRol['estado']);
$ver('F172S-08', 'Las rutas del Admin no ofrecen operación alguna para conceder, firmar o modificar autorizaciones técnicas', collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'admin/'))->every(fn ($r) => !preg_match('/autoriz|facultad|firma|llave/i', $r->uri())));

echo "== Revocación efectiva\n";
$rev = lab_admin_tecnico('f172s.revocable@lab.invalid'); $vigAntes = AutorizacionTecnica::vigente($rev); $okAntes = arnes_llamar($rev, 'GET', '/admin/usuarios')['estado'];
AutorizacionTecnica::revocar((int) $rev->usua_id_usuario, 'Revocación de prueba'); $rev2 = Cuenta::find($rev->usua_id_usuario);
$ver('F172S-09', 'Tras revocar, la autorización deja de ser vigente de inmediato, el módulo Admin se deniega y la cuenta no adquiere facultades académicas', $vigAntes && $okAntes === 200 && !AutorizacionTecnica::vigente($rev2) && !$rev2->esAdminTecnico() && !$rev2->esCoordinadorNacional() && arnes_llamar($rev2, 'GET', '/admin/usuarios')['estado'] !== 200);

echo "== Firma contra la llave pública institucional\n";
$pubOrig = config('anfeca_admin.llave_publica_laboratorio'); $rutaPub = (string) config('anfeca_admin.llave_publica');
$vig = function (Cuenta $c) { AutorizacionTecnica::olvidar(); return AutorizacionTecnica::vigente(Cuenta::find($c->usua_id_usuario)); };
$ver('F172S-10', 'Línea base: con la llave de laboratorio la cuenta técnica es vigente', $vig($tec));
$tmp = sys_get_temp_dir().'/f172s_'.bin2hex(random_bytes(3)); mkdir($tmp, 0700);
config(['anfeca_admin.llave_publica_laboratorio' => "$tmp/no_existe.pem"]); $v1 = $vig($tec);
file_put_contents("$tmp/basura.pem", "-----BEGIN PUBLIC KEY-----\nAAAA\n-----END PUBLIC KEY-----\n"); config(['anfeca_admin.llave_publica_laboratorio' => "$tmp/basura.pem"]); $v2 = $vig($tec);
$k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); file_put_contents("$tmp/otra.pem", openssl_pkey_get_details($k)['key']); config(['anfeca_admin.llave_publica_laboratorio' => "$tmp/otra.pem"]); $v3 = $vig($tec);
config(['anfeca_admin.llave_publica_laboratorio' => $pubOrig]); $v4 = $vig($tec);
$ver('F172S-11', 'Llave pública inexistente, inválida o SUSTITUIDA: ninguna cuenta técnica queda habilitada (denegación por defecto); al restaurar la institucional vuelve a validarse', !$v1 && !$v2 && !$v3 && $v4, json_encode([$v1, $v2, $v3, $v4]));
$arch = AutorizacionTecnica::archivoCuenta((int) $tec->usua_id_usuario); $orig = $almacen->leer($arch);
$mod = $orig; $mod['autorizacion']['payload']['facultades'] = ['tecnico', 'usuarios']; $mod['autorizacion']['payload']['id'] = 'otro-id-modificado'; $almacen->escribir($arch, $mod); $v5 = $vig($tec);
$almacen->escribir($arch, $orig); $v6 = $vig($tec);
$ver('F172S-12', 'Un registro con el contenido alterado (firma no corresponde) se rechaza; restaurado, vuelve a ser válido', !$v5 && $v6);
$pk = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($pk, $pemPriv); file_put_contents("$tmp/priv_ajena.pem", $pemPriv);
$ajena = lab_firmar(['version' => 2, 'tipo' => 'cuenta', 'id' => 'ajena-sin-confianza', 'usuario_id' => (int) $tec->usua_id_usuario, 'persona_id' => (int) $tec->usua_id_persona, 'correo_sha256' => hash('sha256', 'f172s.tecnico@lab.invalid'), 'facultades' => ['tecnico', 'usuarios'], 'origen' => ['puertos' => [(int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: 80)]], 'emitido' => gmdate('c')], "$tmp/priv_ajena.pem");
$almacen->escribir($arch, ['tipo' => 'cuenta', 'usuario_id' => (int) $tec->usua_id_usuario, 'persona_id' => (int) $tec->usua_id_persona, 'autorizacion' => $ajena]); $v7 = $vig($tec); $almacen->escribir($arch, $orig);
$ver('F172S-13', 'Una autorización firmada con una llave privada AJENA (no la institucional) no habilita, aunque su estructura sea correcta', !$v7);
$archSolo = AutorizacionTecnica::archivoCuenta((int) $solo->usua_id_usuario); $origSolo = $almacen->leer($archSolo);
$almacen->escribir($archSolo, $orig); $v8 = $vig($solo); $almacen->escribir($archSolo, $origSolo);
$ver('F172S-14', 'Copiar la autorización de una cuenta a otra NO la habilita (atada a usuario, persona y correo)', !$v8 && $vig($solo));
$sinReg = lab_admin_tecnico('f172s.sinvinculo@lab.invalid'); lab_limpiar_tecnicos([(int) $sinReg->usua_id_usuario]);
$ver('F172S-15', 'Sin registro de autorización, un superusuario nunca es técnico (denegación por defecto)', !$vig($sinReg));
// Vínculo de la autorización inicial: el HMAC depende de APP_KEY; un registro trasladado a otro servidor/clave no vale
$p = lab_firmar(['version' => 2, 'id' => 'lab-vinculo-0001', 'ambiente' => 'pruebas-lab', 'origen' => ['puertos' => [(int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: 80)]], 'ventana_horas' => 24, 'facultades' => ['tecnico'], 'correo_kdf' => ['salt' => base64_encode(random_bytes(24)), 'iteraciones' => 600000, 'hash' => str_repeat('a', 64)], 'emitido' => gmdate('c')]);
$vinc = lab_admin_tecnico('f172s.vinculo@lab.invalid'); AutorizacionTecnica::vincular((int) $vinc->usua_id_usuario, (int) $vinc->usua_id_persona, $p, '4294967295'); $reg = $almacen->leer(AutorizacionTecnica::archivoCuenta((int) $vinc->usua_id_usuario));
$ver('F172S-16', 'El vínculo de la autorización inicial incluye un HMAC con clave derivada de APP_KEY (no se puede trasladar ni fabricar sin la clave)', is_string($reg['hmac'] ?? null) && strlen($reg['hmac']) === 64 && ($reg['tipo'] ?? '') === 'vinculo');
$reg['hmac'] = str_repeat('0', 64); $almacen->escribir(AutorizacionTecnica::archivoCuenta((int) $vinc->usua_id_usuario), $reg);
$ver('F172S-17', 'Un vínculo con HMAC alterado no habilita', !$vig($vinc));

echo "== Paquete: sin llaves privadas, secretos ni autorizaciones de laboratorio\n";
$raiz = getenv('ANFECA_REPO_GIT') ?: base_path(); $ls = shell_exec('cd '.escapeshellarg($raiz).' && git ls-files 2>/dev/null') ?: '';
$archivos = array_filter(explode("\n", trim($ls)));
$ver('F172S-18', 'El repositorio es un árbol Git consultable', count($archivos) > 100, count($archivos).' archivos');
$empaquetable = array_filter($archivos, fn ($f) => preg_match('#^(app|config|routes|resources|lang|bootstrap|database/referencia_institucional|autorizacion_admin|public)/#', $f));
$mal = [];
foreach ($empaquetable as $f) { $t = (string) @file_get_contents($raiz.'/'.$f); if (preg_match('/-----BEGIN (RSA |EC |ENCRYPTED )?PRIVATE KEY-----/', $t)) { $mal[] = "$f: llave privada"; } if (preg_match('/^\s*(APP_KEY|DB_PASSWORD)\s*=\s*\S+/m', $t)) { $mal[] = "$f: secreto de .env"; } }
$prohibidos = array_filter($archivos, fn ($f) => preg_match('#(^|/)\.env$#', $f) || preg_match('#(^|/)autorizacion_admin/autorizacion\.json$#', $f) || preg_match('#config/institucional/.*\.pem$#', $f) || preg_match('#privada.*\.pem$#', $f));
$ver('F172S-19', 'El código empaquetable no contiene llaves privadas, secretos de .env, `.env`, autorizacion.json ni llaves públicas de laboratorio; la llave pública institucional NO está en el repositorio (la coloca la institución)', $mal === [] && $prohibidos === [], implode('; ', array_merge($mal, $prohibidos)));
$lista = (string) file_get_contents($raiz.'/scripts/operacion/paquete/LISTA_PERMITIDA.txt');
$ver('F172S-20', 'La lista permitida del paquete excluye laboratorio, pruebas y fixtures (scripts/anfeca_verificacion no está permitido) y no incluye scripts/operacion/autorizacion_admin con llaves', !str_contains($lista, 'anfeca_verificacion') && !preg_match('/^\+ .*\.pem/m', $lista));

echo "== Coexistencia no destructiva\n";
$ps = DB::table('persona')->insertGetId(['pers_nombre' => 'Coex', 'pers_apellido_paterno' => 'Solicitante', 'pers_curp' => 'COEX900101HDFRRN01', 'pers_rfc' => 'COEX900101AB1', 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $ps, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'), 'usua_nombre' => 'f172s.coex@lab.invalid', 'usua_contrasenia' => Hash::make('Secreta#2026-Lab'), 'usua_estatus' => 'ACTIVO']);
DB::table('comunicacion')->insert(['comu_id_persona' => $ps, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => 'f172s.coex@lab.invalid', 'comu_visible' => true]);
$fila = fn () => json_encode([DB::table('usuario')->where('usua_nombre', 'f172s.coex@lab.invalid')->first(), DB::table('persona')->where('pers_id_persona', $ps)->first(), DB::table('comunicacion')->where('comu_id_persona', $ps)->orderBy('comu_id_comunicacion')->get()->all()]);
$antesFila = $fila(); $nPers = DB::table('persona')->count();
$rq = Request::create('/admin/usuarios', 'POST'); $rq->setUserResolver(fn () => $tec);
app(CuentasAdmin::class)->alta($rq, ['perfil' => 'superusuario', 'nombre' => 'Coex', 'paterno' => 'Solicitante', 'materno' => '', 'curp' => 'COEX900101HDFRRN01', 'rfc' => 'COEX900101AB1', 'correo' => 'f172s.coex@lab.invalid'], 'Coexistencia#2026-Lab');
$ver('F172S-21', 'El alta administrativa de una persona que ya es solicitante NO modifica su cuenta, persona ni comunicación (misma fila, misma contraseña) y no duplica la persona', $fila() === $antesFila && DB::table('persona')->count() === $nPers && DB::table('usuario')->where('usua_id_persona', $ps)->count() === 2);
$ver('F172S-22', 'La cuenta administrativa nueva tiene identificador propio (parte local) y el solicitante sigue ingresando solo con su correo completo', DB::table('usuario')->where('usua_id_persona', $ps)->where('usua_nombre', 'f172s.coex')->exists() && (arnes_llamar(null, 'POST', '/login', ['email' => 'f172s.coex@lab.invalid', 'password' => 'Secreta#2026-Lab'])['ubicacion'] ?? '') !== '' );

echo "== Altas concurrentes\n";
$cor = 'conc.alta@lab.invalid'; $procs = []; $pipes = [];
foreach (range(1, 4) as $n) { $procs[$n] = proc_open([PHP_BINARY, __FILE__, 'hijo', (string) $tec->usua_id_usuario, $cor], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$n], getcwd(), array_merge(getenv(), ['ANFECA_LLAVE_PUBLICA_LAB' => $_SERVER['ANFECA_LLAVE_PUBLICA_LAB'] ?? getenv('ANFECA_LLAVE_PUBLICA_LAB')])); }
$sal = []; foreach ($procs as $n => $pr) { $sal[$n] = trim(stream_get_contents($pipes[$n][1])); proc_close($pr); }
$creadas = count(array_filter($sal, fn ($s) => $s === 'CREADA'));
$ver('F172S-23', 'Cuatro altas simultáneas de la MISMA identidad: exactamente una cuenta, una persona (sin duplicar identidad ni identificador)', DB::table('usuario')->whereRaw('lower(usua_nombre) in (?,?)', [$cor, 'conc.alta'])->count() === 1 && DB::table('persona')->where('pers_curp', 'COAL900101HDFRRN01')->count() === 1 && $creadas >= 1, json_encode(array_values($sal)));
$ver('F172S-24', 'Ninguna operación de esta suite escribió en rol, privilegio ni rol_privilegio', $cat() === $cat0, json_encode($cat()));
$limpiar(); exec('rm -rf '.escapeshellarg($tmp));
echo "\nRESUMEN F172-SEGURIDAD-FINAL: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
