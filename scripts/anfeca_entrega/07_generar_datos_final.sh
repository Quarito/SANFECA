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
test -f SHA256_SISTEMA.txt
cmp -s SHA256_SISTEMA.txt <(sha256sum ANFECA_SISTEMA_FINAL.tar.gz) || {
    echo 'La huella del TAR del sistema no coincide con SHA256_SISTEMA.txt.' >&2; exit 1;
}
referencia=${REFERENCIA_EXPORTAR:-8080}
[[ $referencia = 8080 || $referencia = 8090 ]] || { echo 'REFERENCIA_EXPORTAR debe ser 8080 o 8090.' >&2; exit 1; }
host="PG${referencia}_HOST"; puerto="PG${referencia}_PORT"; base="PG${referencia}_BASE"
export PG_SOCKET="${!host:?Indique el origen de exportación}"
export PG_PUERTO="${!puerto:?Indique el puerto de exportación}"
export BD_ORIGEN="${!base:?Indique la base de exportación}"
[[ $PG_SOCKET = 127.0.0.1 || ( $PG_SOCKET = /* && -d $PG_SOCKET ) ]] || {
    echo 'Ejecute la exportación en el servidor autorizado del origen elegido, por socket local o 127.0.0.1.' >&2; exit 1;
}
# En caso de discrepancia, abortar ANTES de crear directorios o archivos de salida.
comparacion=$(bash "$scripts/08_verificar_origenes.sh" --comparar)
privado=$(mktemp -d "$destino/.datos.XXXXXXXX")
trap 'rm -r -- "$privado"' EXIT
env SALIDA="$privado/referencia" bash "$scripts/02_exportar_referencia.sh"
# El exportador histórico requiere un directorio padre privado propiedad de postgres.
padre=$(mktemp -d /var/backups/anfeca_datos_final.XXXXXXXX)
trap 'rm -r -- "$privado" "$padre"' EXIT
env SALIDA="$padre/historico" bash "$scripts/06_historico.sh" exportar
mv -- "$padre/historico" "$privado/historico"

comparacion_final=$(bash "$scripts/08_verificar_origenes.sh" --comparar)
[[ "$comparacion" = "$comparacion_final" ]] || {
    echo 'Las fuentes cambiaron durante la exportación. No se publicó ningún paquete.' >&2; exit 1;
}
diff -u <(awk -F '|' '$1=="catalogo" {print $2"|"$3"|"$4}' <<< "$comparacion") "$privado/referencia/catalogos.txt"
esperada=$(awk -F '|' '$1=="historico_csv" {print $2}' <<< "$comparacion")
(cd "$privado/historico" && printf '%s  historico.csv\n' "$esperada" | sha256sum --strict -c --quiet)
[[ "$(sed -n '2s/,.*//p' "$privado/historico/metadatos.csv")" = 8544 ]] || exit 1
IFS='|' read -r ultimo llamado <<< "$(sed -n 's/^secuencia_historico|//p' <<< "$comparacion")"
case "$llamado" in true|t) siguiente=$((ultimo + 1));; false|f) siguiente=$ultimo;; *) exit 1;; esac
[[ "$(sed -n '2s/^[^,]*,//p' "$privado/historico/metadatos.csv")" = "$siguiente" ]] || {
    echo 'La posición de la secuencia del histórico no coincide.' >&2; exit 1;
}
# Validar que los datos volcados sean exclusivamente de los catálogos autorizados.
awk '$4=="TABLE" && $5=="DATA" { if ($6!="public") exit 9; print $7 }' "$privado/referencia/contenido.txt" | LC_ALL=C sort > "$privado/tablas-datos.txt"
LC_ALL=C sort "$scripts/catalogos_datos_final.txt" | diff -u - "$privado/tablas-datos.txt"
printf 'referencia_exportada|%s\n%s\n' "$referencia" "$comparacion" > "$privado/ORIGENES_VERIFICADOS.txt"
(cd "$privado/referencia" && sha256sum --strict -c --quiet SHA256SUMS)
(cd "$privado/historico" && sha256sum --strict -c --quiet SHA256SUMS)
tar -C "$privado" -czf "$privado/ANFECA_DATOS_FINAL.tar.gz" referencia historico ORIGENES_VERIFICADOS.txt
tar -tzf "$privado/ANFECA_DATOS_FINAL.tar.gz" >/dev/null
(cd "$privado" && sha256sum ANFECA_DATOS_FINAL.tar.gz) > "$privado/sha-datos.txt"
cat SHA256_SISTEMA.txt "$privado/sha-datos.txt" > "$privado/SHA256SUMS.txt"
# Los enlaces duros requieren el mismo sistema de archivos y jamás reemplazan una entrega existente.
ln -T -- "$privado/ANFECA_DATOS_FINAL.tar.gz" "$destino/ANFECA_DATOS_FINAL.tar.gz"
if ! sha256sum --strict -c "$privado/SHA256SUMS.txt" || ! ln -T -- "$privado/SHA256SUMS.txt" "$destino/SHA256SUMS.txt"; then
    rm -- "$destino/ANFECA_DATOS_FINAL.tar.gz"
    exit 1
fi
