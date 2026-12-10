<?php
// ANFECA · F17-02 · Fase 17.2 · Prepara (o retira) una cuenta TÉCNICA ficticia (superusuario + autorización firmada de laboratorio) en la copia de LABORATORIO para la prueba de navegador.
// NO crea roles, privilegios ni asignaciones. La llave pública de laboratorio se publica con ANFECA_LLAVE_PUBLICA_LAB (solo local/testing): el servidor del navegador debe exportarla
// (ruta: ver ayuda_admin_tecnico.php; se imprime al crear). Uso: php prep_f17_admin_navegador.php [crear|limpiar]
use Illuminate\Support\Facades\DB;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/vendor/autoload.php'; $a = require getcwd().'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$personas = DB::table('usuario')->where('usua_nombre', 'like', 'f17nav.%')->pluck('usua_id_persona')->all();
DB::table('comunicacion')->whereIn('comu_id_persona', $personas)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17nav.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $personas)->delete();
lab_limpiar_tecnicos();
if (($argv[1] ?? 'crear') === 'limpiar') { echo "limpio\n"; exit(0); }
lab_admin_tecnico('f17nav.admin@lab.invalid');                              // técnico con facultades tecnico + usuarios
lab_admin_tecnico('f17nav.tec@lab.invalid', ['tecnico']);                   // técnico SOLO consulta (sin gestión de cuentas)
lab_admin_tecnico('f17nav.revocable@lab.invalid');                          // para probar la revocación efectiva
$mk = function (string $correo, string $rol, ?int $inst = null, string $estatus = 'ACTIVO') {
    $n = DB::table('persona')->count() + random_int(1, 99999);
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'Nav', 'pers_apellido_paterno' => 'Cuenta'.$n, 'pers_curp' => 'NAVC'.sprintf('%06d', $n % 1000000).'HDFRRN01', 'pers_rfc' => 'NAVC'.sprintf('%06d', $n % 1000000).'AB1', 'pers_activo' => true, 'pers_id_institucion' => $inst], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', $rol)->value('rol_id_rol'), 'usua_nombre' => $correo, 'usua_contrasenia' => Illuminate\Support\Facades\Hash::make('Secreta#2026-Lab'), 'usua_estatus' => $estatus]);
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
};
$mk('f17nav.nac@lab.invalid', 'superusuario');                              // superusuario NACIONAL académico (sin autorización técnica)
$mk('f17nav.sol@lab.invalid', 'solicitante');
$mk('f17nav.reg@lab.invalid', 'coordinador', (int) DB::table('institucion')->whereNotNull('inst_zona')->orderBy('inst_id_institucion')->value('inst_id_institucion'));   // regional gestionable (para «Nueva liga»)
$mk('f17nav.histsol@lab.invalid', 'solicitante', null, 'DATOS_AUTORIZADOS');   // antecedente histórico de autorización de datos (8097)
$mk('f17nav.histcoord@lab.invalid', 'coordinador', (int) DB::table('institucion')->whereNotNull('inst_zona')->orderBy('inst_id_institucion')->value('inst_id_institucion'), 'DATOS_AUTORIZADOS');
$mk('f17nav.inactivo@lab.invalid', 'coordinador', (int) DB::table('institucion')->whereNotNull('inst_zona')->orderBy('inst_id_institucion')->value('inst_id_institucion'), 'INACTIVO');
echo "ok · ANFECA_LLAVE_PUBLICA_LAB={$GLOBALS['lab_llaves']['publica']}\n";
