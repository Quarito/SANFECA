#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · 10.7 · CATÁLOGO POSTAL EN LA COPIA certificacion_anfeca_8090 con el paquete SQL de la Fase 9
# (alternativa B, ya validada: SEPOMEX_ANFECA con SHA256SUMS y manifiesto del archivo oficial).
#  - Solo INSERT de lo FALTANTE en entidad_federativa, alcaldia_municipio y colonia, en una sola transacción con
#    bloqueo; si algo no cuadra, se revierte completa. Ejecutarlo de nuevo no duplica nada.
#  - Se ejecuta como el PROPIETARIO sin login de la copia (anfeca_8090_propietario) mediante postgres; el rol operativo
#    anfeca_8090 conserva su mínimo privilegio (solo lectura de catálogos).
#  - No cambia la estructura: verifica antes y después 37 tablas, 185 atributos, 37 PK, 37 FK, 37 secuencias y
#    97 índices; si cambiara algo, se detiene.
#  - Respaldo previo de las tres tablas (solo datos, con huella). No toca 8088 ni otras bases.
# Uso: sudo env CONFIRMAR_SEPOMEX_8090=si bash 10_7_sepomex_8090.sh   [PAQUETE_SQL=/var/lib/anfeca8088/sepomex/SEPOMEX_ANFECA]
# =====================================================================================================================
set -euo pipefail
PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PG_SOCKET="${PG_SOCKET:-/var/run/postgresql}"; PG_PUERTO="${PG_PUERTO:-5488}"
BD="${BD:-certificacion_anfeca_8090}"; PROPIETARIO="${PROPIETARIO:-anfeca_8090_propietario}"   # servidor nuevo: BD y PROPIETARIO propios
PAQUETE_SQL="${PAQUETE_SQL:-/var/lib/anfeca8088/sepomex/SEPOMEX_ANFECA}"
SEPOMEX_SHA256="${SEPOMEX_SHA256:-0a8e2611b92635f47c646816b3641354ab4a554f64b058447890d77e8a052821}"
APP="${APP:-/var/www/ANFECA_8090}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
SALIDA="${SALIDA:-/var/backups/anfeca8090/sepomex_$(date +%Y%m%d_%H%M%S)}"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[[ "$(id -u)" = 0 && "${CONFIRMAR_SEPOMEX_8090:-}" = si ]] || alto "Ejecute con sudo y CONFIRMAR_SEPOMEX_8090=si."
unset PGSERVICE PGHOSTADDR PGPASSWORD
psql8090() { sudo -u postgres env PGOPTIONS="${ROL:+-c role=$ROL}" "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD" -v ON_ERROR_STOP=1 "$@"; }

echo "== Paquete"
[ -f "$PAQUETE_SQL/SHA256SUMS" ] && [ -f "$PAQUETE_SQL/sql/SEPOMEX_CATALOGO_COMPLETO.sql" ] || alto "No se encontró el paquete SQL en $PAQUETE_SQL."
(cd "$PAQUETE_SQL" && sha256sum --strict --check --quiet SHA256SUMS) || alto "El paquete no supera la verificación de huellas."
grep -q "\"sha256\": \"$SEPOMEX_SHA256\"" "$PAQUETE_SQL/manifiesto.json" || alto "El paquete no corresponde al archivo oficial validado."

echo "== Destino"
[[ "$(psql8090 -Atc "SELECT current_database()||'|'||current_setting('port')||'|'||pg_get_userbyid(datdba) FROM pg_database WHERE datname=current_database()")" = "$BD|$PG_PUERTO|$PROPIETARIO" ]] ||
    alto "El destino no es $BD (:$PG_PUERTO, propietario $PROPIETARIO)."
estructura() { psql8090 -Atc "SELECT
 (SELECT count(*) FROM information_schema.tables WHERE table_schema='public' AND table_type='BASE TABLE')||'/'||
 (SELECT count(*) FROM information_schema.columns c JOIN information_schema.tables t USING (table_schema, table_name) WHERE t.table_schema='public' AND t.table_type='BASE TABLE')||'/'||
 (SELECT count(*) FROM pg_constraint WHERE contype='p' AND connamespace='public'::regnamespace)||'/'||
 (SELECT count(*) FROM pg_constraint WHERE contype='f' AND connamespace='public'::regnamespace)||'/'||
 (SELECT count(*) FROM pg_sequences WHERE schemaname='public')||'/'||
 (SELECT count(*) FROM pg_indexes WHERE schemaname='public')||'|'||
 md5(string_agg(table_name||'.'||column_name||':'||data_type||coalesce(character_maximum_length::text,'')||is_nullable, ',' ORDER BY table_name, column_name))
 FROM information_schema.columns WHERE table_schema='public'"; }
conteos() { psql8090 -Atc "SELECT (SELECT count(*) FROM entidad_federativa)||' entidades · '||(SELECT count(*) FROM alcaldia_municipio)||' municipios · '||(SELECT count(*) FROM colonia)||' colonias'"; }
ANTES=$(estructura); echo "Estructura: ${ANTES%%|*} (tablas/atributos/PK/FK/secuencias/índices)"
[[ "${ANTES%%|*}" = 37/185/37/37/37/97 ]] || alto "La estructura no es la del modelo físico vigente (37/185/37/37/37/97)."
echo "Antes: $(conteos)"

echo "== Respaldo de datos de las tres tablas"
install -d -m 700 "$SALIDA"
sudo -u postgres "$PG_BIN/pg_dump" -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD" --data-only -t public.entidad_federativa -t public.alcaldia_municipio -t public.colonia -Fc > "$SALIDA/catalogo_postal_antes.dump"
(cd "$SALIDA" && sha256sum catalogo_postal_antes.dump > SHA256SUMS)

echo "== Carga (una transacción; solo lo faltante)"
TMPSQL=$(mktemp -d /tmp/sepomex8090.XXXXXX); trap 'rm -rf "$TMPSQL"' EXIT   # legible por postgres; se borra al terminar
cp -r "$PAQUETE_SQL/sql/." "$TMPSQL/" && chgrp -R postgres "$TMPSQL" && chmod -R g+rX,o-rwx "$TMPSQL"
(cd "$TMPSQL" && ROL=$PROPIETARIO psql8090 -f SEPOMEX_CATALOGO_COMPLETO.sql) > "$SALIDA/carga.log" 2>&1 || {
    grep -aE "DETENIDO|ERROR" "$SALIDA/carga.log" | head -5; alto "La carga no se completó: la transacción se revirtió completa ($SALIDA/carga.log)."; }
grep -aE "^Insertados|Transacción confirmada|^ *[0-9]+ \| " "$SALIDA/carga.log" | tail -6

DESPUES=$(estructura)
[[ "$DESPUES" = "$ANTES" ]] || alto "La estructura cambió (no debería ocurrir): revise $SALIDA."
echo "Estructura sin cambios: ${DESPUES%%|*} · Después: $(conteos)"
if [ -f "$APP/artisan" ]; then
    (cd "$APP" && sudo -u "${USUARIO_WEB:-apache}" "$PHP_BIN" artisan anfeca:verificar-esquema --referencia=fisica | tail -1)
    (cd "$APP" && sudo -u "${USUARIO_WEB:-apache}" "$PHP_BIN" artisan cache:clear -q)
    for cp in 04510 01000 44130 06600; do
        printf 'CP %s → HTTP %s\n' "$cp" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "http://127.0.0.1:${PUERTO_WEB:-8090}/catalogos/codigo-postal/$cp")"
    done
fi
echo "Respaldo y registro en $SALIDA"
