#!/bin/bash
# ANFECA · Fase 18 · Prepara el DESPLIEGUE SIMULADO del paquete (sin .env/SQL/Artisan), arranca el servidor de laboratorio en :8099 y ejecuta el navegador. $1 = activacion | ventana
MODO=${1:-activacion}; LAB=${LAB:-/tmp/claude-0/labc5}; SIM=${SIM:-/tmp/claude-0/despliegue_sim}; cd "$(dirname "$0")/../../.." || exit 1; REPO=$(pwd)
export PGPASSWORD=$(grep ^DB_PASSWORD "$LAB/.env" | cut -d= -f2); BD=$(grep ^DB_DATABASE= "$LAB/.env" | cut -d= -f2); case "$BD" in *lab*) ;; *) echo "DETENIDO"; exit 1;; esac
P="psql -h 127.0.0.1 -p 54329 -U postgres -q"; $P -c "DROP DATABASE IF EXISTS $BD" -c "CREATE DATABASE $BD TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}"
if [ "${TRES_ROLES:-}" = 1 ]; then $P -d "$BD" -c "delete from rol_privilegio where ropr_id_rol=(select rol_id_rol from rol where rol_nombre='admin')" -c "delete from rol where rol_nombre='admin'"; echo "MODELO DE TRES ROLES (sin rol admin)"; fi
bash scripts/anfeca_verificacion/laboratorio/preparar_despliegue_simulado.sh "$SIM" "$LAB" | tail -1
pkill -f "php -S 127.0.0.1:8099"; sleep 1; rm -f "$SIM/storage/logs/laravel.log"; (cd "$SIM" && nohup php -S 127.0.0.1:8099 -t public > "$SIM/../srv_sim.log" 2>&1 &); sleep 2
cp scripts/anfeca_verificacion/laboratorio/pruebas_f18_activacion_navegador.js /tmp/claude-0/f17/act18.cjs
TPL_CONTEOS=$($P -d "${PLANTILLA:-certificacion_anfeca_lab_inst4p}" -Atc "select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)")
cd /tmp/claude-0/f17 && TPL_CONTEOS=$TPL_CONTEOS MODO=$MODO SIM=$SIM TRES_ROLES=${TRES_ROLES:-} NODE_PATH=$(dirname $(find / -type d -name playwright -path "*node_modules/playwright" 2>/dev/null | head -1)) node act18.cjs 2>&1 | cut -c1-260; rc=${PIPESTATUS[0]}; pkill -f "php -S 127.0.0.1:8099"; exit $rc
