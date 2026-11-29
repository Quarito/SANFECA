#!/bin/bash
# =====================================================================================================================
# ANFECA · HISTÓRICO INSTITUCIONAL (procedimiento OBS-016 de Work, sin cambios de lógica). Los datos personales viajan
# SOLO en el archivo protegido generado en el servidor institucional; nunca en Git ni en este paquete.
# Se ejecuta con sudo; los scripts de Work corren como «postgres», dueño de los directorios privados (modo 700).
#
#  En 8090 (origen; ya tiene los 8,544 registros; SOLO LECTURA):
#    sudo bash scripts/06_historico.sh exportar
#        → /var/backups/anfeca_historico/exportacion_<fecha>  (historico.csv + manifiestos, propiedad de postgres, 700/600)
#  En el servidor nuevo (destino), con su CONF:
#    sudo CONF=<archivo> bash scripts/06_historico.sh importar  <directorio_exportado>
#    sudo CONF=<archivo> bash scripts/06_historico.sh verificar <directorio_exportado>
#    sudo CONF=<archivo> bash scripts/06_historico.sh revertir  <directorio_exportado> <respaldo_de_esa_carga>
#  8090 NO se importa: ya tiene el histórico cargado (el script se detiene si el destino es certificacion_anfeca_8090).
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"
source "$D/comun.inc.sh"
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
accion="${1:-}"; shift || true
H=$(mktemp -d /tmp/anfeca_historico.XXXXXX); trap 'rm -rf "$H"' EXIT
cp -r "$D/historico/." "$H/"; chown -R postgres: "$H"; chmod -R go-rwx "$H"
como_postgres() { (cd /tmp && sudo -u postgres env "$@"); }
case "$accion" in
    exportar)
        PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PG_SOCKET="${PG_SOCKET:-/run/anfeca-pg8088}"; PG_PUERTO="${PG_PUERTO:-5488}"
        S="${SALIDA:-/var/backups/anfeca_historico/exportacion_$(date +%Y%m%d_%H%M%S)}"
        [ -e "$S" ] && alto "$S ya existe."
        # El script de Work crea el directorio de salida; su contenedor pertenece a postgres (700).
        install -d -o postgres -g postgres -m 700 "$(dirname "$S")"
        como_postgres PG_BIN="$PG_BIN" HISTORICO_BASE_ORIGEN="${BD_ORIGEN:-certificacion_anfeca_8090}" bash "$H/exportar.sh" "$PG_SOCKET" "$PG_PUERTO" postgres "$S"
        echo "Exportación protegida: $S (transfiérala cifrada por el canal institucional; no por GitHub ni correo)." ;;
    importar|verificar|revertir)
        cargar_conf
        [ "$BD" != certificacion_anfeca_8090 ] || alto "8090 ya tiene el histórico: no se repite la carga."
        P="${1:?Indique el directorio exportado}"; [ -d "$P" ] || alto "No existe $P."
        sudo -u postgres test -r "$P" || alto "postgres no puede leer $P: colóquelo en un directorio accesible (p. ej. /var/backups/anfeca_historico)."
        chown -R postgres: "$P"; chmod 700 "$P"; chmod 600 "$P"/*
        extra=()
        if [ "$accion" = importar ]; then
            B="/var/backups/anfeca_historico/respaldos_${INSTANCIA}"; install -d -o postgres -g postgres -m 700 /var/backups/anfeca_historico "$B"; extra=("$B")
        elif [ "$accion" = revertir ]; then extra=("${2:?Indique el respaldo de la carga que quiere revertir}"); fi
        como_postgres PG_BIN="$PG_BIN" HISTORICO_BASE_DESTINO="$BD" bash "$H/$accion.sh" "$PG_SOCKET" "$PG_PUERTO" postgres "$P" "${extra[@]}" ;;
    *) alto "Uso: 06_historico.sh exportar | importar <dir> | verificar <dir> | revertir <dir> <respaldo>" ;;
esac
