#!/bin/bash
# ANFECA · Fase 17.2 · TRASLADO CONTROLADO del almacén privado a un volumen persistente fuera del directorio de la versión.
# NO se ejecuta automáticamente en ningún despliegue. Lo ejecuta la institución con el servicio web DETENIDO (o en ventana de mantenimiento), como root o como el propietario.
# Nunca borra: el directorio anterior se RENOMBRA y se conserva para la reversión.
#
# Uso:  trasladar_almacen.sh <accion> --destino=/var/lib/anfeca/privado [--usuario=www-data --grupo=www-data] [--aplicar]
#   simular   (por omisión) muestra qué haría y verifica requisitos; no escribe nada
#   copiar    copia (cp -a preserva modos, propietarios y xattr/SELinux) y COMPARA el inventario SHA-256 origen/destino
#   activar   renombra el almacén actual a <ruta>.previo-<fecha> y crea el enlace simbólico hacia el destino; vuelve a comparar el inventario
#   revertir  quita el enlace y restaura el directorio previo (el destino se conserva)
# Las acciones copiar/activar/revertir solo escriben con --aplicar.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")/.." && pwd)"; . "$DIR_SCRIPT/_comun.sh"
ACC="${1:-simular}"; shift || true; DEST=""; USR=""; GRP=""; APLICAR=0
for a in "$@"; do case "$a" in --destino=*) DEST="${a#*=}";; --usuario=*) USR="${a#*=}";; --grupo=*) GRP="${a#*=}";; --aplicar) APLICAR=1;; *) echo "Opción desconocida: $a" >&2; exit 2;; esac; done
U=$(ubicaciones); ALM=$(echo "$U" | json_campo almacen_privado); [ -n "$ALM" ] || { echo "No se pudo obtener el almacén privado" >&2; exit 2; }
[ -n "$DEST" ] || { echo "Indique --destino=/ruta/persistente (fuera del directorio de la versión)" >&2; exit 2; }
VER=$(readlink -f "$APP_DIR"); DESTR=$(readlink -m "$DEST")
[[ "$DESTR/" == "$VER/"* ]] && { echo "El destino no puede estar dentro del directorio de la versión." >&2; exit 2; }
FECHA=$(date +%Y%m%d%H%M%S); PREVIO="$ALM.previo-$FECHA"
accion() { if [ $APLICAR -eq 1 ]; then echo "+ $*"; "$@"; else echo "[simulación] $*"; fi; }
inv() { sha_inventario "$1" | sort -k2; }
case "$ACC" in
  simular)
    echo "Almacén actual : $ALM ($(readlink -f "$ALM"))"; echo "Destino        : $DESTR"; echo "Usuario/grupo  : ${USR:-(sin cambio)}:${GRP:-(sin cambio)}"
    echo "Archivos a copiar: $(find "$ALM" -type f ! -name '*.lock' ! -name '*.tmp' | wc -l)"; df -h "$(dirname "$DESTR")" 2>/dev/null | tail -1
    [ -e "$DESTR" ] && echo "AVISO: el destino ya existe." || echo "El destino no existe (se creará al copiar)."
    echo "Verificación posterior: verificar_persistencia.sh y comparación de inventarios SHA-256."; exit 0;;
  copiar)
    [ -e "$DESTR" ] && { echo "El destino ya existe; no se sobrescribe: $DESTR" >&2; exit 2; }
    accion install -d -m 0750 ${USR:+-o "$USR"} ${GRP:+-g "$GRP"} "$DESTR"
    accion cp -a --preserve=all "$ALM"/. "$DESTR"/
    if [ $APLICAR -eq 1 ]; then
      [ -n "$USR$GRP" ] && chown -R "${USR:-}:${GRP:-}" "$DESTR"
      inv "$ALM" > "$DESTR.inv-origen.tmp"; inv "$DESTR" > "$DESTR.inv-destino.tmp"
      if diff -q <(sed 's|  \./|  |' "$DESTR.inv-origen.tmp") <(sed 's|  \./|  |' "$DESTR.inv-destino.tmp") >/dev/null; then echo "OK: inventario SHA-256 idéntico origen/destino ($(wc -l < "$DESTR.inv-origen.tmp") archivos)."; rm -f "$DESTR.inv-origen.tmp" "$DESTR.inv-destino.tmp"
      else echo "FALLA: el inventario del destino difiere del origen; NO active el traslado (el origen no se modificó)." >&2; exit 1; fi
      echo "SELinux: si aplica, etiquete el destino (p. ej. semanage fcontext -a -t httpd_sys_rw_content_t '$DESTR(/.*)?' && restorecon -Rv '$DESTR'); luego verifique con ls -Zd."
    fi; exit 0;;
  activar)
    [ -d "$DESTR" ] || { echo "El destino no existe; ejecute primero «copiar»." >&2; exit 2; }
    [ -L "$ALM" ] && { echo "El almacén ya es un enlace; nada que activar." >&2; exit 2; }
    [ $APLICAR -eq 1 ] && ! diff -q <(inv "$ALM" | sed 's|  \./|  |') <(inv "$DESTR" | sed 's|  \./|  |') >/dev/null && { echo "FALLA: origen y destino difieren (¿hubo escrituras tras la copia? detenga el servicio y vuelva a copiar)." >&2; exit 1; }
    accion mv "$ALM" "$PREVIO"; accion ln -s "$DESTR" "$ALM"
    [ $APLICAR -eq 1 ] && { echo "Activado. Directorio previo conservado en: $PREVIO"; echo "Verifique: APP_DIR=$APP_DIR $0 simular --destino=$DEST >/dev/null; verificar_persistencia.sh; y pruebe /login y un acuse existente."; }; exit 0;;
  revertir)
    [ -L "$ALM" ] || { echo "El almacén no es un enlace; nada que revertir." >&2; exit 2; }
    ULT=$(ls -d "$ALM".previo-* 2>/dev/null | sort | tail -1); [ -n "$ULT" ] || { echo "No hay directorio previo (*.previo-*)." >&2; exit 2; }
    accion rm "$ALM"; accion mv "$ULT" "$ALM"; echo "El destino $DESTR se conserva (no se borra)."; exit 0;;
  *) echo "Acción desconocida: $ACC" >&2; exit 2;;
esac
