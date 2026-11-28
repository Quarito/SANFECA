#!/bin/bash
# ANFECA 8090: copia verificada de 8088. El modo predeterminado solo transporta catálogos.
set -euo pipefail
umask 077
DIR="$(cd "$(dirname "$0")" && pwd)"
source "$DIR/../../anfeca/huellas_bd.inc.sh"
PG_BIN=${PG_BIN:-/usr/pgsql-18/bin}
PG_SOCKET=${PG_SOCKET:-/var/run/postgresql}
PGPORT=5488
BD=certificacion_anfeca
BD_8090=certificacion_anfeca_8090
ROL_APP=anfeca_8088
ROL_8090=anfeca_8090
PROPIETARIO=anfeca_8090_propietario
RESPALDO=/var/backups/anfeca8090/10_2_$(date +%Y%m%d_%H%M%S)
modo=catalogos
paso() { printf '\n==> %s\n' "$*"; }
alto() { printf 'DETENIDO: %s\n' "$*" >&2; exit 1; }
trap 'echo "10.2 falló. Revise los artefactos privados y el estado del destino antes de reintentar." >&2' ERR
[[ "$(id -u)" = 0 && "${CONFIRMAR:-}" = si ]] || alto "Ejecute con sudo y CONFIRMAR=si después del diagnóstico."
if [[ "$#" -gt 0 ]]; then
    [[ "$#" = 1 && "$1" = --expedientes && "${COPIA_EXPEDIENTES_AUTORIZADA:-}" = si ]] ||
        alto "Los expedientes requieren autorización expresa y el argumento --expedientes."
    modo=expedientes
fi
[[ -d "$PG_SOCKET" ]] || alto "No existe el directorio del socket PostgreSQL."
unset PGSERVICE PGHOSTADDR PGOPTIONS PGADMINPASSWORD PGPASSWORD
admin() { sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PGPORT" -d "$BD" -v ON_ERROR_STOP=1 "$@"; }
psql() { admin -q "$@"; }  # interfaz de anfeca_con_instantanea
pg_admin() { sudo -u postgres "$PG_BIN/$1" -h "$PG_SOCKET" -p "$PGPORT" "${@:2}"; }
[[ "$(admin -Atc "SELECT current_database() || '|' || current_setting('port')")" = "$BD|5488" ]] ||
    alto "Identidad del origen inesperada."
[[ "$(admin -Atc "SELECT count(*) FROM pg_database WHERE datname='$BD_8090'")" = 0 ]] || alto "El destino ya existe."
[[ "$(admin -Atc "SELECT count(*) FROM pg_roles WHERE rolname IN ('$ROL_8090','$PROPIETARIO')")" = 0 ]] ||
    alto "Ya existe un rol del destino."
mkdir -p "$(dirname "$RESPALDO")"
mkdir -m 700 "$RESPALDO"
printf '%s\n' "$modo" > "$RESPALDO/modo.txt"

catalogos="'area_certificacion','c_estado_solicitud','certificacion','tipo_convocatoria','convocatoria',
'tipo_personal_academico','articulo_subindice','documento','estado_documento','tipo_comunicacion','tipo_dictamen',
'nivel_profesional','estudio_profesional','institucion','sede','rol','privilegio','rol_privilegio',
'entidad_federativa','alcaldia_municipio','colonia'"
consulta_snapshot() {
    admin -d "$1" -qAt -v instantanea="${ANFECA_PG_INSTANTANEA:-}" -v modo="$modo" -f - <<SQL
SELECT length(:'instantanea') > 0 AS importar \gset
BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
\if :importar
SET TRANSACTION SNAPSHOT :'instantanea';
\endif
$2
ROLLBACK;
SQL
}
huellas() {
    consulta_snapshot "$1" "
SELECT format(
    'SELECT %L, count(*), md5(coalesce(string_agg(to_jsonb(t)::text, chr(10) ORDER BY to_jsonb(t)::text COLLATE \"C\"), '''')) FROM public.%I t%s',
    tablename, tablename,
    CASE WHEN '$2' = 'si' AND :'modo' = 'catalogos' AND tablename NOT IN ($catalogos) THEN ' WHERE false' ELSE '' END
)
FROM pg_catalog.pg_tables WHERE schemaname = 'public' ORDER BY tablename
\\gexec
"
}
manifiesto() { (cd "$1" && find . -type f -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum); }
origen_archivos=/var/www/ANFECA_8088/storage/app/private
if [[ "$modo" = expedientes ]]; then
    [[ -z "$(find "$origen_archivos" -type l -print -quit)" ]] || alto "El árbol privado contiene enlaces simbólicos."
    manifiesto "$origen_archivos" > "$RESPALDO/archivos_antes.sha256"
fi

generar_respaldo() {
    local tablas tabla
    local -a excluir=()
    if [[ "$modo" = catalogos ]]; then
        tablas=$(consulta_snapshot "$BD" "SELECT format('%I.%I', schemaname, tablename) FROM pg_tables
             WHERE left(schemaname,3) <> 'pg_' AND schemaname <> 'information_schema'
             AND (schemaname <> 'public' OR tablename NOT IN ($catalogos));") || return
        while IFS= read -r tabla; do
            [[ -z "$tabla" ]] || excluir+=(--exclude-table-data="$tabla")
        done <<< "$tablas"
    fi
    pg_admin pg_dump -d "$BD" --snapshot="$ANFECA_PG_INSTANTANEA" -Fc "${excluir[@]}" > "$RESPALDO/base.dump" || return
    huellas "$BD" si > "$RESPALDO/origen_datos.txt" || return
}
anfeca_con_instantanea generar_respaldo
[[ "$(wc -l < "$RESPALDO/origen_datos.txt")" = 37 ]] || alto "El origen no tiene las 37 tablas esperadas."
"$PG_BIN/pg_restore" --list "$RESPALDO/base.dump" > "$RESPALDO/contenido_volcado.txt"

if [[ "$modo" = expedientes ]]; then
    mkdir "$RESPALDO/archivos_privados"
    rsync -a -- "$origen_archivos/" "$RESPALDO/archivos_privados/"
    manifiesto "$origen_archivos" > "$RESPALDO/archivos_despues.sha256"
    manifiesto "$RESPALDO/archivos_privados" > "$RESPALDO/archivos_privados.sha256"
    cmp "$RESPALDO/archivos_antes.sha256" "$RESPALDO/archivos_despues.sha256"
    cmp "$RESPALDO/archivos_antes.sha256" "$RESPALDO/archivos_privados.sha256"
fi
(cd "$RESPALDO" && sha256sum base.dump > base.dump.sha256 && sha256sum --strict --check --quiet base.dump.sha256)

paso "5. Rol $ROL_8090 (sin superusuario, sin crear bases ni roles) y base $BD_8090"
admin -c "create role $ROL_8090 nologin nosuperuser nocreatedb nocreaterole noinherit noreplication connection limit 20" || alto "No se creó el rol."
admin -c "create role $PROPIETARIO nologin nosuperuser nocreatedb nocreaterole noreplication" || alto "No se creó el propietario."
admin -c "create database $BD_8090 owner $PROPIETARIO template template0" || alto "No se creó la base."
admin -d "$BD_8090" -c "revoke all on database $BD_8090 from public; revoke all on schema public from public; alter schema public owner to $PROPIETARIO"

paso "6. Restauración con propietario sin login y permisos separados para Laravel"
pg_admin pg_restore -d "$BD_8090" --role="$PROPIETARIO" \
    --no-owner --no-privileges --single-transaction --exit-on-error < "$RESPALDO/base.dump" ||
    alto "Falló la restauración. La base nueva queda disponible para revisión."
admin -d "$BD_8090" --single-transaction -f - <<'SQL' || alto "No se aplicaron los permisos de 8090."
GRANT CONNECT ON DATABASE certificacion_anfeca_8090 TO anfeca_8090;
GRANT USAGE ON SCHEMA public TO anfeca_8090;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO anfeca_8090;
GRANT INSERT ON public.persona, public.usuario, public.domicilio, public.comunicacion,
  public.solicitud, public.estado_solicitud, public.solicitud_documento,
  public.estado_solicitud_documento, public.pago,
  public.persona_estudio_profesional TO anfeca_8090;
GRANT UPDATE ON public.persona, public.usuario, public.domicilio, public.comunicacion,
  public.solicitud, public.persona_estudio_profesional TO anfeca_8090;
GRANT DELETE ON public.comunicacion, public.persona_estudio_profesional TO anfeca_8090;
SELECT format('GRANT USAGE ON SEQUENCE %I.%I TO anfeca_8090;', ns.nspname, seq.relname)
FROM pg_depend d
JOIN pg_class seq ON seq.oid = d.objid AND seq.relkind = 'S'
JOIN pg_namespace ns ON ns.oid = seq.relnamespace AND ns.nspname = 'public'
JOIN pg_class t ON t.oid = d.refobjid AND t.relnamespace = 'public'::regnamespace
WHERE d.classid = 'pg_class'::regclass AND d.refclassid = 'pg_class'::regclass
  AND d.deptype = 'a'
  AND has_table_privilege('anfeca_8090', t.oid, 'INSERT')
\gexec
SQL

normalizar_ddl() { sed -E '/^--/d; /^\\(un)?restrict /d; /^[[:space:]]*$/d'; }
"$PG_BIN/pg_restore" -f - --schema-only --no-owner --no-privileges "$RESPALDO/base.dump" | normalizar_ddl > "$RESPALDO/origen_ddl.txt"
pg_admin pg_dump -d "$BD_8090" --schema-only --no-owner --no-privileges | normalizar_ddl > "$RESPALDO/copia_ddl.txt"
cmp "$RESPALDO/origen_ddl.txt" "$RESPALDO/copia_ddl.txt"
huellas "$BD_8090" no > "$RESPALDO/copia_datos.txt"
cmp "$RESPALDO/origen_datos.txt" "$RESPALDO/copia_datos.txt"
[[ "$(admin -d "$BD_8090" -Atc "SELECT concat_ws('|',
(SELECT count(*) FROM information_schema.columns WHERE table_schema='public'),
(SELECT count(*) FROM pg_constraint WHERE contype='p' AND connamespace='public'::regnamespace),
(SELECT count(*) FROM pg_constraint WHERE contype='f' AND connamespace='public'::regnamespace AND convalidated),
(SELECT count(*) FROM pg_indexes WHERE schemaname='public'),
(SELECT count(*) FROM pg_sequences WHERE schemaname='public'),
(SELECT count(*) FROM pg_namespace WHERE nspname NOT IN ('information_schema','public') AND left(nspname,3) <> 'pg_'))")" = '185|37|37|97|37|0' ]] ||
    alto "La estructura de destino difiere del inventario aprobado."
"$PG_BIN/pg_restore" -f - --data-only --no-owner --no-privileges "$RESPALDO/base.dump" |
    awk '/^SELECT pg_catalog.setval/ {print}' | LC_ALL=C sort > "$RESPALDO/origen_secuencias.txt"
pg_admin pg_dump -d "$BD_8090" --data-only --no-owner --no-privileges |
    awk '/^SELECT pg_catalog.setval/ {print}' | LC_ALL=C sort > "$RESPALDO/copia_secuencias.txt"
[[ "$(wc -l < "$RESPALDO/origen_secuencias.txt")" = 37 ]] || alto "El volcado no contiene las 37 secuencias."
cmp "$RESPALDO/origen_secuencias.txt" "$RESPALDO/copia_secuencias.txt"

if [[ "$modo" = expedientes ]]; then
    admin -d "$BD_8090" -qAt -c "SELECT s.socu_id_solicitud || '/' || s.socu_id_documentacion
        FROM public.solicitud_documento s JOIN public.documento d ON d.docu_id_documento=s.socu_id_documento
        WHERE lower(btrim(d.docu_descripcion)) <> 'enlace de evidencias'" > "$RESPALDO/documentos_requeridos.txt"
    admin -d "$BD_8090" -qAt -c "SELECT encode(convert_to(r.ruta, 'UTF8'), 'hex') FROM (
        SELECT pees_url_titulo AS ruta FROM public.persona_estudio_profesional
        UNION SELECT pees_url_cedula FROM public.persona_estudio_profesional
        UNION SELECT pago_url_comprobante FROM public.pago
        ) r WHERE nullif(btrim(r.ruta), '') IS NOT NULL" > "$RESPALDO/rutas_requeridas.txt"
    python3 -I - "$RESPALDO" <<'PYTHON'
from pathlib import Path
import re
import sys

respaldo = Path(sys.argv[1])
privados = (respaldo / 'archivos_privados').resolve()
expedientes = privados / 'anfeca' / 'expedientes'
faltantes = 0
for documento in (respaldo / 'documentos_requeridos.txt').read_text().splitlines():
    ruta = expedientes / documento
    candidatos = [p for p in ruta.parent.glob(ruta.name + '.*') if p.is_file()
                  and re.fullmatch(re.escape(ruta.name) + r'\.[a-z0-9]+', p.name)]
    faltantes += len(candidatos) != 1

for valor in (respaldo / 'rutas_requeridas.txt').read_text().splitlines():
    ruta = (privados / bytes.fromhex(valor).decode()).resolve()
    faltantes += not (ruta.is_relative_to(privados) and ruta.is_file())

if faltantes:
    raise SystemExit(f'DETENIDO: {faltantes} referencias privadas faltantes o ambiguas en la copia.')
PYTHON
fi

[[ "$(admin -d "$BD_8090" -Atc "SELECT has_schema_privilege('$ROL_8090','public','CREATE') OR
has_database_privilege('$ROL_8090',current_database(),'CREATE,TEMP') OR
EXISTS (SELECT 1 FROM pg_class c WHERE c.relnamespace='public'::regnamespace AND c.relkind='r'
AND c.relname NOT IN ('persona','usuario','domicilio','comunicacion','solicitud','estado_solicitud',
'solicitud_documento','estado_solicitud_documento','pago','persona_estudio_profesional')
AND has_table_privilege('$ROL_8090',c.oid,'INSERT,UPDATE,DELETE,TRUNCATE,TRIGGER'))")" = f ]] ||
    alto "El rol operativo tiene permisos adicionales en 8090."
[[ "$(admin -d "$BD_8090" -Atc "SELECT has_database_privilege('$ROL_APP',current_database(),'CONNECT')")" = f ]] ||
    alto "El rol de 8088 tiene acceso a 8090."
bases=$(admin -Atc "SELECT datname FROM pg_database WHERE datallowconn AND NOT datistemplate AND datname <> '$BD_8090'")
while IFS= read -r base; do
    [[ "$base" =~ ^[a-zA-Z_][a-zA-Z_0-9]*$ ]] || alto "Nombre de base inesperado; revise los permisos."
    [[ "$(admin -d "$base" -Atc "SELECT has_database_privilege('$ROL_8090',current_database(),'CREATE') OR
       EXISTS (SELECT 1 FROM pg_namespace n WHERE left(n.nspname,3) <> 'pg_' AND n.nspname <> 'information_schema'
               AND has_schema_privilege('$ROL_8090',n.oid,'CREATE')) OR
       EXISTS (SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
               WHERE left(n.nspname,3) <> 'pg_' AND n.nspname <> 'information_schema'
               AND ((c.relkind IN ('r','p','v','f') AND has_table_privilege('$ROL_8090',c.oid,'INSERT,UPDATE,DELETE,TRUNCATE,TRIGGER')) OR
                    (c.relkind = 'S' AND has_sequence_privilege('$ROL_8090',c.oid,'USAGE,UPDATE'))))")" = f ]] ||
        alto "El rol de 8090 puede escribir en $base. El acceso permanece deshabilitado."
done <<< "$bases"

(cd "$RESPALDO" && find . -maxdepth 1 -type f ! -name 'SHA256SUMS*' -print0 |
    LC_ALL=C sort -z | xargs -0 sha256sum > SHA256SUMS.parcial &&
    sha256sum --strict --check --quiet SHA256SUMS.parcial)
echo "Defina la contraseña del rol de 8090 en el servidor."
admin -c "\password $ROL_8090"
admin -c "ALTER ROLE $ROL_8090 LOGIN"
mv "$RESPALDO/SHA256SUMS.parcial" "$RESPALDO/SHA256SUMS"
echo "10.2 verificado. Modo $modo. Respaldo: $RESPALDO"
