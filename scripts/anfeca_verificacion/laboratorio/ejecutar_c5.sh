#!/bin/bash
# ANFECA · C5 · Recrea la base de LABORATORIO desde su plantilla y ejecuta las pruebas C5 en orden. Solo laboratorio.
set -u
cd "$(dirname "$0")/../../.." || exit 1
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
case "$BASE" in *lab*) ;; *) echo "DETENIDO: la base '$BASE' no es de laboratorio"; exit 1;; esac
export PGPASSWORD="${PGPASSWORD:-}"
psql -h "${DB_HOST:-127.0.0.1}" -p "${DB_PORT:-54329}" -U postgres -qc "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}" || exit 1
rc=0
# Almacén privado NUEVO por suite (la base se recrea; los archivos de otra corrida o suite no deben reutilizarse).
for t in pruebas_c5_antecedentes.php pruebas_c5_confirmacion.php pruebas_c5_correcciones.php pruebas_c5_recepcion.php pruebas_c5_coordinadores.php pruebas_c5_dashboard.php pruebas_c5_solicitantes.php; do
  echo "######## $t"; ANFECA_ALMACEN_PRIVADO="$(mktemp -d)" APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/$t || rc=1
done
echo "######## pruebas_c5_concurrencia.sh"; bash scripts/anfeca_verificacion/laboratorio/pruebas_c5_concurrencia.sh || rc=1
exit $rc
