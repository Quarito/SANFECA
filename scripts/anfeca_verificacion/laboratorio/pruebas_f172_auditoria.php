<?php
// ANFECA · Fase 17.2 · Bloque F · Pruebas REALES (laboratorio, datos ficticios) de la AUDITORÍA OPERATIVA del Admin técnico: registro de actor/operación/resultado/motivo, cadena de huellas
// (detecta alteración, borrado y reordenamiento), ausencia de secretos, rechazos y reautenticaciones registrados, DENEGACIÓN (503) de operaciones sensibles si no puede conservarse la evidencia,
// versión verificable y revocación técnica. Sin tablas nuevas: todo vive en el almacén privado.
use App\Models\Cuenta;
use App\Services\Admin\AuditoriaAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\VersionCandidato;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-120s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$dir = fn () => dirname(app(App\Services\Anfeca\AlmacenPrivado::class)->ruta(AuditoriaAdmin::DIRECTORIO.'/x'));
$archivos = fn () => glob($dir().'/*.jsonl') ?: [];
foreach ($archivos() as $f) { @unlink($f); }
$admin = lab_admin_tecnico('f172f.admin@lab.invalid'); $clave = 'Secreta#2026-Lab';
$req = function (Cuenta $u) { $r = Request::create('/admin/x', 'POST'); $r->setUserResolver(fn () => $u); return $r; };

echo "== Registro y contenido\n";
AuditoriaAdmin::registrar($req($admin), 'alta_cuenta', 101, 'correcta', ['perfil' => 'coordinador', 'zona' => 3, 'password' => 'Secreta#NO', 'token' => 'abc', 'hash' => '$2y$x']);
AuditoriaAdmin::registrar($req($admin), 'desactivar_cuenta', 101, 'correcta', ['rol' => 'coordinador', 'estatus_anterior' => 'ACTIVO', 'estatus_nuevo' => 'INACTIVO', 'motivo' => 'Baja de prueba']);
AuditoriaAdmin::registrar($req($admin), 'editar_cuenta', 102, 'rechazada', ['codigo' => 'validacion']);
AuditoriaAdmin::registrar($req($admin), 'reautenticacion', null, 'rechazada');
AuditoriaAdmin::registrar($req($admin), 'revocar_autorizacion_tecnica', 103, 'correcta', ['motivo' => 'Revocación de prueba']);
$lineas = array_values(array_filter(explode("\n", (string) file_get_contents($archivos()[0]))));
$r0 = json_decode($lineas[0], true); $texto = implode("\n", $lineas);
$ver('F172F-01', 'Cada registro incluye actor, cuenta afectada, operación, fecha, resultado y, según el caso, cambios y motivo', count($lineas) === 5 && ($r0['actor'] ?? null) === (int) $admin->usua_id_usuario && $r0['accion'] === 'alta_cuenta' && $r0['objetivo'] === 101 && isset($r0['momento']) && $r0['resultado'] === 'correcta'
    && json_decode($lineas[1], true)['estatus_nuevo'] === 'INACTIVO' && json_decode($lineas[1], true)['motivo'] === 'Baja de prueba');
$ver('F172F-02', 'Se registran los RECHAZOS, las REAUTENTICACIONES y las REVOCACIONES', str_contains($texto, '"resultado":"rechazada"') && str_contains($texto, '"accion":"reautenticacion"') && str_contains($texto, '"accion":"revocar_autorizacion_tecnica"'));
$ver('F172F-03', 'Sin secretos: no se guardan contraseñas, tokens ni hashes aunque se entreguen como datos adicionales', !str_contains($texto, 'Secreta#NO') && !str_contains($texto, '"token"') && !str_contains($texto, '$2y$') && !str_contains($texto, '"password"'));
$v = AuditoriaAdmin::verificar();
$ver('F172F-04', 'La cadena de huellas es válida y cuenta los 5 registros', $v['ok'] === true && $v['registros'] === 5, json_encode($v));

echo "== Cadena de huellas: alteración, borrado y reordenamiento\n";
$orig = file_get_contents($archivos()[0]);
file_put_contents($archivos()[0], str_replace('"resultado":"correcta"', '"resultado":"rechazada"', $orig));
$v1 = AuditoriaAdmin::verificar();
file_put_contents($archivos()[0], implode("\n", array_merge([$lineas[0]], array_slice($lineas, 2))) . "\n"); $v2 = AuditoriaAdmin::verificar();
file_put_contents($archivos()[0], implode("\n", [$lineas[0], $lineas[2], $lineas[1], $lineas[3], $lineas[4]]) . "\n"); $v3 = AuditoriaAdmin::verificar();
file_put_contents($archivos()[0], $orig); $v4 = AuditoriaAdmin::verificar();
$ver('F172F-05', 'Alterar un registro, borrar uno intermedio o reordenarlos ROMPE la cadena y verificar() lo detecta; restaurado, vuelve a ser válida', !$v1['ok'] && !$v2['ok'] && !$v3['ok'] && $v4['ok'], json_encode([$v1['error'], $v2['error'], $v3['error']]));

echo "== Comportamiento seguro: sin evidencia no hay operación sensible\n";
$d = $dir(); $respaldo = $d.'.respaldo_lab'; rename($d, $respaldo); file_put_contents($d, 'bloqueo de laboratorio');   // un ARCHIVO en el lugar del directorio: no puede crearse ni escribirse
$disp = AuditoriaAdmin::disponible();
$alta = ['perfil' => 'superusuario', 'nombre' => 'Prueba', 'paterno' => 'Auditoria', 'curp' => 'PEAA900101HDFRRN01', 'rfc' => 'PEAA900101AB1', 'correo' => 'f172f.nuevo@lab.invalid', 'password' => 'Nueva#Clave2026x', 'password_confirmation' => 'Nueva#Clave2026x'];
$sinAlmacen = arnes_llamar($admin, 'POST', '/admin/usuarios', $alta); $existe = DB::table('usuario')->where('usua_nombre', 'f172f.nuevo@lab.invalid')->exists();
$op = arnes_llamar($admin, 'POST', '/admin/usuarios/'.(int) $admin->usua_id_usuario.'/desactivar', ['motivo' => 'x']);
unlink($d); rename($respaldo, $d);
$ver('F172F-06', 'Sin poder conservar la evidencia, el alta y cualquier operación sensible se DENIEGAN (503) antes de ejecutarse; no se crea la cuenta', $disp === false && $sinAlmacen['estado'] === 503 && $op['estado'] === 503 && !$existe, json_encode([$sinAlmacen['estado'], $op['estado']]));
$conAlmacen = arnes_llamar($admin, 'POST', '/admin/usuarios', $alta);
$ver('F172F-07', 'Con el almacén disponible la misma operación llega a la reautenticación (423), no al 503', AuditoriaAdmin::disponible() && $conAlmacen['estado'] === 423, (string) $conAlmacen['estado']);
$rechazo = arnes_llamar($admin, 'POST', '/admin/reautenticar', ['password' => 'incorrecta']); $ultimo = AuditoriaAdmin::recientes(1)[0] ?? [];
$ver('F172F-08', 'Una reautenticación fallida queda auditada (accion reautenticacion, resultado rechazada)', $rechazo['estado'] === 422 && ($ultimo['accion'] ?? '') === 'reautenticacion' && ($ultimo['resultado'] ?? '') === 'rechazada', json_encode($ultimo));

echo "== Revocación técnica (solo quita facultades) y versión verificable\n";
$antes = AutorizacionTecnica::vigente($admin);
$cod = Artisan::call('anfeca:admin-revocar', ['usuario' => (int) $admin->usua_id_usuario, '--motivo' => 'Revocación de prueba F172']); AutorizacionTecnica::olvidar();
$admin2 = Cuenta::find($admin->usua_id_usuario);
$ver('F172F-09', 'anfeca:admin-revocar retira las facultades técnicas, deja evidencia y la cuenta NO adquiere facultades académicas', $antes === true && $cod === 0 && !AutorizacionTecnica::vigente($admin2) && !$admin2->esAdminTecnico() && !$admin2->esCoordinadorNacional() && str_contains((string) file_get_contents($archivos()[0]), 'revocar_autorizacion_tecnica'), 'código '.$cod);
$h = VersionCandidato::huellaActual(); $ver0 = Artisan::call('anfeca:version'); $txt = Artisan::output();
$ver('F172F-10', 'La versión verificable calcula una huella SHA-256 del código instalado y, sin VERSION_CANDIDATO.json, informa no_identificable (nunca favorable)', preg_match('/^[a-f0-9]{64}$/', $h['huella']) === 1 && $h['archivos'] > 100 && str_contains(mb_strtolower($txt), 'no_identificable'), mb_substr(trim($txt), 0, 90));
$archVer = base_path(VersionCandidato::ARCHIVO); @unlink($archVer); $c0 = Artisan::call('anfeca:version');
$cg = Artisan::call('anfeca:version', ['--generar' => true, '--numero' => '1.0.9-lab', '--commit' => str_repeat('a', 40)]); $c1 = Artisan::call('anfeca:version');
$tocado = base_path('config/anfeca_admin.php'); $textoOrig = file_get_contents($tocado); file_put_contents($tocado, $textoOrig."\n// modificado en laboratorio\n"); $c2 = Artisan::call('anfeca:version'); file_put_contents($tocado, $textoOrig); $c3 = Artisan::call('anfeca:version'); @unlink($archVer);
$ver('F172F-11', 'Ciclo de versión verificable: sin archivo → NO IDENTIFICABLE (3); generada por el empaquetado → identificada (0); código modificado → difiere (1); restaurado → identificada (0)', $c0 === 3 && $cg === 0 && $c1 === 0 && $c2 === 1 && $c3 === 0, json_encode([$c0, $cg, $c1, $c2, $c3]));
foreach ($archivos() as $f) { @unlink($f); }
lab_limpiar_tecnicos();
$pid = DB::table('usuario')->where('usua_nombre', 'f172f.admin@lab.invalid')->value('usua_id_persona'); DB::table('comunicacion')->where('comu_id_persona', $pid)->delete(); DB::table('usuario')->where('usua_id_persona', $pid)->delete(); DB::table('persona')->where('pers_id_persona', $pid)->delete();
echo "\nRESUMEN F172-AUDITORIA: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
