#!/bin/bash
# =====================================================================================================================
# ANFECA 2027 · paquete de PRODUCCIÓN para el procedimiento institucional CIFCA-PR-DEP-LARAVEL (releases/shared/current).
# Genera ANFECA-<VERSION>.tar.gz con el proyecto Laravel EN LA RAÍZ (./artisan, ./composer.lock, ./public/build/...).
#   - SIN vendor/ (lo instala despliega-app con composer install --no-dev y el composer.lock), SIN node_modules, .git,
#     .env, storage/ (se enlaza shared/storage), database.sqlite, pruebas, herramientas de laboratorio ni respaldos.
#   - public/build compilado aquí (en el servidor no hay Node) y el manual definitivo del participante.
#   - No modifica composer.json ni composer.lock. No ejecuta SQL.
# Uso: NODE_MODULES=<node_modules> [VERSION=1.0.0] [MANUAL_SHA256=<hash>] bash crear_produccion_cifca.sh <destino>
# =====================================================================================================================
set -euo pipefail
DESTINO="$(mkdir -p "${1:?destino}" && cd "$1" && pwd)"
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
VERSION="${VERSION:-1.0.0}"; N="ANFECA-2027-$VERSION"
MANUAL=public/documentos/Manual_ANFECA_2027_Final_Version.pdf
MANUAL_SHA256="${MANUAL_SHA256:-827f73a5af7ab5b71ecfe998d5bd1da5e49740616fbb6015dfe10facc566593f}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -z "$(git -C "$REPO" status --porcelain --untracked-files=no)" ] || alto "Hay cambios sin commit."
RAMA=$(git -C "$REPO" rev-parse --abbrev-ref HEAD); COMMIT=$(git -C "$REPO" rev-parse HEAD)
git -C "$REPO" fetch -q origin "$RAMA" && [ "$(git -C "$REPO" rev-parse FETCH_HEAD)" = "$COMMIT" ] || alto "origin/$RAMA no coincide con HEAD."
T="$(mktemp -d "${TMPDIR:-/tmp}/anfeca_cifca.XXXXXX")"; trap 'rm -rf "$T"' EXIT
S="$T/raiz"; mkdir "$S"
echo "Rama $RAMA · commit $COMMIT"

echo "==> 1. Código del commit (git archive) sin documentación, pruebas, laboratorio ni respaldos"
git -C "$REPO" archive "$COMMIT" | tar -x -C "$S"
(cd "$S" && rm -rf docs respaldos_interfaz entregas .github CLAUDE.md AGENTS.md tests phpunit.xml storage \
    database/seeders database/modelo_actual_8088 database/database.sqlite app/Console/Commands/SembrarLaboratorioAnfeca.php \
    database/sql/oficial/anfeca_modelo_powerdesigner_* \
 && mkdir ../conservar && cp scripts/anfeca_8088/ModeloOficial.php scripts/anfeca_8088/ModeloFisico.php ../conservar/ \
 && cp scripts/anfeca_entrega/verificar_instalacion.php ../conservar/verificar_instalacion.php.txt && rm -rf scripts \
 && mkdir -p scripts/anfeca_8088 scripts/anfeca_produccion && mv ../conservar/Modelo*.php scripts/anfeca_8088/ \
 && mv ../conservar/verificar_instalacion.php.txt scripts/anfeca_produccion/verificar_instalacion.php \
 && find . \( -name '*.bak*' -o -name '*.respaldo*' -o -name '*.antes_*' -o -name '* - copia*' -o -name '*(1)*' -o -name '*.orig' -o -name '*~' \) -prune -exec rm -rf {} +)

echo "==> 2. public/build (Vite, sin fuentes remotas, manifest portable)"
[ -d "${NODE_MODULES:?}" ] || alto "NODE_MODULES no existe."
cp -al "$NODE_MODULES" "$S/node_modules" 2> /dev/null || cp -a "$NODE_MODULES" "$S/node_modules"
(cd "$S" && ANFECA_SIN_FUENTES_REMOTAS=1 npm run build > "$T/vite.log" 2>&1) || { cat "$T/vite.log"; alto "Falló Vite."; }
rm -rf "$S/node_modules"
grep -rq fonts.bunny.net "$S/public/build" && alto "El compilado carga fuentes remotas."
grep -q '\.\./\|/home/\|/tmp/' "$S/public/build/manifest.json" && alto "manifest.json con rutas del equipo de compilación."
grep -q 'pdf.worker' "$S/public/build/manifest.json" || alto "Falta el trabajador de PDF.js."

echo "==> 3. Comprobaciones de contenido"
for f in artisan composer.json composer.lock .env.example public/build/manifest.json public/index.php "$MANUAL" bootstrap/app.php; do
    [ -f "$S/$f" ] || alto "Falta $f."
done
[ "$(sha256sum "$S/$MANUAL" | cut -d' ' -f1)" = "$MANUAL_SHA256" ] || alto "El manual no coincide con el SHA-256 del original."
cmp -s <(git -C "$REPO" show "$COMMIT:composer.lock") "$S/composer.lock" || alto "composer.lock alterado."
for d in vendor node_modules .git storage tests; do [ ! -e "$S/$d" ] || alto "El paquete contiene $d."; done
find "$S" \( -name '.env' -o -name '*.sqlite' -o -name '*.log' -o -name '*.key' -o -name '*.pem' -o -name '*.p12' -o -name '*.tar*' \
    -o -name '*.tgz' -o -name '*.zip' -o -name '*.dump' -o -name '*.backup' -o -name '__pycache__' -o -iname '*CIFCA*' \) | grep . && alto "Archivos no permitidos."
grep -rIlE 'APP_KEY=base64:|BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY|adminlab|lab-app-solo|PGPASSWORD=' "$S" && alto "Posible secreto."
grep -rIE '(DB|MAIL)_PASSWORD="?[^"$ ]{2,}' "$S" | grep -vE 'PASSWORD=(null)?$' | grep . && alto "Contraseña en el paquete."
grep -rIlE '/var/www/ANFECA|/home/user|/tmp/claude|CIFCA-PR-DEP' "$S" && alto "Rutas de ambientes de ensayo o referencia al procedimiento interno."
grep -rIoE '\b[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]\b' "$S" --exclude-dir=build | grep -vE ':(FI|XX|AAAA)' | grep . && alto "Posible CURP en el paquete."
grep -rIlE '[[:alnum:]._%+-]+@(gmail|hotmail|outlook|yahoo)\.' "$S" --exclude-dir=build --exclude=composer.lock --exclude=package-lock.json && alto "Correo personal en el paquete."

echo "==> 4. TAR desde la raíz del proyecto"
find "$S" -type d -exec chmod 0755 {} + && find "$S" -type f -exec chmod 0644 {} + && chmod 0755 "$S/artisan"
tar -C "$S" --owner=0 --group=0 --numeric-owner --sort=name --mtime="@$(git -C "$REPO" show -s --format=%ct "$COMMIT")" -czf "$DESTINO/$N.tar.gz" .
gzip -t "$DESTINO/$N.tar.gz"
tar -tzf "$DESTINO/$N.tar.gz" > "$T/lista.txt"; tar -tzvf "$DESTINO/$N.tar.gz" > "$T/lista_v.txt"
grep -vE '^\./' "$T/lista.txt" && alto "Entradas fuera de ./"
grep -E '(^|/)\.\.(/|$)' "$T/lista.txt" && alto "Rutas con .."
grep -E '^[lh]' "$T/lista_v.txt" && alto "Enlaces dentro del paquete."
for f in ./artisan ./composer.json ./composer.lock ./public/build/manifest.json ./.env.example ./$MANUAL; do grep -qx "$f" "$T/lista.txt" || alto "Falta $f en el TAR."; done

echo "==> 5. Manifiesto y huellas"
TAM=$(stat -c %s "$DESTINO/$N.tar.gz"); H=$(sha256sum "$DESTINO/$N.tar.gz" | cut -d' ' -f1)
(cd "$DESTINO" && sha256sum "$N.tar.gz" > SHA256SUMS_ANFECA_PRODUCCION.txt)
{
    echo "paquete=$N.tar.gz"
    echo "sha256=$H"
    echo "tamano_bytes=$TAM"
    echo "rama=$RAMA"
    echo "commit=$COMMIT"
    echo "generado=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "estructura=proyecto Laravel en la raíz (./artisan); sin TAR interno"
    echo "manual=$MANUAL sha256=$MANUAL_SHA256 (idéntico al original entregado)"
    echo "sha256_composer_lock=$(sha256sum "$S/composer.lock" | cut -d' ' -f1)"
    echo "sha256_vite_manifest=$(sha256sum "$S/public/build/manifest.json" | cut -d' ' -f1)"
    echo "excluye=vendor node_modules .git .env storage database.sqlite pruebas laboratorio respaldos documentacion interna"
    echo "despliegue=CIFCA-PR-DEP-LARAVEL v2.0 · MIGRAR=0 · base existente certificacion_anfeca · usuario anfeca_app"
    echo "archivos=$(find "$S" -type f | wc -l)"
    echo
    echo "# Inventario completo: sha256  bytes  ruta"
    (cd "$S" && find . -type f -printf '%P\n' | LC_ALL=C sort | while read -r f; do printf '%s  %s  ./%s\n' "$(sha256sum "$f" | cut -d' ' -f1)" "$(stat -c %s "$f")" "$f"; done)
} > "$DESTINO/MANIFIESTO_PRODUCCION.txt"
cat "$DESTINO/SHA256SUMS_ANFECA_PRODUCCION.txt"; echo "tamaño $TAM bytes · $(grep -c '  \./' "$DESTINO/MANIFIESTO_PRODUCCION.txt") archivos"
