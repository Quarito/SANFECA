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
lab_admin_tecnico('f17nav.admin@lab.invalid');
echo "ok · ANFECA_LLAVE_PUBLICA_LAB={$GLOBALS['lab_llaves']['publica']}\n";
