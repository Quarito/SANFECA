#!/bin/bash
# =====================================================================================================================
# ANFECA · EXPORTA LA BASE DE REFERENCIA para un servidor nuevo (se ejecuta en 8090; SOLO LECTURA).
# Contenido: estructura física completa (37 tablas, PK, FK, índices y secuencias) + DATOS SOLO de los catálogos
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
CATALOGOS=(area_certificacion c_estado_solicitud certificacion tipo_convocatoria convocatoria tipo_personal_academico
    articulo_subindice documento estado_documento tipo_comunicacion tipo_dictamen nivel_profesional estudio_profesional
    institucion sede rol privilegio rol_privilegio entidad_federativa alcaldia_municipio colonia)
q() { sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD_ORIGEN" -v ON_ERROR_STOP=1 -Atq "$@"; }
[ "$(q -c 'select count(*) from pg_tables where schemaname = $$public$$')" = 37 ] || alto "El origen no tiene 37 tablas."
install -d -m 700 "$SALIDA"
lista=$(printf "'%s'," "${CATALOGOS[@]}"); lista=${lista%,}
excluir=()
while IFS= read -r t; do excluir+=(--exclude-table-data="public.$t"); done < <(q -c "select tablename from pg_tables where schemaname='public' and tablename not in ($lista) order by 1")
echo "Tablas sin datos (solo estructura): ${#excluir[@]} · catálogos con datos: ${#CATALOGOS[@]}"
# pg_dump toma una instantánea consistente y solo lee.
sudo -u postgres "$PG_BIN/pg_dump" -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD_ORIGEN" -Fc "${excluir[@]}" > "$SALIDA/base.dump"
"$PG_BIN/pg_restore" --list "$SALIDA/base.dump" > "$SALIDA/contenido.txt"
for t in "${CATALOGOS[@]}"; do
    q -c "select '$t', count(*), md5(coalesce(string_agg(to_jsonb(x)::text, chr(10) order by to_jsonb(x)::text collate \"C\"), '')) from public.$t x"
done > "$SALIDA/catalogos.txt"
q -c "select concat_ws('|', (select count(*) from pg_tables where schemaname='public'),
    (select count(*) from information_schema.columns where table_schema='public'),
    (select count(*) from pg_constraint where contype='p' and connamespace='public'::regnamespace),
    (select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace),
    (select count(*) from pg_sequences where schemaname='public'),
    (select count(*) from pg_indexes where schemaname='public'))" > "$SALIDA/estructura.txt"
[ "$(cat "$SALIDA/estructura.txt")" = '37|185|37|37|37|97' ] || alto "La estructura del origen no es 37|185|37|37|37|97: $(cat "$SALIDA/estructura.txt")"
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
column -t -s'|' "$SALIDA/catalogos.txt" | awk '{print "   " $1 " " $2}'
echo; echo "Referencia: $SALIDA"; sha256sum "$SALIDA/base.dump"
