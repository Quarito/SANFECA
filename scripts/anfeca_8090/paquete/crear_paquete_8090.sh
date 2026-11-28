#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · PAQUETE DE INSTALACIÓN SIN CONEXIÓN A GITHUB (se transfiere por SCP).
# Se genera en un equipo CON acceso a GitHub, Packagist y npm. Contiene:
#   repositorio.bundle    git bundle de la rama (historia completa: trazabilidad del commit, sin credenciales)
#   dependencias.tar.gz   vendor/ (composer install --no-dev, PHP 8.5.12) y public/build/ (Vite) del MISMO commit
#   manifiesto.txt        commit, rama, versiones de PHP/Composer/Node/npm y huellas de composer.lock, package-lock.json
#                         y database/modelo_actual_8088/esquema.sql
#   SHA256SUMS            huellas de los tres archivos anteriores
# y se empaqueta en ANFECA_8090_<commit12>.tar con su ANFECA_8090_<commit12>.tar.sha256.
# No incluye .env, credenciales, respaldos, expedientes ni datos.
#   sepomex_sql.tar.gz    (opcional, SEPOMEX_SQL=<dir SEPOMEX_ANFECA>) paquete SQL postal de la Fase 9: datos públicos de
#                         Correos de México; viaja solo en este archivo privado, nunca en Git
# Uso: PHP=/ruta/php-8.5.12 [SEPOMEX_SQL=…/SEPOMEX_ANFECA] bash crear_paquete_8090.sh [rama]      (por omisión integracion/anfeca-8090-cierre)
# =====================================================================================================================
set -euo pipefail
RAMA="${1:-integracion/anfeca-8090-cierre}"
RAIZ="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
PHP="${PHP:-php}"; COMPOSER="${COMPOSER_BIN:-$(command -v composer)}"
DESTINO="${DESTINO:-$PWD}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }

[ "$("$PHP" -r 'echo PHP_VERSION;')" = 8.5.12 ] || alto "Se requiere PHP 8.5.12 (PHP=…), igual que el servidor."
git -C "$RAIZ" fetch -q origin "$RAMA" || alto "No se pudo leer origin/$RAMA."
COMMIT=$(git -C "$RAIZ" rev-parse FETCH_HEAD); CORTO=${COMMIT:0:12}
NOMBRE="ANFECA_8090_$CORTO"; T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
P="$T/$NOMBRE"; mkdir -p "$P" "$T/fuente"
echo "Rama $RAMA · commit $COMMIT"

# 1. Bundle de la rama publicada (se verifica antes de empaquetar)
git init -q --bare "$T/r.git"
git -C "$T/r.git" fetch -q "$RAIZ" "refs/remotes/origin/$RAMA:refs/heads/$RAMA"
[ "$(git -C "$T/r.git" rev-parse "refs/heads/$RAMA")" = "$COMMIT" ] || alto "La referencia local no coincide con origin/$RAMA."
git -C "$T/r.git" bundle create -q "$P/repositorio.bundle" "refs/heads/$RAMA"
git -C "$T/r.git" bundle verify "$P/repositorio.bundle" > /dev/null || alto "El bundle no es válido."
rmdir "$T/fuente"; git clone -q --branch "$RAMA" "$P/repositorio.bundle" "$T/fuente"
git -C "$T/fuente" checkout -q --detach "$COMMIT"
[ "$(git -C "$T/fuente" rev-parse HEAD)" = "$COMMIT" ] || alto "El bundle no contiene $COMMIT."

# 2. Dependencias y compilación desde el árbol EXACTO del commit (sin .env ni archivos locales)
(cd "$T/fuente" && "$PHP" "$COMPOSER" install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts -q \
    && "$PHP" "$COMPOSER" check-platform-reqs --lock --no-dev -q) || alto "Falló composer install."
(cd "$T/fuente" && npm ci --no-audit --no-fund --silent && ANFECA_SIN_FUENTES_REMOTAS=1 npm run build --silent) || alto "Falló la compilación de Vite."
[ -f "$T/fuente/public/build/manifest.json" ] || alto "Vite no generó public/build/manifest.json."
tar -C "$T/fuente" --exclude=".git" -czf "$P/dependencias.tar.gz" vendor public/build

# 3. Catálogo postal (opcional) con sus propias huellas verificadas
ARCHIVOS="repositorio.bundle dependencias.tar.gz manifiesto.txt"
if [ -n "${SEPOMEX_SQL:-}" ]; then
    (cd "$SEPOMEX_SQL" && sha256sum --strict --check --quiet SHA256SUMS) || alto "El paquete SEPOMEX no supera sus huellas."
    tar -C "$(dirname "$SEPOMEX_SQL")" -czf "$P/sepomex_sql.tar.gz" "$(basename "$SEPOMEX_SQL")"; ARCHIVOS="$ARCHIVOS sepomex_sql.tar.gz"
fi

# 4. Manifiesto y huellas
h() { sha256sum "$T/fuente/$1" | cut -d' ' -f1; }
cat > "$P/manifiesto.txt" <<EOF
paquete=$NOMBRE
rama=$RAMA
commit=$COMMIT
generado=$(date -u +%Y-%m-%dT%H:%M:%SZ)
php=$("$PHP" -r 'echo PHP_VERSION;')
composer=$("$PHP" "$COMPOSER" --version 2>/dev/null | grep -m1 -o 'version [^ ]*' | cut -d' ' -f2)
node=$(node -v)
npm=$(npm -v)
vite_sin_fuentes_remotas=si (la fuente Instrument Sans solo la usa welcome.blade.php)
sha256_composer_lock=$(h composer.lock)
sha256_package_lock=$(h package-lock.json)
sha256_esquema_sql=$(h database/modelo_actual_8088/esquema.sql)
sha256_vite_manifest=$(h public/build/manifest.json)
sepomex_sql=${SEPOMEX_SQL:+$(basename "$SEPOMEX_SQL") (sha256 del archivo oficial $(grep -o '"sha256": "[0-9a-f]*"' "$SEPOMEX_SQL/manifiesto.json" | head -1 | cut -d'"' -f4))}
EOF
(cd "$P" && sha256sum $ARCHIVOS > SHA256SUMS)
tar -C "$T" -cf "$DESTINO/$NOMBRE.tar" "$NOMBRE"
(cd "$DESTINO" && sha256sum "$NOMBRE.tar" > "$NOMBRE.tar.sha256")
echo; cat "$P/manifiesto.txt"; echo; ls -l "$DESTINO/$NOMBRE.tar"; cat "$DESTINO/$NOMBRE.tar.sha256"
