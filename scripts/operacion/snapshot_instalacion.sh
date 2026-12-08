#!/bin/bash
# Fotografía de SOLO LECTURA de una instalación para comparar ANTES/DESPUÉS de una actualización autorizada.
# Uso: snapshot_instalacion.sh <directorio_nuevo>  (no sobrescribe). Contenido: huellas del código, inventario persistente, conteos de la base,
# rutas y auditoría de catálogos. Compare con scripts/operacion/comparar_snapshots.sh antes despues.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"
OUT="${1:?directorio de salida (nuevo)}"; [ -e "$OUT" ] && { echo "Ya existe: $OUT" >&2; exit 2; }; mkdir -p "$OUT"; chmod 700 "$OUT"
( find . -type f ! -path './storage/*' ! -path './vendor/*' ! -path './node_modules/*' ! -path './.git/*' ! -path './bootstrap/cache/*' ! -name '.env' ! -name '*.log' -print0 | sort -z | xargs -0 -r sha256sum ) > "$OUT/codigo.sha256"
"$DIR_SCRIPT/inventario_persistente.sh" "$OUT/persistente.sha256" > "$OUT/persistente.txt" 2>&1
php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach (["solicitud","estado_solicitud","c_estado_solicitud","evaluacion","dictamen","certificado","refrendo_certificado","historico_certificado","documento","estado_documento","solicitud_documento","usuario","persona","institucion"] as $t) echo $t,"\t", Illuminate\Support\Facades\DB::table($t)->count(), "\n";' > "$OUT/conteos_base.tsv" 2>&1
php artisan route:list > "$OUT/rutas.txt" 2>&1; php artisan anfeca:auditar-catalogos --json > "$OUT/catalogos.json" 2>&1; php artisan anfeca:etapas diagnosticar > "$OUT/etapas_diagnostico.json" 2>&1
[ -f VERSION_CANDIDATO.json ] && cp VERSION_CANDIDATO.json "$OUT/"; sha256sum composer.lock > "$OUT/composer.lock.sha256"; date -Is > "$OUT/FECHA.txt"
echo "Snapshot en $OUT"; ls -l "$OUT"
