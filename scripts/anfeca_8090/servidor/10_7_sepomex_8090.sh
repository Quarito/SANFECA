#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · 10.7 · CATÁLOGO SEPOMEX EN LA COPIA certificacion_anfeca_8090 (opcional; solo la copia 8090).
# Reutiliza el bloque 5B validado en la Fase 9 (paquete SQL privado, alternativa B): una transacción, solo INSERT de lo
# faltante en entidad_federativa, alcaldia_municipio y colonia; nada más. No toca 8088 ni otra base.
# La copia hereda de 8088 las 17 diferencias frente al modelo oficial: el bloque se DETIENE salvo que la persona
# responsable apruebe por escrito esa lista exacta (DIFERENCIAS_AUTORIZADAS). Documentarlas NO las autoriza como modelo;
# solo permite cargar el catálogo en la copia.
# Uso: CONFIRMAR=si RESPALDO=/var/backups/anfeca8090/10_2_<fecha> DIFERENCIAS_AUTORIZADAS=<archivo aprobado> \
#      PAQUETE_SQL=/var/lib/anfeca8088/sepomex/SEPOMEX_ANFECA bash 10_7_sepomex_8090.sh
# Lista de referencia para revisar: docs/anfeca/evidencias_fase10/diferencias_documentadas_17.txt
# =====================================================================================================================
set -uo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
export BD="${BD:-certificacion_anfeca_8090}" ROL_APP="${ROL_APP:-anfeca_8090}" APP="${APP:-/var/www/ANFECA_8090}"
export PREPARACION="${PREPARACION:-$APP}" REFERENCIA_ESQUEMA=oficial
case "$BD" in *_8090) ;; *) echo "DETENIDO: este bloque solo carga la copia 8090 (BD=$BD)."; exit 1;; esac
[ -n "${DIFERENCIAS_AUTORIZADAS:-}" ] && [ -f "$DIFERENCIAS_AUTORIZADAS" ] || {
    echo "DETENIDO: indique DIFERENCIAS_AUTORIZADAS=<archivo aprobado por escrito con las 17 diferencias de la copia>."; exit 1; }
FASE9="$DIR/../../anfeca_8088/servidor/fase9"
[ -f "$FASE9/05b_cargar_sepomex_sql.sh" ] || FASE9="$APP/scripts/anfeca_8088/servidor/fase9"
exec bash "$FASE9/05b_cargar_sepomex_sql.sh"
