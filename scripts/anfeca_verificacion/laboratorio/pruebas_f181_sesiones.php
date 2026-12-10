<?php
// ANFECA · Fase 18.1 · QA-07 · NO REGRESIÓN de sesiones: el mecanismo general (120 min, aviso de 15 s, cierre por inactividad) no cambió y las operaciones nuevas (Reportes,
// evidencia Excel, activación administrativa) lo respetan sin extenderlo. NO modifica ni prueba cambios de tiempos: solo comprueba que siguen igual.
use App\Http\Middleware\ControlInactividad;
use App\Models\Cuenta;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-8s | %-120s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail(); $json = ['Accept' => 'application/json'];
$ver('Q07-01', 'Duración de sesión autenticada: 120 minutos (7 200 s) y aviso preventivo de 15 s; margen de red sin cambios', ControlInactividad::limiteSegundos() === 7200 && (int) config('session.lifetime') === 120 && (int) config('anfeca_sesion.aviso_segundos') === 15 && (int) config('anfeca_sesion.margen_segundos', 5) === 5);
$out = []; exec('git -C '.escapeshellarg(getenv('ANFECA_REPO_GIT') ?: '/home/user/cierrewt').' diff --stat 6f12a35979b3e0dfe33adbf97342c28822ce1d44 HEAD -- config/session.php config/anfeca_sesion.php app/Http/Middleware/ControlInactividad.php app/Http/Controllers/SesionController.php resources/js/utilidades resources/js/composables .env.example 2>&1', $out);
$ver('Q07-02', 'Los archivos del mecanismo de sesiones (config, middleware, controlador, utilidades Vue) NO difieren de la base institucional 1.0.9 (6f12a35)', $out === [], implode(' | ', $out));
$GLOBALS['arnes_inactividad'] = 7100;   // 118 min 20 s de inactividad previa: dentro del límite
$a = arnes_llamar($nac, 'GET', '/coordinacion/api/reportes/solicitudes', [], [], $json); $e = arnes_llamar($nac, 'GET', '/coordinacion/reportes/solicitudes/exportar');
$ver('Q07-03', 'Con 118 min de inactividad Reportes (consulta y exportación) responden con normalidad', $a['estado'] === 200 && $e['estado'] === 200, $a['estado'].'/'.$e['estado']);
$GLOBALS['arnes_inactividad'] = 7300;   // más de 120 min: la sesión terminó
$a = arnes_llamar($nac, 'GET', '/coordinacion/api/reportes/solicitudes', [], [], $json); $e = arnes_llamar($nac, 'GET', '/coordinacion/reportes/solicitudes/exportar'); $p = arnes_llamar($nac, 'POST', '/coordinacion/evaluaciones/1/evidencia', [], [], $json); $r = arnes_llamar($nac, 'POST', '/coordinacion/evaluaciones/1', ['puntuacion' => '2300', 'confirmacion' => '1'], [], $json);
$ver('Q07-04', 'Con más de 120 min de inactividad la sesión termina y NADA nuevo se ejecuta: consulta, exportación, carga de Excel y guardado responden 401/redirección al login', $a['estado'] === 401 && in_array($e['estado'], [302, 401], true) && $p['estado'] === 401 && $r['estado'] === 401, implode('/', [$a['estado'], $e['estado'], $p['estado'], $r['estado']]));
$GLOBALS['arnes_inactividad'] = 7100; $s = arnes_llamar($nac, 'GET', '/sesion/estado', [], [], $json); $c = json_decode($s['cuerpo'], true);
$ver('Q07-05', 'GET /sesion/estado NO es actividad: informa el tiempo restante sin prolongar la sesión', $s['estado'] === 200 && (int) ($c['restante'] ?? $c['segundos_restantes'] ?? 9999) <= 200, $s['cuerpo']);
$ver('Q07-06', 'La interfaz de las nuevas pantallas (Reportes, Evaluaciones, Activación) no contiene temporizadores que extiendan la sesión ni peticiones automáticas de «mantener viva»', !preg_match('/keep-?alive|sesion\/extender|setInterval\([^)]*fetch/i', (string) file_get_contents(getcwd().'/resources/js/components/coordinacion/ReportesCoordinacion.vue').(string) file_get_contents(getcwd().'/resources/js/components/coordinacion/EvaluacionesTabla.vue')));
unset($GLOBALS['arnes_inactividad']);
printf("\nRESUMEN F181-SESIONES: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
