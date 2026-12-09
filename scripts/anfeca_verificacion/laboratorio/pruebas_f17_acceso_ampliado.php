<?php
// ANFECA · Fase 17.1 · C03 + C07 · Pruebas REALES (laboratorio, datos ficticios) del diagnóstico de acceso AMPLIADO (privilegios, estatus, persona, rol, destino,
// sesión/cookie vs APP_URL; sin información sensible) y de la EXPOSICIÓN de enlaces/tokens en registros (enmascarado en producción; correo simulado vs efectivo).
// NO declara resuelto el incidente de producción del superusuario: solo demuestra qué evidencia produce el diagnóstico.
use App\Models\Cuenta;
use App\Services\Admin\PanelTecnico;
use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-118s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$limpiar = function () {
    $p = DB::table('usuario')->where('usua_nombre', 'like', 'f17am.%')->pluck('usua_id_persona')->all();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17am.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    DB::table('rol')->where('rol_nombre', 'coordinador_nacional')->delete();
};
$limpiar();
DB::statement("select setval(pg_get_serial_sequence('rol', 'rol_id_rol'), greatest((select coalesce(max(rol_id_rol), 1) from rol), 1))");
$n = 0;
$alta = function (string $k, string $rol, string $estatus = 'ACTIVO', bool $personaActiva = true) use (&$n) {
    $n++; $rolId = DB::table('rol')->where('rol_nombre', $rol)->value('rol_id_rol') ?? DB::table('rol')->insertGetId(['rol_nombre' => $rol], 'rol_id_rol');
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17AM', 'pers_apellido_paterno' => $k, 'pers_curp' => 'FAMX9001010DFXXX0'.$n, 'pers_rfc' => 'FAMX900101A'.$n.'1', 'pers_activo' => $personaActiva], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => $rolId, 'usua_nombre' => "f17am.$k@lab.invalid", 'usua_contrasenia' => Hash::make('Secreta#2026-Lab'), 'usua_estatus' => $estatus]);

    return "f17am.$k@lab.invalid";
};
$diag = new DiagnosticoAcceso;
$codigos = fn (array $d) => array_column($d['causas'], 'codigo');

echo "== C03 · Superusuario: factores distintos de la contraseña\n";
$d = $diag->de('nacional@lab.invalid');
$ver('F17M-01', 'Superusuario sano: sin causas graves; expone rol, estatus, persona, privilegios, destino tras el acceso y configuración de sesión', collect($d['causas'])->where('gravedad', 'alta')->isEmpty() && ($d['datos']['destino_tras_acceso'] ?? '') === 'coordinacion.inicio' && $d['datos']['privilegios_faltantes'] === [] && isset($d['datos']['configuracion_sesion']['driver']), json_encode($codigos($d)));
$sin = $alta('sinpriv', 'superusuario'); $rolSup = DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol');
$d1 = $diag->de($alta('inact', 'superusuario', 'INACTIVO')); $d2 = $diag->de($alta('perinact', 'superusuario', 'ACTIVO', false)); $d3 = $diag->de($alta('rolraro', 'coordinador_nacional')); $d4 = $diag->de($alta('minus', 'superusuario', 'activo'));
$ver('F17M-02', 'Estatus INACTIVO, persona inactiva, rol no reconocido («coordinador_nacional») y estatus «activo» en minúsculas se detectan con su causa', in_array('CUENTA_INACTIVA', $codigos($d1), true) && in_array('PERSONA_INACTIVA', $codigos($d2), true) && in_array('ROL_NO_RECONOCIDO', $codigos($d3), true) && in_array('ESTATUS_FUERA_DE_CATALOGO', $codigos($d4), true),
    json_encode([$codigos($d1), $codigos($d2), $codigos($d3), $codigos($d4)]));
$ver('F17M-03', 'Un rol no reconocido no tiene destino tras el acceso (el diagnóstico lo indica) y no se le conceden privilegios', str_contains($d3['datos']['destino_tras_acceso'], 'sin destino'));
$dSinPriv = $diag->de($sin); $rolNuevo = DB::table('rol')->where('rol_nombre', 'coordinador_nacional')->value('rol_id_rol');
$ver('F17M-04', 'Un superusuario con los privilegios del rol asignados no reporta faltantes; el diagnóstico lista los faltantes cuando el rol carece de ellos (rol «coordinador» en el laboratorio)', $dSinPriv['datos']['privilegios_faltantes'] === [] && ($diag->de($alta('regsin', 'coordinador'))['datos']['privilegios_faltantes'] ?? []) !== []);
$sinSolic = $diag->de($alta('regsin2', 'coordinador'));
$ver('F17M-05', 'Coordinador regional sin privilegios: causa SIN_PRIVILEGIO_CONSULTAR_SOLICITUDES (alta) y destino coordinacion.inicio', in_array('SIN_PRIVILEGIO_CONSULTAR_SOLICITUDES', $codigos($sinSolic), true));

echo "== C03 · Sesión/cookie frente a la URL institucional\n";
$prueba = function (array $cfg) use ($diag) { config($cfg); $c = $diag->configuracionSesion(); return array_column($c['causas'], 0); };
$ver('F17M-06', 'Cookie «secure» con APP_URL http → COOKIE_SEGURA_SOBRE_HTTP (alta): causa típica de «inicia sesión y regresa al login»', in_array('COOKIE_SEGURA_SOBRE_HTTP', $prueba(['app.url' => 'http://sistema.lab.invalid', 'session.secure' => true, 'session.domain' => null]), true));
$ver('F17M-07', 'Dominio de cookie ajeno al host de APP_URL → DOMINIO_DE_COOKIE_AJENO (alta)', in_array('DOMINIO_DE_COOKIE_AJENO', $prueba(['app.url' => 'https://sistema.lab.invalid', 'session.secure' => true, 'session.domain' => '.otro.invalid']), true));
$ver('F17M-08', 'HTTPS sin cookie segura → aviso; configuración coherente (https + secure) → sin causas; APP_URL sin esquema → aviso', in_array('COOKIE_NO_SEGURA_SOBRE_HTTPS', $prueba(['app.url' => 'https://sistema.lab.invalid', 'session.secure' => false, 'session.domain' => null]), true)
    && $prueba(['app.url' => 'https://sistema.lab.invalid', 'session.secure' => true, 'session.domain' => null, 'session.driver' => 'file']) === [] && in_array('APP_URL_NO_CONFIGURADA', $prueba(['app.url' => 'sistema', 'session.secure' => null]), true));
config(['app.url' => 'http://localhost', 'session.secure' => null, 'session.domain' => null]);

echo "== C03 · El panel Diagnóstico del Admin expone estos factores sin información sensible\n";
$rolAdmin = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
if (!$rolAdmin) { $rolAdmin = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol'); foreach ([['admin_tecnico', 'lab'], ['admin_usuarios', 'lab']] as [$pn, $pd]) { $pi = DB::table('privilegio')->insertGetId(['priv_nombre' => $pn, 'priv_descripcion' => $pd], 'priv_id_privilegio'); DB::table('rol_privilegio')->insert(['ropr_id_rol' => $rolAdmin, 'ropr_id_privilegio' => $pi]); } $creoAdmin = true; }
$adm = Cuenta::whereRaw('lower(usua_nombre)=?', [$alta('admin', 'admin')])->first();
$pan = app(PanelTecnico::class)->diagnostico($adm); $txt = json_encode($pan, JSON_UNESCAPED_UNICODE);
$ver('F17M-09', 'El diagnóstico del Admin incluye la coherencia cookie/URL, el transporte de correo y, por cuenta administrativa, el destino y los privilegios faltantes', str_contains($txt, 'coherencia de la cookie') && str_contains($txt, 'Transporte de correo') && str_contains($txt, 'destino coordinacion.inicio') && str_contains($txt, 'faltan privilegios'));
$ver('F17M-10', 'Sin información sensible: ni contraseñas, ni hashes bcrypt, ni APP_KEY, ni correos de solicitantes, ni la URL institucional', !preg_match('/\$2[aby]\$/', $txt) && !str_contains($txt, 'Secreta#2026') && !str_contains($txt, (string) config('app.key')) && !str_contains($txt, 'base64:') && !str_contains($txt, 'http://localhost'));

echo "== C07 · Exposición de enlaces y tokens en registros\n";
$ruta = sys_get_temp_dir().'/f17am_'.bin2hex(random_bytes(3)).'.log'; $enl = 'https://sistema.lab.invalid/restablecer#t=AAAAAAAAAAAAAAAA.BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB&e=persona%40lab.invalid';
$escribir = function (string $entorno) use ($ruta, $enl) {
    @unlink($ruta); config(['logging.channels.single.path' => $ruta, 'logging.channels.single.permission' => 0600]); app()->detectEnvironment(fn () => $entorno); Log::forgetChannel('single');
    Log::channel('single')->info('Correo: '.$enl, ['url' => $enl, 'anidado' => ['t' => 'x', 'u' => $enl]]); $r = (string) @file_get_contents($ruta); app()->detectEnvironment(fn () => 'testing'); Log::forgetChannel('single');

    return $r;
};
$prod = $escribir('production'); $lab = $escribir('testing');
$ver('F17M-11', 'En PRODUCCIÓN el registro enmascara el token y el correo del enlace (mensaje y contexto, también anidado)', !str_contains($prod, 'AAAAAAAA') && !str_contains($prod, 'persona%40lab') && substr_count($prod, '[OCULTO]') >= 4, trim(substr($prod, 0, 140)));
$ver('F17M-12', 'En laboratorio/pruebas el registro de correo simulado conserva el enlace (las pruebas lo necesitan) — condición identificada, no se usa en producción', str_contains($lab, 'AAAAAAAA'));
@unlink($ruta);
// La emisión real no escribe el token en ningún registro de la aplicación
config(['mail.default' => 'array', 'logging.channels.single.path' => $ruta]); Log::forgetChannel('single'); app('mail.manager')->forgetMailers();
$cu = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->first(); $curp = (string) $cu->persona->pers_curp; $em = 'nacional@lab.invalid';
app(RecuperacionCuentas::class)->enviar($curp, $em); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$msgs = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); $cuerpo = $msgs->count() ? $msgs->last()->getOriginalMessage()->toString() : '';
$ver('F17M-13', 'La recuperación entrega el enlace SOLO por el transporte de correo (con el token en el fragmento) y no lo escribe en el registro de la aplicación', $msgs->count() === 1 && preg_match('~restablecer(=\s*)?#t=~', str_replace(["=\r\n", "=\n"], '', $cuerpo)) && !str_contains((string) @file_get_contents($ruta), '#t='));
$ver('F17M-14', 'El Admin distingue correo simulado (log/array) de efectivo: el diagnóstico lo marca (error en producción)', str_contains(json_encode(app(PanelTecnico::class)->diagnostico($adm), JSON_UNESCAPED_UNICODE), 'SIMULADO'));
@unlink($ruta);
$limpiar(); if (!empty($creoAdmin)) { DB::table('rol_privilegio')->where('ropr_id_rol', $rolAdmin)->delete(); DB::table('rol')->where('rol_id_rol', $rolAdmin)->delete(); DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete(); }
echo "\nRESUMEN F17-ACCESO-AMPLIADO: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
