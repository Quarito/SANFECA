#!/bin/bash
# =====================================================================================================================
# ANFECA · EXPORTA LA BASE DE REFERENCIA para un servidor nuevo (se ejecuta en 8090; SOLO LECTURA).
# Contenido: estructura física completa (38 tablas, PK, FK, índices y secuencias) + DATOS SOLO de los catálogos
# institucionales (áreas, estados, convocatorias, tipos de personal, artículos, documentos, estudios profesionales,
# instituciones, sedes, roles, privilegios y SEPOMEX). NO contiene personas, usuarios, solicitudes, documentos,
# domicilios ni el histórico (este viaja por su procedimiento protegido OBS-016).
#   sudo bash scripts/02_exportar_referencia.sh  [variables: PG_BIN PG_SOCKET PG_PUERTO BD_ORIGEN SALIDA]
# Resultado: directorio privado (700) con base.dump, catalogos.txt (conteo y MD5 por tabla), estructura.txt,
# manifiesto.txt y SHA256SUMS. Se transfiere al servidor nuevo por el canal institucional (no por GitHub).
# =====================================================================================================================
set -euo pipefail
umask 077
PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PG_SOCKET="${PG_SOCKET:-/run/anfeca-pg8088}"; PG_PUERTO="${PG_PUERTO:-5488}"
BD_ORIGEN="${BD_ORIGEN:-certificacion_anfeca_8090}"
SALIDA="${SALIDA:-/var/backups/anfeca_referencia/referencia_$(date +%Y%m%d_%H%M%S)}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
[ -e "$SALIDA" ] && alto "$SALIDA ya existe: no se sobrescriben respaldos."
D=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
mapfile -t CATALOGOS < "$D/catalogos_datos_final.txt"
postgres() { sudo -u postgres env -u PGSERVICE -u PGSERVICEFILE -u PGHOSTADDR -u PGOPTIONS PGCLIENTENCODING=UTF8 PGCONNECT_TIMEOUT=8 "$@"; }
q() { postgres "$PG_BIN/psql" -X -w -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD_ORIGEN" -v ON_ERROR_STOP=1 -Atq "$@"; }
[ "$(q -c 'select count(*) from pg_tables where schemaname = $$public$$')" = "${ANFECA_TABLAS_MODELO:-38}" ] || alto "El origen no tiene ${ANFECA_TABLAS_MODELO:-38} tablas."
[[ "$(q -c "select string_agg(nspname,',' order by nspname) from pg_namespace where nspname !~ '^pg_' and nspname <> 'information_schema'")" = public ]] ||
    alto "La base contiene esquemas fuera del modelo público autorizado."
install -d -m 700 "$SALIDA"
lista=$(printf "'%s'," "${CATALOGOS[@]}"); lista=${lista%,}
excluir=()
excluidas=$(q -c "select tablename from pg_tables where schemaname='public' and tablename not in ($lista) order by 1")
while IFS= read -r t; do excluir+=(--exclude-table-data="public.$t"); done <<< "$excluidas"
echo "Tablas sin datos (solo estructura): ${#excluir[@]} · catálogos con datos: ${#CATALOGOS[@]}"
# pg_dump toma una instantánea consistente y solo lee.
postgres "$PG_BIN/pg_dump" -w -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD_ORIGEN" -Fc --no-large-objects "${excluir[@]}" > "$SALIDA/base.dump"
"$PG_BIN/pg_restore" --list "$SALIDA/base.dump" > "$SALIDA/contenido.txt"
for t in "${CATALOGOS[@]}"; do
    q -c "SET timezone TO 'UTC'; SET datestyle TO 'ISO, YMD'; select '$t', count(*), md5(coalesce(string_agg(to_jsonb(x)::text, chr(10) order by to_jsonb(x)::text collate \"C\"), '')) from public.$t x"
done > "$SALIDA/catalogos.txt"
q -c "select concat_ws('|', (select count(*) from pg_tables where schemaname='public'),
    (select count(*) from information_schema.columns where table_schema='public'),
    (select count(*) from pg_constraint where contype='p' and connamespace='public'::regnamespace),
    (select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace),
    (select count(*) from pg_sequences where schemaname='public'),
    (select count(*) from pg_indexes where schemaname='public'))" > "$SALIDA/estructura.txt"
# Firma (tablas|columnas|PK|FK|secuencias|índices) del modelo institucional de 38 tablas: se toma del SQL institucional
# vigente (ESTRUCTURA_APROBADA). No se fija aquí por suposición.
: "${ESTRUCTURA_APROBADA:=38|190|38|38|38|98}"   # firma del modelo institucional vigente (anfeca_modelo_38_tablas_vigente.sql)
[ "$(cat "$SALIDA/estructura.txt")" = "$ESTRUCTURA_APROBADA" ] || alto "La estructura del origen no es $ESTRUCTURA_APROBADA: $(cat "$SALIDA/estructura.txt")"
cat > "$SALIDA/manifiesto.txt" <<EOF
referencia=$(basename "$SALIDA")
origen=$BD_ORIGEN@$PG_SOCKET:$PG_PUERTO
generado=$(date -Is)
servidor=$("$PG_BIN/psql" --version)
estructura=$(cat "$SALIDA/estructura.txt") (tablas|atributos|PK|FK|secuencias|índices)
catalogos=${CATALOGOS[*]}
sin_datos_personales=si (personas, usuarios, solicitudes, documentos, domicilios e histórico solo con estructura)
EOF
(cd "$SALIDA" && sha256sum base.dump contenido.txt catalogos.txt estructura.txt manifiesto.txt > SHA256SUMS)
chmod 600 "$SALIDA"/*
awk -F'|' '{printf "   %-28s %s\n", $1, $2}' "$SALIDA/catalogos.txt"
echo; echo "Referencia: $SALIDA"; sha256sum "$SALIDA/base.dump"
