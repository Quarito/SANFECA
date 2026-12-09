#!/bin/bash
# ANFECA · S2 · Recrea la base de LABORATORIO y ejecuta las pruebas AUD-01..11 (estructura estricta al inicio). Solo laboratorio.
set -u
cd "$(dirname "$0")/../../.." || exit 1
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
case "$BASE" in *lab*) ;; *) echo "DETENIDO: la base '$BASE' no es de laboratorio"; exit 1;; esac
psql -h "${DB_HOST:-127.0.0.1}" -p "${DB_PORT:-54329}" -U postgres -qc "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}" || exit 1
APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_s2_aud.php
