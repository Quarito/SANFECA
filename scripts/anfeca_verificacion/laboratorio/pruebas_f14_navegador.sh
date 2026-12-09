#!/bin/bash
# ANFECA · Fase 17.1 final · Coordinación F14 en navegador CON sus datos de laboratorio (prep_f14_navegador.php). Base nueva, servidor :8099 (artisan serve), Chromium.
LAB=${LAB:-/tmp/claude-0/labc5}; cd "$LAB" || exit 1; export PGPASSWORD=$(grep ^DB_PASSWORD .env | cut -d= -f2); BD=$(grep ^DB_DATABASE= .env | cut -d= -f2); case "$BD" in *lab*) ;; *) echo DETENIDO; exit 1;; esac
P="psql -h 127.0.0.1 -p 54329 -U postgres -q"; pkill -f "php -S 127.0.0.1:8099"; pkill -f "artisan serve"; sleep 1
$P -c "DROP DATABASE IF EXISTS $BD" -c "CREATE DATABASE $BD TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}"; ALM=$(mktemp -d)
[ "${ANFECA_LAB_RELAJAR_NULABILIDAD:-0}" = 1 ] && $P -d $BD -c "ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL"   # VARIANTE de laboratorio (apagada por omisión): el modelo institucional es NOT NULL
ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/prep_f14_navegador.php 2>&1 | tail -3
php /tmp/claude-0/c6/prep_ui.php >/dev/null 2>&1; php /tmp/claude-0/c6/prep_solicitante.php >/dev/null 2>&1
(ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true ANFECA_CONSULTA_OPERATIVA_REFRENDO=true APP_ENV=local nohup php artisan serve --host=127.0.0.1 --port=8099 > /tmp/claude-0/f17/srv_f14.log 2>&1 &); sleep 3
cp scripts/anfeca_verificacion/laboratorio/pruebas_f14_navegador.js /tmp/claude-0/f17/f14.cjs; cd /tmp/claude-0/f17 && NODE_PATH=$(dirname $(find / -type d -name playwright -path "*node_modules/playwright" 2>/dev/null | head -1)) OUT=/tmp/claude-0/f17/shots_f14 node f14.cjs 2>&1 | cut -c1-230; pkill -f "artisan serve"
