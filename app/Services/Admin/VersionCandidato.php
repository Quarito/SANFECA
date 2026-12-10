<?php

namespace App\Services\Admin;

/**
 * IDENTIFICACIÓN VERIFICABLE del candidato instalado (Fase 17.2, cierre definitivo).
 *
 * `VERSION_CANDIDATO.json` (manifiesto v2) lo genera el EMPAQUETADO (scripts/operacion/paquete/generar_version.php, sin Laravel, o `anfeca:version --generar`) e IDENTIFICA el código
 * efectivamente empaquetado: versión, commit de origen, huella SHA-256 del conjunto y huella de CADA archivo (app, config —incluida la llave pública institucional—, routes,
 * resources, lang, bootstrap/app.php, composer/package y los recursos compilados public/build). Sin secretos. El modelo físico SQL de
 * referencia NO forma parte de la huella: se identifica aparte por su SHA-256 (`referencia_esquema`).
 *
 * `corresponde_exactamente_al_commit`: true SOLO si el paquete salió directamente de `git archive` de ese commit; false si el empaquetado declaró ajustes; null si no puede
 * demostrarse. Nunca se afirma la correspondencia exacta con un commit cuando hay ajustes o no se puede demostrar.
 *
 * AJUSTES INSTITUCIONALES posteriores (p. ej. una recompilación o un parche local): se declaran con `anfeca:version --declarar-ajustes --motivo=…`, que escribe
 * `VERSION_AJUSTES.json` con la huella actual de cada archivo que difiere del manifiesto. El diagnóstico distingue:
 *   identificada            código idéntico al empaquetado;
 *   identificada_con_ajustes diferencias TODAS declaradas (con su huella) → se informan, nunca se presenta como idéntico al commit;
 *   modificada              hay diferencias no declaradas (se listan los archivos);
 *   no_identificable        falta el manifiesto, es ilegible o no tiene huella (nunca se muestra como favorable).
 */
final class VersionCandidato
{
    public const ARCHIVO = 'VERSION_CANDIDATO.json';

    public const AJUSTES = 'VERSION_AJUSTES.json';

    public const RAICES = ['app', 'config', 'routes', 'resources', 'lang', 'bootstrap/app.php', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'public/build'];

    /** @return array{huella: string, archivos: int, mapa: array<string,string>} huella del código bajo $base (puro: no depende de Laravel) */
    public static function huellaDe(string $base): array
    {
        $base = rtrim($base, '/');
        $lineas = [];
        foreach (self::RAICES as $raiz) {
            $ruta = $base.'/'.$raiz;
            $archivos = [];
            if (is_file($ruta)) {
                $archivos[] = $ruta;
            } elseif (is_dir($ruta)) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($ruta, \FilesystemIterator::SKIP_DOTS)) as $f) {
                    if ($f->isFile()) {
                        $archivos[] = $f->getPathname();
                    }
                }
            }
            foreach ($archivos as $a) {
                $rel = ltrim(substr($a, strlen($base)), '/');
                // La llave PÚBLICA institucional (config/institucional/*.pem) la coloca la institución en el servidor: se identifica aparte (anfeca:admin-estado imprime su huella) y no entra en la del código.
                if (!preg_match('~\.(log|bak|dump|swp)$|(^|/)\.|/node_modules/|^config/institucional/[^/]+\.pem$~', $rel)) {
                    $lineas[$rel] = hash_file('sha256', $a);
                }
            }
        }
        ksort($lineas);

        return ['huella' => hash('sha256', implode("\n", array_map(fn ($k, $v) => "$k $v", array_keys($lineas), $lineas))), 'archivos' => count($lineas), 'mapa' => $lineas];
    }

    /** @return array{huella: string, archivos: int, mapa: array<string,string>} */
    public static function huellaActual(): array
    {
        return self::huellaDe(base_path());
    }

    /**
     * Construye el manifiesto v2 del código bajo $base (puro: lo usa el empaquetado sin Laravel y `anfeca:version --generar`).
     *
     * @param string $origen 'git-archive' (el árbol salió directamente de `git archive` del commit) | 'directorio' (origen no demostrable)
     * @param list<string> $ajustes modificaciones institucionales aplicadas al paquete respecto del commit (si hay, la correspondencia exacta es false)
     *
     * @return array<string,mixed>
     */
    public static function manifiesto(string $base, string $numero, string $commit, string $origen, array $ajustes = [], ?string $esquemaSha256 = null, ?string $rama = null): array
    {
        $h = self::huellaDe($base);

        return ['esquema_manifiesto' => 2, 'producto' => 'ANFECA', 'version' => $numero, 'commit' => $commit, 'rama' => $rama, 'origen_del_arbol' => $origen,
            'corresponde_exactamente_al_commit' => $ajustes !== [] ? false : ($origen === 'git-archive' ? true : null),
            'modificaciones_institucionales' => array_values($ajustes), 'huella_codigo' => $h['huella'], 'archivos' => $h['archivos'], 'huellas_archivos' => $h['mapa'],
            'alcance_correspondencia' => 'Archivos versionados en Git. Los recursos de public/build son COMPILADOS a partir de las fuentes de ese commit (no están versionados): se identifican por su huella, no por el commit.',
            'recursos_compilados' => is_dir(rtrim($base, '/').'/public/build') ? ['public/build' => 'compilado con Vite desde las fuentes del commit'] : [],
            'referencia_catalogos' => ['archivo' => self::REFERENCIA_CATALOGOS, 'sha256_empaquetada' => self::huellaReferenciaCatalogos($base), 'nota' => 'Fuera de la huella del código: la institución puede integrar su referencia consolidada; la actualización NO debe sustituirla (ver docs/fase17_2/22_…).'],
            'raices_huella' => self::RAICES, 'referencia_esquema' => $esquemaSha256 !== null ? ['archivo' => 'database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql', 'sha256' => $esquemaSha256] : null,
            'generado' => gmdate('c')];
    }

    /** Referencia institucional de catálogos (la sustituye/integra la institución: p. ej. la consolidada de 8097). Se identifica APARTE por su SHA-256; no entra en la huella del código. */
    public const REFERENCIA_CATALOGOS = 'database/referencia_institucional/catalogos_referencia.json';

    public static function huellaReferenciaCatalogos(?string $base = null): ?string
    {
        $r = rtrim($base ?? base_path(), '/').'/'.self::REFERENCIA_CATALOGOS;

        return is_file($r) ? hash_file('sha256', $r) : null;
    }

    /** SHA-256 del modelo físico de referencia instalado (config esquema_referencia), o null si no está. */
    public static function huellaReferenciaEsquema(): ?string
    {
        $r = (string) config('anfeca_8088.esquema_referencia');

        return $r !== '' && is_file($r) ? hash_file('sha256', $r) : null;
    }

    /**
     * @return array{estado: string, version: ?string, commit: ?string, detalle: string, corresponde_exactamente_al_commit: ?bool, ajustes: list<string>, cambios: array<string,list<string>>, referencia_esquema: array<string,mixed>, referencia_catalogos: array<string,mixed>}
     */
    public static function estado(): array
    {
        $vacio = ['version' => null, 'commit' => null, 'corresponde_exactamente_al_commit' => null, 'ajustes' => [], 'cambios' => [], 'referencia_esquema' => [], 'referencia_catalogos' => []];
        $ruta = base_path(self::ARCHIVO);
        if (!is_file($ruta)) {
            return ['estado' => 'no_identificable', 'detalle' => 'Falta '.self::ARCHIVO.': no se puede demostrar qué versión está instalada. Lo genera el empaquetado (scripts/operacion/paquete/generar_version.php).'] + $vacio;
        }
        $d = json_decode((string) @file_get_contents($ruta), true);
        if (!is_array($d)) {
            return ['estado' => 'no_identificable', 'detalle' => self::ARCHIVO.' es ilegible (no es JSON válido).'] + $vacio;
        }
        if (!isset($d['version'], $d['commit'], $d['huella_codigo'])) {
            return ['estado' => 'no_identificable', 'detalle' => self::ARCHIVO.' no contiene la huella del código (huella_codigo): fue generado por un empaquetado que no la calcula; no demuestra el contenido instalado.'] + array_merge($vacio, ['version' => (string) ($d['version'] ?? ''), 'commit' => (string) ($d['commit'] ?? '')]);
        }
        $base = ['version' => (string) $d['version'], 'commit' => (string) $d['commit'], 'corresponde_exactamente_al_commit' => array_key_exists('corresponde_exactamente_al_commit', $d) ? ($d['corresponde_exactamente_al_commit'] === null ? null : (bool) $d['corresponde_exactamente_al_commit']) : null,
            'ajustes' => array_values(array_map('strval', (array) ($d['modificaciones_institucionales'] ?? []))), 'cambios' => [],
            'referencia_esquema' => self::estadoReferenciaEsquema($d['referencia_esquema'] ?? null),
            'referencia_catalogos' => ['empaquetada' => $d['referencia_catalogos']['sha256_empaquetada'] ?? null, 'instalada' => self::huellaReferenciaCatalogos(), 'es_la_empaquetada' => isset($d['referencia_catalogos']['sha256_empaquetada']) && self::huellaReferenciaCatalogos() !== null ? hash_equals((string) $d['referencia_catalogos']['sha256_empaquetada'], (string) self::huellaReferenciaCatalogos()) : null]];
        $h = self::huellaActual();
        if (hash_equals((string) $d['huella_codigo'], $h['huella'])) {
            $exacto = $base['corresponde_exactamente_al_commit'] === true;

            return ['estado' => 'identificada', 'detalle' => "Código idéntico al empaquetado ({$h['archivos']} archivos). ".($exacto ? 'Los archivos versionados salieron directamente del commit indicado (public/build es compilado desde sus fuentes y se identifica por su huella).' : 'No se afirma correspondencia exacta con el commit'.($base['ajustes'] !== [] ? ': el empaquetado declaró modificaciones institucionales ('.implode('; ', $base['ajustes']).').' : ' (no demostrable).'))] + $base;
        }
        // Diferencias archivo por archivo (si el manifiesto trae el mapa de huellas)
        $mapa = is_array($d['huellas_archivos'] ?? null) ? $d['huellas_archivos'] : null;
        $cambios = ['modificados' => [], 'agregados' => [], 'faltantes' => []];
        if ($mapa !== null) {
            foreach ($h['mapa'] as $k => $v) {
                if (!isset($mapa[$k])) {
                    $cambios['agregados'][] = $k;
                } elseif ($mapa[$k] !== $v) {
                    $cambios['modificados'][] = $k;
                }
            }
            $cambios['faltantes'] = array_values(array_diff(array_keys($mapa), array_keys($h['mapa'])));
        }
        $base['cambios'] = $cambios;
        $declarados = self::ajustesDeclarados();
        $noDeclarados = [];
        foreach (array_merge($cambios['modificados'], $cambios['agregados']) as $k) {
            if (($declarados[$k] ?? null) !== ($h['mapa'][$k] ?? '')) {
                $noDeclarados[] = $k;
            }
        }
        foreach ($cambios['faltantes'] as $k) {
            if (($declarados[$k] ?? null) !== 'AUSENTE') {
                $noDeclarados[] = $k;
            }
        }
        $total = count($cambios['modificados']) + count($cambios['agregados']) + count($cambios['faltantes']);
        if ($mapa !== null && $total > 0 && $noDeclarados === []) {
            return ['estado' => 'identificada_con_ajustes', 'detalle' => "El código instalado difiere del paquete en {$total} archivo(s), TODOS declarados como ajustes institucionales (".self::AJUSTES.'). No corresponde exactamente al commit; se informan los archivos.'] + $base;
        }
        $lista = $mapa === null ? 'el manifiesto no trae huellas por archivo' : count($noDeclarados).' archivo(s) sin declarar: '.implode(', ', array_slice($noDeclarados, 0, 8)).(count($noDeclarados) > 8 ? '…' : '');

        return ['estado' => 'modificada', 'detalle' => 'La huella del código instalado NO coincide con la del paquete ('.$lista.'). Si son ajustes institucionales legítimos, decláreles con «anfeca:version --declarar-ajustes --motivo=…».'] + $base;
    }

    /** @return array<string,string> archivo => huella declarada (o 'AUSENTE') */
    public static function ajustesDeclarados(): array
    {
        $r = base_path(self::AJUSTES);
        $d = is_file($r) ? json_decode((string) @file_get_contents($r), true) : null;
        $out = [];
        foreach ((array) ($d['archivos'] ?? []) as $a) {
            if (isset($a['archivo'], $a['sha256'])) {
                $out[(string) $a['archivo']] = (string) $a['sha256'];
            }
        }

        return $out;
    }

    /** @return array<string,mixed> */
    private static function estadoReferenciaEsquema(mixed $declarada): array
    {
        $actual = self::huellaReferenciaEsquema();
        $esperada = is_array($declarada) ? ($declarada['sha256'] ?? null) : null;

        return ['esperada' => $esperada, 'instalada' => $actual, 'coincide' => $esperada !== null && $actual !== null ? hash_equals((string) $esperada, $actual) : null];
    }
}
