#!/bin/bash
# ANFECA · Fase 17.1 · C06 · Las CUATRO combinaciones ANFECA_ETAPAS_JSON × ANFECA_AUTORIZACION_JSON sobre el laboratorio (cada bloque en una base recién creada).
# OBS-JSON sigue siendo una OBSERVACIÓN: esta evidencia es de laboratorio y no sustituye la verificación del estado efectivo en el ambiente institucional.
set -u
cd "$(dirname "$0")/../../.." || exit 1
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
case "$BASE" in *lab*) ;; *) echo "DETENIDO: la base '$BASE' no es de laboratorio"; exit 1;; esac
P="psql -h ${DB_HOST:-127.0.0.1} -p ${DB_PORT:-54329} -U postgres -q"
nueva() { $P -c "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}" || exit 1; }
rc=0; T=$(mktemp -d); LAB=scripts/anfeca_verificacion/laboratorio
for E in false true; do for A in false true; do
  echo "######## COMBINACIÓN ANFECA_ETAPAS_JSON=$E · ANFECA_AUTORIZACION_JSON=$A"
  export ANFECA_ETAPAS_JSON=$E ANFECA_AUTORIZACION_JSON=$A APP_ENV=testing
  nueva; ANFECA_ALMACEN_PRIVADO="$T/j$E$A-1" php $LAB/pruebas_f17_json_efectivo.php | grep -E "^FALLA|RESUMEN" || rc=1
  nueva; ANFECA_ALMACEN_PRIVADO="$T/j$E$A-2" php $LAB/pruebas_f17_autorizacion.php | grep -E "^FALLA|RESUMEN" || rc=1
  # Fase 17.2: con ANFECA_AUTORIZACION_JSON=false NO existe recurso a PostgreSQL: las autorizaciones se rechazan, por lo que los flujos que las requieren solo se ejercen con A=true.
  [ "$A" = true ] || continue
  nueva; MAIL_MAILER=log ANFECA_ALMACEN_PRIVADO="$T/j$E$A-3" php $LAB/pruebas_f14_coordinacion.php | grep -E "^FALLA|RESUMEN" || rc=1
  nueva; ANFECA_ALMACEN_PRIVADO="$T/j$E$A-4" ANFECA_DECLARACION_POSGRADO=false php $LAB/pruebas_cedula_profesional.php | grep -E "^FALLA|RESUMEN" || rc=1
  if [ "$E" = true ]; then ANFECA_ALMACEN_PRIVADO="$T/j$E$A-4" php $LAB/pruebas_h20_aceptacion.php | grep -E "^FALLA|RESUMEN" || rc=1; fi
done; done
exit $rc
