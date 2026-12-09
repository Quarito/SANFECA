<?php
// F17-05 · Prepara una cuenta ficticia de solicitante y emite su token de recuperación (laboratorio). Uso: php prep_f17_recuperacion_sesiones.php crear|token|limpiar
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
require getcwd().'/vendor/autoload.php'; $a = require getcwd().'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$p = DB::table('usuario')->where('usua_nombre', 'f17rs.sol@lab.invalid')->pluck('usua_id_persona')->all();
if (($argv[1] ?? '') === 'token') {
    $c = App\Models\Cuenta::where('usua_nombre', 'f17rs.sol@lab.invalid')->first(); $m = new ReflectionMethod(App\Services\Anfeca\Autenticacion\RecuperacionCuentas::class, 'emitir'); $m->setAccessible(true);
    echo $m->invoke(new App\Services\Anfeca\Autenticacion\RecuperacionCuentas, $c, 'f17rs.sol@lab.invalid', now()->addMinutes(60)->getTimestamp()); exit(0);
}
DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'f17rs.sol@lab.invalid')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
if (($argv[1] ?? 'crear') === 'limpiar') { echo "limpio\n"; exit(0); }
$pid = DB::table('persona')->insertGetId(['pers_nombre' => 'F17RS', 'pers_apellido_paterno' => 'Sol', 'pers_curp' => 'FRSX900101HDFRRN01', 'pers_rfc' => 'FRSX900101AB1', 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $pid, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'), 'usua_nombre' => 'f17rs.sol@lab.invalid', 'usua_contrasenia' => Hash::make('ClaveVieja#2026ab'), 'usua_estatus' => 'ACTIVO']);
DB::table('comunicacion')->insert(['comu_id_persona' => $pid, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => 'f17rs.sol@lab.invalid', 'comu_visible' => true]);
echo "ok\n";
