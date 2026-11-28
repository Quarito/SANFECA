#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · PARCHE INCREMENTAL (sin GitHub, sin Composer/npm/Vite en el servidor). Se genera con acceso al
# repositorio y produce ANFECA_8090_parche_<base12>_<nuevo12>.tar + .sha256 con:
#   parche.bundle        commits <base>..<nuevo> de la rama (git bundle incremental; requiere <base> en el servidor)
#   build.tar.gz         public/build/ compilado con Vite del commit nuevo (sin fuente remota; igual que el paquete)
#   archivos.txt         archivos que cambian entre <base> y <nuevo>, con su SHA-256 en el commit nuevo
#   manifiesto.txt       base, commit, rama, versiones y huellas
#   aplicar_parche.sh    aplicación con respaldo previo y comprobaciones (vuelve sola si una comprobación falla)
#   revertir_parche.sh   reversión al commit base y al build anterior desde el respaldo
#   SHA256SUMS
# vendor/ NO se incluye: el script se detiene si composer.lock o package-lock.json cambian entre <base> y <nuevo>.
# Uso: bash crear_parche_8090.sh <commit_base> [rama]      (DESTINO=dir de salida; por omisión el directorio actual)
# =====================================================================================================================
set -euo pipefail
BASE_REF="${1:?Indique el commit base instalado en el servidor (p. ej. d45c046)}"
RAMA="${2:-fix/8090-catalogos-certificacion}"
RAIZ="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"; DESTINO="${DESTINO:-$PWD}"; DIR="$(cd "$(dirname "$0")" && pwd)"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
git -C "$RAIZ" fetch -q origin "$RAMA" || alto "No se pudo leer origin/$RAMA."
BASE=$(git -C "$RAIZ" rev-parse "$BASE_REF^{commit}"); NUEVO=$(git -C "$RAIZ" rev-parse FETCH_HEAD)
git -C "$RAIZ" merge-base --is-ancestor "$BASE" "$NUEVO" || alto "$BASE no es antecesor de $NUEVO."
[ -z "$(git -C "$RAIZ" diff --name-only "$BASE" "$NUEVO" -- composer.lock package-lock.json)" ] ||
    alto "Cambian dependencias (composer.lock o package-lock.json): use el paquete completo."
NOMBRE="ANFECA_8090_parche_${BASE:0:12}_${NUEVO:0:12}"; T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
P="$T/$NOMBRE"; mkdir -p "$P"

git init -q --bare "$T/r.git"
git -C "$T/r.git" fetch -q "$RAIZ" "refs/remotes/origin/$RAMA:refs/heads/$RAMA"
git -C "$T/r.git" bundle create -q "$P/parche.bundle" "^$BASE" "refs/heads/$RAMA"
git -C "$T/r.git" bundle verify "$P/parche.bundle" > /dev/null 2>&1 || true   # requiere la base: se verifica en el servidor

mkdir -p "$T/fuente" && git -C "$RAIZ" archive "$NUEVO" | tar -x -C "$T/fuente"
ln -s "$RAIZ/node_modules" "$T/fuente/node_modules"
(cd "$T/fuente" && ANFECA_SIN_FUENTES_REMOTAS=1 npx vite build > "$T/vite.log" 2>&1) || { tail -20 "$T/vite.log"; alto "Falló Vite."; }
tar -C "$T/fuente" -czf "$P/build.tar.gz" public/build

: > "$P/archivos.txt"
git -C "$RAIZ" diff --name-status "$BASE" "$NUEVO" | while read -r estado ruta resto; do
    ruta="${resto:-$ruta}"
    if [ "$estado" = D ]; then echo "eliminado  -  $ruta"; else echo "${estado:0:1}  $(git -C "$RAIZ" show "$NUEVO:$ruta" | sha256sum | cut -d' ' -f1)  $ruta"; fi
done >> "$P/archivos.txt"
cat > "$P/manifiesto.txt" <<EOF
parche=$NOMBRE
rama=$RAMA
base=$BASE
commit=$NUEVO
generado=$(date -u +%Y-%m-%dT%H:%M:%SZ)
node=$(node -v)
vite_sin_fuentes_remotas=si
sha256_vite_manifest=$(sha256sum "$T/fuente/public/build/manifest.json" | cut -d' ' -f1)
archivos_modificados=$(wc -l < "$P/archivos.txt")
dependencias=sin cambios (composer.lock y package-lock.json iguales a la base; vendor/ no se toca)
EOF
cp "$DIR/aplicar_parche_8090.sh" "$P/aplicar_parche.sh"; cp "$DIR/revertir_parche_8090.sh" "$P/revertir_parche.sh"
(cd "$P" && sha256sum parche.bundle build.tar.gz archivos.txt manifiesto.txt aplicar_parche.sh revertir_parche.sh > SHA256SUMS)
tar -C "$T" -cf "$DESTINO/$NOMBRE.tar" "$NOMBRE"
(cd "$DESTINO" && sha256sum "$NOMBRE.tar" > "$NOMBRE.tar.sha256")
cat "$P/manifiesto.txt"; echo; cat "$P/archivos.txt"; echo; ls -l "$DESTINO/$NOMBRE.tar"; cat "$DESTINO/$NOMBRE.tar.sha256"
