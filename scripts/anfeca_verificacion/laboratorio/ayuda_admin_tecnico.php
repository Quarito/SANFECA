<?php
// ANFECA · Fase 17.2 · AYUDA DE LABORATORIO para las pruebas del perfil técnico: genera una llave RSA FICTICIA (solo laboratorio; se publica por ANFECA_LLAVE_PUBLICA_LAB, que la aplicación solo
// admite en local/testing) y crea cuentas técnicas = rol institucional admin (ID 4; debe existir en la plantilla: la aplicación y las pruebas NO lo crean) + autorización firmada «cuenta» en el almacén privado. NO crea roles, privilegios ni asignaciones.
// Incluir ANTES de arnes_arrancar() para que la aplicación conozca la llave pública de laboratorio.
use App\Models\Cuenta;
use App\Services\Admin\AutorizacionInicialAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$GLOBALS['lab_llaves'] = (function () {
    $dir = sys_get_temp_dir().'/anfeca_lab_llaves_'.(function_exists('posix_getuid') ? posix_getuid() : 0); @mkdir($dir, 0700);
    if (!is_file("$dir/privada.pem")) {
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($k, $pem); file_put_contents("$dir/privada.pem", $pem); chmod("$dir/privada.pem", 0600);
        file_put_contents("$dir/publica.pem", openssl_pkey_get_details($k)['key']);
    }
    $_ENV['ANFECA_LLAVE_PUBLICA_LAB'] = $_SERVER['ANFECA_LLAVE_PUBLICA_LAB'] = "$dir/publica.pem";

    return ['privada' => "$dir/privada.pem", 'publica' => "$dir/publica.pem", 'dir' => $dir];
})();

/** Firma un payload con la llave de laboratorio. */
function lab_firmar(array $payload, ?string $privada = null): array
{
    openssl_sign(AutorizacionInicialAdmin::canonico($payload), $f, openssl_pkey_get_private((string) file_get_contents($privada ?? $GLOBALS['lab_llaves']['privada'])), OPENSSL_ALGO_SHA256);

    return ['payload' => $payload, 'firma' => base64_encode($f)];
}

/** Escribe la autorización firmada de una cuenta existente (tipo «cuenta»). */
function lab_autorizar_cuenta(Cuenta $c, array $facultades = ['tecnico', 'usuarios'], array $extra = []): void
{
    $puerto = (int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: 80);
    $payload = ['version' => AutorizacionInicialAdmin::VERSION, 'tipo' => 'cuenta', 'id' => 'lab-cuenta-'.$c->usua_id_usuario.'-'.bin2hex(random_bytes(3)), 'usuario_id' => (int) $c->usua_id_usuario, 'persona_id' => (int) $c->usua_id_persona,
        'correo_sha256' => hash('sha256', AutorizacionInicialAdmin::normalizarCorreo((string) $c->usua_nombre)), 'facultades' => $facultades, 'origen' => ['puertos' => [$puerto]], 'emitido' => gmdate('c')] + $extra;
    app(AlmacenPrivado::class)->escribir(AutorizacionTecnica::archivoCuenta((int) $c->usua_id_usuario), ['tipo' => 'cuenta', 'usuario_id' => (int) $c->usua_id_usuario, 'persona_id' => (int) $c->usua_id_persona, 'autorizacion' => lab_firmar($payload)]);
    AutorizacionTecnica::olvidar();
}

/** Cuenta TÉCNICA de laboratorio: rol institucional admin + autorización firmada. */
function lab_admin_tecnico(string $correo, array $facultades = ['tecnico', 'usuarios'], string $contrasena = 'Secreta#2026-Lab'): Cuenta
{
    $n = DB::table('persona')->count() + random_int(1, 99999);
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'LabTec', 'pers_apellido_paterno' => 'Admin'.$n, 'pers_curp' => 'LATE'.sprintf('%06d', $n % 1000000).'HDFRRN01', 'pers_rfc' => 'LATE'.sprintf('%06d', $n % 1000000).'AB1', 'pers_activo' => true], 'pers_id_persona');
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol') ?? throw new RuntimeException('El rol institucional admin (ID 4) no existe en la plantilla: las pruebas NO lo crean'), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make($contrasena), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    $c = Cuenta::find($u);
    lab_autorizar_cuenta($c, $facultades);

    return Cuenta::find($u);
}

/** Retira los archivos de autorización técnica de las cuentas indicadas (o todas). */
function lab_limpiar_tecnicos(?array $ids = null): void
{
    $a = app(AlmacenPrivado::class);
    foreach ($a->listar(AutorizacionTecnica::DIRECTORIO, '*.json') as $rel) {
        if ($ids === null || preg_match('/cuenta_(\d+)\.json$/', $rel, $m) && in_array((int) $m[1], $ids, true) || basename($rel) === 'revocaciones.json') {
            @unlink($a->ruta($rel)); @unlink($a->ruta($rel).'.lock');
        }
    }
    AutorizacionTecnica::olvidar();
}
