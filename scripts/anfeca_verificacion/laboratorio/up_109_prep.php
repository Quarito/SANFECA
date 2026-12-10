<?php
// ANFECA · Fase 18.1 · Se ejecuta DENTRO de la instalación 1.0.9 simulada (cwd = release 1.0.9): reproduce el intento de activación fallido (alta revertida + vínculo huérfano).
// Solo laboratorio. Uso: php up_109_prep.php <correo_autorizado>
use App\Models\Cuenta;
use App\Services\Admin\InicializacionAdmin;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio\n"); exit(1); }
$correo = $argv[1]; $svc = app(InicializacionAdmin::class);
$svc->registrarPrimeraOperacion(); $svc->solicitar($correo); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$log = (string) @file_get_contents(storage_path('logs/laravel.log')); $t = str_replace(["=\r\n", "=\n"], '', $log); $t = str_replace('=3D', '=', $t);
preg_match_all('~activacion-admin/completar#t=([A-Za-z0-9_-]{43})&(?:amp;)?e=([^"\s<&]+)~', $t, $m); $token = end($m[1]) ?: null;
if (!$token) { echo "SIN_LIGA\n"; exit(2); }
$r = $svc->completar($token, $correo, ['nombre' => 'Responsable', 'apellido' => 'Tecnica', 'apellido_materno' => 'Lab', 'curp' => 'FIRT900101HDFRRN01', 'rfc' => 'FIRT900101AB1', 'password' => 'Activacion#2026-Lab']);
$e = $svc->estado();
echo 'COMPLETAR='.json_encode($r).' USUARIOS='.DB::table('usuario')->where('usua_nombre', $correo)->count().' VINCULOS='.count(glob(storage_path('app/private/anfeca/admin_tecnico/cuenta_*.json'))).' ABIERTA='.json_encode($e['abierta']).' MOTIVO='.json_encode($e['motivo'])."\n";
