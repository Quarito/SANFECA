#!/bin/bash
# Inventario SHA-256 de los datos persistentes (almacén privado y documentos). Uso: inventario_persistente.sh <archivo_salida>
# Solo lectura. La salida contiene rutas y huellas (nunca contenido); guárdela FUERA del paquete y del repositorio.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"
SALIDA="${1:?Indique el archivo de salida}"; [ -e "$SALIDA" ] && { echo "El archivo ya existe; no se sobrescribe: $SALIDA" >&2; exit 2; }
U=$(ubicaciones); [ -n "$U" ] || { echo "No se pudieron obtener las ubicaciones (¿APP_KEY/base?)" >&2; exit 2; }
{ for k in almacen_privado documentos; do d=$(echo "$U" | json_campo $k); [ -n "$d" ] && [ -d "$d" ] && { echo "# RAIZ $k $d"; sha_inventario "$d" | sed "s|  \./|  $k/|"; }; done; } > "$SALIDA"
echo "Inventario: $(grep -vc '^#' "$SALIDA") archivos → $SALIDA"; sha256sum "$SALIDA"
