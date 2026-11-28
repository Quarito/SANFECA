#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · APLICAR PARCHE INCREMENTAL sobre /var/www/ANFECA_8090 (se ejecuta desde el directorio del parche).
# Solo cambia el código del commit (git) y public/build/. NO toca .env, vendor/, la base de datos, PHP global,
# Composer, npm ni otros ambientes. Antes de aplicar respalda el commit y public/build/; si una comprobación falla,
# revierte solo. Sin --ejecutar, simula (muestra el commit, los archivos y las comprobaciones previas).
# Uso: sudo bash aplicar_parche.sh --ejecutar
# =====================================================================================================================
set -euo pipefail
MODO="${1:-simular}"
APP="${APP:-/var/www/ANFECA_8090}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICIO="${FPM_SERVICIO:-php-fpm-anfeca8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"
D="$(cd "$(dirname "$0")" && pwd)"; FECHA=$(date +%Y%m%d_%H%M%S)
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
paso() { printf '\n==> %s\n' "$*"; }
export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0="$APP"
[ "$MODO" = simular ] || [ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
[ "$APP" = /var/www/ANFECA_8090 ] || alto "Este parche solo se aplica a /var/www/ANFECA_8090."

paso "1. Integridad del parche"
(cd "$D" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del parche no coinciden."
BASE=$(sed -n 's/^base=//p' "$D/manifiesto.txt"); NUEVO=$(sed -n 's/^commit=//p' "$D/manifiesto.txt"); RAMA=$(sed -n 's/^rama=//p' "$D/manifiesto.txt")
echo "Base ${BASE:0:12} → commit ${NUEVO:0:12} (rama $RAMA)"

paso "2. Estado del ambiente"
ACTUAL=$(git -C "$APP" rev-parse HEAD)
[ "$ACTUAL" = "$NUEVO" ] && { echo "El parche ya está aplicado (${NUEVO:0:12})."; exit 0; }
[ "$ACTUAL" = "$BASE" ] || alto "8090 está en ${ACTUAL:0:12}, no en la base ${BASE:0:12} del parche."
[ -z "$(git -C "$APP" status --porcelain --untracked-files=no)" ] || alto "Hay archivos versionados modificados en $APP: revise antes de aplicar."
git -C "$APP" bundle verify "$D/parche.bundle" > /dev/null 2>&1 || alto "El bundle no es aplicable sobre este repositorio."
echo "Archivos que cambian:"; sed 's/^/   /' "$D/archivos.txt"
[ "$MODO" = --ejecutar ] || { echo; echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; exit 0; }

paso "3. Respaldo (commit, public/build y archivos que cambian)"
R=/var/backups/anfeca8090/parche_${NUEVO:0:12}_$FECHA; install -d -m 700 "$R"
echo "$ACTUAL" > "$R/commit_anterior.txt"
tar -C "$APP" -czf "$R/build_anterior.tar.gz" public/build
awk '$1 != "A" && $1 != "eliminado" {print $3}' "$D/archivos.txt" | (cd "$APP" && xargs -r tar -czf "$R/archivos_anteriores.tar.gz" 2>/dev/null) || true
cp "$D/manifiesto.txt" "$D/archivos.txt" "$R/"; cp "$D/revertir_parche.sh" "$R/"
(cd "$R" && sha256sum ./*.tar.gz ./*.txt > SHA256SUMS)
echo "$R" > /var/backups/anfeca8090/ultimo_parche.txt; echo "Respaldo: $R"

revertir() { echo; echo "Comprobación fallida: se revierte."; RESPALDO="$R" bash "$R/revertir_parche.sh"; alto "Parche revertido; 8090 sigue en ${ACTUAL:0:12}."; }

paso "4. Código y compilado Vite"
git -C "$APP" fetch -q "$D/parche.bundle" "$RAMA" || revertir
git -C "$APP" checkout -q --detach "$NUEVO" || revertir
while read -r estado huella ruta; do
    [ "$estado" = eliminado ] && { [ ! -e "$APP/$ruta" ] || revertir; continue; }
    [ "$(sha256sum "$APP/$ruta" | cut -d' ' -f1)" = "$huella" ] || { echo "Huella distinta: $ruta"; revertir; }
done < "$D/archivos.txt"
rm -rf "$APP/public/build" && tar -xzf "$D/build.tar.gz" -C "$APP" || revertir
[ "$(sha256sum "$APP/public/build/manifest.json" | cut -d' ' -f1)" = "$(sed -n 's/^sha256_vite_manifest=//p' "$D/manifiesto.txt")" ] || revertir

paso "5. Permisos, SELinux, cachés de Laravel y PHP-FPM exclusivo"
chown -R root:"$USUARIO_WEB" "$APP/app" "$APP/config" "$APP/resources" "$APP/routes" "$APP/public" "$APP/scripts" "$APP/database" || revertir
chmod -R g+rwX "$APP/storage" "$APP/bootstrap/cache"
command -v restorecon > /dev/null && restorecon -R "$APP" || true
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan optimize:clear -q && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q \
    && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan view:cache -q) || revertir
systemctl reload "$FPM_SERVICIO" || revertir
sleep 1

paso "6. Comprobaciones"
ok=1
c=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/login"); echo "   /login → $c"; [ "$c" = 200 ] || ok=0
c=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/registro/certificacion"); echo "   /registro/certificacion sin sesión → $c (302)"; [ "$c" = 302 ] || ok=0
c=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/.env"); echo "   /.env → $c"; [ "$c" = 403 ] || [ "$c" = 404 ] || ok=0
if (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan anfeca:verificar-esquema --referencia=fisica > /dev/null); then r=0; else r=$?; fi; echo "   esquema físico (37 tablas) → código $r"; [ $r = 0 ] || ok=0
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" -r 'require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $t = App\Services\Anfeca\Catalogo::tiposPersonalActivos(); $r = App\Services\Anfeca\Catalogo::areasCertificacion();
    echo "   tipos de personal activos: ".count($t)." · áreas: ".count($r).PHP_EOL; foreach ($t as $x) echo "     [".$x["id"]."] ".$x["descripcion"].PHP_EOL; exit(count($t) > 0 && count($r) > 0 ? 0 : 1);') || ok=0
[ "$ok" = 1 ] || revertir
echo; echo "Parche aplicado: 8090 en $(git -C "$APP" log -1 --format='%h %s'). Respaldo y reversión en $R"
