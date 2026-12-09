<?php
// ANFECA · Fase 17.1 · C06 · Pruebas REALES (laboratorio, datos ficticios) de la activación CONFIGURADA vs EFECTIVA de las dos banderas JSON (ANFECA_ETAPAS_JSON × ANFECA_AUTORIZACION_JSON).
// Se ejecuta en las CUATRO combinaciones (ver ejecutar_combinaciones_json.sh). OBS-JSON permanece como observación: aquí no se declara ninguna falla de producción.
use App\Models\Cuenta;
use App\Services\Admin\PanelTecnico;
use App\Services\Anfeca\AutorizacionDatos;
use App\Services\Anfeca\EtapasSolicitud;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$E = filter_var(env('ANFECA_ETAPAS_JSON', false), FILTER_VALIDATE_BOOLEAN); $A = filter_var(env('ANFECA_AUTORIZACION_JSON', false), FILTER_VALIDATE_BOOLEAN); $comb = 'E='.($E ? 'true' : 'false').' A='.($A ? 'true' : 'false');
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total, $comb) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | [%s] %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $comb, $nombre, $detalle);
};
$hashDir = function (string $d) { if (!is_dir($d)) { return 'sin_directorio'; } $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)); $h = []; foreach ($it as $f) { $h[] = $f->getPathname().':'.sha1_file($f->getPathname()); } sort($h); return sha1(implode('|', $h)); };
$ruta = rtrim((string) config('anfeca_8088.almacen_privado'), '/');
$rolAdmin = DB::table('rol')->where('rol_nombre', 'admin')->value('rol_id_rol'); $creoAdmin = false;
if (!$rolAdmin) { $rolAdmin = DB::table('rol')->insertGetId(['rol_nombre' => 'admin'], 'rol_id_rol'); foreach ([['admin_tecnico', 'lab'], ['admin_usuarios', 'lab']] as [$n, $d]) { $pi = DB::table('privilegio')->insertGetId(['priv_nombre' => $n, 'priv_descripcion' => $d], 'priv_id_privilegio'); DB::table('rol_privilegio')->insert(['ropr_id_rol' => $rolAdmin, 'ropr_id_privilegio' => $pi]); } $creoAdmin = true; }
DB::table('usuario')->where('usua_nombre', 'like', 'f17js.%')->delete(); DB::table('persona')->where('pers_nombre', 'F17JS')->delete();
$pa = DB::table('persona')->insertGetId(['pers_nombre' => 'F17JS', 'pers_apellido_paterno' => 'Admin', 'pers_curp' => 'FJSA900101HDFXXX01', 'pers_rfc' => 'FJSA900101AB1', 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $pa, 'usua_id_rol' => $rolAdmin, 'usua_nombre' => 'f17js.admin@lab.invalid', 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO']);
$adm = Cuenta::where('usua_nombre', 'f17js.admin@lab.invalid')->first();
$rolSol = DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol');
$ps = DB::table('persona')->insertGetId(['pers_nombre' => 'F17JS', 'pers_apellido_paterno' => 'Sol', 'pers_curp' => 'FJSS900101HDFXXX02', 'pers_rfc' => 'FJSS900101AB2', 'pers_activo' => true], 'pers_id_persona');
DB::table('usuario')->insert(['usua_id_persona' => $ps, 'usua_id_rol' => $rolSol, 'usua_nombre' => 'f17js.sol@lab.invalid', 'usua_contrasenia' => Hash::make('x'), 'usua_estatus' => 'ACTIVO']);
$sol = Cuenta::where('usua_nombre', 'f17js.sol@lab.invalid')->first();

echo "== Configurada frente a efectiva\n";
$ver('F17J-01', 'Banderas configuradas = las del entorno (H-20 apagada por omisión salvo que se encienda; autorización JSON apagada por omisión)', (bool) config('anfeca_8088.etapas_json.activa') === $E && (bool) config('anfeca_8088.autorizacion_datos_json.activa') === $A);
$ver('F17J-02', 'Efectiva = configurada cuando hay testigo de commit (pg_xact_status) en la base de laboratorio', EtapasSolicitud::activa() === $E && AutorizacionDatos::activa() === $A, 'etapas='.var_export(EtapasSolicitud::activa(), true).' autorización='.var_export(AutorizacionDatos::activa(), true));
$antes = $hashDir($ruta);
$txt = json_encode(app(PanelTecnico::class)->auditoria($adm), JSON_UNESCAPED_UNICODE);
$fe = ($E ? 'activa' : 'apagada').' → '.($E ? 'ACTIVA' : 'inactiva'); $fa = ($A ? 'activa' : 'apagada').' → '.($A ? 'ACTIVA' : 'inactiva');
$ver('F17J-03', 'El Admin (Auditoría) muestra «configurada → efectiva» de AMBAS banderas con el valor correcto', str_contains($txt, 'Etapas JSON (H-20): configurada → efectiva') && str_contains($txt, $fe) && str_contains($txt, 'Autorización de datos en JSON: configurada → efectiva') && str_contains($txt, $fa), "$fe | $fa");
$ver('F17J-04', 'Consultar el estado (Admin, diagnóstico, autorización) NO altera el almacenamiento privado existente (misma huella antes y después)', ($d = app(PanelTecnico::class)->diagnostico($adm)) !== null && app(AutorizacionDatos::class)->estado($sol)['estado'] === 'ausente' && $hashDir($ruta) === $antes);

echo "== Efecto sobre la autorización de datos\n";
$arch = $ruta.'/'.AutorizacionDatos::DIRECTORIO.'/p'.$ps.'.json';
$sol->forceFill([])->refresh(); app(AutorizacionDatos::class)->autorizar($sol); $sol = Cuenta::find($sol->usua_id_usuario); $est = (string) DB::table('usuario')->where('usua_id_usuario', $sol->usua_id_usuario)->value('usua_estatus');
$ver('F17J-05', $A ? 'Autorización JSON efectiva: evidencia privada por persona, la cuenta sigue ACTIVA' : 'Autorización JSON apagada: comportamiento legado (DATOS_AUTORIZADOS en la cuenta), sin evidencia JSON', $A ? (is_file($arch) && $est === 'ACTIVO') : (!is_file($arch) && $est === 'DATOS_AUTORIZADOS'), "estatus=$est json=".(is_file($arch) ? 'sí' : 'no'));
$ver('F17J-06', 'En ambos casos la persona queda con datos autorizados y bloqueados', $sol->datosAutorizados() && app(AutorizacionDatos::class)->datosBloqueados($sol));

echo "== Efectiva ≠ configurada: sin testigo de commit la activación NO se asume (fail-closed)\n";
$ref = new ReflectionProperty(AutorizacionDatos::class, 'testigo'); $ref->setValue(null, false); $ref2 = new ReflectionProperty(EtapasSolicitud::class, 'testigo'); $ref2->setValue(null, false);
$sinTestigo = json_encode(app(PanelTecnico::class)->auditoria($adm), JSON_UNESCAPED_UNICODE);
$ver('F17J-07', 'Con la bandera encendida y sin testigo, la efectiva es «inactiva» y el Admin lo señala como aviso (configurada ≠ efectiva)', (!$E || (!EtapasSolicitud::activa() && str_contains($sinTestigo, 'activa → inactiva'))) && (!$A || (!AutorizacionDatos::activa() && str_contains($sinTestigo, 'activa → inactiva'))));
AutorizacionDatos::olvidarSondeo(); EtapasSolicitud::olvidarSondeo();

DB::table('usuario')->where('usua_nombre', 'like', 'f17js.%')->delete(); DB::table('persona')->where('pers_nombre', 'F17JS')->delete(); @unlink($arch); @unlink($arch.'.lock');
if ($creoAdmin) { DB::table('rol_privilegio')->where('ropr_id_rol', $rolAdmin)->delete(); DB::table('rol')->where('rol_id_rol', $rolAdmin)->delete(); DB::table('privilegio')->whereIn('priv_nombre', ['admin_tecnico', 'admin_usuarios'])->delete(); }
echo "\nRESUMEN F17-JSON-EFECTIVO[$comb]: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
