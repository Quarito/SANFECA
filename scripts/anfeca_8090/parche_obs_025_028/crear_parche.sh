#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · CREA el parche incremental OBS-025 a OBS-028 (en el equipo de compilación, nunca en el servidor).
#
# El parche es de ARCHIVOS, como el de OBS-001 a OBS-016: el servidor 8090 no necesita Git, Composer, npm ni Internet.
# Contiene solo los archivos de ejecución que cambian entre la base de Work y este commit, la huella de cada
# predecesor (para no sobrescribir nada inesperado), el compilado de Vite, los scripts de aplicación y reversión,
# la consulta de diagnóstico de solo lectura y un manifiesto SHA-256. No contiene .env, credenciales, datos,
# respaldos ni datos personales.
#
# Uso: NODE_MODULES=/ruta/con/node_modules bash crear_parche.sh [BASE] [COMMIT] [DESTINO]
#   BASE    commit de Work ya aplicado en 8090 (397772e157e5e4e4d61f0f3ba760c95bac6dcd26)
#   COMMIT  commit del parche (HEAD)
# =====================================================================================================================
set -euo pipefail
REPO="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
BASE="${1:-3480c68f077adafc324065119ebde6c7b8351238}"
COMMIT="$(git -C "$REPO" rev-parse "${2:-HEAD}")"
DESTINO="${3:-$PWD}"
: "${NODE_MODULES:=}"; [ -n "$NODE_MODULES" ] || [ -n "${BUILD_DIR:-}" ] || { echo "Indique NODE_MODULES o BUILD_DIR" >&2; exit 1; }
NOMBRE="ANFECA_8090_parche_OBS-025-033_${COMMIT:0:12}"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
P="$T/$NOMBRE"; mkdir -p "$P/archivos"
alto() { echo "DETENIDO: $*" >&2; exit 1; }

[ -z "$(git -C "$REPO" status --porcelain --untracked-files=no)" ] || alto "El repositorio tiene cambios sin commit."
git -C "$REPO" merge-base --is-ancestor "$BASE" "$COMMIT" || alto "$COMMIT no desciende de la base $BASE."

# Rutas de ejecución (código, vistas, estilos y configuración). public/build se genera aparte.
RUTAS=(app config resources routes public/css public/images public/documentos bootstrap/app.php)
: > "$P/archivos.tsv"
git -C "$REPO" diff --no-renames --name-status "$BASE" "$COMMIT" -- "${RUTAS[@]}" | while IFS=$'\t' read -r estado ruta; do
    case "$ruta" in public/build/*|*.bak*|*.respaldo*|*.antes_*) continue;; esac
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

if [[ "$BASE" = 0ceee6aa908aeea99ad7e4abd2f50749e4523833 || "$BASE" = cc0d933e73216d76e9f506aea49e23737cd6e0f2 ]]; then
    : > "$P/base.tsv"
    for ruta in app/Services/Catalogos/RegistrarTituloProfesional.php \
        resources/views/registro/formacion-academica.blade.php resources/views/registro/datos-personales.blade.php; do
        git -C "$REPO" diff --quiet "$BASE" "$COMMIT" -- "$ruta" || continue
        anterior=$(git -C "$REPO" show "$BASE:$ruta" | sha256sum | cut -d' ' -f1)
        printf '%s\t%s\n' "$ruta" "$anterior" >> "$P/base.tsv"
    done
fi

mkdir -p "$P/build"
if [ -n "${BUILD_DIR:-}" ]; then
    # Entrega final: el MISMO public/build de la instalación completa (una sola versión de los compilados).
    [ -f "$BUILD_DIR/manifest.json" ] || alto "BUILD_DIR sin manifest.json."
    cp -a "$BUILD_DIR/." "$P/build/"
else
    echo "==> Compilado Vite del commit $COMMIT (sin fuentes remotas, como el paquete fuera de línea)"
    mkdir "$T/fuente" && git -C "$REPO" archive "$COMMIT" | tar -x -C "$T/fuente"
    ln -s "$NODE_MODULES" "$T/fuente/node_modules"
    (cd "$T/fuente" && ANFECA_SIN_FUENTES_REMOTAS=1 npx vite build > "$T/vite.log" 2>&1) || { cat "$T/vite.log"; alto "Falló la compilación de Vite."; }
    cp -a "$T/fuente/public/build/." "$P/build/"
fi
grep -q fonts.bunny.net -r "$P/build" && alto "El compilado intenta cargar fuentes remotas."

D="$(dirname "$0")"
cp "$D/aplicar_parche.sh" "$D/revertir_parche.sh" "$D/diagnostico_convocatorias.sql" "$D/LEEME.txt" "$P/"
{
    echo "parche=OBS-025 a OBS-033 (actualización consolidada)"
    echo "base=$BASE"
    echo "commit=$COMMIT"
    echo "rama=$(git -C "$REPO" rev-parse --abbrev-ref HEAD)"
    echo "fecha=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "archivos=$(wc -l < "$P/archivos.tsv")"
    echo "sha256_vite_manifest=$(sha256sum "$P/build/manifest.json" | cut -d' ' -f1)"
    echo "node=$(node -v) npm=$(npm -v)"
    echo "sin_estructura_postgresql=si sin_migraciones=si sin_catalogos=si sin_env=si"
} > "$P/manifiesto.txt"
(cd "$P" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
tar -C "$T" -cf "$DESTINO/$NOMBRE.tar" "$NOMBRE"
(cd "$DESTINO" && sha256sum "$NOMBRE.tar" > "$NOMBRE.tar.sha256")
echo "Parche: $DESTINO/$NOMBRE.tar"; cat "$DESTINO/$NOMBRE.tar.sha256"; cut -f1 "$P/archivos.tsv" | sed 's/^/   /'
