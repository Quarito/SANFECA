<?php
// ANFECA · Fase 18 · REPRODUCCIÓN INC-03 (rol admin sin asignación admin_tecnico) · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios *@lab.invalid) de la ACTIVACIÓN INICIAL del Admin desde el navegador con
// AUTORIZACIÓN FIRMADA en el paquete (sin .env, SQL ni Artisan para quien despliega): firma, origen, identidad con KDF, ventana de 24 h (inicio, persistencia, vencimiento, no reinicio),
// enlaces de 30 min (uno nuevo invalida el anterior, frecuencia), intentos fallidos que no consumen, alta transaccional, concurrencia y cierre persistente.
// Llaves y autorizaciones FICTICIAS generadas por la herramienta institucional en un directorio temporal. No toca producción ni 8097.
use App\Models\Cuenta;
use App\Services\Admin\InicializacionAdmin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
const AUT = 'responsable.tecnico@lab.invalid';
const HERR = 'scripts/operacion/autorizacion_admin/emitir_autorizacion.php';
$TMP = ($argv[1] ?? '') === 'hijo' ? dirname((string) $argv[6]) : sys_get_temp_dir().'/f17in_'.bin2hex(random_bytes(4)); if (($argv[1] ?? '') !== 'hijo') { mkdir($TMP, 0700); }
$entorno = function (array $kv) use ($TMP) { $kv += ['ANFECA_LLAVE_PUBLICA_LAB' => $TMP.'/llave_publica.pem']; foreach ($kv as $k => $v) { $_ENV[$k] = $_SERVER[$k] = $v; } arnes_arrancar(); };
$herr = function (array $args, ?string $stdin = null) { $p = proc_open(array_merge([PHP_BINARY, getcwd().'/'.HERR], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp); fwrite($pp[0], ($stdin ?? '')."\n"); fclose($pp[0]); $o = stream_get_contents($pp[1]).stream_get_contents($pp[2]); return [proc_close($p), $o]; };

if (($argv[1] ?? '') === 'hijo') {   // proceso concurrente: intenta completar con el mismo enlace
    $entorno(['ANFECA_AUTORIZACION_ADMIN_DIR' => $argv[5], 'ANFECA_LLAVE_PUBLICA_LAB' => $argv[6]]);
    $n = (int) $argv[4];
    $r = app(InicializacionAdmin::class)->completar($argv[2], $argv[3], ['nombre' => 'Hijo', 'apellido' => "Conc$n", 'curp' => 'FICC900101HDFRRN0'.$n, 'rfc' => 'FICC900101AB'.$n, 'password' => 'Concurrente#2026-Lab']);
    echo $r === null ? "ACTIVADA\n" : "RECHAZADA:$r\n";
    exit(0);
}
[$cod, $o] = $herr(['claves', "--privada=$TMP/privada.pem", "--publica=$TMP/llave_publica.pem"]); [$cod2] = $herr(['claves', "--privada=$TMP/otra_privada.pem", "--publica=$TMP/otra_publica.pem"]);
$emitir = function (string $nombre, array $extra = [], string $correo = AUT, string $priv = 'privada.pem', string $pub = 'llave_publica.pem') use ($TMP, $herr) {
    $d = "$TMP/$nombre"; $o = ['id' => 'lab-'.$nombre.'-0001', 'ambiente' => 'pruebas-lab', 'puertos' => '8099'];
    $flags = []; foreach ($extra as $x) { if (preg_match('/^--([a-z-]+)=(.*)$/', $x, $m)) { $o[$m[1]] = $m[2]; } else { $flags[] = $x; } }
    $args = ["firmar", "--privada=$TMP/$priv", "--salida=$d"]; $o += ['facultades' => 'tecnico,usuarios']; foreach ($o as $k => $v) { $args[] = "--$k=$v"; }
    [$c, $out] = $herr(array_merge($args, $flags), $correo);

    return [$d, $c, $out];
};
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-120s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$marcas = fn () => rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_inicializacion';
$borrarMarcas = function () use ($marcas) { foreach (glob($marcas().'/*') ?: [] as $f) { @unlink($f); } };
$limpiar = function () use ($borrarMarcas) {
    $u = DB::table('usuario')->where(fn ($q) => $q->where('usua_nombre', 'like', 'f17in.%')->orWhere('usua_nombre', AUT)->orWhere('usua_nombre', 'responsable.tecnico'))->get(['usua_id_persona']);
    $p = $u->pluck('usua_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
    DB::table('persona')->whereIn('pers_curp', ['FICC900101HDFRRN01', 'FICC900101HDFRRN02', 'FICC900101HDFRRN03', 'FICC900101HDFRRN04', 'FIRT900101HDFRRN01', 'FIRT900101HDFRRN02', 'FIRU900101HDFRRN04'])->delete();
    foreach (glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/*') ?: [] as $f) { @unlink($f); }
    $borrarMarcas(); Carbon::setTestNow();
};
$cuentaSol = function (string $correo, string $curp, string $rfc, bool $conSolicitud = false, string $rol = 'solicitante') {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17IN', 'pers_apellido_paterno' => 'Previa', 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', $rol)->value('rol_id_rol'), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO']);
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    if ($conSolicitud) { $m = (array) DB::table('solicitud')->where('soli_id_solicitud', 2)->first(); unset($m['soli_id_solicitud']); $m['soli_id_persona'] = $p; DB::table('solicitud')->insert($m); }

    return $p;
};
$datos = fn (string $t, string $n = '1', array $x = []) => $x + ['token' => $t, 'email' => AUT, 'nombre' => 'Responsable', 'apellido' => "Tecnico$n", 'apellido_materno' => 'Lab', 'curp' => 'FIRT900101HDFRRN0'.$n, 'rfc' => 'FIRT900101AB'.$n,
    'password' => 'Activacion#2026-Lab', 'password_confirmation' => 'Activacion#2026-Lab'];
// Captura del correo REAL (transporte «array»): devuelve [token, correo] del último mensaje
$correos = function () { app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke(); return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages(); };
$enlace = function () use ($correos) { $m = $correos(); if (!$m->count()) { return null; } $c = $m->last()->getOriginalMessage(); $t = str_replace(["=\r\n", "=\n"], '', $c->getBody()->bodyToString().$c->getHtmlBody()); preg_match('~activacion-admin/completar#t=([A-Za-z0-9_-]{43})&(?:amp;)?e=([^"\s<&]+)~', $t, $mm); return $mm ? [$mm[1], urldecode($mm[2])] : null; };
$nuevoCorreo = function () { config(['mail.default' => 'array']); app('mail.manager')->forgetMailers(); };
$conteos = fn () => ['rol' => DB::table('rol')->count(), 'privilegio' => DB::table('privilegio')->count(), 'rol_privilegio' => DB::table('rol_privilegio')->count(),
    'persona' => DB::table('persona')->count(), 'usuario' => DB::table('usuario')->count(), 'comunicacion' => DB::table('comunicacion')->count(), 'solicitud' => DB::table('solicitud')->count(), 'estado_solicitud' => DB::table('estado_solicitud')->count(), 'evaluacion' => DB::table('evaluacion')->count(), 'certificado' => DB::table('certificado')->count()];
$reinicio = function (string $dir) use ($entorno) { $entorno(['ANFECA_AUTORIZACION_ADMIN_DIR' => $dir]); app()->detectEnvironment(fn () => 'testing'); };
$svc = fn () => app(InicializacionAdmin::class);
[$d] = $emitir('base'); $reinicio($d); $limpiar();
$fila = (array) DB::table('rol_privilegio as rp')->join('privilegio as p', 'p.priv_id_privilegio', '=', 'rp.ropr_id_privilegio')->join('rol as r', 'r.rol_id_rol', '=', 'rp.ropr_id_rol')->where('r.rol_nombre', 'admin')->where('p.priv_nombre', 'admin_tecnico')->select('rp.*')->first();
DB::table('rol_privilegio')->where('ropr_id_rol', $fila['ropr_id_rol'])->where('ropr_id_privilegio', $fila['ropr_id_privilegio'])->delete();
try {
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00')); arnes_llamar(null, 'GET', '/login'); $nuevoCorreo(); $svc()->solicitar(AUT); $l = $enlace();
    $r = $l === null ? 'enlace_no_emitido:'.$svc()->estado()['motivo'] : $svc()->completar($l[0], AUT, ['nombre' => 'Responsable', 'apellido' => 'Tecnico', 'apellido_materno' => 'Lab', 'curp' => 'FIRT900101HDFRRN01', 'rfc' => 'FIRT900101AB1', 'password' => 'Activacion#2026-Lab']);
    $e = $svc()->estado(); $arch = glob(rtrim((string) getenv('ANFECA_ALMACEN_PRIVADO'), '/').'/admin_tecnico/cuenta_*.json') ?: [];
    echo "REPRODUCCION resultado_completar=".json_encode($r)." usuarios_creados=".DB::table('usuario')->where('usua_nombre', AUT)->count()." vinculos_json=".count($arch)." estado_abierta=".json_encode($e['abierta'])." motivo=".json_encode($e['motivo'])."\n";
} finally { DB::table('rol_privilegio')->insert($fila); $limpiar(); }
exec('rm -rf '.escapeshellarg($TMP));
