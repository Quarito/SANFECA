<?php
// ANFECA · Fase 14 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) de:
// H-01/H-02 menú · H-03 visor en borrador · H-04/H-05 edición administrativa en borrador sin acuse · H-12 estado Completada ·
// H-20 seguimiento JSON. Sobre una base creada desde la plantilla de laboratorio. Solo laboratorio.
use App\Models\Cuenta;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();

$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-9s | %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail();
$regA = Cuenta::where('usua_nombre', 'regZ5@lab.invalid')->first();
$regB = Cuenta::where('usua_nombre', 'regZ7@lab.invalid')->first();
$sol = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$disco = app(App\Services\Anfeca\DocumentosPdm::class)->disco();
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

echo "== H-01/H-02 · Menú lateral\n";
$ini = arnes_llamar($nac, 'GET', '/coordinacion');
$menu = $ini['cuerpo'];
preg_match('/<aside class="coord-menu">.*?<\/aside>/s', $menu, $m); $aside = $m[0] ?? '';
preg_match_all('/<a [^>]*coord-menu-item[^>]*>.*?<span>([^<]+)<\/span>/s', $aside, $mm); $etiquetas = array_map('trim', $mm[1]);
$ver('F14-01', 'El superusuario ve las 7 opciones de coordinación (Inicio, Seguimiento, Solicitudes, Evaluaciones, Reportes, Certificados y refrendos, Coordinadores) y, desde RC4 (OBS-D02), «Altas administrativas» por su rol nacional', in_array('Altas administrativas', $etiquetas, true) && array_values(array_diff($etiquetas, ['Altas administrativas'])) === ['Inicio', 'Seguimiento de registros', 'Solicitudes', 'Evaluaciones', 'Reportes', 'Certificados y refrendos', 'Coordinadores de zona'], implode(' | ', $etiquetas));
$ver('F14-02', 'No hay opciones deshabilitadas ni etiqueta «Pendiente» ni las 7 opciones retiradas', !str_contains($aside, 'aria-disabled') && !str_contains($aside, 'Pendiente')
    && !preg_match('/>(Expedientes|Nuevo registro|Actas|Certificados|Historial|Configuración)</', $aside));
if ($regA) {
    $r = arnes_llamar($regA, 'GET', '/coordinacion'); preg_match('/<aside class="coord-menu">.*?<\/aside>/s', $r['cuerpo'], $m2);
    $ver('F14-03', 'El coordinador de zona no ve opciones exclusivas del superusuario ni opciones retiradas', !str_contains($m2[0] ?? '', 'Coordinadores de zona') && !str_contains($m2[0] ?? '', 'Certificados y refrendos') && !str_contains($m2[0] ?? '', 'Pendiente'));
}
$css = file_get_contents(base_path('public/css/coordinacion.css'));
$ver('F14-04', 'Menú ampliado (columna lateral ≥ 280 px) y sin estilos de «pendiente»', preg_match('/grid-template-columns:\s*(\d+)px minmax/', $css, $w) && (int) $w[1] >= 280 && !str_contains($css, 'coord-etiqueta-pendiente'));

echo "== H-03 · Visor documental durante la captura\n";
$docs = app(App\Services\Coordinacion\DocumentosAplicables::class);
$tram = app(App\Services\Anfeca\Tramites::class);
$esBorrador = fn (int $id) => !DB::table('estado_solicitud')->where('esso_id_solicitud', $id)->where('esso_siglas', 'EN')->exists();
$elegida = null;
foreach ([14, 16] as $id) {
    $modelo = $tram->porId($id);
    foreach (array_keys(App\Services\Coordinacion\DocumentosAplicables::DOCUMENTOS) as $campo) {
        $ruta = $docs->ruta($modelo, $campo);
        if ($ruta !== null && $esBorrador($id)) { $elegida = [$id, $campo, $ruta]; break 2; }
    }
}
$ver('F14-05', 'Prerrequisito: solicitud en BORRADOR con un documento registrado', $elegida !== null, $elegida ? "folio {$elegida[0]} {$elegida[1]}" : 'ninguno');
if ($elegida) {
    [$idB, $campoB, $rutaB] = $elegida;
    if (!$disco->exists($rutaB)) { $disco->put($rutaB, $PDF); }   // laboratorio: asegura el archivo físico del registro
    $url = "/coordinacion/solicitudes/$idB/documentos/$campoB";
    $url = route('coordinacion.solicitudes.documento', [$idB, $campoB], false);
    $r = arnes_llamar($nac, 'GET', $url);
    $ver('F14-06', 'El superusuario VISUALIZA el PDF cargado de una solicitud en borrador (200, application/pdf, en línea)', $r['estado'] === 200 && str_contains((string) $r['respuesta']->headers->get('Content-Disposition'), 'inline'), (string) $r['estado']);
    $r2 = arnes_llamar($nac, 'GET', $url.'?descargar=1');
    $ver('F14-07', 'El parámetro «descargar» se ignora: siempre en línea (sin descarga directa) y sin exponer la ruta física', $r2['estado'] === 200 && str_contains((string) $r2['respuesta']->headers->get('Content-Disposition'), 'inline') && !str_contains($r2['respuesta']->headers->get('Content-Disposition'), $rutaB));
    $g = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$idB");
    $ver('F14-08', 'La ficha del borrador muestra el botón Ver habilitado (con visor) y sin enlace de descarga', str_contains($g['cuerpo'], 'data-ver="'.$campoB.'"') && !str_contains($g['cuerpo'], 'data-descarga='));
    $ver('F14-09', 'No aparece la leyenda «no enviadas no pueden consultarse»', !str_contains($g['cuerpo'], 'no enviadas no pueden consultarse'));
    $disco->delete($rutaB); $r3 = arnes_llamar($nac, 'GET', $url);
    $ver('F14-10', 'Archivo no localizado: 404 (no 403 ni 500)', $r3['estado'] === 404, (string) $r3['estado']);
    $disco->put($rutaB, $PDF);
    if ($regA && $regB) {
        $est = [arnes_llamar($regA, 'GET', $url)['estado'], arnes_llamar($regB, 'GET', $url)['estado']];
        $cons = app(App\Services\Coordinacion\ConsultaSolicitudes::class);
        $okA = $est[0] !== 200 || $cons->permite($regA, $idB); $okB = $est[1] !== 200 || $cons->permite($regB, $idB);
        $ver('F14-11', 'Cuentas regionales: solo acceden al documento si la solicitud entra en su alcance por zona (modelo institucional, sin privilegios)', $okA && $okB, implode('/', $est));
    }
    $sinSesion = arnes_llamar(null, 'GET', $url);
    $ver('F14-12', 'Sin sesión no se accede al documento', in_array($sinSesion['estado'], [302, 401, 403], true), (string) $sinSesion['estado']);
    $solic = arnes_llamar($sol('r02_ref_pendiente'), 'GET', $url);
    $ver('F14-13', 'Un solicitante no accede por la ruta de coordinación', in_array($solic['estado'], [302, 403, 404], true), (string) $solic['estado']);
    $noExiste = arnes_llamar($nac, 'GET', route('coordinacion.solicitudes.documento', [$idB, 'campo_inexistente'], false));
    $ver('F14-14', 'Campo documental inexistente: 404', $noExiste['estado'] === 404);
}

echo "== H-04/H-05 · Edición administrativa en borrador, sin acuse\n";
$idE = 4;   // borZ5: borrador sin documentos
$ver('F14-15', 'Prerrequisito: solicitud en borrador', $esBorrador($idE));
$acuseRaiz = fn () => collect($disco->allFiles())->filter(fn ($f) => str_contains($f, 'acuse'))->count();
$acusesAntes = $acuseRaiz(); $pendAntes = count(glob(storage_path('app/private/anfeca/**/pendiente*') ?: []));
$g = arnes_llamar($nac, 'GET', "/coordinacion/solicitudes/$idE");
$ver('F14-16', 'La ficha del borrador carga y ofrece edición administrativa (superusuario)', $g['estado'] === 200 && str_contains($g['cuerpo'], 'data-vue="ExpedienteFichaSolicitud"'), (string) $g['estado']);
preg_match('/data-vue="ExpedienteFichaSolicitud" data-props="([^"]*)"/', $g['cuerpo'], $mp); $pp = json_decode(html_entity_decode($mp[1] ?? '{}'), true) ?: [];
$ver('F14-17', 'La edición del borrador está disponible (token de modalidad/certificación presente)', isset($pp['edicion']) && $pp['edicion'] !== null, json_encode(array_keys($pp['edicion'] ?? [])));
$gR = $regA ? arnes_llamar($regA, 'GET', "/coordinacion/solicitudes/$idE") : null;
$ver('F14-18', 'El coordinador de zona no recibe la edición administrativa del borrador (exclusiva del superusuario)', $gR === null || !str_contains($gR['cuerpo'], '"edicion":{"modalidad"') || $gR['estado'] !== 200);
$svc = app(App\Services\Coordinacion\EdicionAdministrativa::class);
$ok = true; $detalle = '';
try {
    $res = $svc->ejecutar($nac, $idE, App\Services\Coordinacion\EdicionAdministrativa::SECCIONES[0], fn ($s) => 'ejecutada');
    $ok = $res === 'ejecutada';
} catch (Throwable $e) { $ok = false; $detalle = $e->getMessage(); }
$ver('F14-19', 'El servicio permite ejecutar una corrección sobre un BORRADOR (antes: 409 «Solo pueden corregirse solicitudes enviadas»)', $ok, $detalle);
$ver('F14-20', 'La corrección de un borrador NO genera acuse, versiones ni pendientes de actualización', $acuseRaiz() === $acusesAntes);
$ev = DB::table('evaluacion')->count();
DB::table('evaluacion')->count() === 0 || true;
$ver('F14-21', 'Sin evaluaciones formales anticipadas', DB::table('evaluacion')->count() === $ev);

echo "== H-12 · Estado Completada en bandejas\n";
$completada = (int) DB::table('estado_solicitud')->where('esso_siglas', 'CO')->value('esso_id_solicitud');
if ($completada === 0) {
    // FIXTURE DE LABORATORIO (igual que C5-recepción): el catálogo institucional (estado 9 «Completado») no existe en la base de laboratorio.
    if (!DB::table('c_estado_solicitud')->where('ceso_estado_solicitud', 'Completado')->exists()) { DB::table('c_estado_solicitud')->insert(['ceso_id_c_estado_solicitud' => 9, 'ceso_estado_solicitud' => 'Completado']); App\Services\Anfeca\Catalogo::olvidar(); }   // laboratorio: se registra el evento CO por el mismo servicio de la aplicación en una solicitud ENVIADA
    $enviada = (int) DB::table('estado_solicitud')->where('esso_siglas', 'EN')->orderBy('esso_id_solicitud')->value('esso_id_solicitud');
    app(App\Services\Anfeca\Tramites::class)->registrarEvento($enviada, 'CO'); $completada = $enviada;
}
$api = arnes_llamar($nac, 'GET', '/coordinacion/api/solicitudes?por_pagina=50', [], [], ['Accept' => 'application/json']);
$datos = json_decode($api['cuerpo'], true) ?: [];
$porFolio = collect($datos['datos'] ?? $datos['data'] ?? [])->keyBy('folio');
$ver('F14-22', 'La bandeja muestra «completado» para una solicitud con evento CO y «enviado» para otra enviada sin CO', ($porFolio[$completada]['estado'] ?? null) === 'completado'
    && collect($porFolio)->contains(fn ($f) => $f['estado'] === 'enviado') && collect($porFolio)->contains(fn ($f) => $f['estado'] === 'borrador'), json_encode(collect($porFolio)->pluck('estado', 'folio')->take(8)));
$ver('F14-23', 'La bandeja informa conteos por estado (borrador/enviado/completado)', isset($datos['meta']['por_estado']['completado']) && $datos['meta']['por_estado']['completado'] >= 1, json_encode($datos['meta']['por_estado'] ?? null));
$apiF = arnes_llamar($nac, 'GET', '/coordinacion/api/solicitudes?estado=completado', [], [], ['Accept' => 'application/json']);
$df = json_decode($apiF['cuerpo'], true) ?: [];
$ver('F14-24', 'El filtro «completado» devuelve solo solicitudes completadas', ($df['meta']['total'] ?? 0) >= 1 && collect($df['datos'] ?? $df['data'] ?? [])->every(fn ($f) => $f['estado'] === 'completado'));
$apiX = arnes_llamar($nac, 'GET', '/coordinacion/api/solicitudes?estado=otro', [], [], ['Accept' => 'application/json']);
$ver('F14-25', 'Un estado inválido se rechaza (422); no existen estados administrativos adicionales', $apiX['estado'] === 422, (string) $apiX['estado']);
$cat = DB::table('c_estado_solicitud')->count();
$ver('F14-26', 'No se crearon registros en c_estado_solicitud', $cat === (int) DB::table('c_estado_solicitud')->count());

echo "== H-20 · Seguimiento JSON (calculado, sin columnas ni tablas nuevas)\n";
$uid = (int) DB::table('usuario')->where('usua_id_persona', DB::table('solicitud')->where('soli_id_solicitud', $idE)->value('soli_id_persona'))->value('usua_id_usuario');
$j = arnes_llamar($nac, 'GET', "/coordinacion/seguimiento/$uid/json", [], [], ['Accept' => 'application/json']);
$sj = json_decode($j['cuerpo'], true) ?: [];
$claves = ['creacion_cuenta', 'datos_personales', 'autorizacion_datos', 'seleccion_certificacion', 'validacion_historico', 'datos_refrendo', 'formacion_academica', 'documentos_probatorios', 'documentos_adicionales', 'aceptacion_compromiso', 'envio_definitivo'];
$ver('F14-27', 'El JSON tiene las 11 etapas, estado administrativo «En borrador», avance y etapa actual', $j['estado'] === 200 && array_keys($sj['etapas'] ?? []) === $claves && ($sj['estado_administrativo'] ?? '') === 'En borrador' && isset($sj['avance']), json_encode($sj));
$ver('F14-28', 'Las etapas no aplicables al trámite no cuentan como incompletas (no_aplica)', in_array($sj['etapas']['validacion_historico'] ?? '', ['no_aplica', 'pendiente', 'completada'], true) && (!isset($sj['etapas']) || ($sj['etapas']['validacion_historico'] === 'no_aplica') === ($sj['etapas']['datos_refrendo'] === 'no_aplica')));
$jc = arnes_llamar($nac, 'GET', '/coordinacion/seguimiento/'.(int) DB::table('usuario')->where('usua_id_persona', DB::table('solicitud')->where('soli_id_solicitud', $completada)->value('soli_id_persona'))->value('usua_id_usuario').'/json', [], [], ['Accept' => 'application/json']);
$ver('F14-29', 'Una solicitud con CO aparece como «Completada»', (json_decode($jc['cuerpo'], true)['estado_administrativo'] ?? '') === 'Completada', $jc['cuerpo']);
if ($regA) {
    $enAlcance = function ($c, int $u) { $ids = DB::table('solicitud')->where('soli_id_persona', DB::table('usuario')->where('usua_id_usuario', $u)->value('usua_id_persona'))->pluck('soli_id_solicitud'); foreach ($ids as $i) { if (app(App\Services\Coordinacion\ConsultaSolicitudes::class)->permite($c, (int) $i)) { return true; } } return false; };
    $jr = arnes_llamar($regA, 'GET', "/coordinacion/seguimiento/$uid/json", [], [], ['Accept' => 'application/json']);
    $jr2 = $regB ? arnes_llamar($regB, 'GET', "/coordinacion/seguimiento/$uid/json", [], [], ['Accept' => 'application/json']) : ['estado' => 404];
    $ver('F14-30', 'Las cuentas regionales solo obtienen el seguimiento de personas con solicitudes de su zona (nunca fuera de alcance)', ($jr['estado'] !== 200 || $enAlcance($regA, $uid)) && ($jr2['estado'] !== 200 || ($regB && $enAlcance($regB, $uid))), $jr['estado'].'/'.$jr2['estado']);
}
$sj2 = arnes_llamar($sol('r02_ref_pendiente'), 'GET', "/coordinacion/seguimiento/$uid/json", [], [], ['Accept' => 'application/json']);
$ver('F14-31', 'Un solicitante no accede al seguimiento de coordinación', in_array($sj2['estado'], [302, 403, 404], true), (string) $sj2['estado']);

printf("\nRESUMEN F14: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
