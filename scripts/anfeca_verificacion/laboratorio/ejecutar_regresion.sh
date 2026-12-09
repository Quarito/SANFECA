#!/bin/bash
# ANFECA · 1.0.6 · Regresión PHP completa en el LABORATORIO (cada bloque sobre una base recién creada desde su plantilla).
# Solo laboratorio y datos ficticios. Las pruebas de navegador (Playwright) se ejecutan aparte (pruebas_s2_navegador*.js).
set -u
cd "$(dirname "$0")/../../.." || exit 1
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
case "$BASE" in *lab*) ;; *) echo "DETENIDO: la base '$BASE' no es de laboratorio"; exit 1;; esac
P="psql -h ${DB_HOST:-127.0.0.1} -p ${DB_PORT:-54329} -U postgres -q"
nueva() { $P -c "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}" || exit 1; }
# Pruebas que SOLO son alcanzables con una estructura NO institucional (certificado.cert_id_evaluacion nulable): el modelo oficial es NOT NULL y NO se altera. Bajo la estructura
# institucional el código se detiene con «impedimento_estructural» (verificado por C5-01/AUD06-2); el camino de transferencia se prueba en la VARIANTE de laboratorio (más abajo).
NA_IDS='C5-02|C5-03|C5-04|C5-58|C5-70|C5-71|C5-72|C5-73|C5-74|C5-75|C5-76|C5-77|AUD06-4|AUD06-5|AUD06-6|AUD06-7|AUD06-8|AUD06-9|AUD06-10|AUD06-11|AUD06-12|AUD06-13|AUD06-14|AUD06-15|AUD06-16|TT-1|TT-2|TT-3|TT-4|TT-5|TT-6'
filtro_na() {   # imprime la salida marcando «NA» las pruebas inaplicables bajo el modelo institucional; devuelve 1 si queda alguna FALLA real
  local out; out=$(cat); echo "$out" | sed -E "s/^FALLA( *\| *)($NA_IDS) /NA   \1\2 /; s/^FALLA concurrencia$/NA    | concurrencia (requiere estructura no institucional)/"
  ! echo "$out" | grep -a -E "^FALLA" | grep -a -v -E "^FALLA( *\| *)($NA_IDS) |^FALLA concurrencia$" | grep -a -q "FALLA"
}
solo_res() {   # imprime FALLA/RESUMEN y devuelve 1 si hubo alguna línea FALLA o si la suite terminó SIN línea RESUMEN (excepción/caída no detectable con grep)
  local o; o=$(cat); echo "$o" | grep -a -E "^FALLA|RESUMEN"
  if ! echo "$o" | grep -a -q "RESUMEN"; then echo "FALLA | sin-resumen | la suite terminó sin línea RESUMEN: $(echo "$o" | grep -a -E 'rror|xception|Call to' | head -2 | tr -s ' ' | cut -c1-200)"; return 1; fi
  ! echo "$o" | grep -a -q "^FALLA"
}
rc=0; T=$(mktemp -d)
echo "######## C5 (antecedentes, confirmación, correcciones, recepción, coordinadores, dashboard, solicitantes, concurrencia)"
bash scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh 2>&1 | filtro_na || rc=1
echo "######## AUD-01..11 y transferencia transparente"
bash scripts/anfeca_verificacion/laboratorio/ejecutar_s2.sh 2>&1 | filtro_na || rc=1
echo "######## R04 coordinación (incluye acuses original/actualizado)"
nueva; $P -d "$BASE" -c "update solicitud set soli_numero_certificado=NULL where soli_id_persona=(select usua_id_persona from usuario where usua_nombre='cedA_flujo_pv@lab.invalid')"
MAIL_MAILER=log APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/r04" php scripts/anfeca_verificacion/laboratorio/pruebas_r04_coordinacion.php | solo_res || rc=1
echo "######## Fase 14 · menú, visor en borrador, edición en borrador, Completada, seguimiento JSON"
nueva; MAIL_MAILER=log APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f14" php scripts/anfeca_verificacion/laboratorio/pruebas_f14_coordinacion.php | solo_res || rc=1
echo "######## Fase 14 · Evaluaciones numéricas (elegibilidad, validación, persistencia, concurrencia)"
nueva; MAIL_MAILER=log APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f14ev" php scripts/anfeca_verificacion/laboratorio/pruebas_f14_evaluaciones.php | solo_res || rc=1
echo "######## Fase 16 · Dictámenes (prototipo): bandera apagada y activa; acceso, roles, seis formatos, emisión bloqueada, sin persistencia"
for dic in false true; do nueva; ANFECA_DICTAMENES_DEMO=$dic APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f16$dic" php scripts/anfeca_verificacion/laboratorio/pruebas_f16_dictamenes.php | solo_res || rc=1; done
echo "######## Fase 17 · autorización de datos personales independiente del estatus de la cuenta (bandera apagada y activa)"
for aut in false true; do nueva; ANFECA_AUTORIZACION_JSON=$aut APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17$aut" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_autorizacion.php | solo_res || rc=1; done
echo "######## Fase 17 · acceso de cuentas administrativas (altas por SQL, Artisan; mensajes visibles), módulo Admin técnico, seguridad de rutas × perfiles y recuperación de contraseñas"
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17ac" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17ad" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17ap" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_admin_persistencia.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17se" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_seguridad.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17rc" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_recuperacion.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17rg" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_regionales.php | solo_res || rc=1
echo "######## Fase 17.2 · A autenticación (identificador local, ambigüedad, multicuenta, recuperación) · F auditoría operativa, revocación y versión verificable"
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172a" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_autenticacion.php | solo_res || rc=1
nueva; ANFECA_REPO_GIT="${ANFECA_REPO_GIT:-/home/user/cierrewt}" APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172s" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_seguridad_final.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172f" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_auditoria.php | solo_res || rc=1
nueva; ANFECA_REPO_GIT="${ANFECA_REPO_GIT:-/home/user/cierrewt}" APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172r" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_rol_admin.php | solo_res || rc=1
nueva; ANFECA_REPO_GIT="${ANFECA_REPO_GIT:-/home/user/cierrewt}" ANFECA_AUTORIZACION_JSON=true APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172p" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_privilegios.php | solo_res || rc=1
nueva; ANFECA_REPO_GIT="${ANFECA_REPO_GIT:-/home/user/cierrewt}" APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f172h" php scripts/anfeca_verificacion/laboratorio/pruebas_f172_referencia_historica.php | solo_res || rc=1
echo "######## H-20 · evidencia de no regresión frente a f88fa54 (diff de componentes protegidos)"
# la copia de laboratorio no incluye .git: la evidencia se obtiene del repositorio (ANFECA_REPO_GIT)
(cd "${ANFECA_REPO_GIT:-/home/user/cierrewt}" && bash scripts/operacion/auditoria/no_regresion_h20.sh f88fa54) || rc=1
echo "######## Fase 17.2 · H protección de catálogos (rol PostgreSQL de solo lectura sobre catálogos; el control de liberación falla ante alteraciones)"
bash scripts/anfeca_verificacion/laboratorio/pruebas_f172_proteccion_catalogos.sh | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17in" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_inicializacion.php | solo_res || rc=1
nueva; APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/f17am" php scripts/anfeca_verificacion/laboratorio/pruebas_f17_acceso_ampliado.php | solo_res || rc=1
echo "######## Fase 17.1 · C06 · las cuatro combinaciones ANFECA_ETAPAS_JSON × ANFECA_AUTORIZACION_JSON"
bash scripts/anfeca_verificacion/laboratorio/ejecutar_combinaciones_json.sh || rc=1
echo "######## H-20 · matriz de fallos y recuperación (kill -9, concurrencia, restauración)"
nueva; ANFECA_ETAPAS_JSON=true APP_ENV=testing ANFECA_ALMACEN_PRIVADO="$T/h20f" php scripts/anfeca_verificacion/laboratorio/pruebas_h20_fallos.php | solo_res || rc=1
echo "######## H-20 · aceptación sobre el flujo HTTP real con etapas JSON activas"
nueva; ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO="$T/h20a" ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php | solo_res || rc=1
ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO="$T/h20a" APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_h20_aceptacion.php | solo_res || rc=1
echo "######## Cédula profesional · estructura estricta (la transferencia se omite en silencio)"
nueva; ANFECA_ALMACEN_PRIVADO="$T/ced1" ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php | solo_res || rc=1
echo "######## Cédula profesional · transferencia transparente por el flujo real"
nueva; [ "${ANFECA_LAB_RELAJAR_NULABILIDAD:-0}" = 1 ] && $P -d "$BASE" -c "ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL"
ANFECA_ALMACEN_PRIVADO="$T/ced2" ANFECA_VERIFICAR_TRANSFERENCIA=1 ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php 2>&1 | grep -E "^FALLA|RESUMEN|TT-" | filtro_na || rc=1
echo "######## VARIANTE DE LABORATORIO (NO es el modelo institucional): nulabilidad de certificado.cert_id_evaluacion relajada SOLO en la base desechable, para ejercer el camino de transferencia"
ANFECA_LAB_RELAJAR_NULABILIDAD=1 bash scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh 2>&1 | grep -a -E "^FALLA|TOTAL|^####|concurrencia" ; [ "${PIPESTATUS[0]}" = 0 ] || rc=1
ANFECA_LAB_RELAJAR_NULABILIDAD=1 bash scripts/anfeca_verificacion/laboratorio/ejecutar_s2.sh 2>&1 | grep -a -E "^FALLA|RESUMEN|TOTAL|^####" ; [ "${PIPESTATUS[0]}" = 0 ] || rc=1
nueva; $P -d "$BASE" -c "ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL"   # VARIANTE de laboratorio (etiquetada arriba)
ANFECA_ALMACEN_PRIVADO="$T/ced3" ANFECA_VERIFICAR_TRANSFERENCIA=1 ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php 2>&1 | grep -E "^FALLA|RESUMEN|TT-"; [ "${PIPESTATUS[0]}" = 0 ] || rc=1
exit $rc
