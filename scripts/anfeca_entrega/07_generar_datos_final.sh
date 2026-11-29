#!/usr/bin/env bash
# Exportar catálogos/SEPOMEX e histórico autorizado desde el servidor. La actualización de una
# instalación existente usa su propia base y expedientes. Este archivo se reserva para instalaciones nuevas.
set -euo pipefail
umask 077
scripts=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
destino=$(realpath -e -- "${1:?Indique directorio privado con ANFECA_SISTEMA_FINAL.tar.gz}")
[ "$(id -u)" = 0 ] && [ "$(stat -c '%u:%a' "$destino")" = 0:700 ] || {
    echo 'Se requiere administrador y un directorio de salida root:0700.' >&2; exit 1;
}
cd "$destino"
test -f ANFECA_SISTEMA_FINAL.tar.gz
test ! -e ANFECA_DATOS_FINAL.tar.gz
test ! -e SHA256SUMS.txt
privado=$(mktemp -d "$destino/.datos.XXXXXXXX")
trap 'rm -r -- "$privado"' EXIT
env SALIDA="$privado/referencia" bash "$scripts/02_exportar_referencia.sh"
# El exportador histórico requiere un directorio padre de postgres. Se usa un subdirectorio
# privado accesible vía /var/backups y se retira al terminar. El TAR se crea como root.
padre=$(mktemp -d /var/backups/anfeca_datos_final.XXXXXXXX)
trap 'rm -r -- "$privado" "$padre"' EXIT
env SALIDA="$padre/historico" bash "$scripts/06_historico.sh" exportar
mv -- "$padre/historico" "$privado/historico"
(cd "$privado/referencia" && sha256sum --strict -c --quiet SHA256SUMS)
(cd "$privado/historico" && sha256sum --strict -c --quiet SHA256SUMS)
tar -C "$privado" -czf "$privado/ANFECA_DATOS_FINAL.tar.gz" referencia historico
tar -tzf "$privado/ANFECA_DATOS_FINAL.tar.gz" >/dev/null
mv -n -- "$privado/ANFECA_DATOS_FINAL.tar.gz" "$destino/ANFECA_DATOS_FINAL.tar.gz"
sha256sum ANFECA_SISTEMA_FINAL.tar.gz ANFECA_DATOS_FINAL.tar.gz > "$privado/SHA256SUMS.txt"
sha256sum --strict -c "$privado/SHA256SUMS.txt"
mv -n -- "$privado/SHA256SUMS.txt" "$destino/SHA256SUMS.txt"
