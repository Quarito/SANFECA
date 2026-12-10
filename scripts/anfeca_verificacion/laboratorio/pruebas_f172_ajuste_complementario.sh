#!/bin/bash
# ANFECA · Ajuste complementario 1.0.9 · prepara un bind mount REAL, un enlace y un directorio simple dentro de la versión de laboratorio y ejecuta la suite PHP. Requiere root (mount).
set -u; LAB=${LAB:-/tmp/claude-0/labc5}; cd "$LAB" || exit 1; R="$LAB/storage/app/private"; T=$(mktemp -d)
mkdir -p "$R/ac_montado/anfeca" "$R/ac_plano/anfeca" "$T/origen_bm" "$T/externo/anfeca" "$R/ac_enlace_padre"; ln -sfn "$T/externo/anfeca" "$R/ac_enlace_padre/anfeca"
ACTIVO=0; if mount --bind "$T/origen_bm" "$R/ac_montado" 2>/dev/null; then ACTIVO=1; mkdir -p "$R/ac_montado/anfeca"; fi
limpiar() { [ $ACTIVO = 1 ] && umount "$R/ac_montado"; rm -rf "$R/ac_montado" "$R/ac_plano" "$R/ac_enlace_padre" "$T"; }; trap limpiar EXIT
APP_ENV=testing ALM_BM="$R/ac_montado/anfeca" ALM_PLANO="$R/ac_plano/anfeca" ALM_ENLACE="$R/ac_enlace_padre/anfeca" ALM_EXTERNO="$T/externo/anfeca" ALM_BM_ACTIVO=$ACTIVO ANFECA_ALMACEN_PRIVADO="$T/externo/anfeca" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_ajuste_complementario.php
