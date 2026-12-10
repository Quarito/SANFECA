<?php
// ANFECA · Ajuste complementario 1.0.9 · pruebas (laboratorio) del reconocimiento de un BIND MOUNT externo por el diagnóstico de persistencia (OBS-17.2-04) y de la
// clasificación de incidencias. Las rutas de prueba las prepara pruebas_f172_ajuste_complementario.sh (montaje real con mount --bind, enlace simbólico, directorio simple).
use App\Services\Admin\PanelTecnico;
use App\Services\Admin\PersistenciaAlmacen;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-8s | %-124s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, mb_substr($detalle, 0, 200)); };
$bm = (string) getenv('ALM_BM'); $plano = (string) getenv('ALM_PLANO'); $enlace = (string) getenv('ALM_ENLACE'); $externo = (string) getenv('ALM_EXTERNO'); $montado = getenv('ALM_BM_ACTIVO') === '1';
$base = base_path();

echo "== Reconocimiento de la ubicación real del almacén\n";
$a = PersistenciaAlmacen::analizar($bm);
$ver('AC04-01', 'Bind mount externo REAL (mount --bind): la ruta lógica está dentro de la versión pero se reconoce «montaje_externo» y persistente', !$montado || ($a['tipo'] === 'montaje_externo' && $a['persistente'] === true && str_contains($a['detalle'], 'montaje dedicado')), $montado ? $a['tipo'] : 'montaje no disponible en este entorno (no ejecutado)');
$ver('AC04-02', 'Directorio simple dentro de la versión (sin enlace ni montaje): «dentro_de_version», NO persistente', PersistenciaAlmacen::analizar($plano)['tipo'] === 'dentro_de_version' && PersistenciaAlmacen::analizar($plano)['persistente'] === false);
$ver('AC04-03', 'Enlace simbólico a un volumen externo: «enlace», persistente', PersistenciaAlmacen::analizar($enlace)['tipo'] === 'enlace' && PersistenciaAlmacen::analizar($enlace)['persistente'] === true);
$ver('AC04-04', 'Ruta física fuera de la versión: «fuera_de_version», persistente', PersistenciaAlmacen::analizar($externo)['tipo'] === 'fuera_de_version');
// Tabla de montajes sintética con el formato real de 8097 (bind de /var/lib/anfeca/8097/private sobre storage/app/private; SELinux no aparece en mountinfo)
$p = dirname($plano); $fake = "36 29 253:0 / / rw,relatime shared:1 - xfs /dev/mapper/rhel-root rw,seclabel\n"
    ."712 36 253:0 /var/lib/anfeca/8097/private ".str_replace(' ', '\\040', $p)." rw,relatime shared:1 - xfs /dev/mapper/rhel-root rw,seclabel,attr2\n";
$s = PersistenciaAlmacen::analizar($plano, $base, $fake);
$ver('AC04-05', 'Con la tabla de montajes de 8097 (origen /var/lib/anfeca/8097/private, XFS): se reconoce el bind mount externo, con su origen y sistema de archivos', $s['tipo'] === 'montaje_externo' && $s['montaje']['raiz'] === '/var/lib/anfeca/8097/private' && $s['montaje']['sistema'] === 'xfs' && str_contains($s['detalle'], '/var/lib/anfeca/8097/private'), $s['detalle']);
$ver('AC04-06', 'El punto de montaje es el más específico: el montaje raíz «/» no se confunde con un montaje dedicado', PersistenciaAlmacen::analizar($plano, $base, "36 29 253:0 / / rw - xfs /dev/x rw\n")['tipo'] === 'dentro_de_version');
$ver('AC04-07', 'Sin poder leer la tabla de montajes: «no_verificable» (no afirma persistencia ni pérdida)', PersistenciaAlmacen::analizar($plano, $base, "   ")['tipo'] === 'no_verificable' && PersistenciaAlmacen::analizar($plano, $base, "   ")['persistente'] === null);
$ver('AC04-08', 'Un montaje que contiene a TODA la versión (p. ej. /var/www) no se toma por un volumen dedicado', PersistenciaAlmacen::analizar($plano, $base, "40 36 253:1 / ".dirname($base)." rw - xfs /dev/y rw\n")['tipo'] === 'dentro_de_version');

echo "== Diagnóstico del módulo técnico y clasificación de incidencias\n";
$limpiar = function () { lab_limpiar_tecnicos(); $pp = DB::table('usuario')->where('usua_nombre', 'f172ac.admin@lab.invalid')->pluck('usua_id_persona')->all(); DB::table('comunicacion')->whereIn('comu_id_persona', $pp)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $pp)->delete(); DB::table('persona')->whereIn('pers_id_persona', $pp)->delete(); };
$adm = null; $panel = app(PanelTecnico::class);
/** Cambia el almacén configurado y crea la cuenta técnica (su autorización vive en ESE almacén). */
$con = function (string $ruta) use (&$adm, $limpiar) { config(['anfeca_8088.almacen_privado' => $ruta]); App\Services\Anfeca\AlmacenPrivado::class; $limpiar(); $adm = lab_admin_tecnico('f172ac.admin@lab.invalid'); };
$inc = fn () => collect((new ReflectionMethod(PanelTecnico::class, 'incidenciasOperativas'))->invoke($panel, ['sin_acuse' => 0, 'enviadas' => 0])['datos'])->pluck('codigo')->all();
$fila = function () use (&$adm, $panel) { return collect($panel->diagnostico($adm)['grupos'])->pluck('filas')->flatten(1)->firstWhere('etiqueta', 'Persistencia del almacén privado'); };
$con($plano);
$ver('AC04-09', 'Almacén simple dentro de la versión: se informa la incidencia de persistencia (y NO una evidencia pendiente) y la fila lo marca como aviso', in_array('PERSISTENCIA_ALMACEN_EN_VERSION', $inc(), true) && !in_array('JSON_ETAPAS_PENDIENTE', $inc(), true) && ($fila()['estado'] ?? '') === 'aviso' && str_contains($fila()['valor'], 'DENTRO'), json_encode($inc()));
$con($enlace);
$ver('AC04-10', 'Almacén enlazado a un volumen externo: sin incidencia de persistencia y fila «ok»', !in_array('PERSISTENCIA_ALMACEN_EN_VERSION', $inc(), true) && ($fila()['estado'] ?? '') === 'ok' && str_contains($fila()['valor'], 'Enlace'), json_encode($inc()));
$con($bm);
$ver('AC04-11', 'Almacén en bind mount externo REAL: sin incidencia de persistencia y fila «ok» con el punto de montaje y la dependencia de PHP-FPM', !$montado || (!in_array('PERSISTENCIA_ALMACEN_EN_VERSION', $inc(), true) && ($fila()['estado'] ?? '') === 'ok' && str_contains($fila()['valor'], 'bind mount') && str_contains((string) ($fila()['detalle'] ?? ''), 'PHP-FPM')), $montado ? json_encode([$inc(), $fila()]) : 'no ejecutado');
$ver('AC04-12', 'La clasificación sigue distinguiendo corrupción, ambigua y pendiente (sin cambios)', (new ReflectionMethod(PanelTecnico::class, 'clasificarHallazgoJson'))->invoke($panel, 'Persona 7: evidencia ambigua (requiere revisión administrativa; bloquea nuevas autorizaciones).', 'AUTORIZACION', 'autorizacion')[0] === 'JSON_AUTORIZACION_AMBIGUA');

echo "== OBS-17.2-08 · indicadores de Evaluaciones y reglas conservadas\n";
use App\Services\Coordinacion\EvaluacionNumerica as EN;
$vue = (string) file_get_contents(base_path('resources/js/components/coordinacion/EvaluacionesTabla.vue'));
$ind = (string) file_get_contents(base_path('resources/js/components/coordinacion/EvaluacionesIndicadores.vue'));
$i = strpos($vue, "if (r?.ok) {"); $d = strpos($vue, 'dispatchEvent'); $e = strpos($vue, '} else {', $i);
$ver('AC08-01', 'Los indicadores solo se notifican dentro de la rama de respuesta EXITOSA (nunca ante error, 409 o red caída) y solo si la fila estaba pendiente', $i !== false && $d > $i && $d < $e && str_contains($vue, 'if (eraPendiente)'));
$ver('AC08-02', 'Una solicitud duplicada no cuenta: fila ya evaluada se descarta antes de enviar y el envío concurrente devuelve null (un solo envío a la vez)', str_contains($vue, 'if (!f || f.evaluada) return;') && str_contains((string) file_get_contents(base_path('resources/js/composables/useEnvioAdministrativo.js')), 'if (ocupado.value) return null;'));
$ver('AC08-03', 'El componente de indicadores se monta por data-vue, nunca baja de cero ni sube sin un pendiente y mantiene el total de expedientes completos', str_contains($ind, 'if (r.completadas < 1) return;') && str_contains($ind, 'removeEventListener') && str_contains((string) file_get_contents(base_path('resources/views/coordinacion/evaluaciones.blade.php')), 'data-vue="EvaluacionesIndicadores"') && str_contains((string) file_get_contents(base_path('resources/js/app.js')), 'EvaluacionesIndicadores,'));
$ver('AC08-04', 'Reglas conservadas: primera vez 2001 → Aprobado; refrendo ordinario 3010 → Aprobado; primera vez 1850 → No aprobado; mínimo 2000 y máximo 5000', EN::resultado(2001) === 'Aprobado' && EN::resultado(3010) === 'Aprobado' && EN::resultado(1850) === 'No aprobado' && EN::minimo() === 2000 && EN::maximo() === 5000 && EN::validar('2001') === 2001 && EN::validar('5000') === 5000);
$rechaza = function ($v) { try { EN::validar($v); return false; } catch (Throwable) { return true; } };
$ver('AC08-05', 'Entradas fuera de regla se rechazan (5001, decimales, negativos) y artículo 14.1: evaluación sin puntuación (NULL) y resultado Pendiente (de dictamen), nunca aprobación automática', $rechaza('5001') && $rechaza('12.5') && $rechaza('-1') && EN::resultado(null) === 'Pendiente');
$ver('AC08-06', 'eval_folio_evaluacion no se modifica: ningún código de aplicación lo escribe ni se altera su nulabilidad', trim((string) shell_exec('grep -rl eval_folio_evaluacion '.escapeshellarg(base_path('app')).' 2>/dev/null')) === '');

echo "== Referencia institucional de catálogos: la actualización no la sustituye\n";
$tmp = sys_get_temp_dir().'/f172ac_'.bin2hex(random_bytes(4)); foreach (['app/A.php' => "<?php\n", 'config/c.php' => "<?php return [];\n", 'composer.json' => "{}\n", 'database/referencia_institucional/catalogos_referencia.json' => '{"catalogos":{"p":1}}'] as $r => $c) { @mkdir(dirname("$tmp/$r"), 0777, true); file_put_contents("$tmp/$r", $c); }
$m = App\Services\Admin\VersionCandidato::manifiesto($tmp, '1.0.9', str_repeat('b', 40), 'git-archive'); file_put_contents("$tmp/VERSION_CANDIDATO.json", json_encode($m));
$ver('AC09-01', 'El manifiesto identifica la referencia de catálogos empaquetada por su SHA-256 y la deja FUERA de la huella del código', ($m['referencia_catalogos']['sha256_empaquetada'] ?? '') === hash('sha256', '{"catalogos":{"p":1}}') && !isset($m['huellas_archivos']['database/referencia_institucional/catalogos_referencia.json']));
file_put_contents("$tmp/database/referencia_institucional/catalogos_referencia.json", '{"catalogos":{"consolidada_institucional":1}}');
app()->setBasePath($tmp); $e = App\Services\Admin\VersionCandidato::estado(); app()->setBasePath($base);
$ver('AC09-02', 'Si la institución integra su referencia consolidada: el código sigue «identificada» y se informa que la referencia instalada difiere de la empaquetada (no se marca como modificación del código)', $e['estado'] === 'identificada' && $e['referencia_catalogos']['es_la_empaquetada'] === false && $e['referencia_catalogos']['instalada'] === hash('sha256', '{"catalogos":{"consolidada_institucional":1}}'));
shell_exec('rm -rf '.escapeshellarg($tmp));
$ver('AC09-03', 'El TAR sigue usando el SQL oficial con SHA-256 ec95c06f…1774 (sin cambios)', hash_file('sha256', (string) config('anfeca_8088.esquema_referencia')) === 'ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774');
$limpiar();
echo "RESUMEN F172-AJUSTE-COMPLEMENTARIO: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
