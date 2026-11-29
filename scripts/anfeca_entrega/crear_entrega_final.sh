#!/bin/bash
# =====================================================================================================================
# ANFECA · GENERA ANFECA_SISTEMA_FINAL.tar.gz (en el equipo de compilación con acceso a GitHub, Packagist y npm).
# Mismo mecanismo que el paquete con el que se instaló 8090 (bundle + vendor/ + public/build + huellas) y,
# en un solo archivo, las dos modalidades: actualizacion_8090/ (incremental) y scripts/03_instalar_nuevo.sh (completa).
# Uso: PHP=<php> MANUAL=<directorio> RESULTADOS=<dir bateria> DOCUMENTACION=<directorio> bash crear_entrega_final.sh
# No incluye .env, credenciales, sesiones, expedientes, histórico real ni datos personales.
# =====================================================================================================================
set -euo pipefail
REPO="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
PHP="${PHP:-php}"; COMPOSER="${COMPOSER_BIN:-$(command -v composer)}"
BASE_WORK=397772e157e5e4e4d61f0f3ba760c95bac6dcd26
# Base de la actualización incremental de 8090 y carpeta de su parche (V2: 3480c68 + parche_obs_025_028).
BASE_INSTITUCIONAL=3480c68f077adafc324065119ebde6c7b8351238
BASE_CLAUDE=87e20c88bd3ed8787fd3666e45cff1e532737414
BASE_OBS_033=cc0d933e73216d76e9f506aea49e23737cd6e0f2
BASE_ESTABILIZADO=923ad5db8b36ca8159bbaab9e34b45f1fd686ad3
BASE_OBS_032=0ceee6aa908aeea99ad7e4abd2f50749e4523833
PARCHE_DIR="${PARCHE_DIR:-parche_obs_025_028}"
DESTINO="${DESTINO:-$PWD}"
: "${MANUAL:?}" "${RESULTADOS:?}" "${DOCUMENTACION:?}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -z "$(git -C "$REPO" status --porcelain --untracked-files=no)" ] || alto "Hay cambios sin commit."
RAMA=$(git -C "$REPO" rev-parse --abbrev-ref HEAD); COMMIT=$(git -C "$REPO" rev-parse HEAD)
git -C "$REPO" fetch -q origin "$RAMA" && [ "$(git -C "$REPO" rev-parse FETCH_HEAD)" = "$COMMIT" ] || alto "origin/$RAMA no coincide con HEAD: publique primero."
git -C "$REPO" merge-base --is-ancestor "$BASE_WORK" "$COMMIT" || alto "El commit no contiene la base de Work $BASE_WORK."
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
N=ANFECA_SISTEMA_FINAL; P="$T/$N"; mkdir -p "$P"/{aplicacion,actualizacion_8090,scripts,docs/resultados}
echo "Rama $RAMA · commit $COMMIT"

echo "==> 1. Bundle verificable y árbol exacto del commit"
git init -q --bare "$T/r.git"; git -C "$T/r.git" fetch -q "$REPO" "refs/heads/$RAMA:refs/heads/$RAMA"
git -C "$T/r.git" bundle create -q "$P/aplicacion/repositorio.bundle" "refs/heads/$RAMA"
git -C "$T/r.git" bundle verify "$P/aplicacion/repositorio.bundle" > /dev/null
git clone -q --branch "$RAMA" "$P/aplicacion/repositorio.bundle" "$T/fuente"
[ "$(git -C "$T/fuente" rev-parse HEAD)" = "$COMMIT" ] || alto "El bundle no contiene $COMMIT."
git -C "$T/fuente" merge-base --is-ancestor "$BASE_WORK" HEAD || alto "El bundle no contiene la base de Work."

echo "==> 2. vendor/ (composer --no-dev) y public/build/ (Vite, sin fuentes remotas)"
if [ -n "${VENDOR_OFFLINE:-}" ] || [ -n "${BUILD_DIR_VERIFICADO:-}" ]; then
    : "${VENDOR_OFFLINE:?}" "${BUILD_DIR_VERIFICADO:?}" "${COMMIT_COMPILADO:?}"
    [ "$COMMIT_COMPILADO" = "$COMMIT" ] || alto "Los compilados corresponden a otro commit."
    test -f "$VENDOR_OFFLINE/autoload.php" && test -f "$BUILD_DIR_VERIFICADO/manifest.json" || alto "Faltan los artefactos offline."
    cp -a "$VENDOR_OFFLINE" "$T/fuente/vendor"
    cp -a "$BUILD_DIR_VERIFICADO" "$T/fuente/public/build"
else
    (cd "$T/fuente" && "$PHP" "$COMPOSER" install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts -q) ||
        alto "Falló composer install."
    (cd "$T/fuente" && npm ci --no-audit --no-fund --silent && ANFECA_SIN_FUENTES_REMOTAS=1 npm run build --silent) || alto "Falló Vite."
fi
(cd "$T/fuente" && "$PHP" "$COMPOSER" check-platform-reqs --lock --no-dev -q) || alto "Dependencias incompatibles con PHP."
grep -rq fonts.bunny.net "$T/fuente/public/build" && alto "El compilado intenta cargar fuentes remotas."
PHP_MINIMO=$(grep -o "PHP_VERSION_ID >= [0-9]*" "$T/fuente/vendor/composer/platform_check.php" | head -1 | grep -o '[0-9]*$')
[ "${PHP_MINIMO:-99999}" -le 80427 ] || alto "vendor/ exige PHP_VERSION_ID >= $PHP_MINIMO (> 8.4.27)."
tar -C "$T/fuente" --exclude=.git -czf "$P/aplicacion/dependencias.tar.gz" vendor public/build

echo "==> 3. Una actualización incremental desde la versión que ya está instalada"
for variante in institucional claude obs032 obs033 estabilizado; do
    case "$variante" in
        institucional) base=$BASE_INSTITUCIONAL ;;
        claude) base=$BASE_CLAUDE ;;
        obs032) base=$BASE_OBS_032 ;;
        obs033) base=$BASE_OBS_033 ;;
        estabilizado) base=$BASE_ESTABILIZADO ;;
    esac
    mkdir "$T/$variante" "$P/actualizacion_8090/$variante"
    BUILD_DIR="$T/fuente/public/build" bash "$REPO/scripts/anfeca_8090/$PARCHE_DIR/crear_parche.sh" "$base" "$COMMIT" "$T/$variante"
    tar -xf "$T/$variante"/ANFECA_8090_parche_*.tar -C "$T/$variante"
    cp -a "$T/$variante"/ANFECA_8090_parche_*/. "$P/actualizacion_8090/$variante/"
    cmp "$P/actualizacion_8090/$variante/build/manifest.json" "$T/fuente/public/build/manifest.json"
done

echo "==> 5. Scripts, documentación, manual y resultados"
cp -a "$REPO/scripts/anfeca_entrega/." "$P/scripts/"; rm -f "$P/scripts/crear_entrega_final.sh"
mkdir -p "$P/scripts/historico" && cp -a "$REPO/scripts/anfeca_8090/historico/." "$P/scripts/historico/"
for d in LEEME_ENTREGA_FINAL.md MATRIZ_CUMPLIMIENTO_ENTREGA_FINAL.md OBS_025_028_ENTREGA_V2.md MATRIZ_VISUAL_OBS_026.md \
         MATRIZ_CONVOCATORIAS_OBS_027.md RESULTADOS_V2.md OBS_017_024_PARCHE_SOLICITANTE.md RESULTADOS_OBS_017_024.md \
         FASE_11_2_PARCHE_SOLICITANTE.md OBS_016_HISTORICO_INSTITUCIONAL.md PROCEDIMIENTO_DESPLIEGUE_8090.md \
         PROCEDIMIENTO_REVERSION_8090.md VALIDACION_RECUPERACION_PASSWORD.md MATRIZ_MANUAL_8090.md; do
    [ -f "$REPO/docs/anfeca/$d" ] && cp "$REPO/docs/anfeca/$d" "$P/docs/"
done
cp "$REPO/docs/anfeca/OBS_029_032_ENTREGA_FINAL.md" "$P/LEEME.md"
cp "$REPO/docs/anfeca/ACTUALIZAR_ANFECA_PRUEBAS.md" "$P/docs/"
cp "$REPO/docs/anfeca/EXPORTAR_DATOS_OBS_033.md" "$P/docs/"
cp -a "$MANUAL"/. "$P/docs/"
cp -a "$DOCUMENTACION"/. "$P/docs/"
cp "$RESULTADOS"/*.txt "$P/docs/resultados/"
# Evidencias visuales (capturas de laboratorio con datos ficticios) y medición de pantallas, si se indican.
[ -n "${EVIDENCIAS:-}" ] && cp -a "$EVIDENCIAS" "$P/docs/evidencias"
# Dictamen técnico (DOCX/PDF), si se indica su carpeta.
if [ -n "${DICTAMEN:-}" ]; then cp "$DICTAMEN"/ANFECA_DICTAMEN_TECNICO.* "$P/docs/"; fi
grep -rIlE 'DB_PASSWORD="[^"]+"|APP_KEY=base64:|BEGIN (RSA|OPENSSH) PRIVATE' "$P" && alto "Se detectó un secreto en el paquete."

echo "==> 6. Manifiesto y huellas"
h() { sha256sum "$T/fuente/$1" | cut -d' ' -f1; }
cat > "$P/manifiesto.txt" <<EOF
entrega=$N
rama=$RAMA
commit=$COMMIT
base_work=$BASE_WORK
generado=$(date -u +%Y-%m-%dT%H:%M:%SZ)
php_compilacion=$("$PHP" -r 'echo PHP_VERSION;')
php_vendor_minimo=PHP_VERSION_ID>=$PHP_MINIMO (compatible con 8.4.27)
composer=$("$PHP" "$COMPOSER" --version 2>/dev/null | grep -m1 -o 'version [^ ]*' | cut -d' ' -f2)
node=$(node -v)
npm=$(npm -v)
sha256_composer_lock=$(h composer.lock)
sha256_package_lock=$(h package-lock.json)
sha256_esquema_sql=$(h database/modelo_actual_8088/esquema.sql)
sha256_vite_manifest=$(h public/build/manifest.json)
base_obs032=$BASE_OBS_032
base_claude=$BASE_CLAUDE
base_institucional=$BASE_INSTITUCIONAL
modalidad_1=actualizacion_8090 (scripts/01_actualizar_8090.sh)
modalidad_2=instalacion completa (scripts/00_diagnostico.sh, 02_exportar_referencia.sh, 03_instalar_nuevo.sh, 04_verificar.sh, 06_historico.sh)
sin_datos_personales=si sin_credenciales=si sin_env=si
EOF
(cd "$P" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
tar -C "$T" -czf "$DESTINO/$N.tar.gz" "$N"
(cd "$DESTINO" && sha256sum "$N.tar.gz" > "$N.tar.gz.sha256")
echo; cat "$P/manifiesto.txt"; echo; ls -l "$DESTINO/$N.tar.gz"; cat "$DESTINO/$N.tar.gz.sha256"
