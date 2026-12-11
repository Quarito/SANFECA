<?php
// ANFECA · Fase 17 · F17-01 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) del acceso de cuentas
// administrativas: altas por SQL (variantes de hash y de datos), por Artisan y por interfaz; mensajes visibles; limitador de intentos.
use App\Models\Cuenta;
use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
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
DB::table('comunicacion')->whereIn('comu_id_persona', DB::table('persona')->where('pers_nombre', 'F17AC')->pluck('pers_id_persona'))->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17ac.%')->delete(); DB::table('persona')->where('pers_nombre', 'F17AC')->delete();
$rolNac = DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol');
$pw = 'Secreta#2026'; $y = Hash::make($pw);
$alta = function (string $k, string $hash, string $estatus = 'ACTIVO', bool $activa = true) use ($rolNac) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17AC', 'pers_apellido_paterno' => $k, 'pers_curp' => 'FACX900101HDFXXX01', 'pers_rfc' => 'FACX900101AB1', 'pers_activo' => $activa], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => $rolNac, 'usua_nombre' => "f17ac.$k@lab.invalid", 'usua_contrasenia' => $hash, 'usua_estatus' => $estatus]);

    return "f17ac.$k@lab.invalid";
};
$entrar = fn (string $correo, string $clave = 'Secreta#2026') => arnes_llamar(null, 'POST', '/login', ['email' => $correo, 'password' => $clave]);
$mensaje = fn (array $r) => $r['errores']['default'][0] ?? ($r['errores']['email'][0] ?? ($r['errores'][0] ?? ''));
$hash = fn (string $c) => DB::table('usuario')->where('usua_nombre', $c)->value('usua_contrasenia');

echo "== Alta por SQL: variantes del hash de contraseña\n";
foreach (['2y' => $y, '2a' => '$2a$'.substr($y, 4), '2b' => '$2b$'.substr($y, 4)] as $v => $h) {
    $c = $alta("h$v", $h); $r = $entrar($c);
    $ver("F17A-0$v", "Hash \$$v\$ (alta por SQL): el superusuario ingresa a Coordinación (302) y el hash queda normalizado a \$2y\$", $r['estado'] === 302 && str_contains((string) $r['ubicacion'], '/coordinacion') && str_starts_with($hash($c), '$2y$'), (string) $r['ubicacion']);
    $r2 = $entrar($c, 'incorrecta');
    $ver("F17A-1$v", "Hash \$$v\$: una contraseña incorrecta se rechaza con mensaje visible (sin error 500)", $r2['estado'] === 302 && str_contains($mensaje($r2), 'incorrectos'), $mensaje($r2));
}
echo "== Alta por SQL: datos que NO permiten ingresar (siempre con mensaje visible, nunca HTTP 500)\n";
$casos = ['texto_plano' => [$pw, 'ACTIVO', true], 'hash_vacio' => ['', 'ACTIVO', true], 'hash_corrupto' => ['$2y$10$corto', 'ACTIVO', true], 'minuscula' => [$y, 'activo', true], 'espacio' => [$y, 'ACTIVO ', true], 'inactivo' => [$y, 'INACTIVO', true], 'persona_inactiva' => [$y, 'ACTIVO', false]];
foreach ($casos as $k => [$h, $e, $a]) {
    $c = $alta($k, $h, $e, $a); $r = $entrar($c);
    $ver("F17B-$k", "Alta SQL «{$k}»: se rechaza con mensaje visible en el formulario (302 al acceso, sin 500)", $r['estado'] === 302 && !str_contains((string) $r['ubicacion'], 'coordinacion') && $mensaje($r) !== '', $mensaje($r));
}
echo "== Diagnóstico de acceso (solo lectura, sin secretos)\n";
$d = fn (string $k) => collect((new DiagnosticoAcceso)->de("f17ac.$k@lab.invalid")['causas'])->pluck('codigo')->all();
$ver('F17C-01', 'El diagnóstico identifica hash no admitido, estatus fuera de catálogo, cuenta inactiva y persona inactiva', in_array('HASH_NO_ADMITIDO', $d('texto_plano'), true) && in_array('HASH_NO_ADMITIDO', $d('hash_vacio'), true) && in_array('ESTATUS_FUERA_DE_CATALOGO', $d('minuscula'), true) && in_array('ESTATUS_FUERA_DE_CATALOGO', $d('espacio'), true) && in_array('CUENTA_INACTIVA', $d('inactivo'), true) && in_array('PERSONA_INACTIVA', $d('persona_inactiva'), true));
$json = json_encode((new DiagnosticoAcceso)->de('f17ac.h2y@lab.invalid'));
$ver('F17C-02', 'El diagnóstico no expone contraseñas ni hashes (solo la clase del hash)', !str_contains($json, '$2y$') && !str_contains($json, 'Secreta') && str_contains($json, 'bcrypt_2y'));
$ver('F17C-03', 'Un superusuario correcto no tiene causas de gravedad alta y accede a Coordinación', collect((new DiagnosticoAcceso)->de('f17ac.h2y@lab.invalid')['causas'])->where('gravedad', 'alta')->isEmpty() && (new DiagnosticoAcceso)->de('f17ac.h2y@lab.invalid')['datos']['acceso_a_coordinacion'] === true);
echo "== Alta por Artisan\n";
$dir = sys_get_temp_dir().'/f17ac_'.bin2hex(random_bytes(4)); mkdir($dir, 0700); $arch = "$dir/cred.txt";
$cod = Artisan::call('anfeca:coordinador-alta', ['correo' => 'f17ac.artisan@lab.invalid', 'rol' => 'superusuario', '--nombre' => 'F17AC', '--apellido' => 'Artisan', '--curp' => 'FACA900101HDFXXX01', '--rfc' => 'FACA900101AB1', '--credenciales' => $arch]);
$clave = $cod === 0 && is_file($arch) ? trim(explode("\t", trim(file_get_contents($arch)))[1] ?? '') : '';
$ra = $entrar('f17ac.artisan@lab.invalid', $clave);
$ver('F17D-01', 'Alta por Artisan: la cuenta recién creada ingresa con la contraseña generada (302 a Coordinación)', $cod === 0 && $clave !== '' && $ra['estado'] === 302 && str_contains((string) $ra['ubicacion'], '/coordinacion'), (string) $ra['ubicacion']);
$ver('F17D-02', 'Alta por Artisan: la contraseña no queda en la salida del comando ni en la base (solo hash $2y$)', !str_contains(Artisan::output(), $clave) && str_starts_with($hash('f17ac.artisan'), '$2y$')  /* 1.1.1: las cuentas nuevas no solicitantes se guardan con alias (parte local) */);
$ver('F17D-03', 'Alta por Artisan: la cuenta tiene persona activa, comunicación de correo y rol superusuario con privilegios', DB::table('comunicacion')->where('comu_valor', 'f17ac.artisan@lab.invalid')->exists() && (new DiagnosticoAcceso)->de('f17ac.artisan@lab.invalid')['datos']['es_coordinador'] === true);
@unlink($arch); @rmdir($dir);

DB::table('comunicacion')->whereIn('comu_id_persona', DB::table('persona')->where('pers_nombre', 'F17AC')->pluck('pers_id_persona'))->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17ac.%')->delete(); DB::table('persona')->where('pers_nombre', 'F17AC')->delete();
echo "RESUMEN F17-ACCESO: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
