<?php
// ANFECA · F17-02 · Prepara (o retira) el rol `admin`, sus privilegios y una cuenta ficticia en la copia de LABORATORIO para la prueba de navegador.
// Uso: php prep_f17_admin_navegador.php [crear|limpiar]
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
require getcwd().'/vendor/autoload.php'; $a = require getcwd().'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$personas = DB::table('usuario')->where('usua_nombre', 'like', 'f17nav.%')->pluck('usua_id_persona')->all();
DB::table('comunicacion')->whereIn('comu_id_persona', $personas)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17nav.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $personas)->delete();
$r = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol');
if ($r) { DB::table('rol_privilegio')->where('ropr_id_rol', $r)->delete(); DB::table('rol')->where('rol_id_rol', $r)->delete(); }
DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete();
if (($argv[1] ?? 'crear') === 'limpiar') { echo "limpio\n"; exit(0); }
foreach ([['rol', 'rol_id_rol'], ['privilegio', 'priv_id_privilegio'], ['rol_privilegio', 'ropr_id_rol_privilegio']] as [$t, $c]) { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); }
$rol = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol');
$pt = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_tecnico', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
$pu = DB::table('privilegio')->insertGetId(['priv_nombre' => 'admin_usuarios', 'priv_descripcion' => 'laboratorio'], 'priv_id_privilegio');
DB::table('rol_privilegio')->insert([['ropr_id_rol' => $rol, 'ropr_id_privilegio' => $pt], ['ropr_id_rol' => $rol, 'ropr_id_privilegio' => $pu]]);
$p = DB::table('persona')->insertGetId(['pers_nombre' => 'Responsable', 'pers_apellido_paterno' => 'Tecnica', 'pers_curp' => 'RETE900101MDFRRN01', 'pers_rfc' => 'RETE900101AB1', 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => $rol, 'usua_nombre' => 'f17nav.admin@lab.invalid', 'usua_contrasenia' => Hash::make('Secreta#2026-Lab'), 'usua_estatus' => 'ACTIVO']);
echo "ok\n";
