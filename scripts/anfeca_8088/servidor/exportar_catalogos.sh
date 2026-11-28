#!/bin/bash
# ANFECA 8088 · Exportación SELECTIVA de catálogos (solo datos de tablas de catálogo; nunca personas, usuarios,
# solicitudes, documentos ni expedientes). Lee la base (pg_dump --data-only); no modifica nada.
# Uso: bash exportar_catalogos.sh > /ruta/privada/catalogos_8088_$(date +%Y%m%d).sql   (revisar antes de versionar)
set -euo pipefail
PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PGHOST="${PGHOST:-127.0.0.1}"; PGPORT="${PGPORT:-5488}"
BD="${BD:-certificacion_anfeca}"; ROL="${ROL:-anfeca_8088}"
CATALOGOS="area_certificacion c_estado_solicitud certificacion tipo_convocatoria convocatoria tipo_personal_academico articulo_subindice
documento estado_documento tipo_comunicacion tipo_dictamen nivel_profesional estudio_profesional institucion sede rol privilegio rol_privilegio"
args=(); for t in $CATALOGOS; do args+=(-t "public.$t"); done
"$PG_BIN/pg_dump" -h "$PGHOST" -p "$PGPORT" -U "$ROL" -d "$BD" --data-only --column-inserts --no-owner --no-privileges "${args[@]}"
