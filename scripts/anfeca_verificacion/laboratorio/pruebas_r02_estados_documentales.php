<?php
// ANFECA · R02 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO) de estados documentales, expediente, acuse y seguimiento.
// SOLO laboratorio con datos ficticios: crea personas «r02_*@lab.invalid», solicitudes y archivos PDF mínimos. Solo inserta FILAS.
// Requiere haber ejecutado antes sembrar_datos_ficticios.php (catálogos, instituciones y cuentas de coordinación).
// Uso (raíz de la aplicación de laboratorio): LAB_CLAVE=... php scripts/anfeca_verificacion/laboratorio/pruebas_r02_estados_documentales.php
use App\Models\Cuenta;
use App\Services\Anfeca\Catalogo;
use App\Services\Anfeca\DocumentosPdm;
use App\Services\Coordinacion\SeguimientoRegistros;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local', 'testing') || !str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$disco = app(DocumentosPdm::class)->disco();
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
$hoy = now('America/Mexico_City');

/** Crea (una vez) un escenario ficticio. $o: tramite inicial|refrendo, inciso (id articulo_subindice|null), eventos [siglas], form [clave=>'ok'|'sin_archivo'|null], docs [campo=>'ok'|'sin_archivo']. */
$crear = function (string $clave, array $o) use ($disco, $PDF, $hoy) {
    if (DB::table('usuario')->where('usua_nombre', "$clave@lab.invalid")->exists()) {
        return (int) DB::table('solicitud as s')->join('usuario as u', 'u.usua_id_persona', '=', 's.soli_id_persona')->where('u.usua_nombre', "$clave@lab.invalid")->value('s.soli_id_solicitud');
    }
    return DB::transaction(function () use ($clave, $o, $disco, $PDF, $hoy) {
        $inst = DB::table('institucion')->where('inst_numero_afiliacion', 'LAB0001')->value('inst_id_institucion');
        $pid = DB::table('persona')->insertGetId(['pers_id_institucion' => $inst, 'pers_nombre' => 'Persona', 'pers_apellido_paterno' => $clave,
            'pers_curp' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', 'X', "R2$clave").'XXXXXXXXXXXXXXXXXX', 0, 18)), 'pers_rfc' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', 'X', "R2$clave").'XXXXXXXXXXXXX', 0, 13)),
            'pers_activo' => true, 'pers_id_organismo_accede_certificacion' => 1], 'pers_id_persona');
        DB::table('usuario')->insert(['usua_id_persona' => $pid, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'),
            'usua_nombre' => "$clave@lab.invalid", 'usua_contrasenia' => 'x', 'usua_estatus' => config('anfeca_8088.estatus_usuario.AUTORIZADO')]);
        $conv = DB::table('convocatoria')->orderBy('conv_id_convocatoria')->value('conv_id_convocatoria');
        $refrendo = ($o['tramite'] ?? 'inicial') === 'refrendo';
        $inciso = $o['inciso'] ?? null;
        $sid = DB::table('solicitud')->insertGetId(['soli_id_persona' => $pid, 'soli_id_area_certificacion' => 2, 'soli_id_tipo_personal_academico' => 1,
            'soli_id_convocatoria' => $conv, 'soli_fecha_registro_solicitud' => $hoy->toDateString(), 'soli_folio_solicitud' => (int) DB::table('solicitud')->max('soli_folio_solicitud') + 1,
            'soli_numero_certificado' => $refrendo ? '0000000123' : null, 'soli_art13' => $inciso === 1, 'soli_art14' => in_array($inciso, [2, 3, 4, 5], true), 'soli_id_articulo' => $inciso], 'soli_id_solicitud');
        foreach ($o['eventos'] as $siglas) {
            $d = config("anfeca_8088.estados_solicitud.$siglas");
            DB::table('estado_solicitud')->insert(['esso_id_c_estado_solicitud' => DB::table('c_estado_solicitud')->where('ceso_estado_solicitud', $d)->value('ceso_id_c_estado_solicitud'),
                'esso_id_solicitud' => $sid, 'esso_descripcion' => $d, 'esso_siglas' => $siglas, 'esso_fecha' => $hoy->toDateString(), 'esso_hora' => $hoy->format('H:i:s')]);
        }
        // Formación: ESTUDIO_PROFESIONAL + PERSONA_ESTUDIO_PROFESIONAL (la referencia vive en PEES_URL_*; no hay historial por solicitud).
        foreach (['origen' => ['GAL', 1, 'tit_o', 'ced_o'], 'ultimo' => ['GAU', 3, 'tit_u', 'ced_u']] as $papel => [$estado, $nivel, $kt, $kc]) {
            if (!array_key_exists($kt, $o['form'] ?? []) && !array_key_exists($kc, $o['form'] ?? [])) { continue; }
            $espr = DB::table('estudio_profesional')->insertGetId(['espr_id_nivel_profesional' => $nivel, 'espr_nombre' => 'Administración', 'espr_estado' => $estado, 'espr_id_area_certificacion' => 2], 'espr_id_estudio_profesional');
            $url = function (?string $modo, string $nombre) use ($sid, $disco, $PDF) {
                if ($modo === null) { return null; }
                $ruta = "anfeca/expedientes/$sid/academicos/{$nombre}_lab.pdf";
                if ($modo === 'ok') { $disco->put($ruta, $PDF); }
                return $ruta;
            };
            DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $espr, 'pees_id_persona' => $pid,
                'pees_url_titulo' => $url($o['form'][$kt] ?? null, $kt), 'pees_cedula' => '12345678', 'pees_url_cedula' => $url($o['form'][$kc] ?? null, $kc)]);
        }
        // Probatorios y artículo 13/14: SOLICITUD_DOCUMENTO + estado «Entregado» + archivo {carpeta}/{SOLI}/{SOCU}.pdf
        foreach ($o['docs'] ?? [] as $campo => $modo) {
            $socu = DB::table('solicitud_documento')->insertGetId(['socu_id_solicitud' => $sid, 'socu_id_documento' => Catalogo::documento($campo),
                'socu_fecha' => $hoy->toDateString(), 'socu_hora' => $hoy->format('H:i:s')], 'socu_id_documentacion');
            DB::table('estado_solicitud_documento')->insert(['esdo_id_documentacion' => $socu, 'esdo_id_estado_documento' => Catalogo::estadoDocumento('CARGADO'),
                'esdo_observacion' => 'Documento cargado por la persona solicitante.', 'esdo_fecha' => $hoy->toDateString(), 'esdo_hora' => $hoy->format('H:i:s')]);
            if ($modo === 'ok') { $disco->put("anfeca/expedientes/$sid/$socu.pdf", $PDF); }
        }
        return $sid;
    });
};

$completa = ['tit_o' => 'ok', 'ced_o' => 'ok', 'tit_u' => 'ok', 'ced_u' => 'ok'];
$prob = ['constancia_antiguedad_archivo' => 'ok', 'comprobante_pago_archivo' => 'ok'];
$cap = ['BO', 'FA', 'DP', 'CA'];
$S = [
    'pv_incompleta' => $crear('r02_pv_incompleta', ['eventos' => ['BO'], 'form' => ['tit_o' => 'ok', 'ced_o' => null], 'docs' => []]),
    'pv_enviada' => $crear('r02_pv_enviada', ['eventos' => [...$cap, 'EN'], 'form' => $completa, 'docs' => $prob]),
    'ref_pendiente' => $crear('r02_ref_pendiente', ['tramite' => 'refrendo', 'inciso' => 2, 'eventos' => ['BO', 'RF', 'FA'], 'form' => $completa,
        'docs' => $prob + ['solicitud_articulo_14_archivo' => 'ok']]),
    'ref_141_enviada' => $crear('r02_ref_141_enviada', ['tramite' => 'refrendo', 'inciso' => 3, 'eventos' => ['BO', 'RF', ...array_slice($cap, 1), 'EN'], 'form' => $completa,
        'docs' => $prob + ['solicitud_articulo_14_archivo' => 'ok', 'constancia_articulo_14_archivo' => 'ok']]),
    'listo' => $crear('r02_listo', ['eventos' => $cap, 'form' => $completa, 'docs' => $prob]),
    'contradiccion' => $crear('r02_contradiccion', ['tramite' => 'refrendo', 'inciso' => 2, 'eventos' => ['BO', 'RF', ...array_slice($cap, 1), 'EN'], 'form' => $completa,
        'docs' => $prob + ['solicitud_articulo_14_archivo' => 'ok']]),
    'no_disponible' => $crear('r02_no_disponible', ['eventos' => [...$cap, 'EN'], 'form' => ['tit_o' => 'ok', 'ced_o' => 'sin_archivo', 'tit_u' => 'ok', 'ced_u' => 'ok'],
        'docs' => ['constancia_antiguedad_archivo' => 'sin_archivo', 'comprobante_pago_archivo' => 'ok']]),
];

$resultados = []; $fallos = 0;
// Una instancia NUEVA de la aplicación por petición: evita que el estado del guard de autenticación de una petición afecte a la siguiente.
$llamar = function (?Cuenta $usuario, string $uri) {
    $a = require getcwd().'/bootstrap/app.php';
    $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $a['auth']->shouldUse('web');
    if ($usuario) { $a['auth']->guard('web')->setUser($usuario); }
    $r = $a->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($uri, 'GET'));
    return [$r->getStatusCode(), $r];
};
$prueba = function (string $nombre, ?Cuenta $usuario, string $uri, $esperado, ?callable $extra = null) use (&$fallos, $llamar) {
    [$estado, $r] = $llamar($usuario, $uri);
    $ok = in_array($estado, (array) $esperado, true); $nota = '';
    if ($ok && $extra) { [$ok, $nota] = $extra($r); }
    $fallos += $ok ? 0 : 1;
    printf("%-5s | %-72s | esperado %-8s | obtenido %-4s %s\n", $ok ? 'OK' : 'FALLA', $nombre, implode('/', (array) $esperado), $estado, $nota);
};
$verifica = function (string $nombre, bool $ok, string $detalle = '') use (&$fallos) { $fallos += $ok ? 0 : 1; printf("%-5s | %-72s | %s\n", $ok ? 'OK' : 'FALLA', $nombre, $detalle); };
$contiene = fn (array $si, array $no = []) => fn ($r) => (function () use ($r, $si, $no) {
    $c = html_entity_decode(preg_replace('/\s+/', ' ', $r->getContent()));
    foreach ($si as $t) { if (!str_contains($c, $t)) { return [false, "falta «{$t}»"]; } }
    foreach ($no as $t) { if (str_contains($c, $t)) { return [false, "sobra «{$t}»"]; } }
    return [true, '']; })();
/** Texto de la tarjeta de un documento dentro del expediente. */
$tarjeta = function ($r, string $campo): string {
    preg_match('#<article class="coord-documento[^"]*" data-documento="'.$campo.'">(.*?)</article>#s', $r->getContent(), $m);
    return isset($m[1]) ? trim(preg_replace('/\s+/', ' ', strip_tags($m[1]))) : '(sin tarjeta)';
};
$u = fn (string $n) => Cuenta::where('usua_nombre', "$n@lab.invalid")->firstOrFail();
$nac = $u('nacional'); $coord = $u('coord');
$exp = fn (string $k) => "/coordinacion/solicitudes/{$S[$k]}";

echo "== EXP-13/14 · Estados documentales en el expediente (HTTP real, PostgreSQL)\n";
$prueba('1. Primera vez incompleta: carga incompleta, cédula pendiente', $nac, $exp('pv_incompleta'), [200], function ($r) use ($tarjeta) {
    $c = $r->getContent();
    return [str_contains($c, 'data-carga-documental="incompleta"') && str_contains($tarjeta($r, 'cedula_origen_archivo'), 'Pendiente de carga') && str_contains($tarjeta($r, 'titulo_origen_archivo'), 'Cargado') && !str_contains($c, 'data-carga-incompleta'), 'borrador sin banner de contradicción'];
});
$prueba('2. Primera vez enviada: carga completa, acuse disponible, sin revisión', $nac, $exp('pv_enviada'), [200], function ($r) use ($contiene) {
    return $contiene(['data-carga-documental="completa"', 'data-acuse-estado="disponible"', 'Enviada', 'Carta solicitud de refrendo por Art. 14', 'Certificado histórico'], ['Revisión documental', 'pendiente (fase', 'fase 6', 'solo lectura', 'data-carga-incompleta', 'Pendiente de carga'])($r);
});
$prueba('3. Refrendo inciso 14 con probatorio pendiente (obligatorio)', $nac, $exp('ref_pendiente'), [200], fn ($r) => [str_contains($tarjeta($r, 'probatorio_articulo_14_archivo'), 'Pendiente de carga') && str_contains($tarjeta($r, 'solicitud_articulo_14_archivo'), 'Cargado') && str_contains($r->getContent(), 'data-carga-documental="incompleta"'), $tarjeta($r, 'probatorio_articulo_14_archivo')]);
$prueba('4. Refrendo 14.1: el probatorio NO aplica (no aparece como «No cargado»)', $nac, $exp('ref_141_enviada'), [200], function ($r) use ($contiene, $tarjeta) {
    [$ok, $n] = $contiene(['data-carga-documental="completa"', 'Documento probatorio por Art. 14 (no se requiere en el inciso 14.1)'], ['data-carga-incompleta'])($r);
    return [$ok && $tarjeta($r, 'probatorio_articulo_14_archivo') === '(sin tarjeta)' && str_contains($tarjeta($r, 'constancia_articulo_14_archivo'), 'Cargado'), $n.' constancia=Cargado'];
});
$prueba('5. Refrendo enviado con acuse disponible', $nac, $exp('ref_141_enviada'), [200], $contiene(['data-acuse-estado="disponible"', 'data-acuse']));
$prueba('6. Captura al 100 % sin enviar: acuse no disponible, sin enlace de acuse', $nac, $exp('listo'), [200], $contiene(['data-carga-documental="completa"', 'data-acuse-estado="no-disponible"', 'Iniciada'], ['data-acuse>']));
$prueba('7. Enviada sin revisión: no se muestra estado de revisión inventado', $nac, $exp('pv_enviada'), [200], $contiene([], ['Revisión documental', 'Por revisar', 'Validado', 'fase']));
$prueba('8. Documento obligatorio ausente en solicitud ENVIADA: se informa, no se oculta', $nac, $exp('contradiccion'), [200], fn ($r) => [str_contains($tarjeta($r, 'probatorio_articulo_14_archivo'), 'Pendiente de carga') && str_contains($r->getContent(), 'data-carga-incompleta'), 'banner de contradicción visible']);
$prueba('9. Documento opcional/no requerido ausente: No aplica (primera vez)', $nac, $exp('pv_enviada'), [200], $contiene(['Constancia de refrendo por Art. 14 (solo refrendos por artículo 13/14)']));
$prueba('10. Referencia existente con archivo no disponible', $nac, $exp('no_disponible'), [200], fn ($r) => [str_contains($tarjeta($r, 'constancia_antiguedad_archivo'), 'No disponible') && str_contains($tarjeta($r, 'cedula_origen_archivo'), 'No disponible') && str_contains($tarjeta($r, 'titulo_origen_archivo'), 'Cargado'), $tarjeta($r, 'constancia_antiguedad_archivo')]);
$prueba('10b. El visor no ofrece «Ver» sobre un archivo no disponible', $nac, $exp('no_disponible'), [200], fn ($r) => [!str_contains($r->getContent(), 'data-ver="constancia_antiguedad_archivo"') && str_contains($r->getContent(), 'data-ver="titulo_origen_archivo"'), '']);

echo "== EXP-12 · Sin referencias técnicas en expediente, seguimiento, dashboard e indicadores\n";
foreach (['Expediente enviada' => $exp('pv_enviada'), 'Expediente borrador' => $exp('listo'), 'Bandeja' => '/coordinacion/solicitudes', 'Inicio' => '/coordinacion', 'Seguimiento' => '/coordinacion/seguimiento'] as $n => $uri) {
    $prueba("Sin leyendas técnicas: $n", $nac, $uri, [200], $contiene([], ['fase 6', '(fase', 'solo lectura', 'pendiente de validación', 'prototipo']));
}
$prueba('API de indicadores sin «fase»', $nac, '/coordinacion/api/indicadores', [200], $contiene([], ['fase 6', 'pendiente de validaci', 'Pendiente de implementaci']));

echo "== SEG-01/02 · Seguimiento (servicio sobre PostgreSQL real y detalle HTTP)\n";
$seg = app(SeguimientoRegistros::class); $filas = $seg->filas($nac);
$fila = fn (string $k) => $filas->firstWhere('folio', $S[$k]);
$uid = fn (string $k) => (int) $fila($k)['usuario_id'];
$f = $fila('ref_141_enviada');
$verifica('Refrendo enviado: 10 de 10 capturas, 100 %, envío completado', $f['completadas'] === 10 && $f['total'] === 10 && $f['avance'] === 100 && $f['etapas']['envio'] === SeguimientoRegistros::COMPLETADA && $f['clasificacion'] === 'enviada', "{$f['completadas']}/{$f['total']} {$f['avance']}% {$f['clasificacion']}");
$verifica('Tarjetas completadas = capturas + envío (11) cuando el denominador es 10', collect($f['etapas'])->filter(fn ($e) => $e === SeguimientoRegistros::COMPLETADA)->count() === 11);
$verifica('Refrendo 14.1: «adicionales» completada SIN el probatorio (misma regla que el expediente)', $f['etapas']['adicionales'] === SeguimientoRegistros::COMPLETADA);
$f = $fila('listo');
$verifica('6. Captura al 100 % sin enviar: avance 100, clasificación listo_para_envio, envío pendiente', $f['avance'] === 100 && $f['clasificacion'] === 'listo_para_envio' && $f['etapas']['envio'] === SeguimientoRegistros::PENDIENTE, "{$f['completadas']}/{$f['total']} {$f['clasificacion']}");
$f = $fila('ref_pendiente');
$verifica('3. Refrendo con probatorio pendiente: «adicionales» no completada y avance < 100', $f['etapas']['adicionales'] !== SeguimientoRegistros::COMPLETADA && $f['avance'] < 100, "adicionales={$f['etapas']['adicionales']} {$f['avance']}%");
$f = $fila('contradiccion');
$verifica('8. Enviada con obligatorio ausente: el seguimiento tampoco da «adicionales» por completada', $f['etapas']['adicionales'] !== SeguimientoRegistros::COMPLETADA && $f['clasificacion'] === 'enviada', "adicionales={$f['etapas']['adicionales']}");
$f = $fila('pv_incompleta');
$verifica('1. Primera vez incompleta: borrador, formación en proceso', $f['clasificacion'] === 'borrador' && $f['etapas']['formacion'] === SeguimientoRegistros::EN_PROCESO && $f['avance'] < 100);
// Homologación: la carga documental del expediente coincide con las etapas documentales del seguimiento en TODOS los escenarios.
foreach ($S as $k => $id) {
    $r = $llamar($nac, "/coordinacion/solicitudes/$id")[1]; $fl = $fila($k);
    $expCompleta = str_contains($r->getContent(), 'data-carga-documental="completa"');
    $segCompleta = collect(['formacion', 'probatorios', 'adicionales'])->every(fn ($e) => in_array($fl['etapas'][$e], [SeguimientoRegistros::COMPLETADA, SeguimientoRegistros::NO_APLICA], true));
    $verifica("Homologación expediente = seguimiento ($k)", $expCompleta === $segCompleta, 'expediente='.($expCompleta ? 'completa' : 'incompleta').' seguimiento='.($segCompleta ? 'completa' : 'incompleta'));
}
$prueba('18. Detalle de seguimiento (enviada): 10 de 10, envío realizado, sin leyendas', $nac, '/coordinacion/seguimiento/'.$uid('ref_141_enviada'), [200], $contiene(
    ['Avance de captura', '100 %', 'Etapas de captura completadas', '10 de 10', 'Envío definitivo', 'Realizado', 'no forma parte del avance de captura'],
    ['solo lectura', 'no puede modificar', '100 % significa', 'no incluye el envío']));
$prueba('18b. Detalle de seguimiento (100 % sin enviar): envío pendiente y nota de captura', $nac, '/coordinacion/seguimiento/'.$uid('listo'), [200], $contiene(
    ['100 %', '7 de 7', 'Pendiente', 'no incluye el envío definitivo'], ['solo lectura']));
$prueba('18c. API de seguimiento responde', $nac, '/coordinacion/api/seguimiento', [200]);

echo "== EXP-15 · Acuse y permisos\n";
$sol = fn (string $k) => Cuenta::where('usua_nombre', "r02_$k@lab.invalid")->firstOrFail();
$esPdf = fn ($r) => [str_starts_with($r->getContent(), '%PDF-'), 'PDF'];
$prueba('13. Acuse desde coordinación (refrendo enviado)', $nac, $exp('ref_141_enviada').'/acuse', [200], $esPdf);
$prueba('13b. Acuse desde coordinación (primera vez enviada)', $nac, $exp('pv_enviada').'/acuse', [200], $esPdf);
$prueba('14. Acuse de solicitud sin enviar → 403', $nac, $exp('listo').'/acuse', [403]);
$prueba('14b. Acuse con solicitante → 403', $sol('ref_141_enviada'), $exp('ref_141_enviada').'/acuse', [403]);
$prueba('14c. Acuse con rol «coordinador» sin privilegios → 403', $coord, $exp('ref_141_enviada').'/acuse', [403]);
$prueba('14d. Acuse sin sesión → redirección', null, $exp('ref_141_enviada').'/acuse', [302]);
$prueba('12. Expediente con solicitante → 403', $sol('ref_141_enviada'), $exp('ref_141_enviada'), [403]);
$prueba('11. Expediente autorizado (superusuario)', $nac, $exp('ref_141_enviada'), [200]);
$prueba('16. Acuse del propio solicitante (módulo de solicitantes, sin cambios)', $sol('ref_141_enviada'), '/registro/acuse/'.$S['ref_141_enviada'], [200], $esPdf);
$prueba('16b. Acuse del solicitante: solicitud ajena → 404', $sol('pv_enviada'), '/registro/acuse/'.$S['ref_141_enviada'], [404]);
$prueba('16c. Acuse del solicitante sin enviar → 404', $sol('listo'), '/registro/acuse/'.$S['listo'], [404]);

echo "== 15. Regresión del módulo de solicitantes (pantallas, sin errores 5xx)\n";
foreach (['/panel', '/mis-datos', '/registro/certificacion', '/registro/formacion-academica', '/registro/documentos-probatorios', '/registro/refrendo'] as $ruta) {
    $prueba("GET $ruta (solicitante)", $sol('ref_141_enviada'), $ruta, [200, 302, 403]);
}
echo "== Documentos: ver archivo de coordinación\n";
$prueba('Ver documento cargado (visor)', $nac, $exp('ref_141_enviada').'/documentos/constancia_articulo_14_archivo', [200]);
$prueba('Ver documento no disponible → 404', $nac, $exp('no_disponible').'/documentos/constancia_antiguedad_archivo', [404]);
$prueba('Ver documento de solicitud sin enviar → 403', $nac, $exp('listo').'/documentos/constancia_antiguedad_archivo', [403]);

echo "\nRESUMEN R02: ".($fallos === 0 ? 'TODAS LAS PRUEBAS PASARON' : "$fallos FALLA(S)")."\n";
exit($fallos === 0 ? 0 : 1);
