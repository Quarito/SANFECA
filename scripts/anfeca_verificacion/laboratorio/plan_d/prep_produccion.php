<?php
// ANFECA 1.1.1 · RC4 · preparación del ESCENARIO DE PRODUCCIÓN (aislado): superusuario nacional operativo, CERO administradores técnicos, CERO facultades de emisión, CERO emisores,
// activación del Plan A CERRADA y destinatario inexistente. Lo ÚNICO que se escribe es la contraseña conocida del superusuario de la copia aislada (para poder iniciar sesión) y la marca de
// cierre histórica del Plan A. NO se crea ningún administrador, vínculo, registro de emisores ni configuración de emisores.   uso: php prep_produccion.php (cwd = release)
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
require getcwd().'/vendor/autoload.php'; $app = require getcwd().'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$bd = (string) config('database.connections.pgsql.database');
if (!preg_match('/(lab|_qa|copia)/', $bd) || preg_match('/(8097|produccion)/', $bd)) { fwrite(STDERR, "DETENIDO: solo base aislada de validación\n"); exit(2); }
$admins = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'admin')->count();
$sup = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'superusuario')->get(['u.usua_id_usuario', 'u.usua_nombre']);
if ($admins !== 0 || $sup->count() < 1) { fwrite(STDERR, "La copia no reproduce el escenario (admins=$admins superusuarios={$sup->count()})\n"); exit(3); }
DB::table('usuario')->where('usua_id_usuario', $sup[0]->usua_id_usuario)->update(['usua_contrasenia' => Hash::make('Superusuario#2026-Lab')]);
$al = app(App\Services\Anfeca\AlmacenPrivado::class);
$al->escribir('admin_inicializacion/cierre.json', ['cerrada' => true, 'motivo' => 'activacion_inicial_concluida_historica']);   // Plan A cerrado (como en producción)
echo json_encode(['superusuario' => $sup[0]->usua_nombre, 'administradores' => $admins, 'emisores_json' => $al->existe('admin_invitaciones/emisores.json'), 'vinculos' => count($al->listar('admin_tecnico', 'cuenta_*.json')), 'plan_a_cerrado' => true,
    'env' => config('app.env'), 'debug' => config('app.debug')]), "\n";
