#!/bin/bash
# =====================================================================================================
# ANFECA · Batería completa de aceptación (88 verificaciones) contra una COPIA DE PRUEBA de la aplicación conectada a
# una BASE DE PRUEBA limpia (nunca la base institucional). Solo datos ficticios.
#
#   e2e_8088.py (30) · e2e_catalogos_8088.py (4) · prueba_codigo_postal_navegador.cjs (12)
#   prueba_control_sesion.py (22) · prueba_control_sesion_navegador.cjs (13) · + verificación del esquema
#
# Variables obligatorias:
#   COPIA      directorio de la copia de prueba (su .env apunta a la base de prueba; se respalda y se restaura)
#   URL        URL de la copia de prueba (p. ej. http://127.0.0.1:8189 servida con php -S solo en localhost)
#   PGHOST PGPORT PGDATABASE PGUSER PGPASSWORD   conexión a la BASE DE PRUEBA
#   CREDENCIALES  archivo con las cuentas de coordinación ficticias (anfeca:coordinador-alta --credenciales)
#   SALIDA     directorio de resultados
# Opcionales: PHP (php), PSQL (psql), REGISTRO_SERVIDOR (registro de peticiones del servidor de prueba, para R8)
# =====================================================================================================
set -uo pipefail
: "${COPIA:?}" "${URL:?}" "${PGDATABASE:?}" "${CREDENCIALES:?}" "${SALIDA:?}"
PHP="${PHP:-php}"; export PSQL="${PSQL:-psql}" ANFECA_URL="$URL"
DIR="$(cd "$(dirname "$0")" && pwd)"
mkdir -p "$SALIDA/capturas"
case "$PGDATABASE" in certificacion_anfeca|bd_*) echo "DETENIDO: use una base de PRUEBA, no «$PGDATABASE»."; exit 1;; esac
grep -q "^DB_DATABASE=$PGDATABASE\$" "$COPIA/.env" || { echo "DETENIDO: $COPIA/.env no apunta a $PGDATABASE."; exit 1; }

cp "$COPIA/.env" "$SALIDA/env.original"
restaurar() { cp "$SALIDA/env.original" "$COPIA/.env"; (cd "$COPIA" && "$PHP" artisan config:clear -q); }
trap restaurar EXIT
fijar() { sed -i "s/^$1=.*/$1=$2/" "$COPIA/.env"; grep -q "^$1=" "$COPIA/.env" || echo "$1=$2" >> "$COPIA/.env"; }
limpiar() { (cd "$COPIA" && "$PHP" artisan config:clear -q && "$PHP" artisan cache:clear -q); }   # caché solo de la copia
NODE_PATH="${NODE_PATH:-$(npm root -g)}"; export NODE_PATH

COORD=$(python3 -c "
import json;l=dict(x.split('\t') for x in open('$CREDENCIALES').read().split('\n') if x)
print(json.dumps({k:[c,l[c]] for k,c in [('nacional','coord.nacional@example.test'),('zona7','coord.zona7@example.test'),('zona6','coord.zona6@example.test')]}))")

echo "== 0. Esquema (dos referencias: oficial autorizada de 36 tablas y física restaurada de 8088, no autorizada)"
(cd "$COPIA" && "$PHP" artisan anfeca:verificar-esquema --referencia=oficial; echo "código $?"; "$PHP" artisan anfeca:verificar-esquema --referencia=fisica; echo "código $?") > "$SALIDA/00_esquema.txt" 2>&1
grep -E '^MODELO|^Sin diferencias|diferencias:$|Documentadas:|^Modelo físico|^código' "$SALIDA/00_esquema.txt" | cut -c1-160

echo "== 1. Flujo completo con estudios profesionales de prueba"
fijar SESSION_LIFETIME 120; fijar ANFECA_DECLARACION_POSGRADO true; limpiar
"$PSQL" -X -v ON_ERROR_STOP=1 -f "$DIR/estudios_sinteticos.sql" || exit 1
ANFECA_COORDINACION="$COORD" ANFECA_LOG="$COPIA/storage/logs/laravel*.log" ANFECA_E2E_SALIDA="$SALIDA/01_e2e.json" \
    python3 "$DIR/e2e_8088.py" > "$SALIDA/01_e2e.txt" 2>&1; tail -1 "$SALIDA/01_e2e.txt"

echo "== 2. Estudios profesionales en PostgreSQL"
python3 "$DIR/e2e_catalogos_8088.py" > "$SALIDA/02_catalogos.txt" 2>&1; tail -1 "$SALIDA/02_catalogos.txt"

echo "== 3. Domicilio y código postal (navegador)"
ANFECA_CAPTURAS="$SALIDA/capturas" node "$DIR/prueba_codigo_postal_navegador.cjs" > "$SALIDA/03_codigo_postal.txt" 2>&1; tail -1 "$SALIDA/03_codigo_postal.txt"

echo "== 4. Sesiones (duración reducida SOLO en la copia de prueba)"
fijar SESSION_LIFETIME 1; limpiar
CUENTAS=$("$PSQL" -Atc "select string_agg(u.usua_nombre||':'||s.soli_id_solicitud, ' ' order by 1) from usuario u join solicitud s on s.soli_id_persona = u.usua_id_persona where u.usua_nombre ~ '^(ana|luis)\.' and exists (select 1 from estado_solicitud e where e.esso_id_solicitud = s.soli_id_solicitud and e.esso_siglas = 'EN')")
ANA=$(echo "$CUENTAS" | tr ' ' '\n' | grep '^ana' | tail -1); LUIS=$(echo "$CUENTAS" | tr ' ' '\n' | grep '^luis' | tail -1)
ANFECA_CORREO="${ANA%%:*}" ANFECA_CLAVE='NuevaClaveFicticia#2026' ANFECA_SOLICITUD_ENVIADA="${ANA##*:}" ANFECA_SESIONES="$COPIA/storage/framework/sessions" \
    python3 "$DIR/prueba_control_sesion.py" > "$SALIDA/04_sesion_servidor.txt" 2>&1; tail -1 "$SALIDA/04_sesion_servidor.txt"
limpiar
ANFECA_CORREO="${LUIS%%:*}" ANFECA_CLAVE='NuevaClaveFicticia#2026' ANFECA_SESIONES="$COPIA/storage/framework/sessions" ANFECA_CAPTURAS="$SALIDA/capturas" \
    node "$DIR/prueba_control_sesion_navegador.cjs" > "$SALIDA/05_sesion_navegador.txt" 2>&1; tail -1 "$SALIDA/05_sesion_navegador.txt"

echo "== 6. Seguridad de la recuperación de contraseña (concurrencia, caducidad, enumeración, límites, registros)"
fijar SESSION_LIFETIME 120; fijar MAIL_LOG_CHANNEL correo_pruebas; limpiar
ANFECA_COPIA="$COPIA" ANFECA_LOG="$COPIA/storage/logs/laravel.log" ANFECA_REGISTRO_SERVIDOR="${REGISTRO_SERVIDOR:-}" ANFECA_SALIDA="$SALIDA/06_recuperacion.json" \
    python3 "$DIR/prueba_recuperacion_seguridad.py" > "$SALIDA/06_recuperacion.txt" 2>&1; tail -1 "$SALIDA/06_recuperacion.txt"

echo "== 7. Pantallas desde navegador (solicitante y coordinación, 1366/768/390 px)"
fijar SESSION_LIFETIME 120; limpiar
ANFECA_COORDINACION="$COORD" ANFECA_SOLICITANTE="${ANA%%:*}:NuevaClaveFicticia#2026:${ANA##*:}" ANFECA_CAPTURAS="$SALIDA/capturas_pantallas" node "$DIR/prueba_pantallas_navegador.cjs" > "$SALIDA/07_pantallas.txt" 2>&1; tail -1 "$SALIDA/07_pantallas.txt"

echo "== 8. OBS-017 a OBS-024: histórico, área histórica, artículo 13/14 por inciso, Link solo en primera vez"
fijar SESSION_LIFETIME 120; limpiar
{ "$PHP" "$DIR/prueba_articulo_subindice.php" "$COPIA" && python3 "$DIR/prueba_obs_017_024.py"; } > "$SALIDA/08_obs_017_024.txt" 2>&1
grep -h "^Resultado" "$SALIDA/08_obs_017_024.txt" | awk '{split($2,a,"/"); ok+=a[1]; t+=a[2]} END {print "Resultado: "ok"/"t" verificaciones aprobadas."}'

echo "== 9. OBS-027 (convocatorias desde PostgreSQL) y OBS-028 (nombres propios)"
fijar SESSION_LIFETIME 120; limpiar
{ python3 "$DIR/prueba_obs_027_028.py"; } > "$SALIDA/09_obs_027_028.txt" 2>&1; tail -1 "$SALIDA/09_obs_027_028.txt"

echo "== Totales"
# Un grupo que termina sin «Resultado» (excepción, interrupción) cuenta como una verificación FALLIDA.
for f in "$SALIDA"/0[1-9]_*.txt; do
    grep -q "^Resultado" "$f" || { echo "Resultado: 0/1 verificaciones aprobadas. (sin resultado)" >> "$f"; echo "FALLIDA  $(basename "$f") terminó sin resultado" >> "$f"; }
done
grep -h "^Resultado" "$SALIDA"/0[1-9]_*.txt | awk '{split($2,a,"/"); ok+=a[1]; t+=a[2]} END {print ok"/"t" verificaciones aprobadas"}' | tee "$SALIDA/totales.txt"
grep -h "^FALLIDA" "$SALIDA"/0[1-9]_*.txt || true
