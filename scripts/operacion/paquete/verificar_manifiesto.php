<?php
// ANFECA 1.1.1 · RC4 · verifica el manifiesto de un paquete EXTRAÍDO con el mecanismo nativo App\Services\Admin\VersionCandidato (huella global SHA-256 + huellas por archivo, solo código y recursos).
// uso: php verificar_manifiesto.php <directorio_extraido>      salida 0 = manifiesto coincide con el contenido; imprime versión, commit, origen y huella (no el contenido).
require __DIR__.'/../../../app/Services/Admin/VersionCandidato.php';

use App\Services\Admin\VersionCandidato;

$dir = rtrim((string) ($argv[1] ?? ''), '/');
$f = $dir.'/'.VersionCandidato::ARCHIVO;
if ($dir === '' || !is_file($f)) { fwrite(STDERR, "No existe el manifiesto en el directorio indicado\n"); exit(2); }
$m = json_decode((string) file_get_contents($f), true, 16, JSON_THROW_ON_ERROR);
$real = VersionCandidato::huellaDe($dir);   // ['huella' => ..., 'archivos' => [ruta => sha256]]
$decl = (array) ($m['huellas_archivos'] ?? []);
$mal = [];
foreach ($decl as $ruta => $h) { if (($real['mapa'][$ruta] ?? null) !== $h) { $mal[] = $ruta; } }
foreach ($real['mapa'] as $ruta => $h) { if (!isset($decl[$ruta])) { $mal[] = '(no declarado) '.$ruta; } }
printf("version=%s commit=%s rama=%s origen=%s exacto_con_git=%s archivos=%d\n", $m['version'] ?? '?', $m['commit'] ?? '?', $m['rama'] ?? '-', $m['origen_del_arbol'] ?? '?', var_export($m['corresponde_exactamente_al_commit'] ?? null, true), count($decl));
printf("huella_declarada=%s\nhuella_recalculada=%s\n", $m['huella_codigo'] ?? '?', $real['huella'] ?? '?');
if (($m['huella_codigo'] ?? null) !== ($real['huella'] ?? null) || $mal !== []) { fwrite(STDERR, 'MANIFIESTO NO COINCIDE: '.implode(', ', array_slice($mal, 0, 10))."\n"); exit(1); }
echo "MANIFIESTO VERIFICADO\n";
