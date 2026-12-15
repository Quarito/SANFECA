#!/bin/bash
# ANFECA 1.1.1 · Plan D · huellas de preservación de una BASE POBLADA y de su almacén privado.  uso: snapshot.sh <base> <almacen_privado> <env_file> <salida_dir>
# Registra: filas por tabla (huella por fila), estructura (pg_dump -s), permisos (GRANT) y secuencias, archivos del almacén privado (SHA-256) y configuración (.env y APP_KEY por huella).
set -euo pipefail
DB="$1"; ALM="$2"; ENVF="$3"; OUT="$4"; mkdir -p "$OUT"
P=(psql -X -v ON_ERROR_STOP=1 -h "${PGHOST:-127.0.0.1}" -p "${PGPORT:-54329}" -U "${PGUSER:-postgres}" -d "$DB" -At -q)
# filas: tabla|pk|md5(fila)
"${P[@]}" -c "select table_name from information_schema.tables where table_schema='public' and table_type='BASE TABLE' order by 1" | while read -r t; do
  "${P[@]}" -c "select '$t' || '|' || md5(x::text) from \"$t\" x order by md5(x::text)"
done > "$OUT/filas.txt"
"${P[@]}" -c "select table_name||'|'||count_est from (select relname table_name, (xpath('/row/c/text()', query_to_xml(format('select count(*) c from %I', relname), false, true, '')))[1]::text count_est from pg_class where relkind='r' and relnamespace='public'::regnamespace) q order by 1" > "$OUT/conteos.txt"
# filas del núcleo con su clave primaria legible para clasificar nuevas / alteradas / borradas
for par in "persona:pers_id_persona" "usuario:usua_id_usuario" "comunicacion:comu_id_comunicacion" "rol:rol_id_rol" "privilegio:priv_id_privilegio" "rol_privilegio:ropr_id_rol_privilegio" "solicitud:soli_id_solicitud"; do
  t=${par%%:*}; k=${par##*:}; "${P[@]}" -c "select '$t|'||$k||'|'||md5(x::text) from \"$t\" x order by $k"
done > "$OUT/nucleo.txt"
pg_dump -h "${PGHOST:-127.0.0.1}" -p "${PGPORT:-54329}" -U "${PGUSER:-postgres}" -s --no-owner "$DB" | grep -v -e '^--' -e '^.restrict' -e '^.unrestrict' | sed '/^$/d' > "$OUT/estructura.sql"
"${P[@]}" -c "select x from (select grantee||'|'||table_name||'|'||privilege_type x from information_schema.role_table_grants where table_schema='public') q order by 1" > "$OUT/permisos.txt"
"${P[@]}" -c "select sequencename||'|'||coalesce(last_value::text,'null') from pg_sequences where schemaname='public' order by 1" > "$OUT/secuencias.txt"
test -d "$ALM" && test -r "$ALM" && test -x "$ALM" || { echo "FALLA: almacén inaccesible" >&2; exit 2; }
( cd "$ALM" && find . -type f ! -name '*.lock' -print0 | sort -z | xargs -0 -r sha256sum ) > "$OUT/almacen.txt"
test -s "$OUT/almacen.txt" || { echo "FALLA: almacén sin testigos" >&2; exit 2; }
{ sha256sum "$ENVF" | cut -d' ' -f1; grep '^APP_KEY=' "$ENVF" | sha256sum | cut -d' ' -f1; grep -E '^(MAIL_|DB_)' "$ENVF" | sha256sum | cut -d' ' -f1; } > "$OUT/config.txt"
echo "snapshot en $OUT: $(wc -l < "$OUT/nucleo.txt") filas del núcleo, $(wc -l < "$OUT/almacen.txt") archivos privados"
