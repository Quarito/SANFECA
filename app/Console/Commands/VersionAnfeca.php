<?php

namespace App\Console\Commands;

use App\Services\Admin\VersionCandidato;
use Illuminate\Console\Command;

/**
 * Identificación verificable de la versión instalada. Sin opciones: VERIFICA (solo lectura; 0 = identificada, 1 = modificada, 3 = no identificable).
 * --generar: lo ejecuta el EMPAQUETADO institucional en el directorio del paquete: escribe VERSION_CANDIDATO.json con la versión, el commit de origen y la huella del código.
 *   php artisan anfeca:version --generar --numero=1.0.9 --commit=<sha del commit de origen>
 */
class VersionAnfeca extends Command
{
    protected $signature = 'anfeca:version {--generar : Escribe VERSION_CANDIDATO.json (empaquetado)} {--numero= : Versión X.Y.Z (con --generar)} {--commit= : Commit de origen (con --generar)}';

    protected $description = 'Verifica (o, en el empaquetado, genera) la identificación verificable del candidato instalado.';

    public function handle(): int
    {
        if ($this->option('generar')) {
            if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/', (string) $this->option('numero')) || !preg_match('/^[0-9a-f]{40}$/', (string) $this->option('commit'))) {
                $this->error('Indique --numero=X.Y.Z y --commit=<sha de 40 caracteres>.');

                return self::FAILURE;
            }
            $h = VersionCandidato::huellaActual();
            file_put_contents(base_path(VersionCandidato::ARCHIVO), json_encode(['version' => (string) $this->option('numero'), 'commit' => (string) $this->option('commit'), 'huella_codigo' => $h['huella'],
                'archivos' => $h['archivos'], 'generado' => now()->toIso8601String()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            $this->info('VERSION_CANDIDATO.json generado ('.$h['archivos'].' archivos).');

            return self::SUCCESS;
        }
        $e = VersionCandidato::estado();
        $this->line('Versión: '.($e['version'] ?? '—').' · commit '.($e['commit'] ?? '—').' · '.$e['estado'].' — '.$e['detalle']);

        return match ($e['estado']) { 'identificada' => self::SUCCESS, 'modificada' => 1, default => 3 };
    }
}
