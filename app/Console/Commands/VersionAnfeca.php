<?php

namespace App\Console\Commands;

use App\Services\Admin\VersionCandidato;
use Illuminate\Console\Command;

/**
 * Identificación verificable de la versión instalada.
 *   php artisan anfeca:version                          VERIFICA (solo lectura): 0 identificada / identificada con ajustes declarados · 1 modificada · 3 no identificable.
 *   php artisan anfeca:version --generar --numero=X.Y.Z --commit=<sha40> [--origen=git-archive|directorio] [--ajuste="…" …] [--esquema-sha256=<sha>]   (EMPAQUETADO)
 *   php artisan anfeca:version --declarar-ajustes --motivo="…"                         (INSTITUCIÓN, tras aplicar ajustes locales) escribe VERSION_AJUSTES.json con la huella
 *                                                                                      actual de cada archivo que difiere del manifiesto; no modifica ningún otro archivo.
 */
class VersionAnfeca extends Command
{
    protected $signature = 'anfeca:version {--generar : Escribe VERSION_CANDIDATO.json (empaquetado)} {--numero= : Versión X.Y.Z (con --generar)} {--commit= : Commit de origen (con --generar)} {--origen=directorio : git-archive | directorio (con --generar)} {--ajuste=* : Modificación institucional aplicada al paquete (con --generar)} {--esquema-sha256= : SHA-256 del modelo SQL de referencia (con --generar)} {--declarar-ajustes : Registra como ajustes los archivos que difieren del manifiesto} {--motivo= : Motivo (con --declarar-ajustes)}';

    protected $description = 'Verifica (o, en el empaquetado, genera) la identificación verificable del candidato instalado.';

    public function handle(): int
    {
        if ($this->option('generar')) {
            if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/', (string) $this->option('numero')) || !preg_match('/^[0-9a-f]{40}$/', (string) $this->option('commit'))) {
                $this->error('Indique --numero=X.Y.Z y --commit=<sha de 40 caracteres>.');

                return self::FAILURE;
            }
            $m = VersionCandidato::manifiesto(base_path(), (string) $this->option('numero'), (string) $this->option('commit'), (string) $this->option('origen'),
                array_values(array_filter((array) $this->option('ajuste'))), $this->option('esquema-sha256') ?: null);
            file_put_contents(base_path(VersionCandidato::ARCHIVO), json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $this->info('VERSION_CANDIDATO.json generado ('.$m['archivos'].' archivos).');

            return self::SUCCESS;
        }
        if ($this->option('declarar-ajustes')) {
            $e = VersionCandidato::estado();
            if (!in_array($e['estado'], ['modificada', 'identificada_con_ajustes'], true) || ($e['cambios'] ?? []) === []) {
                $this->error('No hay diferencias que declarar ('.$e['estado'].'): '.$e['detalle']);

                return self::FAILURE;
            }
            if (trim((string) $this->option('motivo')) === '') {
                $this->error('Indique --motivo="descripción del ajuste institucional".');

                return self::FAILURE;
            }
            $h = VersionCandidato::huellaActual();
            $archivos = [];
            foreach (array_merge($e['cambios']['modificados'], $e['cambios']['agregados']) as $k) {
                $archivos[] = ['archivo' => $k, 'sha256' => $h['mapa'][$k]];
            }
            foreach ($e['cambios']['faltantes'] as $k) {
                $archivos[] = ['archivo' => $k, 'sha256' => 'AUSENTE'];
            }
            file_put_contents(base_path(VersionCandidato::AJUSTES), json_encode(['declarado' => gmdate('c'), 'motivo' => (string) $this->option('motivo'), 'sobre_commit' => $e['commit'], 'archivos' => $archivos],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $this->info(count($archivos).' archivo(s) declarados en '.VersionCandidato::AJUSTES.'.');

            return self::SUCCESS;
        }
        $e = VersionCandidato::estado();
        $this->line('Versión: '.($e['version'] ?? '—').' · commit '.($e['commit'] ?? '—').' · '.$e['estado'].' — '.$e['detalle']);
        if (($e['referencia_esquema']['instalada'] ?? null) !== null || ($e['referencia_esquema']['esperada'] ?? null) !== null) {
            $r = $e['referencia_esquema'];
            $this->line('Modelo SQL de referencia: instalado '.($r['instalada'] ?? 'no presente').' · esperado '.($r['esperada'] ?? 'no declarado').' · '.($r['coincide'] === true ? 'COINCIDE' : ($r['coincide'] === false ? 'DIFIERE' : 'no verificable')));
        }

        return match ($e['estado']) { 'identificada', 'identificada_con_ajustes' => self::SUCCESS, 'modificada' => 1, default => 3 };
    }
}
