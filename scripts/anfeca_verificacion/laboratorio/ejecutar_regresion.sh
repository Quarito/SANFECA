#!/bin/bash
# ANFECA · 1.0.6 · Regresión PHP completa en el LABORATORIO (cada bloque sobre una base recién creada desde su plantilla).
# Solo laboratorio y datos ficticios. Las pruebas de navegador (Playwright) se ejecutan aparte (pruebas_s2_navegador*.js).
set -u
cd "$(dirname "$0")/../../.." || exit 1
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
case "$BASE" in *lab*) ;; *) echo "DETENIDO: la base '$BASE' no es de laboratorio"; exit 1;; esac
P="psql -h ${DB_HOST:-127.0.0.1} -p ${DB_PORT:-54329} -U postgres -q"
nueva() { $P -c "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst}" || exit 1; }
rc=0; T=$(mktemp -d)
echo "######## C5 (antecedentes, confirmación, correcciones, recepción, coordinadores, dashboard, solicitantes, concurrencia)"
bash scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh || rc=1
echo "######## AUD-01..11 y transferencia transparente"
bash scripts/anfeca_verificacion/laboratorio/ejecutar_s2.sh || rc=1
echo "######## R04 coordinación (incluye acuses original/actualizado)"
nueva; $P -d "$BASE" -c "update solicitud set soli_numero_certificado=NULL where soli_id_persona=(select usua_id_persona from usuario where usua_nombre='cedA_flujo_pv@lab.invalid')"
MAIL_MAILER=log APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/r04" php scripts/anfeca_verificacion/laboratorio/pruebas_r04_coordinacion.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Fase 14 · menú, visor en borrador, edición en borrador, Completada, seguimiento JSON"
nueva; MAIL_MAILER=log APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f14" php scripts/anfeca_verificacion/laboratorio/pruebas_f14_coordinacion.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Fase 14 · Evaluaciones numéricas (elegibilidad, validación, persistencia, concurrencia)"
nueva; MAIL_MAILER=log APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f14ev" php scripts/anfeca_verificacion/laboratorio/pruebas_f14_evaluaciones.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Fase 16 · Dictámenes (prototipo): bandera apagada y activa; acceso, roles, seis formatos, emisión bloqueada, sin persistencia"
for dic in false true; do nueva; ANFECA_DICTAMENES_DEMO=$dic APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f16$dic" php scripts/anfeca_verificacion/laboratorio/pruebas_f16_dictamenes.php | grep -E "^FALLA|RESUMEN" || rc=1; done
echo "######## Fase 17 · autorización de datos personales independiente del estatus de la cuenta (bandera apagada y activa)"
for aut in false true; do nueva; ANFECA_AUTORIZACION_JSON=$aut APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17$aut" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion.php | grep -E "^FALLA|RESUMEN" || rc=1; done
echo "######## Fase 17 · acceso de cuentas administrativas (altas por SQL, Artisan; mensajes visibles), módulo Admin técnico, seguridad de rutas × perfiles y recuperación de contraseñas"
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17ac" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17ad" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17ap" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_persistencia.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17se" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_seguridad.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17rc" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_recuperacion.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17rg" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_regionales.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Fase 17.2 · A autenticación (identificador local, ambigüedad, multicuenta, recuperación) · F auditoría operativa, revocación y versión verificable"
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172a" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_autenticacion.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172f" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_auditoria.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Fase 17.2 · H protección de catálogos (rol PostgreSQL de solo lectura sobre catálogos; el control de liberación falla ante alteraciones)"
bash scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17in" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_inicializacion.php | grep -E "^FALLA|RESUMEN" || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17am" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso_ampliado.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Fase 17.1 · C06 · las cuatro combinaciones ANFECA_ETAPAS_JSON × ANFECA_AUTORIZACION_JSON"
bash scripts/anfeca_verificacion/laboratorio/ejecutar_combinaciones_json.sh || rc=1
echo "######## H-20 · matriz de fallos y recuperación (kill -9, concurrencia, restauración)"
nueva; ANFECA_ETAPAS_JSON=true APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/h20f" php scripts/anfeca_verificacion/laboratorio/pruebas_h20_fallos.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## H-20 · aceptación sobre el flujo HTTP real con etapas JSON activas"
nueva; ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO="$T/h20a" ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php | grep -E "^FALLA|RESUMEN" || rc=1
ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO="$T/h20a" APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_h20_aceptacion.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Cédula profesional · estructura estricta (la transferencia se omite en silencio)"
nueva; ANFECA_ALMACEN_PRIVADO="$T/ced1" ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php | grep -E "^FALLA|RESUMEN" || rc=1
echo "######## Cédula profesional · transferencia transparente por el flujo real"
nueva; [ "${ANFECA_LAB_RELAJAR_NULABILIDAD:-0}" = 1 ] && $P -d "$BASE" -c "ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL"
ANFECA_ALMACEN_PRIVADO="$T/ced2" ANFECA_VERIFICAR_TRANSFERENCIA=1 ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php | grep -E "^FALLA|RESUMEN|TT-" || rc=1
exit $rc
