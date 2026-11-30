#!/bin/bash
# =====================================================================================================================
# ANFECA · RECUPERACIÓN ANTE INSTALACIÓN FALLIDA. Retira SOLO lo que instalar_anfeca.sh creó (según su registro):
# VirtualHost y pool propios (si su huella no cambió) y APP_DIR, que se MUEVE a RESPALDOS (no se borra).
# No toca la base de datos, otros VirtualHosts, otros pools ni otras aplicaciones. No revierte booleanos SELinux.
# Uso: sudo bash desinstalar_anfeca.sh <archivo.conf> [--ejecutar]
# =====================================================================================================================
set -euo pipefail
CONF="${1:-}"; MODO="${2:-simular}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -n "$CONF" ] && [ -f "$CONF" ] || alto "Uso: sudo bash desinstalar_anfeca.sh <archivo.conf> [--ejecutar]"
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
# shellcheck disable=SC1090
source "$CONF"
NOMBRE="${NOMBRE_INSTANCIA:-anfeca}"; REGISTRO="$RESPALDOS/instalacion_$NOMBRE.manifiesto"
[ -f "$REGISTRO" ] || alto "No hay registro de instalación ($REGISTRO)."
cat "$REGISTRO"
grep '^creado_archivo=' "$REGISTRO" | while read -r linea; do
    archivo=$(echo "${linea#creado_archivo=}" | cut -d' ' -f1); huella=$(echo "$linea" | cut -d' ' -f2)
    [ -f "$archivo" ] || { echo "   ya no existe $archivo"; continue; }
    [ "$(sha256sum "$archivo" | cut -d' ' -f1)" = "$huella" ] || grep -q "^publicada=" "$REGISTRO" || alto "$archivo cambió después de instalarse; revíselo manualmente."
    echo "   se retira $archivo"
    [ "$MODO" = --ejecutar ] && rm -f -- "$archivo"
done
APP=$(sed -n 's/^app_dir=//p' "$REGISTRO")
echo "   se mueve $APP a $RESPALDOS/retirada_${NOMBRE}_<fecha>"
[ "$MODO" = --ejecutar ] || { echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; exit 0; }
sh -c "$CMD_PROBAR_APACHE" && sh -c "$CMD_RECARGAR_APACHE" || true
sh -c "$CMD_RECARGAR_FPM" || true
[ -d "$APP" ] && mv "$APP" "$RESPALDOS/retirada_${NOMBRE}_$(date +%Y%m%d_%H%M%S)"
command -v semanage > /dev/null && grep -q '^selinux_fcontext=' "$REGISTRO" && semanage fcontext -d "$APP(/.*)?" 2> /dev/null || true
mv "$REGISTRO" "$REGISTRO.retirado_$(date +%Y%m%d_%H%M%S)"
echo "Instalación retirada. La base de datos no se modificó."
