<?php
// ANFECA · Fase 17.2 · Generador INDEPENDIENTE de Laravel del manifiesto VERSION_CANDIDATO.json (v2) para el EMPAQUETADO.
// Uso: php generar_version.php <directorio_del_paquete> --numero=X.Y.Z --commit=<sha40> [--origen=git-archive|directorio] [--ajuste="…"]... [--esquema-sha256=<sha>] [--rama=<rama>]
// Escribe <directorio>/VERSION_CANDIDATO.json con la huella de cada archivo de código que viaja (incl. public/build). No fabrica identificadores: el commit y el origen los declara
// quien empaqueta; con --origen=git-archive el árbol DEBE salir directamente de `git archive` de ese commit (lo garantiza construir_paquete_qa.sh); con --ajuste se declara
// que el paquete incluye modificaciones posteriores al commit (corresponde_exactamente_al_commit = false).
require __DIR__.'/../../../app/Services/Admin/VersionCandidato.php';

use App\Services\Admin\VersionCandidato;

$dir = $argv[1] ?? ''; $opt = ['ajuste' => []];
foreach (array_slice($argv, 2) as $a) {
    if (preg_match('/^--([a-z0-9-]+)=(.*)$/s', $a, $m)) { if ($m[1] === 'ajuste') { $opt['ajuste'][] = $m[2]; } else { $opt[$m[1]] = $m[2]; } }
}
if (!is_dir($dir) || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/', $opt['numero'] ?? '') || !preg_match('/^[0-9a-f]{40}$/', $opt['commit'] ?? '')) {
    fwrite(STDERR, "Uso: php generar_version.php <directorio> --numero=X.Y.Z --commit=<sha de 40 caracteres> [--origen=git-archive|directorio] [--ajuste=…] [--esquema-sha256=…]\n"); exit(2);
}
$origen = $opt['origen'] ?? 'directorio';
if (!in_array($origen, ['git-archive', 'directorio'], true)) { fwrite(STDERR, "--origen inválido\n"); exit(2); }
if (isset($opt['esquema-sha256']) && !preg_match('/^[0-9a-f]{64}$/', $opt['esquema-sha256'])) { fwrite(STDERR, "--esquema-sha256 inválido\n"); exit(2); }
$m = VersionCandidato::manifiesto($dir, $opt['numero'], $opt['commit'], $origen, $opt['ajuste'], $opt['esquema-sha256'] ?? null, $opt['rama'] ?? null);
$epoch = getenv('SOURCE_DATE_EPOCH');
if ($epoch !== false && ctype_digit($epoch)) {
    $m['generado'] = gmdate('c', (int) $epoch);
}
file_put_contents(rtrim($dir, '/').'/'.VersionCandidato::ARCHIVO, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
fwrite(STDOUT, "VERSION_CANDIDATO.json: {$m['archivos']} archivos · huella {$m['huella_codigo']} · correspondencia exacta con el commit: ".var_export($m['corresponde_exactamente_al_commit'], true)."\n");
