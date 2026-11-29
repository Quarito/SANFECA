#!/bin/bash
# =====================================================================================================================
# ANFECA · MODALIDAD 1 · ACTUALIZACIÓN INCREMENTAL DE 8090 (no reinstala, no toca PostgreSQL, .env ni APP_KEY).
#   sudo bash scripts/01_actualizar_8090.sh              simula (huellas, conflictos, archivos que cambian)
#   sudo bash scripts/01_actualizar_8090.sh --ejecutar   respalda, aplica, verifica y revierte solo si algo falla
# Aplica actualizacion_8090/ (OBS-017 a OBS-024 sobre la base 397772e de Work, incluida la corrección local de
# HistoricoCertificados.php). Conserva solicitudes, usuarios, documentos, folio 7 y refrendos de prueba.
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"; RAIZ="$(dirname "$D")"
(cd "$RAIZ" && sha256sum --strict --check --quiet SHA256SUMS) || { echo "DETENIDO: el paquete no supera sus huellas." >&2; exit 1; }
cd "$RAIZ/actualizacion_8090"
bash aplicar_parche.sh
[ "${1:-}" = --ejecutar ] && bash aplicar_parche.sh --ejecutar
exit 0
