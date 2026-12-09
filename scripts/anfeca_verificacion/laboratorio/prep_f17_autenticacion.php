<?php
// ANFECA · Fase 17 · F17-01 · Reproducción de acceso del superusuario (LABORATORIO, datos ficticios). Crea cuentas que imitan altas
// por SQL con variantes habituales y las retira con «limpiar». Uso: php prep_f17_autenticacion.php [crear|limpiar]
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
require getcwd().'/vendor/autoload.php'; $a = require getcwd().'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
DB::table('usuario')->where('usua_nombre', 'like', 'f17su.%')->delete(); DB::table('persona')->where('pers_nombre', 'F17SU')->delete();
if (($argv[1] ?? 'crear') === 'limpiar') { echo "limpio\n"; exit(0); }
$rol = DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol');
$y = Hash::make('Secreta#2026'); $c = [
  'normal_2y'       => ['hash' => $y, 'estatus' => 'ACTIVO', 'activa' => true],
  'hash_2a_pgcrypto'=> ['hash' => '$2a$'.substr($y, 4), 'estatus' => 'ACTIVO', 'activa' => true],
  'hash_2b'         => ['hash' => '$2b$'.substr($y, 4), 'estatus' => 'ACTIVO', 'activa' => true],
  'estatus_minusc'  => ['hash' => $y, 'estatus' => 'activo', 'activa' => true],
  'estatus_espacio' => ['hash' => $y, 'estatus' => 'ACTIVO ', 'activa' => true],
  'persona_inactiva'=> ['hash' => $y, 'estatus' => 'ACTIVO', 'activa' => false],
  'hash_texto_plano'=> ['hash' => 'Secreta#2026', 'estatus' => 'ACTIVO', 'activa' => true],
];
foreach ($c as $k => $d) {
  $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17SU', 'pers_apellido_paterno' => $k, 'pers_curp' => 'FSUX900101HDFXXX01', 'pers_rfc' => 'FSUX900101AB1', 'pers_activo' => $d['activa']], 'pers_id_persona');
  DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => $rol, 'usua_nombre' => "f17su.$k@lab.invalid", 'usua_contrasenia' => $d['hash'], 'usua_estatus' => $d['estatus']]);
}
echo "creadas ".count($c)."\n";
