<?php
// ANFECA · C5 · Estabilización de SOLICITANTES (módulo en producción): navegación de solicitudes enviadas en solo
// lectura por todas las etapas, sin redirección automática a la pantalla final, y verificación de que nada se modifica.
// HTTP real contra PostgreSQL de LABORATORIO con datos ficticios. Uso: APP_ENV=testing php <archivo>
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
function je($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 150)); };
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$foto = function (int $persona) { return md5(je([
    DB::table('solicitud')->where('soli_id_persona', $persona)->orderBy('soli_id_solicitud')->get(),
    DB::table('estado_solicitud')->whereIn('esso_id_solicitud', DB::table('solicitud')->where('soli_id_persona', $persona)->pluck('soli_id_solicitud'))->orderBy('esso_id__estado_solicitud')->get(),
    DB::table('persona')->where('pers_id_persona', $persona)->first(),
    DB::table('persona_estudio_profesional')->where('pees_id_persona', $persona)->orderBy('pees_id_persona_estudio_profesi')->get(),
])); };

foreach (['cedA_flujo_rf' => 'refrendo', 'cedA_flujo_pv' => 'primera vez'] as $nombre => $tipo) {
    $cuenta = $u($nombre); $persona = (int) $cuenta->usua_id_persona;
    $enviada = DB::table('solicitud as s')->where('soli_id_persona', $persona)->whereExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as e')->whereColumn('e.esso_id_solicitud', 's.soli_id_solicitud')->where('e.esso_siglas', 'EN'))->exists();
    $borrador = DB::table('solicitud as s')->where('soli_id_persona', $persona)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as e')->whereColumn('e.esso_id_solicitud', 's.soli_id_solicitud')->where('e.esso_siglas', 'EN'))->exists();
    echo "== Solicitante $nombre ($tipo): enviada=".($enviada ? 'sí' : 'no').' borrador='.($borrador ? 'sí' : 'no')."\n";
    $ver("C5-170-$nombre", 'Prerrequisito: solicitud enviada y sin borrador', $enviada && !$borrador);
    $antes = $foto($persona);
    $rutas = ['/registro/certificacion' => 'Selección de certificación', '/registro/formacion-academica' => 'Formación académica', '/registro/documentos-probatorios' => 'Documentos probatorios', '/registro/compromiso' => 'Compromiso'];
    if ($tipo === 'refrendo') { $rutas = ['/registro/refrendo' => 'Datos de refrendo'] + $rutas; }
    $rutas['/registro/completado'] = 'Registro completado';
    foreach ($rutas as $ruta => $etapa) {
        $r = arnes_llamar($cuenta, 'GET', $ruta);
        $ver('C5-171', "$etapa: se consulta (HTTP 200) sin redirección automática a la pantalla final", $r['estado'] === 200, "HTTP {$r['estado']} ".$r['ubicacion']);
    }
    $ver('C5-172', 'Navegar por todas las etapas no modificó solicitudes, estados, persona ni estudios', $foto($persona) === $antes);
    // Intentos de escritura sobre una solicitud enviada
    $intentos = [
        ['POST', '/registro/certificacion', ['certificacion' => 'ANFECA', 'tipo_personal' => 'x', 'area_certificacion' => 'x', 'organismo' => 1]],
        ['POST', '/registro/formacion-academica', ['nivel_origen' => 'x']],
        ['POST', '/registro/compromiso/guardar', ['aceptar' => '1']],
        ['POST', '/registro/completado/confirmar', []],
    ];
    if ($tipo === 'refrendo') { $intentos[] = ['POST', '/registro/refrendo', ['aplica_articulo_14' => 0]]; }
    foreach ($intentos as [$m, $ruta, $d]) { arnes_llamar($cuenta, $m, $ruta, $d); }
    $ver('C5-173', 'Intentos de escritura sobre una solicitud enviada no cambian nada', $foto($persona) === $antes);
    $sid = (int) DB::table('solicitud')->where('soli_id_persona', $persona)->value('soli_id_solicitud');
    $ac = arnes_llamar($cuenta, 'GET', "/registro/acuse/$sid");
    $ver('C5-174', 'Acuse de la solicitud enviada: PDF nativo descargable', $ac['estado'] === 200 && str_starts_with($ac['cuerpo'], '%PDF'), "HTTP {$ac['estado']} ".substr($ac['cuerpo'], 0, 8));
}

echo "== Protección entre solicitantes y sesión\n";
$otro = $u('cedA_otro'); $sidAjeno = (int) DB::table('solicitud')->where('soli_id_persona', $u('cedA_flujo_pv')->usua_id_persona)->value('soli_id_solicitud');
$r = arnes_llamar($otro, 'GET', "/registro/acuse/$sidAjeno");
$ver('C5-175', 'Un solicitante no descarga el acuse de otra persona', in_array($r['estado'], [403, 404], true) && !str_starts_with($r['cuerpo'], '%PDF'), "HTTP {$r['estado']}");
$ver('C5-176', 'Sin sesión: acuse y etapas redirigen al inicio de sesión', arnes_llamar(null, 'GET', "/registro/acuse/$sidAjeno")['estado'] === 302 && arnes_llamar(null, 'GET', '/registro/certificacion')['estado'] === 302);
$ver('C5-177', 'Un coordinador no usa las pantallas de registro del solicitante', !in_array(arnes_llamar(Cuenta::where('usua_nombre', 'nacional@lab.invalid')->first(), 'GET', '/registro/certificacion')['estado'], [200], true));

echo "== Primera vez sin cambios: flujo de solicitante con flags apagados\n";
$ver('C5-178', 'Con las banderas apagadas (valores por omisión) la confirmación y la consulta operativa no están activas', config('anfeca_8088.confirmacion_antecedentes') === false && config('anfeca_8088.consulta_operativa_refrendo') === false);
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
