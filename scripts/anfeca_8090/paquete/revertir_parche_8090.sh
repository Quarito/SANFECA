#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · REVERTIR EL ÚLTIMO PARCHE INCREMENTAL: vuelve al commit anterior y restaura public/build/ desde el
# respaldo que hizo aplicar_parche.sh. No toca .env, vendor/, la base de datos ni otros ambientes.
# Uso: sudo bash revertir_parche.sh                 (o RESPALDO=/var/backups/anfeca8090/parche_<…> sudo -E bash …)
# =====================================================================================================================
set -euo pipefail
APP="${APP:-/var/www/ANFECA_8090}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICIO="${FPM_SERVICIO:-php-fpm-anfeca8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0="$APP"
R="${RESPALDO:-$(cat /var/backups/anfeca8090/ultimo_parche.txt 2>/dev/null)}"
[ -n "$R" ] && [ -f "$R/commit_anterior.txt" ] || alto "No se encontró el respaldo del parche (RESPALDO=…)."
(cd "$R" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del respaldo $R no coinciden."
ANTERIOR=$(cat "$R/commit_anterior.txt")
echo "Revertir $(git -C "$APP" rev-parse --short HEAD) → ${ANTERIOR:0:12} con el respaldo $R"
git -C "$APP" checkout -q -f --detach "$ANTERIOR"
rm -rf "$APP/public/build" && tar -xzf "$R/build_anterior.tar.gz" -C "$APP"
chown -R root:"$USUARIO_WEB" "$APP/app" "$APP/config" "$APP/resources" "$APP/routes" "$APP/public"
command -v restorecon > /dev/null && restorecon -R "$APP" || true
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan optimize:clear -q && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q \
    && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan view:cache -q)
systemctl reload "$FPM_SERVICIO"; sleep 1
echo "   /login → $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/login")"
echo "8090 de vuelta en $(git -C "$APP" log -1 --format='%h %s')."
