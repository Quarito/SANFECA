<?php

namespace App\Services\Admin;

/**
 * IDENTIFICACIÓN VERIFICABLE del candidato instalado (Fase 17.2). `VERSION_CANDIDATO.json` lo genera el EMPAQUETADO institucional (anfeca:version --generar) con la versión,
 * el commit de origen y una HUELLA SHA-256 de los archivos de código que viajan en el paquete (app, config —incluida la llave pública institucional—, routes, resources, lang,
 * bootstrap/app.php, database/referencia_institucional y database/sql). Sin secretos. El diagnóstico recalcula la huella de lo instalado y la compara: coincide = el código instalado
 * es el del paquete; difiere = fue modificado; no existe = versión NO IDENTIFICABLE (nunca se muestra como favorable).
 */
final class VersionCandidato
{
    public const ARCHIVO = 'VERSION_CANDIDATO.json';

    private const RAICES = ['app', 'config', 'routes', 'resources', 'lang', 'database/referencia_institucional', 'database/sql', 'bootstrap/app.php', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json'];

    /** @return array{huella: string, archivos: int} */
    public static function huellaActual(): array
    {
        $lineas = [];
        foreach (self::RAICES as $raiz) {
            $ruta = base_path($raiz);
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
                $rel = str_replace(base_path().'/', '', $a);
                if (!preg_match('~\.(log|bak|dump|swp)$|(^|/)\.|/node_modules/~', $rel)) {
                    $lineas[$rel] = hash_file('sha256', $a);
                }
            }
        }
        ksort($lineas);

        return ['huella' => hash('sha256', implode("\n", array_map(fn ($k, $v) => "$k $v", array_keys($lineas), $lineas))), 'archivos' => count($lineas)];
    }

    /** @return array{estado: string, version: ?string, commit: ?string, detalle: string} estado: identificada | modificada | no_identificable */
    public static function estado(): array
    {
        $ruta = base_path(self::ARCHIVO);
        $d = is_file($ruta) ? json_decode((string) @file_get_contents($ruta), true) : null;
        if (!is_array($d) || !isset($d['version'], $d['commit'], $d['huella_codigo'])) {
            return ['estado' => 'no_identificable', 'version' => null, 'commit' => null, 'detalle' => 'Falta VERSION_CANDIDATO.json (o es ilegible): no se puede demostrar qué versión está instalada.'];
        }
        $h = self::huellaActual();

        return hash_equals((string) $d['huella_codigo'], $h['huella'])
            ? ['estado' => 'identificada', 'version' => (string) $d['version'], 'commit' => (string) $d['commit'], 'detalle' => "Código idéntico al empaquetado ({$h['archivos']} archivos)."]
            : ['estado' => 'modificada', 'version' => (string) $d['version'], 'commit' => (string) $d['commit'], 'detalle' => 'La huella del código instalado NO coincide con la del paquete: se modificaron, añadieron o retiraron archivos.'];
    }
}
