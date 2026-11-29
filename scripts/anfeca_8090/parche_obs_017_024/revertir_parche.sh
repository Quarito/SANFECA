#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · REVIERTE el parche OBS-017 a OBS-024 con el respaldo que generó aplicar_parche.sh.
# Restaura los archivos anteriores (incluida la corrección local de HistoricoCertificados.php si existía), retira los
# archivos y compilados que el parche creó, restaura manifest.json y reconstruye las cachés. No toca PostgreSQL, .env,
# vendor/ ni otros ambientes. Las solicitudes, documentos y usuarios registrados después se conservan.
# Uso: sudo RESPALDO=/var/backups/anfeca8090/parche_obs_017_024_<fecha> bash revertir_parche.sh [--ejecutar]
# =====================================================================================================================
set -euo pipefail
MODO="${1:-simular}"
APP="${APP:-/var/www/ANFECA_8090}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICIO="${FPM_SERVICIO:-php-fpm-anfeca8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"
R="${RESPALDO:-$(cat /var/backups/anfeca8090/ultimo_parche_obs_017_024.txt 2> /dev/null || true)}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -n "$R" ] && [ -d "$R" ] || alto "Indique RESPALDO=<directorio del respaldo del parche>."
[ "$MODO" = simular ] || [ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
(cd "$R" && sha256sum --strict --check --quiet SHA256SUMS) || alto "El respaldo no coincide con sus huellas."

echo "Respaldo: $R"
echo "Se restauran: $(wc -l < "$R/existentes.txt") archivos · se retiran: $(wc -l < "$R/creados.txt") archivos y $(wc -l < "$R/build_creados.txt") compilados"
[ "$MODO" = --ejecutar ] || { echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; exit 0; }

tar -C "$APP" -xzf "$R/archivos_anteriores.tar.gz"
while read -r ruta; do [ -n "$ruta" ] && rm -f -- "$APP/$ruta"; done < "$R/creados.txt"
cp --no-preserve=all "$R/manifest_anterior.json" "$APP/public/build/manifest.json"
while read -r ruta; do [ -n "$ruta" ] && rm -f -- "$APP/$ruta"; done < "$R/build_creados.txt"
chown -R --reference="$APP/public" "$APP/public/build"
command -v restorecon > /dev/null && { restorecon -R "$APP/app" "$APP/config" "$APP/resources" "$APP/public" 2> /dev/null || true; }
if [ "$(cat "$R/config_en_cache.txt")" = si ]; then (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q); fi
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan view:clear -q)
systemctl reload "$FPM_SERVICIO"; sleep 1
while IFS=$'\t' read -r ruta anterior nueva; do
    [ "$anterior" = - ] && continue
    actual=$(sha256sum "$APP/$ruta" | cut -d' ' -f1)
    [ "$actual" = "$anterior" ] || [ "$actual" = "$(cat "$R/historico_correccion_local.sha256" 2> /dev/null)" ] || echo "AVISO: $ruta no volvió a la base ($actual)"
done < "$R/archivos.tsv"
echo "/login → $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/login")"
echo "Parche OBS-017 a OBS-024 revertido."
