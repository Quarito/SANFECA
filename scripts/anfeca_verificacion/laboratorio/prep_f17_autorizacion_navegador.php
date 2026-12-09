<?php
// ANFECA · Fase 17.1 · C05 · Prepara (o retira) un solicitante FICTICIO ACTIVO, con datos completos (domicilio y teléfono copiados de una persona del laboratorio) pero SIN autorización ni solicitudes,
// en la copia de LABORATORIO. Uso: php prep_f17_autorizacion_navegador.php [crear|limpiar]
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
require getcwd().'/vendor/autoload.php'; $a = require getcwd().'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$p = DB::table('usuario')->where('usua_nombre', 'like', 'f17dn.%')->pluck('usua_id_persona')->all();
DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete(); DB::table('domicilio')->whereIn('domi_id_persona', $p)->delete(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17dn.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
if (($argv[1] ?? 'crear') === 'limpiar') { echo "limpio\n"; exit(0); }
foreach ([['persona', 'pers_id_persona'], ['usuario', 'usua_id_usuario'], ['comunicacion', 'comu_id_comunicacion'], ['domicilio', 'domi_id_domicilio']] as [$t, $c]) { DB::statement("select setval(pg_get_serial_sequence('$t', '$c'), greatest((select coalesce(max($c), 1) from $t), 1))"); }
$origen = (int) DB::table('usuario')->where('usua_nombre', 'solZ5@lab.invalid')->value('usua_id_persona');
$persona = (array) DB::table('persona')->where('pers_id_persona', $origen)->first(); unset($persona['pers_id_persona']);
$persona = array_merge($persona, ['pers_nombre' => 'F17DN', 'pers_apellido_paterno' => 'Solicitante', 'pers_curp' => 'FDNS900101HDFRRN01', 'pers_rfc' => 'FDNS900101AB1', 'pers_activo' => true]);
$pid = DB::table('persona')->insertGetId($persona, 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $pid, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'), 'usua_nombre' => 'f17dn.sol@lab.invalid', 'usua_contrasenia' => Hash::make('LabUI#2026'), 'usua_estatus' => 'ACTIVO']);
foreach (DB::table('domicilio')->where('domi_id_persona', $origen)->get() as $d) { $d = (array) $d; unset($d['domi_id_domicilio']); $d['domi_id_persona'] = $pid; DB::table('domicilio')->insert($d); }
foreach (DB::table('comunicacion')->where('comu_id_persona', $origen)->get() as $c) { $c = (array) $c; unset($c['comu_id_comunicacion']); $c['comu_id_persona'] = $pid; if ((int) $c['comu_id_tipo_comunicacion'] === 1) { $c['comu_valor'] = 'f17dn.sol@lab.invalid'; } DB::table('comunicacion')->insert($c); }
echo "ok persona=$pid\n";
