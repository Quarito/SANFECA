#!/bin/bash
# =====================================================================================================================
# ANFECA · REVERSIÓN DE UNA INSTALACIÓN NUEVA (no aplica a 8090: 8090 se revierte con actualizacion_8090/revertir_parche.sh).
#   sudo REGISTRO=/var/backups/anfeca_instalaciones/instalacion_<instancia>_<fecha> bash scripts/05_revertir_instalacion.sh            simula
#   sudo REGISTRO=… bash scripts/05_revertir_instalacion.sh --ejecutar
# Retira SOLO lo que 03_instalar_nuevo.sh anotó en creados.txt (servicio, VirtualHost, directorio de la aplicación,
# base y roles de esa instancia). Antes de borrar la base genera un volcado de respaldo en el mismo registro.
# No toca otros sitios, bases, roles ni servicios. Los respaldos no se eliminan.
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"
source "$D/comun.inc.sh"
EJECUTAR=0; [ "${1:-}" = --ejecutar ] && EJECUTAR=1
[ -n "${REGISTRO:-}" ] && [ -f "$REGISTRO/creados.txt" ] && [ -f "$REGISTRO/instalacion.conf" ] || alto "Indique REGISTRO=<directorio de la instalación>."
CONF="$REGISTRO/instalacion.conf" cargar_conf
run() { printf '    $ %s\n' "$*"; [ "$EJECUTAR" = 1 ] && { eval "$@" || aviso "no se pudo: $*"; }; return 0; }
echo "Instancia $INSTANCIA · recursos anotados:"; sed 's/^/   /' "$REGISTRO/creados.txt"
[ "$EJECUTAR" = 1 ] && [ "$(id -u)" != 0 ] && alto "Ejecute con sudo."
if grep -qx "base $BD" "$REGISTRO/creados.txt"; then
    F="$REGISTRO/base_antes_de_revertir_$(date +%Y%m%d_%H%M%S).dump"
    run "sudo -u postgres '$PG_BIN/pg_dump' -h '$PG_SOCKET' -p '$PG_PUERTO' -d '$BD' -Fc > '$F' && sha256sum '$F' > '$F.sha256'"
fi
tac "$REGISTRO/creados.txt" | while read -r tipo valor; do
    case "$tipo" in
        servicio) run "systemctl disable --now '$valor' && rm -f '/etc/systemd/system/$valor.service' && systemctl daemon-reload" ;;
        vhost) run "rm -f '$valor' && apachectl configtest && systemctl reload httpd" ;;
        puerto) run "semanage port -d -t http_port_t -p tcp '$valor'" ;;
        selinux) run "semanage fcontext -d '$valor(/.*)?'; semanage fcontext -d '$valor/(storage|bootstrap/cache)(/.*)?'" ;;
        directorio) [[ "$valor" = /var/www/* || "$valor" = /etc/$INSTANCIA || "$valor" = /var/log/$INSTANCIA ]] && run "rm -rf -- '$valor'" ;;
        base) run "${PSQL_ADMIN[*]} -c \"drop database $valor\"" ;;
        rol) run "${PSQL_ADMIN[*]} -c \"drop role $valor\"" ;;
    esac
done
[ "$EJECUTAR" = 1 ] && echo "Instalación $INSTANCIA revertida. Registro y volcado previo conservados en $REGISTRO." || echo "SIMULACIÓN: no se cambió nada."
