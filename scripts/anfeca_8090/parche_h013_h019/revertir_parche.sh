#!/bin/bash
# =====================================================================================================================
# ANFECA · REVIERTE el parche H-013 a H-019 con el respaldo que generó aplicar_parche.sh.
# Orden: verifica el respaldo → restaura manifest.json (deja de referenciar los compilados nuevos) → restaura los archivos
# anteriores con sus permisos → retira los archivos y compilados que el parche creó → SELinux → cachés → PHP-FPM →
# comprueba huellas y HTTP. No toca PostgreSQL, .env, APP_KEY, vendor/, storage/ ni otros ambientes. Las solicitudes,
# documentos y usuarios registrados después se conservan. Los procedimientos SQL (H-015, H-019) tienen su propia reversión.
# Uso: sudo RESPALDO=/var/backups/anfeca8090/parche_h013_h019_<fecha>.XXXX bash revertir_parche.sh [--ejecutar]
# =====================================================================================================================
set -euo pipefail
MODO="${1:-simular}"
APP="${APP:-/var/www/ANFECA_8090}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICIO="${FPM_SERVICIO:-php-fpm-anfeca8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"; URL="${URL:-http://127.0.0.1:$PUERTO_WEB}"
R="${RESPALDO:-$(cat "${RESPALDOS:-/var/backups/anfeca8090}/ultimo_parche_h013_h019.txt" 2> /dev/null || true)}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -n "$R" ] && [ -d "$R" ] || alto "Indique RESPALDO=<directorio del respaldo del parche>."
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
(cd "$R" && sha256sum --strict --check --quiet SHA256SUMS) || alto "El respaldo no coincide con sus huellas."
tar -tzf "$R/archivos_anteriores.tar.gz" > /dev/null || alto "El archivo del respaldo está dañado."

echo "Respaldo: $R"
echo "Se restauran: $(wc -l < "$R/existentes.txt") archivos y manifest.json · se retiran: $(wc -l < "$R/creados.txt") archivos y $(wc -l < "$R/build_creados.txt") compilados"
[ "$MODO" = --ejecutar ] || { echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; exit 0; }

install -m 0644 "$R/manifest_anterior.json" "$APP/public/build/manifest.json.reversion_tmp"
chown --reference="$APP/public/build" "$APP/public/build/manifest.json.reversion_tmp"
mv -f "$APP/public/build/manifest.json.reversion_tmp" "$APP/public/build/manifest.json"
tar -C "$APP" --same-owner -xzf "$R/archivos_anteriores.tar.gz"
while read -r modo dueno grupo ruta; do
    [ -e "$APP/$ruta" ] && chmod "$modo" "$APP/$ruta" && chown "$dueno:$grupo" "$APP/$ruta"
done < "$R/permisos_anteriores.txt"
while read -r ruta; do [ -n "$ruta" ] && rm -f -- "$APP/$ruta"; done < "$R/creados.txt"
while read -r ruta; do [ -n "$ruta" ] && rm -f -- "$APP/$ruta"; done < "$R/build_creados.txt"
command -v restorecon > /dev/null && restorecon -R "$APP/public/build" "$APP/public/css" "$APP/app" "$APP/resources"
if [ "$(cat "$R/config_en_cache.txt")" = si ]; then (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q); fi
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan view:clear -q)
if [ "$FPM_SERVICIO" != ninguno ]; then systemctl reload "$FPM_SERVICIO"; sleep 1; fi
(cd "$APP" && sha256sum --strict --check --quiet "$R/huellas_anteriores.txt") || alto "Los archivos restaurados no coinciden con el respaldo."
cmp -s "$R/manifest_anterior.json" "$APP/public/build/manifest.json" || alto "manifest.json no coincide con el respaldo."
codigo=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' "$URL/login") || alto "Archivos restaurados. Queda pendiente la comprobación HTTP."
[ "$codigo" = 200 ] || alto "Archivos restaurados. /login devolvió HTTP $codigo."
echo "Parche H-013 a H-019 revertido. Huellas de 923ad5d restauradas. /login → $codigo."
