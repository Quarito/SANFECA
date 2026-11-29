#!/bin/bash
# =====================================================================================================================
# ANFECA · CREA el paquete incremental para el servidor institucional 8095 (/var/www/ANFECA_PRUEBAS), desde la versión
# institucional V1 (3480c68) hasta COMMIT. Solo en la estación de compilación; nunca en el servidor.
#
# Conserva en el servidor (NUNCA se incluyen): app/Notifications/EnlaceRecuperacion.php, app/Providers/AppServiceProvider.php
# y config/mail.php (cambios locales de correo), además de .env, APP_KEY, vendor/, storage/ y la base de datos.
# Usa el actualizador ya aprobado para ANFECA_PRUEBAS (actualizar_anfeca_pruebas.py): no crea directorios, verifica la
# preimagen de cada archivo, respalda y sella antes de escribir, sustituye de forma atómica y activa manifest.json al final.
#
# Uso: NODE_MODULES=/ruta/node_modules bash crear_parche_8095.sh [BASE] [COMMIT] [DESTINO]
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"
REPO="$(git -C "$D" rev-parse --show-toplevel)"
BASE="$(git -C "$REPO" rev-parse "${1:-3480c68f077adafc324065119ebde6c7b8351238}")"
COMMIT="$(git -C "$REPO" rev-parse "${2:-HEAD}")"
DESTINO="$(cd "${3:-$PWD}" && pwd)"
: "${NODE_MODULES:?Indique NODE_MODULES}"
NOMBRE="${NOMBRE:-ANFECA_PARCHE_8095_${BASE:0:7}_${COMMIT:0:7}}"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
P="$T/$NOMBRE"; K="$P/estacion/actualizacion_8090/institucional"
mkdir -p "$K/archivos" "$P/estacion"
alto() { echo "DETENIDO: $*" >&2; exit 1; }
git -C "$REPO" merge-base --is-ancestor "$BASE" "$COMMIT" || alto "$COMMIT no desciende de $BASE."
git -C "$REPO" diff --quiet "$BASE" "$COMMIT" -- composer.lock || alto "composer.lock cambió: requeriría actualizar vendor/."
git -C "$REPO" diff --quiet "$BASE" "$COMMIT" -- database/modelo_actual_8088/esquema.sql || alto "El esquema cambió."

CONSERVADOS=(app/Notifications/EnlaceRecuperacion.php app/Providers/AppServiceProvider.php config/mail.php)
# Excepción temporal local de 8095 (fecha simulada hasta 30/11/2026 09:00): nunca viaja en un parche.
git -C "$REPO" diff --quiet "$BASE" "$COMMIT" -- app/Services/Anfeca/Convocatorias.php || alto "El parche no debe incluir Convocatorias.php."
: > "$K/archivos.tsv"; : > "$P/excluidos.txt"
git -C "$REPO" diff --no-renames --name-status "$BASE" "$COMMIT" -- app config resources/views routes public/css | while IFS=$'\t' read -r estado ruta; do
    case "$ruta" in *.bak*|*.respaldo*|*.antes_*) continue;; esac
    for c in "${CONSERVADOS[@]}"; do
        if [ "$ruta" = "$c" ]; then echo "$ruta (cambio local de correo conservado en el servidor)" >> "$P/excluidos.txt"; continue 2; fi
    done
    case "$estado" in D) alto "Elimina $ruta";; A) antes=-;; M) antes=$(git -C "$REPO" show "$BASE:$ruta" | sha256sum | cut -d' ' -f1);; *) alto "$estado $ruta";; esac
    git -C "$REPO" ls-tree --name-only "$BASE" "$(dirname "$ruta")/" > /dev/null 2>&1 && [ -n "$(git -C "$REPO" ls-tree "$BASE" "$(dirname "$ruta")/")" ] \
        || alto "El directorio $(dirname "$ruta") no existe en la base: el servidor no debe crear directorios."
    mkdir -p "$K/archivos/$(dirname "$ruta")"
    git -C "$REPO" show "$COMMIT:$ruta" > "$K/archivos/$ruta"
    printf '%s\t%s\t%s\n' "$ruta" "$antes" "$(sha256sum "$K/archivos/$ruta" | cut -d' ' -f1)" >> "$K/archivos.tsv"
done

compilar() {  # $1 commit, $2 destino del public/build
    mkdir "$T/fuente_$1" && git -C "$REPO" archive "$1" | tar -x -C "$T/fuente_$1"
    # node_modules REAL dentro del árbol (enlaces duros): con un enlace simbólico Vite escribe en manifest.json la ruta del
    # equipo de compilación y la huella dependería de esa ubicación.
    cp -al "$NODE_MODULES" "$T/fuente_$1/node_modules" 2> /dev/null || cp -a "$NODE_MODULES" "$T/fuente_$1/node_modules"
    (cd "$T/fuente_$1" && ANFECA_SIN_FUENTES_REMOTAS=1 npm run build > "$T/vite_$1.log" 2>&1) || { cat "$T/vite_$1.log"; alto "Falló Vite en $1."; }
    cp -a "$T/fuente_$1/public/build" "$2"
}
compilar "$COMMIT" "$K/build"
grep -rq fonts.bunny.net "$K/build" && alto "El compilado intenta cargar fuentes remotas."
grep -q '\.\./' "$K/build/manifest.json" && alto "manifest.json contiene rutas externas al proyecto."
# Predecesor reproducido (mismo package-lock.json): su manifest.json es la preimagen esperada en el servidor.
compilar "$BASE" "$T/build_base"
cp "$T/build_base/manifest.json" "$P/estacion/manifest_3480c68_reproducido.json"

{
    echo "commit=$COMMIT"
    echo "base=$BASE"
    echo "sha256_composer_lock=$(git -C "$REPO" show "$COMMIT:composer.lock" | sha256sum | cut -d' ' -f1)"
    echo "sha256_vite_manifest=$(sha256sum "$K/build/manifest.json" | cut -d' ' -f1)"
    echo "sha256_vite_manifest_base_reproducido=$(sha256sum "$T/build_base/manifest.json" | cut -d' ' -f1)"
    echo "sha256_package_lock=$(git -C "$REPO" show "$COMMIT:package-lock.json" | sha256sum | cut -d' ' -f1)"
    echo "node=$(node -v) npm=$(npm -v) fecha=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
} > "$P/estacion/manifiesto.txt"
cp "$D/preparar_anfeca_pruebas.py" "$D/actualizar_anfeca_pruebas.py" "$D/verificar_catalogo_y_rol.php" "$P/estacion/"
cp "$D/actualizar_anfeca_pruebas.py" "$D/verificar_catalogo_y_rol.php" "$D/verificar_compatibilidad_8095.php" "$D/verificar_recursos.py" "$P/"

# Transferencia lista para la huella reproducida (si el servidor tiene otra, se regenera en la estación: ver LEEME).
# MANIFEST_SERVIDOR_SHA256: huella real de public/build/manifest.json en el servidor (sha256sum, solo lectura).
PREVIO="${MANIFEST_SERVIDOR_SHA256:+sha256:$MANIFEST_SERVIDOR_SHA256}"; PREVIO="${PREVIO:-manifest_3480c68_reproducido.json}"
echo "preimagen_manifest=${PREVIO}" >> "$P/estacion/manifiesto.txt"
(cd "$P/estacion" && python3 -B preparar_anfeca_pruebas.py . institucional "$PREVIO" "$T/transferencia") > "$P/huellas_transferencia.txt"
mkdir "$P/transferencia" && cp -a "$T/transferencia/." "$P/transferencia/" && chmod 0700 "$P/transferencia"
cp "$REPO/${DOC_LEEME:-docs/anfeca/ACTUALIZAR_8095_H013_H019.md}" "$P/LEEME_8095.md"
[ -f "$REPO/${DOC_RESULTADOS:-docs/anfeca/RESULTADOS_PARCHE_8095.md}" ] && cp "$REPO/${DOC_RESULTADOS:-docs/anfeca/RESULTADOS_PARCHE_8095.md}" "$P/"
[ -n "${CAPTURAS:-}" ] && [ -d "$CAPTURAS" ] && cp -a "$CAPTURAS" "$P/capturas"
{
    printf 'ruta\testado\tsha256_3480c68\tsha256_nuevo\n'
    while IFS=$'\t' read -r r a n; do printf '%s\t%s\t%s\t%s\n' "$r" "$([ "$a" = - ] && echo nuevo || echo modificado)" "$a" "$n"; done < "$K/archivos.tsv"
} > "$P/MANIFIESTO-ARCHIVOS.tsv"
(cd "$P" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
find "$P" -type d ! -path "$P/transferencia" -exec chmod 0755 {} + ; find "$P" -type f -exec chmod 0644 {} +
tar -C "$T" --owner=0 --group=0 --numeric-owner --sort=name -czf "$DESTINO/$NOMBRE.tar.gz" "$NOMBRE"
(cd "$DESTINO" && sha256sum "$NOMBRE.tar.gz" > "$NOMBRE.tar.gz.sha256")
cat "$P/huellas_transferencia.txt"; cat "$DESTINO/$NOMBRE.tar.gz.sha256"; wc -l < "$K/archivos.tsv"; cat "$P/excluidos.txt"
