#!/usr/bin/env bash
# Se ejecuta con una cuenta de PostgreSQL ya autorizada. No concede permisos.
set -euo pipefail
umask 077
dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
accion=$1
shift
uso() {
    echo "Uso: $accion SOCKET_O_127.0.0.1 PUERTO USUARIO DIRECTORIO_PAQUETE [DIRECTORIO_RESPALDOS_O_RESPALDO]" >&2
    exit 2
}
fallar() { echo "$*" >&2; exit 1; }
[[ $# -ge 4 && $# -le 5 ]] || uso
socket=$1 puerto=$2 usuario=$3
[[ ( ( "$socket" = /* && -d "$socket" ) || "$socket" = 127.0.0.1 ) && "$puerto" =~ ^[0-9]{1,5}$ && "$usuario" =~ ^[a-zA-Z_][a-zA-Z0-9_-]*$ ]] || uso
psql_bin=${PG_BIN:+$PG_BIN/}psql
case "$accion" in
    # Bases por omisión de 8090; un servidor nuevo indica las suyas (HISTORICO_BASE_ORIGEN / HISTORICO_BASE_DESTINO).
    exportar) base=${HISTORICO_BASE_ORIGEN:-certificacion_anfeca}; [[ $# = 4 ]] || uso ;;
    verificar) base=${HISTORICO_BASE_DESTINO:-certificacion_anfeca_8090}; [[ $# = 4 ]] || uso ;;
    importar|revertir) base=${HISTORICO_BASE_DESTINO:-certificacion_anfeca_8090}; [[ $# = 5 ]] || uso ;;
    *) uso ;;
esac
private() {
    [[ -d "$1" && ! -L "$1" && -O "$1" && "$(stat -c '%a' -- "$1")" = 700 ]] ||
        fallar "Se requiere un directorio privado propio, modo 700, sin enlaces: $1"
}
archivo() {
    [[ -f "$1" && ! -L "$1" && -O "$1" && "$(stat -c '%a' -- "$1")" = 600 ]] ||
        fallar "Archivo privado inválido (propio, modo 600): $1"
}
sellar() {
    sha256sum -- "$@" > SHA256SUMS
}
comprobar() {
    archivo SHA256SUMS
    local f
    for f in "$@"; do archivo "$f"; done
    # No interpretar rutas contenidas en un manifiesto externo.
    cmp -s SHA256SUMS <(sha256sum -- "$@") || fallar 'Manifiesto SHA-256 incorrecto.'
}
ejecutar() {
    env -u PGSERVICE -u PGSERVICEFILE -u PGOPTIONS -u PGHOSTADDR PGCLIENTENCODING=UTF8 \
      "$psql_bin" -X -w -h "$socket" -p "$puerto" -U "$usuario" -d "$base" \
      -v ON_ERROR_STOP=1 -v "base=$base" -v "puerto=$puerto" "$@"
}

case "$accion" in
    exportar)
        mkdir -m 700 -- "$4"
        cd -- "$4"
        ejecutar -f "$dir/sql/exportar.sql"
        sellar historico.csv metadatos.csv
        echo "Exportación verificada y sellada: $PWD"
        ;;
    importar|verificar|revertir)
        private "$4"
        paquete=$(cd -- "$4" && pwd -P)
        trabajo=$(mktemp -d)
        trap 'rm -rf -- "$trabajo"' EXIT
        (cd -- "$paquete"; comprobar historico.csv metadatos.csv; cp -- historico.csv metadatos.csv "$trabajo")
        cd -- "$trabajo"
        sha256sum historico.csv metadatos.csv > paquete.sha256
        if [[ "$accion" = importar ]]; then
            private "$5"
            respaldo=$(mktemp -d -- "$(cd -- "$5" && pwd -P)/historico-8090.XXXXXXXX")
            echo "Respaldo previo (reversión disponible al finalizar la importación): $respaldo"
            export OBS016_RESPALDO="$respaldo"
        elif [[ "$accion" = revertir ]]; then
            private "$5"
            respaldo=$(cd -- "$5" && pwd -P)
            (cd -- "$respaldo"
                comprobar antes.csv antes-meta.csv aplicado.csv paquete.sha256
                cmp -s paquete.sha256 "$trabajo/paquete.sha256" || fallar 'La exportación no corresponde al respaldo.'
                cp -- antes.csv antes-meta.csv aplicado.csv "$trabajo")
        fi
        ejecutar -f "$dir/sql/$accion.sql"
        if [[ "$accion" = importar ]]; then
            (cd -- "$respaldo"; comprobar antes.csv antes-meta.csv aplicado.csv paquete.sha256)
            echo "Copia previa sellada: $respaldo"
        fi
        ;;
esac
