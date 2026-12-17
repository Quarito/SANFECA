<?php
// ANFECA 1.1.1 · Plan D · preparación del banco de navegador (SOLO laboratorio aislado): cuentas preexistentes que Plan D no debe alterar y la cuenta admin «creada a mano».
// uso: php prep_web.php <llave_privada_lab.pem>     (cwd = release; imprime JSON con ids)
use App\Models\Cuenta; use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
require getcwd().'/vendor/autoload.php'; $app = require getcwd().'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!preg_match('/(lab|_qa|copia)/', (string) config('database.connections.pgsql.database'))) { fwrite(STDERR, "DETENIDO: solo laboratorio\n"); exit(2); }
$rol = fn (string $n) => (int) DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$tc = App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO');
$mk = function (string $k, string $r, string $curp, string $rfc, string $correo, string $pw, string $login) use ($rol, $tc) {
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'PW', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true], 'pers_id_persona');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => $tc, 'comu_valor' => $correo, 'comu_visible' => true]);
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol($r), 'usua_nombre' => $login, 'usua_contrasenia' => Hash::make($pw), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
    return ['u' => $u, 'p' => $p];
};
if (!DB::table('usuario')->where('usua_nombre', 'nacional@lab.invalid')->exists()) {   // copia institucional sin cuentas de laboratorio: se crea el operador de prueba (alta autorizada en la copia aislada)
    $mk('Operador', 'superusuario', 'PWOP900101HDFRRN00', 'PWOP900101AB0', 'nacional@lab.invalid', 'Operador#2026-Lab', 'nacional@lab.invalid');
}
DB::table('usuario')->where('usua_nombre', 'nacional@lab.invalid')->update(['usua_contrasenia' => Hash::make('Operador#2026-Lab')]);
$hist = $mk('HistC', 'admin', 'PWHC900101HDFRRN01', 'PWHC900101AB1', 'hist.web@lab.invalid', 'Historica#2026-Lab', 'hist.web@lab.invalid');
$manual = $mk('Manual', 'admin', 'PWMA900101HDFRRN02', 'PWMA900101AB2', 'manual.web@lab.invalid', 'Previa#2026-Lab-xx', 'manual.web');
$nac2 = $mk('Nac2', 'superusuario', 'PWNB900101HDFRRN03', 'PWNB900101AB3', 'nac2.web@lab.invalid', 'Nac2-Pass#2026-Lab', 'nac2.web@lab.invalid');
// Históricos que RC4 NO debe alterar: cierre del Plan A y un administrador (plan C) con vínculo cuya cuenta fue REVOCADA expresamente
app(App\Services\Anfeca\AlmacenPrivado::class)->escribir('admin_inicializacion/cierre.json', ['cerrada' => true, 'motivo' => 'activacion_inicial_concluida_historica']);
$revocada = $mk('Revocada', 'admin', 'PWRV900101HDFRRN04', 'PWRV900101AB4', 'rev.web@lab.invalid', 'Historica#2026-Lab', 'rev.web@lab.invalid');
$c = Cuenta::find($hist['u']);
$pl = ['version' => 2, 'tipo' => 'cuenta', 'id' => 'lab-hist-web', 'usuario_id' => (int) $c->id, 'persona_id' => (int) $c->usua_id_persona, 'correo_sha256' => hash('sha256', mb_strtolower((string) $c->usua_nombre)), 'facultades' => ['tecnico', 'usuarios'],
    'origen' => ['hosts' => [(string) parse_url(config('app.url'), PHP_URL_HOST)], 'puertos' => [(int) parse_url(config('app.url'), PHP_URL_PORT)]], 'emitido' => gmdate('c')];
openssl_sign(App\Services\Admin\AutorizacionInicialAdmin::canonico($pl), $f, openssl_pkey_get_private((string) file_get_contents($argv[1])), OPENSSL_ALGO_SHA256);
app(App\Services\Anfeca\AlmacenPrivado::class)->escribir(App\Services\Admin\AutorizacionTecnica::archivoCuenta((int) $c->id), ['tipo' => 'cuenta', 'usuario_id' => (int) $c->id, 'persona_id' => (int) $c->usua_id_persona, 'autorizacion' => ['payload' => $pl, 'firma' => base64_encode($f)]]);
$cr = Cuenta::find($revocada['u']); $plr = $pl; $plr['id'] = 'lab-hist-rev'; $plr['usuario_id'] = (int) $cr->id; $plr['persona_id'] = (int) $cr->usua_id_persona; $plr['correo_sha256'] = hash('sha256', mb_strtolower((string) $cr->usua_nombre));
openssl_sign(App\Services\Admin\AutorizacionInicialAdmin::canonico($plr), $f2, openssl_pkey_get_private((string) file_get_contents($argv[1])), OPENSSL_ALGO_SHA256);
app(App\Services\Anfeca\AlmacenPrivado::class)->escribir(App\Services\Admin\AutorizacionTecnica::archivoCuenta((int) $cr->id), ['tipo' => 'cuenta', 'usuario_id' => (int) $cr->id, 'persona_id' => (int) $cr->usua_id_persona, 'autorizacion' => ['payload' => $plr, 'firma' => base64_encode($f2)]]);
App\Services\Admin\AutorizacionTecnica::revocar((int) $cr->id, 'revocacion historica de prueba');
App\Services\Admin\AutorizacionTecnica::olvidar();
echo json_encode(['hist' => $hist, 'manual' => $manual, 'nac2' => $nac2, 'hist_admin_tecnico' => Cuenta::find($hist['u'])->esAdminTecnico()]), "\n";
