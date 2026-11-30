#!/bin/bash
# =====================================================================================================================
# ANFECA · CREA el parche incremental H-013 a H-019 (en el equipo de compilación; NUNCA en el servidor).
#
# Base:   923ad5db8b36ca8159bbaab9e34b45f1fd686ad3 (instalada en /var/www/ANFECA_8090)
# Destino: COMMIT (HEAD por omisión). Solo archivos de ejecución que cambian entre ambos, con la huella de cada predecesor
# para no sobrescribir nada inesperado, el compilado de Vite COMPLETO (ANFECA_SIN_FUENTES_REMOTAS=1, con package-lock.json),
# los scripts de aplicación, reversión y verificación, los procedimientos SQL (H-015 y H-019) y la documentación.
# No contiene .env, credenciales, datos, respaldos ni datos personales. El servidor no necesita Git, Composer, npm ni Internet.
#
# Uso: NODE_MODULES=/ruta/node_modules bash crear_parche.sh [BASE] [COMMIT] [DESTINO]
#      (o BUILD_DIR=/ruta/public/build ya compilado del mismo COMMIT)
# Resultado: DESTINO/ANFECA_PARCHE_H013_H019.tar.gz y DESTINO/ANFECA_PARCHE_H013_H019.sha256
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"
REPO="$(git -C "$D" rev-parse --show-toplevel)"
BASE="${1:-923ad5db8b36ca8159bbaab9e34b45f1fd686ad3}"
COMMIT="$(git -C "$REPO" rev-parse "${2:-HEAD}")"
DESTINO="$(cd "${3:-$PWD}" && pwd)"
NOMBRE="${NOMBRE:-ANFECA_PARCHE_H013_H019}"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
P="$T/$NOMBRE"; mkdir -p "$P/archivos" "$P/referencia" "$P/scripts" "$P/sql" "$P/documentacion"
alto() { echo "DETENIDO: $*" >&2; exit 1; }
: "${NODE_MODULES:=}"; [ -n "$NODE_MODULES" ] || [ -n "${BUILD_DIR:-}" ] || alto "Indique NODE_MODULES o BUILD_DIR."

[ -z "$(git -C "$REPO" status --porcelain --untracked-files=no)" ] || alto "El repositorio tiene cambios sin commit."
git -C "$REPO" merge-base --is-ancestor "$BASE" "$COMMIT" || alto "$COMMIT no desciende de la base $BASE."

# Archivos locales de 8090 que el parche NUNCA lleva (fecha simulada y corrección histórica de HICE_TIPO).
PROTEGIDOS=(app/Services/Anfeca/Convocatorias.php app/Services/Anfeca/HistoricoCertificados.php)
RUTAS=(app config resources routes public/css public/images public/documentos bootstrap/app.php database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql)
: > "$P/archivos.tsv"
git -C "$REPO" diff --no-renames --name-status "$BASE" "$COMMIT" -- "${RUTAS[@]}" | while IFS=$'\t' read -r estado ruta; do
    case "$ruta" in public/build/*|resources/js/*|*.bak*|*.respaldo*|*.antes_*) continue;; esac
    for protegido in "${PROTEGIDOS[@]}"; do [ "$ruta" != "$protegido" ] || alto "El parche no debe incluir $ruta."; done
    case "$estado" in
        D) alto "El parche no elimina archivos ($ruta)." ;;
        A) anterior=- ;;
        M) anterior=$(git -C "$REPO" show "$BASE:$ruta" | sha256sum | cut -d' ' -f1) ;;
        *) alto "Estado $estado no previsto en $ruta." ;;
    esac
    mkdir -p "$P/archivos/$(dirname "$ruta")"
    git -C "$REPO" show "$COMMIT:$ruta" > "$P/archivos/$ruta"
    printf '%s\t%s\t%s\n' "$ruta" "$anterior" "$(sha256sum "$P/archivos/$ruta" | cut -d' ' -f1)" >> "$P/archivos.tsv"
done
[ -s "$P/archivos.tsv" ] || alto "No hay archivos de ejecución que cambien."

# Referencia (NO se instala): versión del repositorio de los archivos protegidos, para comparar y, si la institución lo
# decide, retirar a mano la fecha simulada. Ambos son idénticos en BASE y COMMIT.
for ruta in "${PROTEGIDOS[@]}"; do
    git -C "$REPO" diff --quiet "$BASE" "$COMMIT" -- "$ruta" || alto "$ruta cambió entre la base y el commit."
    mkdir -p "$P/referencia/$(dirname "$ruta")"
    git -C "$REPO" show "$COMMIT:$ruta" > "$P/referencia/$ruta"
done

mkdir -p "$P/build"
if [ -n "${BUILD_DIR:-}" ]; then
    [ -f "$BUILD_DIR/manifest.json" ] || alto "BUILD_DIR sin manifest.json."
    cp -a "$BUILD_DIR/." "$P/build/"
else
    echo "==> Compilado Vite del commit $COMMIT (npm run build con ANFECA_SIN_FUENTES_REMOTAS=1)"
    mkdir "$T/fuente" && git -C "$REPO" archive "$COMMIT" | tar -x -C "$T/fuente"
    ln -s "$NODE_MODULES" "$T/fuente/node_modules"
    (cd "$T/fuente" && ANFECA_SIN_FUENTES_REMOTAS=1 npm run build > "$T/vite.log" 2>&1) || { cat "$T/vite.log"; alto "Falló la compilación de Vite."; }
    cp -a "$T/fuente/public/build/." "$P/build/"
    cp "$T/vite.log" "$P/documentacion/compilacion_vite.log"
fi
grep -rq fonts.bunny.net "$P/build" && alto "El compilado intenta cargar fuentes remotas."
python3 - "$P/build" <<'PY' || alto "El manifiesto de Vite hace referencia a recursos ausentes."
import json, sys
from pathlib import Path
base = Path(sys.argv[1]); m = json.loads((base / 'manifest.json').read_text())
rutas = set()
for e in m.values():
    rutas.add(e['file']); rutas.update(e.get('css', [])); rutas.update(e.get('assets', []))
    for clave in ('imports', 'dynamicImports'):
        assert all(d in m for d in e.get(clave, [])), clave
faltan = [r for r in rutas if not (base / r).is_file()]
assert not faltan and any('pdf.worker' in r for r in rutas), faltan
PY
(cd "$P/build" && find . -type f -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum) > "$P/build.sha256"

cp "$D/aplicar_parche.sh" "$D/revertir_parche.sh" "$D/LEEME.txt" "$P/"
cp "$REPO/scripts/anfeca_entrega/verificar_catalogo_y_rol.php" "$REPO/scripts/anfeca_entrega/verificar_recursos.py" "$P/scripts/"
cp "$D"/sql/*.sql "$P/sql/"
for doc in ${DOCS_PARCHE:-}; do cp "$REPO/$doc" "$P/documentacion/"; done
[ -d "$REPO/docs/anfeca/evidencias_h013_h019" ] && cp -a "$REPO/docs/anfeca/evidencias_h013_h019" "$P/documentacion/evidencias"
chmod 0755 "$P/aplicar_parche.sh" "$P/revertir_parche.sh"

# Inventario legible: ruta, estado, huella de origen (923ad5d), huella nueva y tamaño.
{
    printf 'ruta\testado\tsha256_base_923ad5d\tsha256_parche\tbytes\n'
    while IFS=$'\t' read -r ruta anterior nueva; do
        printf '%s\t%s\t%s\t%s\t%s\n' "$ruta" "$([ "$anterior" = - ] && echo nuevo || echo modificado)" "$anterior" "$nueva" "$(stat -c %s "$P/archivos/$ruta")"
    done < "$P/archivos.tsv"
    while read -r sha ruta; do printf 'public/build/%s\tcompilado\t-\t%s\t%s\n' "$ruta" "$sha" "$(stat -c %s "$P/build/$ruta")"; done < "$P/build.sha256"
} > "$P/MANIFIESTO-ARCHIVOS.tsv"
{
    echo "parche=H-013 a H-019 (incremental)"
    echo "base=$BASE"
    echo "commit=$COMMIT"
    echo "rama=$(git -C "$REPO" rev-parse --abbrev-ref HEAD)"
    echo "fecha=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "archivos=$(wc -l < "$P/archivos.tsv")"
    echo "compilados=$(wc -l < "$P/build.sha256")"
    echo "sha256_vite_manifest=$(sha256sum "$P/build/manifest.json" | cut -d' ' -f1)"
    echo "sha256_package_lock=$(git -C "$REPO" show "$COMMIT:package-lock.json" | sha256sum | cut -d' ' -f1)"
    echo "node=$(node -v) npm=$(npm -v)"
    echo "php_objetivo=8.4.27 y 8.5.12 · postgresql_objetivo=18.6 · almalinux"
    echo "sin_estructura_postgresql=si sin_migraciones=si sin_seeders=si sin_env=si sin_app_key=si sin_npm_en_servidor=si sin_composer_en_servidor=si"
    echo "excluidos=${PROTEGIDOS[*]}"
} > "$P/manifiesto.txt"
(cd "$P" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
# Archivos públicos 0644 y directorios 0755 dentro del paquete; tar sin dueños del equipo de compilación.
find "$P" -type d -exec chmod 0755 {} + && find "$P" -type f ! -name '*.sh' -exec chmod 0644 {} +
tar -C "$T" --owner=0 --group=0 --numeric-owner --sort=name -czf "$DESTINO/$NOMBRE.tar.gz" "$NOMBRE"
(cd "$DESTINO" && sha256sum "$NOMBRE.tar.gz" > "$NOMBRE.sha256")
echo "Parche: $DESTINO/$NOMBRE.tar.gz"; cat "$DESTINO/$NOMBRE.sha256"; cut -f1 "$P/archivos.tsv" | sed 's/^/   /'
