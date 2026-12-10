<?php
// ANFECA · C5 · Dashboard (seis indicadores sin cifras fijas ni doble conteo), seguimiento y menú. HTTP real contra
// PostgreSQL de LABORATORIO con datos ficticios. Uso: APP_ENV=testing php <archivo>
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
function je($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 140)); };
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail(); $json = ['Accept' => 'application/json'];
$ind = fn () => json_decode(arnes_llamar($nac, 'GET', '/coordinacion/api/indicadores', [], [], $json)['cuerpo'], true);
$t = fn (array $d) => collect($d['tarjetas'])->keyBy('clave');
$d = $ind(); $c = $t($d);

$sol = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->where('r.rol_nombre', 'solicitante')->count();
$conFolio = DB::table('solicitud')->count();
$enviadas = DB::table('solicitud as s')->whereExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as e')->whereColumn('e.esso_id_solicitud', 's.soli_id_solicitud')->where('e.esso_siglas', 'EN'))->count();
$ver('C5-150', 'Seis indicadores en el orden solicitado', array_keys($c->all()) === ['usuarios', 'total', 'en_proceso', 'enviadas', 'primera_vez', 'refrendos'], je(array_keys($c->all())));
$ver('C5-151', 'Usuarios registrados = cuentas de solicitante en PostgreSQL (sin coordinadores)', $c['usuarios']['valor'] === $sol, $c['usuarios']['valor'].' vs '.$sol);
$ver('C5-152', 'Solicitudes con folio = filas de solicitud', $c['total']['valor'] === $conFolio, $c['total']['valor'].' vs '.$conFolio);
$ver('C5-153', 'Solicitudes enviadas = solicitudes con evento «Enviada»', $c['enviadas']['valor'] === $enviadas, $c['enviadas']['valor'].' vs '.$enviadas);
$ver('C5-154', 'Primera vez + refrendos = solicitudes con folio (sin doble conteo)', $c['primera_vez']['valor'] + $c['refrendos']['valor'] === $c['total']['valor']);
$ver('C5-155', 'Registros en proceso = borradores con folio + personas sin folio; nota con el desglose', $c['en_proceso']['valor'] === ($conFolio - $enviadas) + (int) preg_replace('/^.*· (\d+) sin folio.*$/', '$1', $c['en_proceso']['nota']) && str_contains($c['en_proceso']['nota'], 'con folio'), $c['en_proceso']['nota']);
$sf = (int) preg_replace('/^.*· (\d+) sin folio.*$/', '$1', $c['en_proceso']['nota']);
$sinSol = DB::table('usuario as u')->join('rol as r', 'r.rol_id_rol', '=', 'u.usua_id_rol')->join('persona as p', 'p.pers_id_persona', '=', 'u.usua_id_persona')->where('r.rol_nombre', 'solicitante')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('solicitud as s')->whereColumn('s.soli_id_persona', 'u.usua_id_persona'))->count();
$ver('C5-156', 'Personas sin folio = solicitantes sin ninguna solicitud (independiente del seguimiento)', $sf === $sinSol, "$sf vs $sinSol");
// Los valores siguen a los datos: se agrega un solicitante ficticio SIN solicitud y se retira al terminar.
$rolSol = DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol');
$pid = DB::table('persona')->insertGetId(['pers_nombre' => 'Dashboard', 'pers_apellido_paterno' => 'Ficticio', 'pers_curp' => 'DAFI900101HDFXXX09', 'pers_rfc' => 'DAFI900101AB1', 'pers_activo' => true], 'pers_id_persona');
$uid = DB::table('usuario')->insertGetId(['usua_id_persona' => $pid, 'usua_id_rol' => $rolSol, 'usua_nombre' => 'dash.c5@lab.invalid', 'usua_contrasenia' => 'x', 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
$c2 = $t($ind());
$sf2 = (int) preg_replace('/^.*· (\d+) sin folio.*$/', '$1', $c2['en_proceso']['nota']);
$ver('C5-157', 'Un solicitante nuevo sin solicitud suma 1 a usuarios y 1 a «en proceso sin folio» (se recalcula, sin cifras fijas)',
    $c2['usuarios']['valor'] === $c['usuarios']['valor'] + 1 && $sf2 === $sf + 1 && $c2['total']['valor'] === $c['total']['valor'] && $c2['en_proceso']['valor'] === $c['en_proceso']['valor'] + 1);
DB::table('usuario')->where('usua_id_usuario', $uid)->delete(); DB::table('persona')->where('pers_id_persona', $pid)->delete();
$c3 = $t($ind());
$ver('C5-158', 'Al retirar el registro ficticio los indicadores regresan a su valor anterior', $c3['usuarios']['valor'] === $c['usuarios']['valor'] && $c3['en_proceso']['valor'] === $c['en_proceso']['valor']);

$s = $d['seguimiento'];
$ver('C5-159', 'Seguimiento conserva sus etapas (personas y trámites) y el total de personas', isset($s['personas'], $s['tramites']) && count($s['personas']) >= 4 && count($s['tramites']) >= 2);
$inicio = arnes_llamar($nac, 'GET', '/coordinacion');
preg_match_all('/<span class="coord-menu-icono"[^>]*>[^<]*<\/span>\s*<span>([^<]+)<\/span>/', $inicio['cuerpo'], $m);
$esperado = ['Inicio', 'Seguimiento de registros', 'Solicitudes', 'Evaluaciones', 'Reportes', 'Certificados y refrendos', 'Coordinadores de zona'];   // Fase 18: «Reportes» habilitado
$ver('C5-160', 'Menú lateral: Inicio / Seguimiento / Solicitudes / Evaluaciones / Reportes / Certificados y refrendos / Coordinadores', array_slice(array_map('trim', $m[1]), 0, 7) === $esperado, je(array_slice($m[1], 0, 7)));
$ver('C5-161', 'H-01: el menú no muestra opciones pendientes ni las 7 opciones retiradas; Evaluaciones sigue en el menú', !str_contains($inicio['cuerpo'], 'coord-etiqueta-pendiente') && !preg_match('/coord-menu-item[^>]*>\\s*<span[^>]*>[^<]*<\\/span>\\s*<span>(Expedientes|Nuevo registro|Actas|Certificados|Historial|Configuración)</', $inicio['cuerpo']) && str_contains($inicio['cuerpo'], 'Evaluaciones'));
$ver('C5-162', 'Evaluación (por revisar, aceptadas…) sigue informada como «No disponible»', collect($d['evaluacion'])->every(fn ($e) => $e['implementado'] === false && $e['valor'] === null));
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
