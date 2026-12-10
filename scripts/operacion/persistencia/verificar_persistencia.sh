#!/bin/bash
# ANFECA · Fase 17.2 · Verificación de SOLO LECTURA de la persistencia privada. No modifica nada.
# Uso: APP_DIR=/ruta/de/la/version verificar_persistencia.sh [archivo_inventario_sha256]
# Código de salida: 0 = el almacén es persistente (fuera del directorio de la versión o enlace a un volumen compartido) y los permisos son correctos · 1 = hallazgos · 2 = no ejecutable.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")/.." && pwd)"; . "$DIR_SCRIPT/_comun.sh"
U=$(ubicaciones); [ -n "$U" ] || { echo "No se pudieron obtener las ubicaciones (anfeca:etapas ubicaciones)" >&2; exit 2; }
ALM=$(echo "$U" | json_campo almacen_privado); [ -d "$ALM" ] || { echo "HALLAZGO: el almacén privado no existe: $ALM"; exit 1; }
REAL=$(readlink -f "$ALM"); VER=$(readlink -f "$APP_DIR"); hall=0
echo "Almacén configurado : $ALM"; echo "Ruta física real    : $REAL"; echo "Versión instalada   : $VER"
# Montaje dedicado (bind mount o volumen): punto de montaje más específico que contiene al almacén, estrictamente dentro de la versión
MONT=$(awk -v real="$REAL" '{ n=index($0," - "); if(!n) next; split(substr($0,1,n-1),a," "); split(substr($0,n+3),b," "); mp=a[5]; gsub(/\\040/," ",mp);
  if (mp != "/" && (real==mp || index(real"/", mp"/")==1) && length(mp)>best) { best=length(mp); out=mp"|"a[4]"|"b[1]"|"b[2] } } END { print out }' /proc/self/mountinfo 2>/dev/null)
if [ -L "$ALM" ] || [ -L "$(dirname "$ALM")" ]; then echo "OK: la ruta configurada es un enlace ($(readlink "$ALM" 2>/dev/null))."; fi
if [[ "$REAL/" != "$VER/"* ]]; then echo "OK: el almacén reside fuera del directorio de la versión."
elif [ -n "$MONT" ] && [[ "${MONT%%|*}/" == "$VER/"* ]] && [ "${MONT%%|*}" != "$VER" ]; then IFS='|' read -r MP MR MF MS <<< "$MONT"; echo "OK: el almacén reside en un MONTAJE dedicado (bind mount/volumen): punto $MP · origen $MS:$MR · $MF. Persiste mientras el montaje esté activo; el servicio PHP-FPM debe iniciarse después del montaje."
else echo "HALLAZGO: el almacén RESIDE dentro del directorio de la versión (sin enlace ni montaje dedicado): una actualización que sustituya el directorio lo perdería."; hall=1; fi
echo "Propietario:grupo y modo:"; stat -c '  %U:%G %a %n' "$REAL"
perm=$(stat -c %a "$REAL"); [ $(( 8#$perm & 8#007 )) -eq 0 ] && echo "OK: sin acceso para «otros»." || { echo "HALLAZGO: permisos con acceso a «otros» ($perm); use 0750."; hall=1; }
[ -w "$REAL" ] && echo "OK: escribible por el usuario actual ($(id -un))." || echo "AVISO: no escribible por el usuario actual ($(id -un)); verifique con el usuario del servicio web."
if command -v ls >/dev/null && ls -Zd "$REAL" 2>/dev/null | grep -q ':'; then echo "Contexto SELinux: $(ls -Zd "$REAL" | awk '{print $1}')"; else echo "SELinux: no disponible en este usuario/sistema (omitido)."; fi
echo "Contenido (archivos por subdirectorio, sin mostrar contenido):"
for d in admin_tecnico admin_inicializacion auditoria_admin autorizacion_datos etapas incidencias transferencias-pendientes acuses expedientes procedencia; do
  [ -d "$REAL/$d" ] && printf '  %-26s %6s archivos\n' "$d" "$(find "$REAL/$d" -type f ! -name '*.lock' ! -name '*.tmp' | wc -l)"; done
if [ -n "${1:-}" ]; then
  [ -e "$1" ] && { echo "El archivo ya existe; no se sobrescribe: $1" >&2; exit 2; }
  sha_inventario "$REAL" > "$1"; echo "Inventario SHA-256: $(wc -l < "$1") archivos → $1"; sha256sum "$1"
fi
exit $hall
