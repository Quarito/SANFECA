#!/usr/bin/env bash
# Compara los PostgreSQL que usan 8080 y 8090. Las conexiones y las consultas son explícitas y de solo lectura.
set -euo pipefail
D=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
PG_BIN=${PG_BIN:-/usr/pgsql-18/bin}
mapfile -t CATALOGOS < "$D/catalogos_datos_final.txt"
alto() { printf 'DETENIDO: %s\n' "$*" >&2; exit 1; }
postgres() { sudo -u postgres env -u PGSERVICE -u PGSERVICEFILE -u PGHOSTADDR -u PGOPTIONS PGCLIENTENCODING=UTF8 PGCONNECT_TIMEOUT=8 "$@"; }
conectar() {
    local n=$1
    local host="PG${n}_HOST" puerto="PG${n}_PORT" base="PG${n}_BASE" cl="PG${n}_CLUSTER"
    HOST=${!host:?Indique HOST de PostgreSQL}
    PUERTO=${!puerto:?Indique PORT de PostgreSQL}
    BASE=${!base:?Indique BASE de PostgreSQL}
    CLUSTER=${!cl:-}
    [[ $PUERTO =~ ^[0-9]{1,5}$ && $BASE =~ ^[A-Za-z_][A-Za-z0-9_]*$ ]] || alto "Puerto o base inválidos para $n."
    CONEXION=(-w -h "$HOST" -p "$PUERTO" -U postgres -d "$BASE")
}
q() { postgres "$PG_BIN/psql" -X -v ON_ERROR_STOP=1 -Atq "${CONEXION[@]}" "$@"; }
identificar() {
    q -c "SELECT current_database(),current_setting('port'),system_identifier,coalesce(inet_server_addr()::text,'socket Unix'),current_setting('server_version') FROM pg_control_system()"
}
confirmar_identidad() {
    local n=$1 bd p cl direccion version
    IFS='|' read -r bd p cl direccion version <<< "$(identificar)"
    [[ $bd = "$BASE" && $p = "$PUERTO" && $cl = "$CLUSTER" && $version = 18.* ]] ||
        alto "La instancia, base o puerto de $n no coincide con la identidad aprobada."
    printf '%s\n' "$cl|$p|$bd"
}
resumen() {
    local tabla lista sqls orden resumen_datos huella
    lista=$(printf "'%s'," "${CATALOGOS[@]}"); lista=${lista%,}
    sqls="BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
      SET LOCAL timezone TO 'UTC'; SET LOCAL datestyle TO 'ISO, YMD';
      SELECT 'esquemas|'||string_agg(nspname,',' order by nspname) FROM pg_namespace WHERE nspname !~ '^pg_' AND nspname <> 'information_schema';
      SELECT concat_ws('|','estructura',(select count(*) from pg_tables where schemaname='public'),
        (select count(*) from information_schema.columns where table_schema='public'),
        (select count(*) from pg_constraint where contype='p' and connamespace='public'::regnamespace),
        (select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace),
        (select count(*) from pg_sequences where schemaname='public'),
        (select count(*) from pg_indexes where schemaname='public'));
      SELECT 'personal_activo|'|| coalesce(string_agg(tipa_id_tipo_personal_academico::text,',' ORDER BY tipa_id_tipo_personal_academico),'') FROM public.tipo_personal_academico WHERE tipa_estado;
      SELECT 'personal_etiquetas|'||CASE WHEN count(*)=3 AND count(*) FILTER (WHERE
        tipa_descripcion ~* 'm[ií]nimo' OR
        (tipa_id_tipo_personal_academico=1 AND tipa_descripcion !~ '40[[:space:]]+horas') OR
        (tipa_id_tipo_personal_academico=2 AND tipa_descripcion !~ '20[[:space:]]+horas') OR
        (tipa_id_tipo_personal_academico=3 AND tipa_descripcion !~ '8[[:space:]]+a[[:space:]]+19[[:space:]]+horas'))=0
        THEN 'correctas' ELSE 'revisar' END FROM public.tipo_personal_academico WHERE tipa_estado;
      SELECT 'historico|'||count(*) FROM public.historico_certificado;
      SELECT 'secuencia_historico|'||last_value||'|'||is_called FROM public.historico_certificado_hice_id_historico_certificado_seq;"
    for tabla in "${CATALOGOS[@]}"; do
        sqls+="
        SELECT 'catalogo|$tabla', count(*),
          md5(coalesce(string_agg(js,chr(10) order by js collate \"C\"),'')),
          encode(sha256(convert_to(coalesce(string_agg(js,chr(10) order by js collate \"C\"),''),'UTF8')),'hex')
        FROM (SELECT to_jsonb(f)::text AS js FROM public.$tabla f) filas;"
    done
    sqls+="
      SELECT format('SELECT %L, last_value, is_called FROM %I.%I;',
        'secuencia_catalogo|'||seq.relname, ns.nspname, seq.relname)
      FROM pg_depend d JOIN pg_class seq ON seq.oid=d.objid AND seq.relkind='S'
      JOIN pg_namespace ns ON ns.oid=seq.relnamespace JOIN pg_class t ON t.oid=d.refobjid
      WHERE d.classid='pg_class'::regclass AND d.refclassid='pg_class'::regclass AND d.deptype IN ('a','i')
      AND t.relnamespace='public'::regnamespace AND ns.nspname='public' AND t.relname IN ($lista)
      ORDER BY seq.relname COLLATE \"C\"
      \gexec
      COMMIT;"
    resumen_datos=$(printf '%s\n' "$sqls" | q) || alto "No se pudo leer el inventario de $BASE."
    grep -qx 'esquemas|public' <<< "$resumen_datos" || alto "Hay esquemas fuera del modelo público autorizado."
    : "${ESTRUCTURA_APROBADA:=38|190|38|38|38|98}"   # firma del modelo institucional vigente (anfeca_modelo_38_tablas_vigente.sql)
    grep -qx "estructura|$ESTRUCTURA_APROBADA" <<< "$resumen_datos" || alto "El modelo físico no coincide."
    grep -qx 'personal_activo|1,2,3' <<< "$resumen_datos" || alto "El catálogo activo de personal no es 1,2,3."
    grep -qx 'personal_etiquetas|correctas' <<< "$resumen_datos" || alto 'Las etiquetas de personal no coinciden con OBS-033.'
    grep -qx 'historico|8544' <<< "$resumen_datos" || alto 'El histórico no contiene 8,544 registros.'
    printf '%s\n' "$resumen_datos"
    # Se usa el mismo orden y formato que la exportación OBS-016 para cotejar el archivo, incluidos los NULL.
    orden='hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno'
    huella=$(q -c "COPY (SELECT $orden FROM public.historico_certificado ORDER BY hice_id_historico_certificado,hice_folio_certificado COLLATE \"C\") TO STDOUT WITH (FORMAT csv, HEADER true, ENCODING 'UTF8')" | sha256sum) || alto "No se pudo verificar el contenido de $BASE."
    printf 'historico_csv|%s\n' "${huella%% *}"
    huella=$(postgres "$PG_BIN/pg_dump" "${CONEXION[@]}" --schema-only --schema=public --no-owner --no-privileges |
        sed -E '/^--/d; /^\\(un)?restrict /d' | sha256sum) || alto "No se pudo verificar el contenido de $BASE."
    printf 'esquema_sha256|%s\n' "${huella%% *}"
}
modo=${1:-}
case "$modo" in
    --identificar)
        for ambiente in 8080 8090; do
            conectar "$ambiente"
            printf '%s|base|puerto|identificador_cluster|dirección|versión\n' "$ambiente"
            identificar
        done ;;
    --comparar)
        conectar 8080; identidad_8080=$(confirmar_identidad 8080); datos_8080=$(resumen)
        conectar 8090; identidad_8090=$(confirmar_identidad 8090); datos_8090=$(resumen)
        if [[ "$datos_8080" != "$datos_8090" ]]; then
            diff -u --label 8080 --label 8090 <(printf '%s\n' "$datos_8080") <(printf '%s\n' "$datos_8090") >&2 || true
            alto "8080 y 8090 difieren en el esquema, catálogos, histórico o secuencias. No se inició la exportación."
        fi
        printf 'identidad_8080|%s\nidentidad_8090|%s\n%s\n' "$identidad_8080" "$identidad_8090" "$datos_8080" ;;
    *) alto "Use --identificar o --comparar con PG8080_{HOST,PORT,BASE,CLUSTER} y PG8090_{HOST,PORT,BASE,CLUSTER}." ;;
esac
