#!/bin/bash
# Compara dos snapshots (antes/después). Informa: archivos de código cambiados/nuevos/faltantes, datos persistentes (deben quedar IDÉNTICOS),
# conteos de la base (no deben disminuir) y catálogos (deben quedar IDÉNTICOS). Código 0 solo si lo persistente y los catálogos no cambian y no faltan conteos.
set -u; A="${1:?antes}"; B="${2:?despues}"; RC=0; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"
echo "== Código (esperado: diferencias = las de la versión nueva)"; "$DIR_SCRIPT/comparar_inventarios.sh" <(sed 's|^\([0-9a-f]*\)  \./|\1  codigo/|' "$A/codigo.sha256") <(sed 's|^\([0-9a-f]*\)  \./|\1  codigo/|' "$B/codigo.sha256") | head -60 || true
echo "== Datos persistentes (esperado: sin diferencias)"; "$DIR_SCRIPT/comparar_inventarios.sh" "$A/persistente.sha256" "$B/persistente.sha256" || RC=1
echo "== Conteos de base (esperado: ninguno disminuye)"; join -t $'\t' <(sort "$A/conteos_base.tsv") <(sort "$B/conteos_base.tsv") | awk -F'\t' '{m=($3<$2)?"DISMINUYE":"ok"; print $1"\t"$2" -> "$3"\t"m; if($3<$2) f=1} END{exit f}' || RC=1
echo "== Catálogos (esperado: idénticos)"; cmp -s "$A/catalogos.json" "$B/catalogos.json" && echo "idénticos" || { echo "DIFERENTES"; RC=1; }
[ $RC -eq 0 ] && echo "COMPARACIÓN: lo persistente y los catálogos se conservaron" || echo "COMPARACIÓN CON HALLAZGOS: detener y revertir" >&2; exit $RC
