#!/bin/bash
# ANFECA 1.1.1 · Plan D · BANCO DE VALIDACIÓN EN AMBIENTE AISLADO (no usa ni modifica ambientes operativos).
# Flujo: candidato QA (sin autorizaciones) → empaquetado institucional (llave pública histórica + emisor inicial, SIN firmas de invitación) → release nuevo sobre una BASE POBLADA + almacén privado
# persistentes → navegador (Chromium) → comparación antes/después → REDESPLIEGUE del mismo candidato en otro release → comparación otra vez.
# uso: validar_plan_d.sh <certificacion_anfeca-...-qa.tar.gz> <directorio_con_vendor_y_node_modules> <directorio_de_evidencias>
# Requiere: PostgreSQL de laboratorio (PGHOST/PGPORT/PGUSER), plantilla poblada ${PLANTILLA}, PHP con pdo_pgsql, Node con Playwright y Chromium.  NO es despliega-app.
set -euo pipefail
umask 077
TAR="$(realpath "${1:?TAR candidato}")"; LAB="$(realpath "${2:?directorio con vendor}")"; EVID="$(mkdir -p "${3:?evidencias}" && realpath "$3")"
REPO="$(cd "$(dirname "$0")/../../../.." && pwd)"; B="$REPO/scripts/anfeca_verificacion/laboratorio/plan_d"
export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-54329}" PGUSER="${PGUSER:-postgres}"
PLANT="${PLANTILLA:-certificacion_anfeca_lab_inst4p}"; DB="${DB_VALIDACION:-certificacion_anfeca_lab_dweb}"
# Seguridad: solo bases AISLADAS de validación (nunca la operativa ni una de producción/8097). La plantilla debe ser una COPIA protegida; la base de validación se crea y se elimina aquí.
case "$DB" in *lab*|*_qa|*_qa_*|*copia*) ;; *) echo "DETENIDO: la base de validación debe ser aislada (nombre con lab, _qa o copia)"; exit 2;; esac
case "$DB" in *8097*|*produccion*|certificacion_anfeca) echo "DETENIDO: nombre de base operativa"; exit 2;; esac
[ "$DB" != "$PLANT" ] || { echo "DETENIDO: la base de validación no puede ser la plantilla"; exit 2; }
W="$(mktemp -d)"; PID=""; trap '[ -n "$PID" ] && kill $PID 2>/dev/null || true' EXIT
exec > >(tee "$EVID/validacion_plan_d.txt") 2>&1
echo "== Candidato: $(sha256sum "$TAR" | cut -d' ' -f1)  PHP $(php -r 'echo PHP_VERSION;')  $(psql -At -d postgres -c 'show server_version')"
# QA-007/008: never delete or reuse any existing database.
[[ "$DB" =~ ^certificacion_anfeca_qa_pd_[a-f0-9]{16}$ ]] || { echo "DETENIDO: destino debe ser único, certificacion_anfeca_qa_pd_<16 hex>"; exit 2; }
[[ "$PLANT" =~ ^certificacion_anfeca_copia_plan_d(_[a-f0-9]{16})?$ ]] || { echo "DETENIDO: plantilla no autorizada"; exit 2; }
[[ "${ANFECA_QA_CLUSTER_ID:-}" =~ ^[0-9]+$ ]] || { echo "DETENIDO: falta identificador autorizado del cluster QA"; exit 2; }
CLUSTER=$(psql -X -v ON_ERROR_STOP=1 -At -d postgres -c "select system_identifier from pg_control_system()")
[[ "$CLUSTER" = "$ANFECA_QA_CLUSTER_ID" ]] || { echo "DETENIDO: cluster distinto"; exit 2; }
# CREATE DATABASE is atomic with respect to an existing name; do not DROP on collision.
psql -X -v ON_ERROR_STOP=1 -q -d postgres -c "CREATE DATABASE \"$DB\" TEMPLATE \"$PLANT\""
echo "Base QA creada: $DB (se conserva para auditoría y limpieza controlada)"
# 1) Empaquetado institucional: llave pública (histórica) y emisor inicial; no hay autorizaciones de invitación ni mandatos
openssl genrsa -out "$W/raiz.pem" 2048 2>/dev/null; openssl rsa -in "$W/raiz.pem" -pubout -out "$W/pub.pem" 2>/dev/null
bash "$REPO/scripts/operacion/paquete/incorporar_en_paquete.sh" "$TAR" --llave="$W/pub.pem" --emisor-inicial=nacional@lab.invalid --salida="$W/paquete.tar.gz" | sed 's/^/   empaquetador: /'
# 2) Almacenamiento y configuración PERSISTENTES (independientes de cada release, como en un despliegue)
PER="$W/persistente"; mkdir -p "$PER/storage/framework/"{sessions,views,cache/data} "$PER/storage/logs" "$PER/almacen"
# APP_KEY propia y desechable de la validación (nunca la institucional)
KEY=$( [ -f "$LAB/.env" ] && grep '^APP_KEY=' "$LAB/.env" | cut -d= -f2- || true ); [ -n "$KEY" ] || KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
cat > "$PER/.env" <<EOF
APP_NAME=ANFECA
APP_ENV=local
APP_KEY=$KEY
APP_DEBUG=false
APP_URL=http://127.0.0.1:8099
DB_CONNECTION=pgsql
DB_HOST=$PGHOST
DB_PORT=$PGPORT
DB_DATABASE=$DB
DB_USERNAME=$PGUSER
DB_PASSWORD=
SESSION_DRIVER=file
MAIL_MAILER=log
ANFECA_ALMACEN_PRIVADO=$PER/almacen
EOF
desplegar() {   # release nuevo a partir del MISMO TAR; vendor, .env y storage vienen de fuera del TAR
  local R="$W/$1"; mkdir -p "$R"; tar -xzf "$W/paquete.tar.gz" --no-same-owner -C "$R"
  { cp -al "$LAB/vendor" "$R/vendor" 2>/dev/null || cp -a "$LAB/vendor" "$R/vendor"; }; cp "$PER/.env" "$R/.env"; ln -s "$PER/storage" "$R/storage"; mkdir -p "$R/bootstrap/cache"
  cp "$B/router_php_s.php" "$R/router.php"; echo "$R"
}
servir() { ( cd "$1" && php -S 127.0.0.1:8099 -t public router.php > "$W/servidor.log" 2>&1 & echo $! > "$W/pid" ); PID=$(cat "$W/pid"); sleep 2; }
cp "$B/router_php_s.php" "$W/router.php" 2>/dev/null || true
R1=$(desplegar rel1)
echo "== Preparación de cuentas PREEXISTENTES (administrador histórico, cuenta admin creada a mano, superusuarios) sobre la base poblada"
( cd "$R1" && php "$B/prep_web.php" "$W/raiz.pem" ) | tee "$EVID/preparacion.json"
OPID=$(psql -d "$DB" -At -c "select usua_id_usuario from usuario where usua_nombre='nacional@lab.invalid'"); MANID=$(psql -d "$DB" -At -c "select usua_id_usuario from usuario where usua_nombre='manual.web'")
bash "$B/snapshot.sh" "$DB" "$PER/almacen" "$R1/.env" "$EVID/snap0"
servir "$R1"; export REL="$R1" EVID BASE=http://127.0.0.1:8099 NODE_PATH="${NODE_PATH_PW:-/opt/node-tools/node_modules}:$LAB/node_modules"
if [ -n "${BANCO_PLANTILLA:-}" ]; then   # opcional: banco PHP (HTTP + PostgreSQL, concurrencia con conexiones independientes) sobre una plantilla preparada para el banco
  DBP="${DB}_php"; case "$DBP" in *lab*|*_qa_*|*_qa|*copia*) ;; *) echo "DETENIDO: nombre de base del banco PHP"; exit 2;; esac
  [[ "$BANCO_PLANTILLA" =~ ^certificacion_anfeca_copia_plan_d(_[a-f0-9]{16})?$ ]] || { echo "DETENIDO: plantilla PHP no autorizada"; exit 2; }
  psql -X -v ON_ERROR_STOP=1 -q -d postgres -c "CREATE DATABASE \"$DBP\" TEMPLATE \"$BANCO_PLANTILLA\""
  mkdir -p "$R1/scripts/anfeca_verificacion/laboratorio/plan_d"; cp "$B/../arnes_http.php" "$R1/scripts/anfeca_verificacion/laboratorio/"; cp "$B/banco.php" "$R1/scripts/anfeca_verificacion/laboratorio/plan_d/"
  echo "== Banco PHP integrado (base $DBP)"; set +e; ( cd "$R1" && DB_DATABASE="$DBP" APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$W/almacen_banco" MAIL_MAILER=log ANFECA_EMISORES_INICIALES_LAB=nacional@lab.invalid php scripts/anfeca_verificacion/laboratorio/plan_d/banco.php ); RB=$?; set -e
  echo "Base PHP QA conservada: $DBP"
else RB=1; echo "== Banco PHP: NO EJECUTADO (defina BANCO_PLANTILLA para incluirlo)"; fi
echo "== Navegador (Chromium) sobre el release 1"; set +e; node "$B/navegador.cjs"; RN=$?; set -e
bash "$B/snapshot.sh" "$DB" "$PER/almacen" "$R1/.env" "$EVID/snap1"
echo "== Comparación ANTES/DESPUÉS de las operaciones de Plan D"; set +e; python3 -I "$B/comparar.py" "$EVID/snap0" "$EVID/snap1" --permitidas "usuario:$MANID"; RC1=$?; set -e
echo "== REDESPLIEGUE del mismo candidato (release 2, misma base y almacén)"; kill $PID; wait $PID 2>/dev/null || true; PID=""
R2=$(desplegar rel2); servir "$R2"; export DB; echo "   (se espera 65 s: límite de intentos de acceso por minuto)"; sleep 65; set +e; node "$B/redespliegue.cjs"; RR=$?; set -e
bash "$B/snapshot.sh" "$DB" "$PER/almacen" "$R2/.env" "$EVID/snap2"
set +e; python3 -I "$B/comparar.py" "$EVID/snap1" "$EVID/snap2" --crecen ""; RC2=$?; set -e
cp "$PER/storage/logs/laravel.log" /dev/null 2>/dev/null || true
if [ $RB -eq 0 ] && [ $RN -eq 0 ] && [ $RC1 -eq 0 ] && [ $RR -eq 0 ] && [ $RC2 -eq 0 ]; then echo "PASS Banco de validación Plan D (navegador, preservación y redespliegue)"; else echo "FALLA Banco de validación Plan D (navegador=$RN preservación=$RC1 redespliegue=$RR preservación2=$RC2)"; exit 1; fi
