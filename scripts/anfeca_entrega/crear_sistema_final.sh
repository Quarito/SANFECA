#!/bin/bash
# =====================================================================================================================
# ANFECA · GENERA ANFECA_SISTEMA_FINAL.tar.gz: paquete ÚNICO de la APLICACIÓN (módulo solicitante, H-001…H-027).
# Solo en el equipo de compilación. El paquete NO ejecuta SQL, migraciones, restauraciones ni cargas de datos: la base de
# datos se administra por separado (modelo institucional de 38 tablas).
#
# Contenido:
#   aplicacion/anfeca_aplicacion.tar.gz   árbol listo para servir: código, vendor/ (--no-dev), public/build (Vite + PDF.js)
#   actualizacion/8095/                    transferencia para actualizar_anfeca_pruebas.py (preimágenes reales de 8095)
#   actualizacion/8090/                    aplicar_parche.sh / revertir_parche.sh sobre 923ad5d
#   instalacion_nueva/                     scripts de diagnóstico, instalación, verificación y reversión (parametrizables)
#   referencia/                            esquema institucional de 38 tablas (solo estructura) y su huella
#   docs/                                  manual de usuario (DOCX, PDF, matriz), manual técnico, matriz de observaciones,
#                                          resultados, dictamen y requisitos de seguridad pendientes
#
# Uso: VENDOR_PROD=<vendor --no-dev> NODE_MODULES=<node_modules> PHP=<php> bash crear_sistema_final.sh [DESTINO]
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"; REPO="$(git -C "$D" rev-parse --show-toplevel)"
DESTINO="$(cd "${1:-$PWD}" && pwd)"; PHP="${PHP:-php}"; COMPOSER="${COMPOSER_BIN:-$(command -v composer)}"
: "${VENDOR_PROD:?Indique VENDOR_PROD}" "${NODE_MODULES:?Indique NODE_MODULES}"
BASE_8095=$(git -C "$REPO" rev-parse f44eca0)
BASE_8090=923ad5db8b36ca8159bbaab9e34b45f1fd686ad3
MANIFEST_8095=7c2c20ec9e0283636d2e6db93f59ab2387668bfacfa576259a8b518ecd08bf67   # compilado instalado por e7ef421
N=ANFECA_SISTEMA_FINAL
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -z "$(git -C "$REPO" status --porcelain --untracked-files=no)" ] || alto "Hay cambios sin commit."
RAMA=$(git -C "$REPO" rev-parse --abbrev-ref HEAD); COMMIT=$(git -C "$REPO" rev-parse HEAD)
git -C "$REPO" fetch -q origin "$RAMA" && [ "$(git -C "$REPO" rev-parse FETCH_HEAD)" = "$COMMIT" ] || alto "origin/$RAMA no coincide con HEAD: publique primero."
grep -q "now(self::ZONA)->toDateString()" <(git -C "$REPO" show "$COMMIT:app/Services/Anfeca/Convocatorias.php") || alto "Convocatorias.php no usa la fecha real del servidor."
T="$(mktemp -d "${TMPDIR:-/tmp}/anfeca_final.XXXXXX")"; trap 'rm -rf "$T"' EXIT
P="$T/$N"; mkdir -p "$P"/{aplicacion,actualizacion/8095,actualizacion/8090,instalacion_nueva,referencia,docs}
echo "Rama $RAMA · commit $COMMIT"

echo "==> 1. Árbol de la aplicación (sin .env, sin respaldos de interfaz ni archivos temporales)"
mkdir "$T/fuente" && git -C "$REPO" archive "$COMMIT" | tar -x -C "$T/fuente"
(cd "$T/fuente" && rm -rf docs respaldos_interfaz entregas .github CLAUDE.md AGENTS.md tests phpunit.xml database/seeders database/modelo_actual_8088 app/Console/Commands/SembrarLaboratorioAnfeca.php \
    && mkdir -p ../conservar && cp scripts/anfeca_8088/ModeloOficial.php scripts/anfeca_8088/ModeloFisico.php ../conservar/ && rm -rf scripts \
    && mkdir -p scripts/anfeca_8088 && mv ../conservar/*.php scripts/anfeca_8088/ && find . \( -name '*.bak*' -o -name '*.respaldo*' -o -name '*.antes_*' -o -name '* - copia*' -o -name '*(1)*' \) -prune -exec rm -rf {} +)
[ ! -e "$T/fuente/.env" ] || alto "El árbol contiene .env."

echo "==> 2. vendor/ de producción y autoload optimizado"
[ -f "$VENDOR_PROD/autoload.php" ] || alto "VENDOR_PROD sin autoload.php."
cp -a "$VENDOR_PROD" "$T/fuente/vendor"
find "$T/fuente/vendor" -mindepth 3 -type d \( -name test -o -name tests -o -name test_files -o -name fixtures \) -prune -exec rm -rf {} +   # pruebas y fixtures de dependencias
(cd "$T/fuente" && "$PHP" "$COMPOSER" dump-autoload --no-dev --optimize --no-interaction -q && "$PHP" "$COMPOSER" check-platform-reqs --lock --no-dev -q) \
    || alto "Falló el autoload o la verificación de plataforma."
PHP_MINIMO=$(grep -o "PHP_VERSION_ID >= [0-9]*" "$T/fuente/vendor/composer/platform_check.php" | head -1 | grep -o '[0-9]*$')
[ "${PHP_MINIMO:-99999}" -le 80427 ] || alto "vendor/ exige PHP_VERSION_ID >= $PHP_MINIMO (> 8.4.27)."

echo "==> 3. public/build (Vite, sin fuentes remotas, manifest portable)"
cp -al "$NODE_MODULES" "$T/fuente/node_modules" 2> /dev/null || cp -a "$NODE_MODULES" "$T/fuente/node_modules"
(cd "$T/fuente" && ANFECA_SIN_FUENTES_REMOTAS=1 npm run build > "$T/vite.log" 2>&1) || { cat "$T/vite.log"; alto "Falló Vite."; }
rm -rf "$T/fuente/node_modules"
grep -rq fonts.bunny.net "$T/fuente/public/build" && alto "El compilado intenta cargar fuentes remotas."
grep -q '\.\./\|/home/\|/tmp/' "$T/fuente/public/build/manifest.json" && alto "manifest.json contiene rutas del equipo de compilación."
grep -q 'pdf.worker' "$T/fuente/public/build/manifest.json" || alto "Falta el trabajador de PDF.js."

echo "==> 4. Paquete de la aplicación"
mkdir -p "$T/fuente/storage/framework/"{cache/data,sessions,views} "$T/fuente/storage/logs" "$T/fuente/storage/app/private"
find "$T/fuente" -type d -exec chmod 0755 {} + && find "$T/fuente" -type f -exec chmod 0644 {} + && chmod 0755 "$T/fuente/artisan"
tar -C "$T/fuente" --owner=0 --group=0 --numeric-owner --sort=name -czf "$P/aplicacion/anfeca_aplicacion.tar.gz" .
(cd "$T/fuente" && find . -type f ! -path './vendor/*' -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum) > "$P/aplicacion/HUELLAS_APLICACION.txt"

echo "==> 5. Actualización de 8095 (actualizar_anfeca_pruebas.py; preimágenes reales del servidor)"
K="$T/estacion8095/actualizacion_8090/institucional"; mkdir -p "$K/archivos"
declare -A LOCAL; while IFS=$'\t' read -r r h; do LOCAL[$r]=$h; done < "$D/preimagenes_locales_8095.tsv"
: > "$K/archivos.tsv"
git -C "$REPO" diff --no-renames --name-status "$BASE_8095" "$COMMIT" -- app config resources/views routes public/css database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql | while IFS=$'\t' read -r estado ruta; do
    case "$ruta" in *.bak*|*.respaldo*|*.antes_*|app/Services/Anfeca/Convocatorias.php) continue;; esac
    [ "$estado" != D ] || alto "La actualización de 8095 no elimina archivos ($ruta)."
    nueva=$(git -C "$REPO" show "$COMMIT:$ruta" | sha256sum | cut -d' ' -f1)
    if [ -n "${LOCAL[$ruta]:-}" ]; then antes=${LOCAL[$ruta]}; [ "$antes" = "$nueva" ] && continue   # SMTP local idéntico: no se toca
    elif [ "$estado" = A ]; then antes=-; else antes=$(git -C "$REPO" show "$BASE_8095:$ruta" | sha256sum | cut -d' ' -f1); fi
    mkdir -p "$K/archivos/$(dirname "$ruta")"; git -C "$REPO" show "$COMMIT:$ruta" > "$K/archivos/$ruta"
    printf '%s\t%s\t%s\n' "$ruta" "$antes" "$nueva" >> "$K/archivos.tsv"
done
cp -a "$T/fuente/public/build" "$K/build"
printf 'commit=%s\nsha256_composer_lock=%s\n' "$COMMIT" "$(sha256sum "$T/fuente/composer.lock" | cut -d' ' -f1)" > "$T/estacion8095/manifiesto.txt"
cp "$D/preparar_anfeca_pruebas.py" "$D/actualizar_anfeca_pruebas.py" "$D/verificar_catalogo_y_rol.php" "$T/estacion8095/"
(cd "$T/estacion8095" && python3 -B preparar_anfeca_pruebas.py . institucional "sha256:$MANIFEST_8095" "$T/transferencia8095") > "$P/actualizacion/8095/huellas_transferencia.txt"
cp -a "$T/transferencia8095" "$P/actualizacion/8095/transferencia"
cp "$D/verificar_compatibilidad_8095.php" "$D/verificar_recursos.py" "$P/actualizacion/8095/"
{ echo "# Huellas ESPERADAS después de aplicar en 8095 (sha256sum -c desde /var/www/ANFECA_PRUEBAS)."
  echo "# AppServiceProvider.php cambia a propósito (SMTP anfeca-smtp + scoped Convocatorias); los otros dos SMTP se conservan."
  for f in app/Notifications/EnlaceRecuperacion.php app/Providers/AppServiceProvider.php config/mail.php; do
      echo "$(git -C "$REPO" show "$COMMIT:$f" | sha256sum | cut -d' ' -f1)  $f"; done; } > "$P/actualizacion/8095/HUELLAS_LOCALES_POSTERIORES.txt"
cp -a "$T/estacion8095" "$P/actualizacion/8095/estacion"
{ printf 'ruta\tsha256_en_8095\tsha256_nuevo\n'; cat "$K/archivos.tsv"; } > "$P/actualizacion/8095/MANIFIESTO-ARCHIVOS.tsv"

echo "==> 6. Actualización de 8090 (aplicar_parche.sh sobre 923ad5d)"
NOMBRE=ANFECA_ACTUALIZACION_8090 BUILD_DIR="$T/fuente/public/build" bash "$REPO/scripts/anfeca_8090/parche_h013_h019/crear_parche.sh" "$BASE_8090" "$COMMIT" "$T" > "$T/8090.log" 2>&1 || { cat "$T/8090.log"; alto "Falló la actualización de 8090."; }
tar -xzf "$T/ANFECA_ACTUALIZACION_8090.tar.gz" -C "$P/actualizacion/8090" --strip-components=1

echo "==> 7. Instalación nueva, referencia de base de datos y documentación"
# Solo el instalador desde cero y sus verificadores de solo lectura (lista explícita). Los scripts históricos que crean o
# cargan bases (02/03/07) NO se incluyen: la base se restaura y administra por separado.
mkdir -p "$P/instalacion_nueva/plantillas" "$P/instalacion_nueva/sql"
cp "$D/instalar_anfeca.sh" "$D/desinstalar_anfeca.sh" "$D/instalacion_anfeca.conf.ejemplo" "$D/env.produccion.ejemplo" \
   "$D/verificar_instalacion.php" "$D/verificar_catalogo_y_rol.php" "$D/verificar_recursos.py" "$P/instalacion_nueva/"
cp "$D/plantillas/apache-vhost.conf" "$D/plantillas/php-fpm-pool.conf" "$P/instalacion_nueva/plantillas/"
cp "$D/sql/permisos_minimos_rol_operativo.sql" "$P/instalacion_nueva/sql/"
chmod 0755 "$P/instalacion_nueva/"*.sh
cp "$REPO/database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql" "$REPO/database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql.sha256" "$P/referencia/"
(cd "$P/referencia" && sha256sum -c --quiet anfeca_modelo_38_tablas_vigente.sql.sha256) || alto "El esquema de referencia no coincide con su huella."
M="$REPO/docs/anfeca/manual_final"
cp "$M/MANUAL_USUARIO_ANFECA_FINAL.docx" "$M/MANUAL_USUARIO_ANFECA_FINAL.pdf" "$M/ANFECA_MATRIZ_PANTALLA_CAPTURA_SECCION.xlsx" "$P/docs/"
for doc in LEEME_SISTEMA_FINAL.md MANUAL_TECNICO_ANFECA.md MATRIZ_OBSERVACIONES_ANFECA.md RESULTADOS_PRUEBAS_FINAL.md DICTAMEN_LIBERACION_ANFECA.md \
           SEGURIDAD_PENDIENTE_HTTPS_SMTP.md ESTADO_H023_H027.md ACTUALIZAR_ANFECA_PRUEBAS.md AUD_003_010_ANALISIS.md \
           MANUAL_INSTALACION_DESDE_CERO.md REQUISITOS_INFRAESTRUCTURA.md POSTGRESQL_PRIVILEGIOS.md RESPALDO_RECUPERACION.md \
           MATRIZ_PANTALLA_TABLA_CAMPO.md ARCHIVOS_MODIFICADOS.md; do
    [ -f "$REPO/docs/anfeca/$doc" ] && cp "$REPO/docs/anfeca/$doc" "$P/docs/"
done
cp "$P/docs/LEEME_SISTEMA_FINAL.md" "$P/LEEME.md" 2> /dev/null || true
[ -d "$REPO/docs/anfeca/evidencias_final" ] && cp -a "$REPO/docs/anfeca/evidencias_final" "$P/docs/evidencias"
echo "==> 7b. Revisión recursiva: secretos, datos y nombres no permitidos (incluido el TAR interno de la aplicación)"
mkdir "$T/revision" && tar -xzf "$P/aplicacion/anfeca_aplicacion.tar.gz" -C "$T/revision"
for x in "$T/revision" "$P"; do
    find "$x" \( -name '*.tar*' -o -name '*.tgz' -o -name '*.zip' \) ! -path "$P/aplicacion/anfeca_aplicacion.tar.gz" -printf '   archivo interno %P\n'
done
find "$T/revision" \( -name '.env' -o -name '.env.*' ! -name '.env.example' -o -name '.git' -o -name node_modules -o -name '*.log' -o -name '*.sqlite' \
    -o -name '*.key' -o -name '*.pem' -o -name '*.p12' -o -name '*.bak*' -o -path '*/storage/app/private/*' -type f ! -name .gitignore -o -path '*/storage/framework/sessions/*' -type f ! -name .gitignore \) | grep . && alto "El TAR interno contiene archivos no permitidos."
grep -rIE 'DB_PASSWORD="?[^"$ ]{4,}|MAIL_PASSWORD="?[^"$ ]{4,}|APP_KEY=base64:|BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY|adminlab|lab-app-solo' "$T/revision" --exclude-dir=vendor \
    | grep -vE 'PASSWORD=null$' | grep . && alto "Posible secreto en el TAR interno."
grep -rIl 'lab-app-solo\|adminlab' "$T/revision/vendor" && alto "Posible secreto en vendor."
[ -z "$(ls "$T/revision/tests" "$T/revision/database/seeders" 2> /dev/null)" ] || alto "El TAR interno contiene pruebas o seeders."
[ ! -e "$T/revision/app/Console/Commands/SembrarLaboratorioAnfeca.php" ] || alto "El TAR interno contiene el sembrado de laboratorio."
(cd "$T/revision" && find . -type f | sed 's|^\./||' | awk -F/ '{print ($1=="vendor"?"vendor/ (dependencias de producción)":$1"/"$2)}' | sort | uniq -c) > "$T/inventario_app.txt"
rm -rf "$T/revision"
grep -rIlE 'DB_PASSWORD="?[^"$ ]{4,}|MAIL_PASSWORD=[^$ ]{4,}|APP_KEY=base64:|BEGIN (RSA|OPENSSH) PRIVATE' "$P" && alto "Se detectó un posible secreto en el paquete."
find "$P" \( -name '.env' -o -name '* - copia*' -o -name '*(1)*' -o -name '__pycache__' -o -name '*.pyc' \) | grep -q . && alto "Nombres de archivo no permitidos en el paquete."

echo "==> 8. Manifiesto y huellas"
cat > "$P/manifiesto.txt" <<EOF
entrega=$N
rama=$RAMA
commit=$COMMIT
generado=$(date -u +%Y-%m-%dT%H:%M:%SZ)
php_vendor_minimo=PHP_VERSION_ID>=$PHP_MINIMO (compatible con 8.4.27 y 8.5.12)
node=$(node -v) npm=$(npm -v)
sha256_composer_lock=$(sha256sum "$T/fuente/composer.lock" | cut -d' ' -f1)
sha256_package_lock=$(sha256sum "$T/fuente/package-lock.json" | cut -d' ' -f1)
sha256_vite_manifest=$(sha256sum "$T/fuente/public/build/manifest.json" | cut -d' ' -f1)
sha256_esquema_38_tablas=$(cut -d' ' -f1 "$P/referencia/anfeca_modelo_38_tablas_vigente.sql.sha256")
firma_modelo=38|190|38|38|38|98
base_8095=$BASE_8095 (H-020.1, manifest $MANIFEST_8095)
base_8090=$BASE_8090
ejecuta_sql=no migraciones=no seeders=no brokers=no anuies_externo=no docker=no composer_en_servidor=no npm_en_servidor=no
sin_datos_personales=si sin_credenciales=si sin_env=si
EOF
{ echo "# ANFECA_SISTEMA_FINAL · inventario de archivos (commit $COMMIT)"; echo; echo "## Paquete (bytes  ruta)"
  (cd "$P" && find . -type f -printf '%s  %P\n' | LC_ALL=C sort -k2); echo; echo "## aplicacion/anfeca_aplicacion.tar.gz (archivos por directorio)"; cat "$T/inventario_app.txt"; } > "$P/docs/INVENTARIO_ARCHIVOS.txt"
(cd "$P" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
tar -C "$T" --owner=0 --group=0 --numeric-owner --sort=name -czf "$DESTINO/$N.tar.gz" "$N"
(cd "$DESTINO" && sha256sum "$N.tar.gz" > SHA256SUMS_ANFECA_FINAL.txt)
cat "$P/manifiesto.txt"; ls -l "$DESTINO/$N.tar.gz"; cat "$DESTINO/SHA256SUMS_ANFECA_FINAL.txt"; cat "$P/actualizacion/8095/huellas_transferencia.txt"
