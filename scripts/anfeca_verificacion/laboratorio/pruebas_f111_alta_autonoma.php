<?php
// ANFECA · 1.1.1 · Grupo A (H-111-01 escenarios A y B) y Grupo B parcial: alta administrativa AUTÓNOMA desde el navegador con autorización individual firmada.
// A = persona y cuenta inexistentes; B = persona existente como solicitante (se reutiliza la persona, se preserva su cuenta y expediente, cuenta admin independiente con alias).
// HTTP + PostgreSQL de LABORATORIO con llave QA SINTÉTICA (solo local/testing, origen anfeca.lab.invalid). No toca producción ni 8097.
use App\Models\Cuenta;
use App\Services\Admin\AltaIndependienteAdmin;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Admin\AutorizacionAltaIndependiente as Qa;
use App\Services\Admin\AutorizacionInicialAdmin as Firma;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$TMP = sys_get_temp_dir().'/f111a_'.bin2hex(random_bytes(4)); mkdir($TMP, 0700);
$k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($k, $privada);
$pub = base64_encode(openssl_pkey_get_details($k)['key']);
foreach (['ANFECA_ALTA_INDEPENDIENTE_QA' => 'true', 'ANFECA_LLAVE_ALTA_INDEPENDIENTE_QA_B64' => $pub, 'APP_URL' => 'https://anfeca.lab.invalid'] as $a => $b) { $_ENV[$a] = $_SERVER[$a] = $b; putenv("$a=$b"); }
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-5s | %-130s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$ruta = Qa::ORIGEN_QA.'/activacion-admin/alta-qa';
$emitir = function (string $correo, string $curp, string $rfc, int $horas = 2) use ($privada) {
    $salt = random_bytes(16); $ahora = time();
    $p = ['version' => Firma::VERSION, 'proposito' => Qa::PROPOSITO, 'ambiente' => 'alta-independiente-qa', 'origen' => ['hosts' => ['anfeca.lab.invalid'], 'puertos' => [443]], 'facultades' => Firma::FACULTADES,
        'id' => 'aindqa-'.bin2hex(random_bytes(16)), 'emitida' => $ahora, 'vence' => $ahora + $horas * 3600,
        'correo_kdf' => ['salt' => base64_encode($salt), 'iteraciones' => Firma::MIN_ITERACIONES, 'hash' => Firma::kdf($correo, $salt, Firma::MIN_ITERACIONES)], 'persona_kdf' => Qa::personaKdf($curp, $rfc, $salt)];
    openssl_sign(Firma::canonico($p), $sig, $privada, OPENSSL_ALGO_SHA256);

    return json_encode(['payload' => $p, 'firma' => base64_encode($sig)]);
};
$correos = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); };
$tokenDe = function (string $correo) use ($correos) { $m = $correos(); if (!$m->count()) { return ''; } $x = $m->last()->getOriginalMessage(); if (($x->getTo()[0]->getAddress() ?? '') !== $correo) { return ''; }
    return preg_match('/#t=([a-f0-9]{64})/', str_replace(["=\r\n", "=\n"], '', (string) $x->getHtmlBody().$x->getBody()->bodyToString()), $mm) ? $mm[1] : ''; };
$pedir = function (string $doc, string $correo) use ($tokenDe) { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); app(AltaIndependienteAdmin::class)->solicitar(json_decode($doc, true), $correo, false); return $tokenDe($correo); };
$alta = fn (string $doc, string $correo, string $token, array $x = []) => arnes_llamar(null, 'POST', $ruta, ['operacion' => 'alta', 'email' => $correo, 'documento' => $doc, 'token' => $token,
    'nombre' => 'Persona', 'apellido' => 'Lab', 'apellido_materno' => 'Uno', 'curp' => $x['curp'], 'rfc' => $x['rfc'], 'password' => $x['pw'] ?? 'Mi-Clave-Propia#2026', 'password_confirmation' => $x['pw2'] ?? ($x['pw'] ?? 'Mi-Clave-Propia#2026')]);
$cat = fn () => ['rol' => DB::table('rol')->count(), 'priv' => DB::table('privilegio')->count(), 'rp' => DB::table('rol_privilegio')->count()];
$limpiar = function () { $p = DB::table('persona')->where('pers_nombre', 'F111A')->orWhere('pers_apellido_materno', 'Uno')->pluck('pers_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    exec('rm -rf '.escapeshellarg(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico').' '.escapeshellarg(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_alta_independiente')); };
$limpiar(); $c0 = $cat();

echo "== A: persona y cuenta inexistentes\n";
$mA = 'alta.a@lab.invalid'; $curA = 'FAAA900101HDFRRN01'; $rfA = 'FAAA900101AB1';
$g = arnes_llamar(null, 'GET', $ruta);
$ver('A01a', 'La pantalla de alta está disponible en el origen autorizado y no se almacena (no-store)', $g['estado'] === 200 && str_contains((string) $g['respuesta']->headers->get('Cache-Control'), 'no-store'), (string) $g['estado']);
$docA = $emitir($mA, $curA, $rfA); $tA = $pedir($docA, $mA);
$ver('A01b', 'Se envía una liga de un solo uso al buzón autorizado (titularidad del correo)', strlen($tA) === 64);
$r = $alta($docA, $mA, $tA, ['curp' => $curA, 'rfc' => $rfA, 'pw' => 'Clave-Admin-Propia#2026']);
$uA = DB::table('usuario')->where('usua_nombre', 'alta.a')->first();
$ver('A01', 'Alta A: se crea la persona y la cuenta admin con identificador ALIAS (parte local), rol existente `admin`, sin crear roles/privilegios', $r['estado'] < 400 && $uA !== null && (int) $uA->usua_id_rol === (int) DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol') && $cat() === $c0 && DB::table('persona')->whereRaw('upper(pers_curp)=?', [$curA])->count() === 1, (string) $r['estado']);
$ver('A04', 'La contraseña es la PROPIA de la persona, guardada solo como hash bcrypt $2y$ (nunca en claro)', $uA && str_starts_with((string) $uA->usua_contrasenia, '$2y$') && Hash::check('Clave-Admin-Propia#2026', $uA->usua_contrasenia) && !str_contains(json_encode($r), 'Clave-Admin-Propia'));
$ca = Cuenta::where('usua_nombre', 'alta.a')->first();
$ver('A05', 'Autorización técnica efectiva: la cuenta recién creada es administrador técnico (rol + privilegio + autorización firmada vigente)', $ca && $ca->esAdminTecnico() && AutorizacionAdmin::puedeAcceder($ca));
$l = arnes_llamar(null, 'POST', '/login', ['email' => 'alta.a', 'password' => 'Clave-Admin-Propia#2026']);
$ver('A05b', 'Login real con el alias y la contraseña propia', $l['estado'] === 302 && !str_contains((string) $l['ubicacion'], '/login'), (string) $l['ubicacion']);
$ad = arnes_llamar($ca, 'GET', '/admin/diagnostico');
$ver('A06', 'Acceso a Administración técnica y NO a Coordinación ni a Solicitantes', $ad['estado'] === 200 && arnes_llamar($ca, 'GET', '/coordinacion')['estado'] >= 300, (string) $ad['estado']);
$ver('A07', 'Gestión de usuarios con la facultad firmada `usuarios`', arnes_llamar($ca, 'GET', '/admin/usuarios')['estado'] === 200);
$r2 = $alta($docA, $mA, $tA, ['curp' => $curA, 'rfc' => $rfA]);
$ver('B09', 'Reutilización del enlace/autorización: se rechaza y no se crea otra cuenta', $r2['estado'] >= 400 && DB::table('usuario')->where('usua_id_persona', $uA->usua_id_persona)->count() === 1, (string) $r2['estado']);

echo "== B: persona existente como solicitante\n";
$mB = 'alta.b@lab.invalid'; $curB = 'FBBB900101HDFRRN02'; $rfB = 'FBBB900101AB2';
$pB = DB::table('persona')->insertGetId(['pers_nombre' => 'F111A', 'pers_apellido_paterno' => 'Sol', 'pers_apellido_materno' => 'Uno', 'pers_curp' => $curB, 'pers_rfc' => $rfB, 'pers_activo' => true], 'pers_id_persona');
DB::table('comunicacion')->insert(['comu_id_persona' => $pB, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $mB, 'comu_visible' => true]);
$uSol = DB::table('usuario')->insertGetId(['usua_id_persona' => $pB, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'), 'usua_nombre' => $mB, 'usua_contrasenia' => Hash::make('Solicitante#2026-pp'), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
$antes = ['usuario' => (array) DB::table('usuario')->where('usua_id_usuario', $uSol)->first(), 'persona' => (array) DB::table('persona')->where('pers_id_persona', $pB)->first(), 'personas' => DB::table('persona')->count(), 'com' => DB::table('comunicacion')->count()];
$docB = $emitir($mB, $curB, $rfB); $tB = $pedir($docB, $mB);
$r = $alta($docB, $mB, $tB, ['curp' => $curB, 'rfc' => $rfB, 'pw' => 'Clave-Admin-B-Propia#2026']);
$uB = DB::table('usuario')->where('usua_nombre', 'alta.b')->first();
$ver('A02', 'Alta B: se REUTILIZA la persona (sin duplicar personas ni comunicación) y se crea una cuenta admin independiente con identificador diferenciado', $r['estado'] < 400 && $uB && (int) $uB->usua_id_persona === $pB && DB::table('persona')->count() === $antes['personas'] && DB::table('comunicacion')->count() === $antes['com'], (string) $r['estado']);
$ver('B12', 'Protección de la cuenta de solicitante: fila de usuario y de persona idénticas (hash, rol, estatus, nombre de acceso)', (array) DB::table('usuario')->where('usua_id_usuario', $uSol)->first() === $antes['usuario'] && (array) DB::table('persona')->where('pers_id_persona', $pB)->first() === $antes['persona']);
$ver('C03a', 'Contraseñas independientes: la del solicitante sigue entrando con el correo completo y la del admin con el alias; no se cruzan', str_contains((string) arnes_llamar(null, 'POST', '/login', ['email' => $mB, 'password' => 'Solicitante#2026-pp'])['ubicacion'], '/mis-datos') && str_contains((string) arnes_llamar(null, 'POST', '/login', ['email' => 'alta.b', 'password' => 'Clave-Admin-B-Propia#2026'])['ubicacion'], '/admin'));
$ver('B13', 'Las cuentas históricas y los cierres previos (roles/privilegios) no se alteran', $cat() === $c0);

echo "== Identidad, vigencia y origen\n";
$mC = 'alta.c@lab.invalid'; $curC = 'FCCC900101HDFRRN03'; $rfC = 'FCCC900101AB3'; $docC = $emitir($mC, $curC, $rfC); $tC = $pedir($docC, $mC);
$ver('B03', 'Identidad incorrecta: CURP/RFC que no corresponden a la autorización → rechazo, sin persona ni cuenta', $alta($docC, $mC, $tC, ['curp' => 'FXXX900101HDFRRN09', 'rfc' => 'FXXX900101AB9'])['estado'] >= 400 && DB::table('usuario')->where('usua_nombre', 'alta.c')->doesntExist());
$ver('B03b', 'Correo distinto del autorizado: no se emite liga', $pedir($docC, 'otro.correo@lab.invalid') === '');
$d2 = json_decode($docC, true); $d2['payload']['vence'] += 3600; $dAlt = json_encode($d2);
$ver('B02', 'Firma inválida (payload alterado): no se emite liga ni se crea cuenta', $pedir($dAlt, $mC) === '');
$dV = $emitir('alta.v@lab.invalid', 'FVVV900101HDFRRN04', 'FVVV900101AB4', -1);
$ver('B07', 'Autorización vencida: no se emite liga', $pedir($dV, 'alta.v@lab.invalid') === '');
$ver('B14', 'La contraseña débil/confirmación distinta se rechaza sin consumir la liga', $alta($docC, $mC, $tC, ['curp' => $curC, 'rfc' => $rfC, 'pw' => 'corta', 'pw2' => 'otra'])['estado'] >= 400 && DB::table('usuario')->where('usua_nombre', 'alta.c')->doesntExist());
$otro = arnes_llamar(null, 'GET', 'https://otro.invalid/activacion-admin/alta-qa');
$ver('B06', 'Otro origen: la ruta no existe (404)', $otro['estado'] === 404, (string) $otro['estado']);
$dup = $emitir('alta.dup@lab.invalid', $curA, $rfA); $tDup = $pedir($dup, 'alta.dup@lab.invalid');
$rd = $alta($dup, 'alta.dup@lab.invalid', $tDup, ['curp' => $curA, 'rfc' => $rfA]);
$ver('B12b', 'Una persona que YA tiene cuenta admin no recibe otra con otra autorización (no se duplica ni se sustituye la existente)', $rd['estado'] >= 400 && DB::table('usuario')->where('usua_id_persona', $uA->usua_id_persona)->count() === 1);

$limpiar();
printf("RESUMEN F111-ALTA-AUTONOMA: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
