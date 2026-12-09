<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * AUDITORÍA DE CATÁLOGOS (SOLO LECTURA; Fase 17.2 · AUD005-05). Reproducible e independiente: compara el contenido COMPLETO de los catálogos institucionales contra una
 * REFERENCIA con procedencia (database/referencia_institucional/catalogos_referencia.json), nunca contra config/anfeca_8088.php. No inserta, no modifica ni elimina.
 *
 * Clasificación de cada fila: AUTORIZADO · HISTORICO · INCORPORADO_POR_DESARROLLO · DUPLICADO · NO_CLASIFICABLE; y de la referencia: FALTANTE · DIFERENCIA_DE_ID ·
 * DIFERENCIA_DE_CONTENIDO. Cada fila informa sus dependencias (llaves foráneas que la referencian). Una tabla SIN referencia institucional disponible es NO VERIFICABLE (no se
 * aprueba automáticamente). Cobertura: las 14 tablas de catálogo + ROL_PRIVILEGIO.
 *
 * Opciones: --exportar=archivo (huellas y contenido completo, p. ej. ANTES de instalar; no sobrescribe) · --comparar=archivo (compara fila por fila con una exportación previa:
 * cualquier alta, baja o cambio es hallazgo) · --json.
 * Códigos de salida: 0 = verificable y sin hallazgos · 1 = HALLAZGOS (faltantes, duplicados, no clasificables, incorporados/históricos fuera de lo autorizado o cambios frente a la
 * exportación previa) · 2 = sin conexión · 3 = referencia ilegible · 4 = sin hallazgos pero con tablas NO VERIFICABLES (referencia institucional pendiente).
 */
class AuditarCatalogosAnfeca extends Command
{
    protected $signature = 'anfeca:auditar-catalogos {--json : Salida JSON} {--referencia= : Ruta de la referencia JSON} {--exportar= : Escribe el contenido y las huellas (no sobrescribe)} {--comparar= : Compara con una exportación previa}';

    protected $description = 'Audita (solo lectura) el contenido completo de los catálogos frente a la referencia institucional; NO VERIFICABLE si no hay referencia.';

    /** tabla => [clave primaria, columna de descripción] */
    private const TABLAS = [
        'rol' => ['rol_id_rol', 'rol_nombre'], 'privilegio' => ['priv_id_privilegio', 'priv_nombre'], 'rol_privilegio' => ['ropr_id_rol_privilegio', null],
        'organismo_accede_certificacion' => ['orac_id_organismo_accede_certificacion', 'orac_siglas'], 'c_estado_solicitud' => ['ceso_id_c_estado_solicitud', 'ceso_estado_solicitud'],
        'documento' => ['docu_id_documento', 'docu_descripcion'], 'estado_documento' => ['esdo_id_estado_documento', 'esdo_estado_documento'],
        'nivel_profesional' => ['nipr_id_nivel_profesional', 'nipr_nivel_profesional'], 'area_certificacion' => ['area_id_area_certificacion', 'area_descripcion'],
        'articulo_subindice' => ['arce_id_articulo', 'arce_subindice'], 'tipo_convocatoria' => ['tico_id_tipo_convocatoria', 'tico_siglas'],
        'tipo_comunicacion' => ['tico_id_tipo_comunicacion', 'tico_tipo_comunicacion'], 'tipo_dictamen' => ['tidi_id_tipo_dictamen', 'tidi_descripcion'],
        'tipo_personal_academico' => ['tipa_id_tipo_personal_academico', 'tipa_descripcion'],
        'convocatoria' => ['conv_id_convocatoria', 'conv_nombre'],
    ];

    public function handle(): int
    {
        try {
            DB::selectOne('select 1');
        } catch (\Throwable $e) {
            $this->error('Sin conexión con PostgreSQL: '.$e->getMessage());

            return 2;
        }
        $ruta = (string) ($this->option('referencia') ?: database_path('referencia_institucional/catalogos_referencia.json'));
        $ref = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
        if (!is_array($ref) || !is_array($ref['catalogos'] ?? null)) {
            $this->error("Referencia institucional ilegible o ausente: {$ruta}.");

            return 3;
        }
        $informe = ['referencia' => ['archivo' => basename($ruta), 'sha256' => hash_file('sha256', $ruta)], 'tablas' => []];
        $snapshot = [];
        foreach (self::TABLAS as $tabla => [$pk, $desc]) {
            $filas = DB::table($tabla)->orderBy($pk)->get()->map(fn ($f) => (array) $f)->all();
            $snapshot[$tabla] = ['filas' => $filas, 'sha256' => hash('sha256', json_encode($filas, JSON_UNESCAPED_UNICODE))];
            $informe['tablas'][$tabla] = $this->auditarTabla($tabla, $pk, $desc, $filas, $ref['catalogos'][$tabla] ?? ['estado' => 'NO_DISPONIBLE'], $snapshot[$tabla]['sha256']);
        }
        if ($archivo = (string) $this->option('exportar')) {
            if (file_exists($archivo)) {
                $this->error("No se sobrescribe: {$archivo}.");

                return 1;
            }
            file_put_contents($archivo, json_encode(['momento' => now()->toIso8601String(), 'base' => DB::selectOne('select current_database() as b')->b, 'tablas' => $snapshot], JSON_UNESCAPED_UNICODE));
            @chmod($archivo, 0600);
        }
        $cambios = [];
        if ($prev = (string) $this->option('comparar')) {
            $antes = is_file($prev) ? json_decode((string) file_get_contents($prev), true) : null;
            if (!is_array($antes['tablas'] ?? null)) {
                $this->error("Exportación previa ilegible: {$prev}.");

                return 3;
            }
            foreach (self::TABLAS as $tabla => [$pk]) {
                $cambios[$tabla] = $this->comparar($pk, $antes['tablas'][$tabla]['filas'] ?? [], $snapshot[$tabla]['filas']);
            }
            $informe['cambios_frente_a_exportacion_previa'] = array_filter($cambios);
        }
        $hallazgos = collect($informe['tablas'])->sum(fn ($t) => count($t['hallazgos'])) + collect($cambios)->sum(fn ($c) => count($c));
        $noVerificables = array_keys(array_filter($informe['tablas'], fn ($t) => $t['resultado'] === 'NO_VERIFICABLE'));
        $pendientesAprobacion = array_keys(array_filter($informe['tablas'], fn ($t) => $t['resultado'] === 'REFERENCIA_HISTORICA_COINCIDE'));
        $informe['resumen'] = ['hallazgos' => $hallazgos, 'no_verificables' => $noVerificables, 'coincidencia_historica_pendiente_de_aprobacion' => $pendientesAprobacion, 'solo_lectura' => true,
            'resultado' => $hallazgos > 0 ? 'HALLAZGOS' : ($noVerificables !== [] ? 'NO_VERIFICABLE' : ($pendientesAprobacion !== [] ? 'PENDIENTE_DE_APROBACION' : 'VERIFICADO'))];
        $this->option('json') ? $this->line(json_encode($informe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) : $this->imprimir($informe);

        return $hallazgos > 0 ? 1 : (($noVerificables !== [] || $pendientesAprobacion !== []) ? 4 : 0);
    }

    private function auditarTabla(string $tabla, string $pk, ?string $desc, array $filas, array $ref, string $huella): array
    {
        $r = ['filas' => count($filas), 'sha256' => $huella, 'estado_referencia' => $ref['estado'] ?? 'NO_DISPONIBLE', 'clasificacion' => [], 'hallazgos' => [], 'dependencias' => []];
        if (($ref['estado'] ?? '') === 'REFERENCIA_HISTORICA') {
            return $this->auditarHistorica($tabla, $pk, $desc, $filas, $ref, $r);
        }
        $campos = $ref['campos'] ?? [$pk, $desc];
        $clasificar = function (array $f, string $clase, ?string $detalle = null) use (&$r, $pk, $tabla) {
            $r['clasificacion'][$clase] = ($r['clasificacion'][$clase] ?? 0) + 1;
            $dep = $this->dependencias($tabla, $f[$pk] ?? null);
            if ($dep > 0) {
                $r['dependencias'][(string) $f[$pk]] = $dep;
            }
            if ($clase === 'PENDIENTE_DE_DEFINICION') {
                $r['pendientes_de_definicion'][] = ['id' => $f[$pk] ?? null, 'detalle' => $detalle, 'referencias_entrantes' => $dep];   // observado, ni autorizado ni retirado: se documenta; no es hallazgo ni se modifica
            } elseif ($clase === 'HISTORICO') {
                $r['historicos'][] = ['id' => $f[$pk] ?? null, 'detalle' => $detalle, 'referencias_entrantes' => $dep];   // conocido y conservado por sus referencias: informativo, no es hallazgo
            } elseif ($clase !== 'AUTORIZADO') {
                $r['hallazgos'][] = ['id' => $f[$pk] ?? null, 'clase' => $clase, 'detalle' => $detalle, 'referencias_entrantes' => $dep];
            }
        };
        // Duplicados por descripción normalizada (misma descripción en dos IDs)
        $vistos = [];
        $dup = [];
        if ($desc !== null) {
            foreach ($filas as $f) {
                $k = mb_strtolower(trim((string) $f[$desc]));
                if (isset($vistos[$k])) {
                    $dup[$f[$pk]] = $vistos[$k];
                } else {
                    $vistos[$k] = $f[$pk];
                }
            }
        }
        $dev = $ref['incorporado_por_desarrollo'] ?? [];
        $autorizadas = isset($ref['filas']) ? array_map(fn ($x) => array_combine($campos, $x), $ref['filas']) : [];
        $historicas = [];
        foreach (['historicas', 'historicas_alternas'] as $k) {
            foreach (($ref[$k] ?? []) as $x) {
                $historicas[] = array_combine($campos, $x);
            }
        }
        $encontradasAut = [];
        $encontradasAsig = [];
        foreach ($filas as $f) {
            $id = $f[$pk];
            $proy = array_intersect_key($f, array_flip($campos));
            if (isset($dup[$id])) {
                $clasificar($f, 'DUPLICADO', "misma descripción que el ID {$dup[$id]}");
                continue;
            }
            if ($tabla === 'rol_privilegio') {
                $rolNombre = (string) DB::table('rol')->where('rol_id_rol', $f['ropr_id_rol'])->value('rol_nombre');
                $privNombre = (string) DB::table('privilegio')->where('priv_id_privilegio', $f['ropr_id_privilegio'])->value('priv_nombre');
                $par = [$rolNombre, $privNombre];
                if (collect($ref['asignaciones_autorizadas'] ?? [])->contains(fn ($a) => $a == $par)) {
                    $encontradasAsig[] = implode(':', $par);
                    $clasificar($f, 'AUTORIZADO');
                    continue;
                }
                if (in_array($rolNombre, $ref['pendientes_de_definicion']['roles'] ?? [], true) || in_array($privNombre, $ref['pendientes_de_definicion']['privilegios'] ?? [], true)) {
                    $clasificar($f, 'PENDIENTE_DE_DEFINICION', "asignación «{$rolNombre}» → «{$privNombre}»: no confirmada por el responsable técnico; no se modifica ni se usa como regla de negocio");
                    continue;
                }
                $rolDev = in_array((string) DB::table('rol')->where('rol_id_rol', $f['ropr_id_rol'])->value('rol_nombre'), self::DEV_ROLES, true);
                $privDev = in_array((string) DB::table('privilegio')->where('priv_id_privilegio', $f['ropr_id_privilegio'])->value('priv_nombre'), self::DEV_PRIVILEGIOS, true);
                $clasificar($f, $rolDev || $privDev ? 'INCORPORADO_POR_DESARROLLO' : 'NO_CLASIFICABLE', 'asignación rol→privilegio sin referencia institucional');
                continue;
            }
            $coincide = collect($autorizadas)->first(fn ($a) => $a == $proy);
            if ($coincide !== null) {
                $encontradasAut[] = $id;
                $clasificar($f, 'AUTORIZADO');
                continue;
            }
            $mismoId = collect($autorizadas)->first(fn ($a) => (int) $a[$pk] === (int) $id);
            if ($mismoId !== null) {
                $clasificar($f, 'DIFERENCIA_DE_CONTENIDO', 'esperado: '.json_encode($mismoId, JSON_UNESCAPED_UNICODE));
                $encontradasAut[] = $id;
                continue;
            }
            $mismaDesc = $desc !== null ? collect($autorizadas)->first(fn ($a) => mb_strtolower((string) $a[$desc]) === mb_strtolower((string) $f[$desc])) : null;
            if ($mismaDesc !== null) {
                $clasificar($f, 'DIFERENCIA_DE_ID', 'la referencia lo registra con ID '.$mismaDesc[$pk]);
                continue;
            }
            if (collect($historicas)->contains(fn ($h) => $h == $proy)) {
                $clasificar($f, 'HISTORICO', 'valor histórico incorporado por el desarrollo (se conserva por sus referencias; no se escriben registros nuevos con él)');
                continue;
            }
            if ($desc !== null && in_array((string) $f[$desc], $ref['pendientes_de_definicion'][$desc] ?? [], true)) {
                $clasificar($f, 'PENDIENTE_DE_DEFINICION', 'valor observado en la base: NO figura como autorizado; pendiente de definición institucional (no se modifica ni se usa)');
                continue;
            }
            $conocido = $desc !== null && in_array((string) $f[$desc], $dev[$desc] ?? [], true);
            $clasificar($f, $conocido ? 'INCORPORADO_POR_DESARROLLO' : 'NO_CLASIFICABLE', $conocido ? 'valor creado por el desarrollo; no figura en la referencia institucional' : 'no figura en ninguna referencia');
        }
        foreach ($ref['asignaciones_autorizadas'] ?? [] as $par) {
            if (!in_array(implode(':', $par), $encontradasAsig, true)) {
                $r['hallazgos'][] = ['id' => implode(' → ', $par), 'clase' => 'FALTANTE', 'detalle' => 'asignación autorizada ausente (la aplicación NO la crea: denegación por defecto)', 'referencias_entrantes' => 0];
                $r['clasificacion']['FALTANTE'] = ($r['clasificacion']['FALTANTE'] ?? 0) + 1;
            }
        }
        if (($ref['completa'] ?? false) === true) {
            foreach ($autorizadas as $a) {
                if (!in_array($a[$pk], $encontradasAut, true) && !collect($filas)->contains(fn ($f) => (int) $f[$pk] === (int) $a[$pk])) {
                    $r['hallazgos'][] = ['id' => $a[$pk], 'clase' => 'FALTANTE', 'detalle' => json_encode($a, JSON_UNESCAPED_UNICODE), 'referencias_entrantes' => 0];
                    $r['clasificacion']['FALTANTE'] = ($r['clasificacion']['FALTANTE'] ?? 0) + 1;
                }
            }
        }
        $r['resultado'] = ($ref['estado'] ?? 'NO_DISPONIBLE') === 'NO_DISPONIBLE' && $filas !== [] && collect($r['clasificacion'])->except(['INCORPORADO_POR_DESARROLLO', 'NO_CLASIFICABLE', 'DUPLICADO'])->sum() === count($filas)
            ? 'NO_VERIFICABLE' : (($ref['estado'] ?? 'NO_DISPONIBLE') === 'NO_DISPONIBLE' ? ($r['hallazgos'] === [] ? 'NO_VERIFICABLE' : 'HALLAZGOS') : ($r['hallazgos'] === [] ? 'VERIFICADO' : 'HALLAZGOS'));
        if (($ref['estado'] ?? 'NO_DISPONIBLE') === 'NO_DISPONIBLE') {
            $r['nota'] = 'Referencia institucional no disponible: contenido NO VERIFICABLE'.(isset($ref['conteo_historico_29_11']) ? " (respaldo 29/11: {$ref['conteo_historico_29_11']} fila(s); actual: ".count($filas).')' : '').'.';
            // Sin referencia, cualquier fila en ROL/PRIVILEGIO/ROL_PRIVILEGIO creada por el desarrollo ya es hallazgo; el resto solo es no verificable.
            if ($r['hallazgos'] !== [] && !in_array($tabla, ['privilegio', 'rol_privilegio', 'rol'], true)) {
                $r['hallazgos'] = array_values(array_filter($r['hallazgos'], fn ($h) => in_array($h['clase'], ['DUPLICADO'], true)));
                $r['resultado'] = $r['hallazgos'] === [] ? 'NO_VERIFICABLE' : 'HALLAZGOS';
            }
        }

        return $r;
    }


    /**
     * REFERENCIA_HISTORICA (respaldo institucional verificado, p. ej. 29/11): se comparan TODOS los atributos declarados en `campos` (también catálogos legítimamente vacíos, `filas: []`).
     * La coincidencia es COINCIDENCIA_HISTORICA: informativa, NO es aprobación institucional definitiva (el resultado queda «REFERENCIA_HISTORICA_COINCIDE», pendiente de aprobación,
     * y el comando termina en 4, nunca en 0). Toda diferencia, faltante o fila fuera de la referencia sigue siendo hallazgo visible. Solo lectura.
     */
    private function auditarHistorica(string $tabla, string $pk, ?string $desc, array $filas, array $ref, array $r): array
    {
        $campos = array_values($ref['campos'] ?? []);
        $r['estado_referencia'] = 'REFERENCIA_HISTORICA';
        $r['aprobacion_institucional'] = false;
        $hallazgo = function (mixed $id, string $clase, string $detalle) use (&$r, $tabla) {
            $r['clasificacion'][$clase] = ($r['clasificacion'][$clase] ?? 0) + 1;
            $r['hallazgos'][] = ['id' => $id, 'clase' => $clase, 'detalle' => $detalle, 'referencias_entrantes' => $this->dependencias($tabla, is_numeric($id) ? $id : null)];
        };
        $existentes = $filas === [] ? [] : array_keys($filas[0]);
        $ausentes = array_values(array_diff($campos, $existentes));
        if ($campos === [] || ($filas !== [] && $ausentes !== [])) {
            $hallazgo('*', 'ATRIBUTO_INEXISTENTE', 'atributos declarados en la referencia que no existen en la tabla: '.implode(', ', $ausentes ?: ['(sin campos declarados)']));
        } elseif ($filas === [] && $campos !== []) {
            $columnas = collect(DB::select('select column_name from information_schema.columns where table_schema = ? and table_name = ?', ['public', $tabla]))->pluck('column_name')->all();
            if (array_diff($campos, $columnas) !== []) {
                $hallazgo('*', 'ATRIBUTO_INEXISTENTE', 'atributos declarados en la referencia que no existen en la tabla: '.implode(', ', array_diff($campos, $columnas)));
            }
        }
        $esperadas = [];
        foreach ($ref['filas'] ?? [] as $x) {
            $fila = array_is_list($x) ? array_combine($campos, $x) : $x;
            $esperadas[(string) $fila[$pk]] = $fila;
        }
        $dev = $ref['incorporado_por_desarrollo'] ?? [];
        $vistas = [];
        foreach ($filas as $f) {
            $id = (string) $f[$pk];
            $vistas[$id] = true;
            if (!isset($esperadas[$id])) {
                $conocido = $desc !== null && in_array((string) ($f[$desc] ?? ''), $dev[$desc] ?? [], true);
                $hallazgo($f[$pk], $conocido ? 'INCORPORADO_POR_DESARROLLO' : 'NO_CLASIFICABLE', 'fila fuera de la referencia histórica');
                continue;
            }
            $dif = [];
            foreach ($campos as $c) {
                if ($this->normalizar($f[$c] ?? null) !== $this->normalizar($esperadas[$id][$c] ?? null)) {
                    $dif[] = $c;
                }
            }
            if ($dif === []) {
                $r['clasificacion']['COINCIDENCIA_HISTORICA'] = ($r['clasificacion']['COINCIDENCIA_HISTORICA'] ?? 0) + 1;
            } else {
                $hallazgo($f[$pk], 'DIFERENCIA_DE_CONTENIDO', 'atributos distintos de la referencia histórica: '.implode(', ', $dif));
            }
        }
        foreach ($esperadas as $id => $fila) {
            if (!isset($vistas[$id])) {
                $hallazgo($id, 'FALTANTE', 'fila de la referencia histórica ausente en la base: '.json_encode($fila, JSON_UNESCAPED_UNICODE));
            }
        }
        $r['coincidencias_historicas'] = $r['clasificacion']['COINCIDENCIA_HISTORICA'] ?? 0;
        $r['resultado'] = $r['hallazgos'] === [] ? 'REFERENCIA_HISTORICA_COINCIDE' : 'HALLAZGOS';
        $r['nota'] = 'Referencia HISTÓRICA'.(isset($ref['fuente']) ? " ({$ref['fuente']})" : '').': la coincidencia ('.count($filas).' fila(s)'.($filas === [] ? ', catálogo vacío legítimo' : '').') NO constituye aprobación institucional definitiva.';

        return $r;
    }

    /** Valor comparable: booleanos, numéricos, dinero (sin $ ni comas), fechas y texto recortado. */
    private function normalizar(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        $t = trim((string) $v);
        if (in_array(strtolower($t), ['t', 'true'], true)) {
            return 'true';
        }
        if (in_array(strtolower($t), ['f', 'false'], true)) {
            return 'false';
        }
        $n = str_replace([',', '$'], '', $t);
        if ($n !== '' && is_numeric($n)) {
            return rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
        }

        return $t;
    }

    /** Roles cuyas ASIGNACIONES a privilegios no están autorizadas (el rol admin SÍ está autorizado como rol; sus asignaciones y privilegios no). */
    private const DEV_ROLES = ['admin', 'coordinador_zona_1', 'coordinador_zona_2', 'coordinador_zona_3', 'coordinador_zona_4', 'coordinador_zona_5', 'coordinador_zona_6', 'coordinador_zona_7'];

    private const DEV_PRIVILEGIOS = ['solicitar_certificacion', 'revisar_documentos', 'alcance_zona_1', 'alcance_zona_2',
        'alcance_zona_3', 'alcance_zona_4', 'alcance_zona_5', 'alcance_zona_6', 'alcance_zona_7'];

    /** Número de filas de otras tablas que referencian la fila (llaves foráneas reales de PostgreSQL). */
    private function dependencias(string $tabla, mixed $id): int
    {
        if ($id === null) {
            return 0;
        }
        $total = 0;
        foreach (DB::select("select cl.relname as origen, a.attname as columna from pg_constraint c join pg_class cl on cl.oid = c.conrelid join pg_class rf on rf.oid = c.confrelid
            join pg_attribute a on a.attrelid = c.conrelid and a.attnum = c.conkey[1] where c.contype = 'f' and rf.relname = ? and c.connamespace = 'public'::regnamespace", [$tabla]) as $fk) {
            $total += (int) DB::table($fk->origen)->where($fk->columna, $id)->count();
        }

        return $total;
    }

    private function comparar(string $pk, array $antes, array $despues): array
    {
        $a = collect($antes)->keyBy($pk);
        $d = collect($despues)->keyBy($pk);
        $c = [];
        foreach ($d->diffKeys($a) as $id => $f) {
            $c[] = ['id' => $id, 'cambio' => 'ALTA', 'fila' => $f];
        }
        foreach ($a->diffKeys($d) as $id => $f) {
            $c[] = ['id' => $id, 'cambio' => 'BAJA', 'fila' => $f];
        }
        foreach ($a->intersectByKeys($d) as $id => $f) {
            if ($f != $d[$id]) {
                $c[] = ['id' => $id, 'cambio' => 'MODIFICACION', 'antes' => $f, 'despues' => $d[$id]];
            }
        }

        return $c;
    }

    private function imprimir(array $i): void
    {
        $this->line("Auditoría de catálogos (SOLO LECTURA) · referencia {$i['referencia']['archivo']} (sha256 ".substr($i['referencia']['sha256'], 0, 12).'…)');
        foreach ($i['tablas'] as $t => $x) {
            $this->line(sprintf('%-34s %3d fila(s) · %-14s · %s', $t, $x['filas'], $x['resultado'], json_encode($x['clasificacion'], JSON_UNESCAPED_UNICODE)));
            foreach ($x['historicos'] ?? [] as $h) {
                $this->line("     · ID {$h['id']} HISTORICO (informativo; conservado) [referencias: {$h['referencias_entrantes']}]");
            }
            foreach ($x['pendientes_de_definicion'] ?? [] as $h) {
                $this->line("     · ID {$h['id']} PENDIENTE_DE_DEFINICION (informativo; ni autorizado ni retirado) — {$h['detalle']}");
            }
            foreach ($x['hallazgos'] as $h) {
                $this->line("     · ID {$h['id']} {$h['clase']}".($h['detalle'] ? " — {$h['detalle']}" : '').(($h['referencias_entrantes'] ?? 0) > 0 ? " [referencias: {$h['referencias_entrantes']}]" : ''));
            }
            if (isset($x['nota'])) {
                $this->line('     '.$x['nota']);
            }
        }
        foreach ($i['cambios_frente_a_exportacion_previa'] ?? [] as $t => $c) {
            $this->error("Cambios en {$t}: ".count($c).' ('.implode(', ', array_map(fn ($x) => $x['cambio'].' ID '.$x['id'], array_slice($c, 0, 8))).')');
        }
        $this->line('RESULTADO: '.$i['resumen']['resultado'].($i['resumen']['no_verificables'] ? ' · NO VERIFICABLES (referencia institucional pendiente): '.implode(', ', $i['resumen']['no_verificables']) : ''));
    }
}
