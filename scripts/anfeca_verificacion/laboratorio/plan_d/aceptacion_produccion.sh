#!/bin/bash
# ANFECA 1.1.1 · RC4 · PRUEBA PRINCIPAL en ambiente AISLADO con configuración equivalente a producción (APP_ENV=production, APP_DEBUG=false, sin variables de laboratorio): instala el candidato,
# prepara SOLO el escenario real (superusuario nacional, cero administradores/facultades/emisores, Plan A cerrado) y ejecuta el recorrido de 18 pasos en Chromium. Transporte de correo: «log» (QA).
# uso: aceptacion_produccion.sh <certificacion_anfeca-...-rc4-qa.tar.gz> <directorio_con_vendor> <evidencias>      NO es despliega-app ni infraestructura institucional.
set -euo pipefail
umask 077
TAR="$(realpath "${1:?TAR}")"; LAB="$(realpath "${2:?vendor}")"; EVID="$(mkdir -p "${3:?evidencias}" && realpath "$3")"
REPO="$(cd "$(dirname "$0")/../../../.." && pwd)"; B="$REPO/scripts/anfeca_verificacion/laboratorio/plan_d"
export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-54329}" PGUSER="${PGUSER:-postgres}"
PLANT="${PLANTILLA:-certificacion_anfeca_lab_inst4p}"; DB="${DB_ACEPTACION:-certificacion_anfeca_lab_aprod}"
case "$DB" in *lab*|*_qa|*_qa_*|*copia*) ;; *) echo "DETENIDO: base no aislada"; exit 2;; esac; case "$DB" in *8097*|*produccion*) echo "DETENIDO"; exit 2;; esac
W="$(mktemp -d)"; PID=""; trap '[ -n "$PID" ] && kill $PID 2>/dev/null || true' EXIT
exec > >(tee "$EVID/aceptacion_produccion.txt") 2>&1
echo "== Candidato: $(sha256sum "$TAR" | cut -d' ' -f1)  PHP $(php -r 'echo PHP_VERSION;')  PostgreSQL $(psql -At -d postgres -c 'show server_version')"
psql -q -d postgres -c "DROP DATABASE IF EXISTS $DB" -c "CREATE DATABASE $DB TEMPLATE $PLANT"
# empaquetado institucional equivalente: SOLO la llave pública histórica (planes A, B, C); sin emisores, mandatos ni autorizaciones nuevas
openssl genrsa -out "$W/raiz.pem" 2048 2>/dev/null; openssl rsa -in "$W/raiz.pem" -pubout -out "$W/pub.pem" 2>/dev/null
bash "$REPO/scripts/operacion/paquete/incorporar_en_paquete.sh" "$TAR" --llave="$W/pub.pem" --solo-llave --salida="$W/paquete.tar.gz" | sed 's/^/   empaquetador: /'
PER="$W/persistente"; mkdir -p "$PER/storage/framework/"{sessions,views,cache/data} "$PER/storage/logs" "$PER/almacen"
KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
cat > "$PER/.env" <<EOF
APP_NAME=ANFECA
APP_ENV=production
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=http://127.0.0.1:8099
LOG_CHANNEL=single
LOG_LEVEL=debug
DB_CONNECTION=pgsql
DB_HOST=$PGHOST
DB_PORT=$PGPORT
DB_DATABASE=$DB
DB_USERNAME=$PGUSER
DB_PASSWORD=
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=false
MAIL_MAILER=log
ANFECA_ALMACEN_PRIVADO=$PER/almacen
EOF
R="$W/release"; mkdir -p "$R"; tar -xzf "$W/paquete.tar.gz" --no-same-owner -C "$R"
{ cp -al "$LAB/vendor" "$R/vendor" 2>/dev/null || cp -a "$LAB/vendor" "$R/vendor"; }; cp "$PER/.env" "$R/.env"; ln -s "$PER/storage" "$R/storage"; mkdir -p "$R/bootstrap/cache"; cp "$B/router_php_s.php" "$R/router.php"
echo "== Preparación del escenario real (solo contraseña del superusuario de la copia aislada y marca del Plan A cerrado)"
( cd "$R" && php "$B/prep_produccion.php" ) | tee "$EVID/escenario_inicial.json"
( cd "$R" && php -S 127.0.0.1:8099 -t public router.php > "$W/servidor.log" 2>&1 & echo $! > "$W/pid" ); PID=$(cat "$W/pid"); sleep 2
export REL="$R" EVID BASE=http://127.0.0.1:8099 DB ALM="$PER/almacen" NODE_PATH="${NODE_PATH_PW:-/opt/node-tools/node_modules}:$LAB/node_modules"
echo "== Recorrido de aceptación en Chromium (HTTP real, APP_ENV=production)"
set +e; node "$B/aceptacion_cero_admin.cjs"; RC=$?; set -e
[ $RC -eq 0 ] && echo "PASS Aceptación RC4: escenario de producción con cero administradores técnicos" || { echo "FALLA Aceptación RC4 (código $RC)"; exit 1; }
