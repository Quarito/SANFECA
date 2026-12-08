#!/bin/bash
# Restauración COORDINADA en un DESTINO NUEVO (base nueva y directorio nuevo). NUNCA sobrescribe la base ni el almacén vigentes:
# el intercambio hacia producción es un paso manual y autorizado. Uso:
#   restaurar_coordinado.sh <respaldo> <base_nueva> <directorio_almacen_nuevo> --confirmo-restaurar
# Verifica primero RESPALDO.sha256; después restaura, marca la evidencia pendiente como ambigua y ejecuta el diagnóstico.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"
R="${1:?respaldo}"; BNUEVA="${2:?base nueva}"; ANUEVO="${3:?directorio de almacén nuevo}"; OK="${4:-}"
[ "$OK" = "--confirmo-restaurar" ] || { echo "Falta --confirmo-restaurar (simulación: no se hizo nada)"; exit 2; }
( cd "$R" && sha256sum -c RESPALDO.sha256 >/dev/null ) || { echo "El respaldo no coincide con RESPALDO.sha256: se detiene" >&2; exit 3; }
[ -e "$ANUEVO" ] && { echo "El directorio de destino ya existe: $ANUEVO" >&2; exit 2; }
psql $(pg_args) -d postgres -Atc "select 1 from pg_database where datname='$BNUEVA'" | grep -q 1 && { echo "La base de destino ya existe: $BNUEVA" >&2; exit 2; }
createdb $(pg_args) "$BNUEVA" || exit 3
pg_restore $(pg_args) -d "$BNUEVA" --no-owner --exit-on-error "$R/base.dump" || { echo "pg_restore falló" >&2; exit 3; }
mkdir -p "$ANUEVO" && chmod 750 "$ANUEVO" && tar -C "$ANUEVO" -xzf "$R/almacen_privado.tar.gz" || exit 3
export DB_DATABASE="$BNUEVA" ANFECA_ALMACEN_PRIVADO="$ANUEVO"
php artisan anfeca:etapas tras-restauracion && php artisan anfeca:etapas recuperar && php artisan anfeca:etapas diagnosticar
echo "Restauración en destino nuevo concluida: base=$BNUEVA almacén=$ANUEVO (compruebe y autorice el intercambio manualmente)"
