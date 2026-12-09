#!/bin/bash
# ANFECA · Fase 17.2 · Ejecutor UNIFICADO de las suites de navegador (Chromium/Playwright) sobre el LABORATORIO (base desechable desde plantilla; servidor :8099; datos ficticios).
# Uso: ejecutar_navegadores.sh [admin|f14|f16|h20|s2|s2sol|autdatos|activacion ...]  (sin argumentos: todas). Variables: PLANTILLA, LAB (app de laboratorio), OUT_BASE (capturas).
# Estructura INSTITUCIONAL por omisión (certificado.cert_id_evaluacion NOT NULL). ANFECA_LAB_RELAJAR_NULABILIDAD=1 solo para la variante de transferencia (no es el modelo).
set -u
LAB=${LAB:-/tmp/claude-0/labc5}; REPO=$(cd "$(dirname "$0")/../../.." && pwd); cd "$LAB" || exit 1; OUT_BASE=${OUT_BASE:-/tmp/claude-0/f17/evidencia}
BD=$(grep ^DB_DATABASE= .env | cut -d= -f2); case "$BD" in *lab*) ;; *) echo DETENIDO; exit 1;; esac
P="psql -h 127.0.0.1 -p 54329 -U postgres -q"; PL=${PLANTILLA:-certificacion_anfeca_lab_inst}; mkdir -p "$OUT_BASE" /tmp/claude-0/f17 /tmp/claude-0/c5
export ANFECA_LLAVE_PUBLICA_LAB=${ANFECA_LLAVE_PUBLICA_LAB:-/tmp/anfeca_lab_llaves_0/publica.pem}
PW=$(dirname $(find / -type d -name playwright -path "*node_modules/playwright" 2>/dev/null | head -1)); rc=0
nueva() { pkill -f "artisan serve"; sleep 1; $P -c "DROP DATABASE IF EXISTS $BD" -c "CREATE DATABASE $BD TEMPLATE $PL" || exit 1; [ "${ANFECA_LAB_RELAJAR_NULABILIDAD:-0}" = 1 ] && $P -d $BD -c "ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL"; ALM=$(mktemp -d); export ANFECA_ALMACEN_PRIVADO=$ALM; php artisan view:clear >/dev/null 2>&1; php artisan cache:clear >/dev/null 2>&1; }
servir() { (env "$@" APP_ENV=local nohup php artisan serve --host=127.0.0.1 --port=8099 > /tmp/claude-0/f17/srv_nav.log 2>&1 &); sleep 3; }
huella_cat() { for t in rol privilegio rol_privilegio organismo_accede_certificacion c_estado_solicitud documento estado_documento nivel_profesional area_certificacion articulo_subindice tipo_convocatoria tipo_comunicacion tipo_dictamen tipo_personal_academico convocatoria; do $P -d $BD -Atc "select '$t:'||count(*)||':'||coalesce(md5(string_agg(x::text, '|' order by x::text)),'') from $t x"; done | md5sum | cut -c1-16; }
correr() { local js=$1 nombre=$2; shift 2; local H0; H0=$(huella_cat); local s=$OUT_BASE/$nombre; mkdir -p "$s"; cp "scripts/anfeca_verificacion/laboratorio/$js" "/tmp/claude-0/f17/$nombre.cjs"; (cd /tmp/claude-0/f17 && env "$@" NODE_PATH=$PW OUT=$s timeout 900 node "$nombre.cjs" 2>&1 | cut -c1-260 | tee "$s/resultado.txt" | grep -a -E "^OK|^FALLA|TOTAL|RESUMEN|rror" ); local H1; H1=$(huella_cat); echo "CATALOGOS_PROTEGIDOS antes=$H0 despues=$H1 $([ "$H0" = "$H1" ] && echo SIN_CAMBIOS || echo ALTERADOS)" | tee -a "$s/resultado.txt"; [ "$H0" = "$H1" ] || rc=1; grep -a -q "FALLAS 0\|, 0 fallas" "$s/resultado.txt" || rc=1; pkill -f "artisan serve"; }
SUITES=${*:-admin f14 f16 h20 s2 s2sol autdatos activacion}
for S in $SUITES; do echo "######## NAVEGADOR · $S"; case $S in
  admin) nueva; ALM_A=/tmp/claude-0/alm_admin; rm -rf $ALM_A; mkdir -p $ALM_A; ANFECA_ALMACEN_PRIVADO=$ALM_A APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/prep_f17_admin_navegador.php crear >/dev/null
         servir ANFECA_ALMACEN_PRIVADO=$ALM_A; correr pruebas_f17_admin_navegador.js admin ALM=$ALM_A ANFECA_ALMACEN_PRIVADO=$ALM_A;;
  f14)   nueva; ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/prep_f14_navegador.php 2>&1 | tail -1
         php scripts/anfeca_verificacion/laboratorio/prep_navegador_ui.php >/dev/null 2>&1; php scripts/anfeca_verificacion/laboratorio/prep_navegador_solicitante.php >/dev/null 2>&1
         servir ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true ANFECA_CONSULTA_OPERATIVA_REFRENDO=true; correr pruebas_f14_navegador.js f14;;
  f16)   nueva; ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/prep_f14_navegador.php 2>&1 | tail -1; servir ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_DICTAMENES_DEMO=true; correr pruebas_f16_navegador.js f16;;
  h20)   nueva; ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_ETAPAS_JSON=true APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/prep_navegador_solicitante.php >/dev/null 2>&1
         servir ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_ETAPAS_JSON=true; correr pruebas_h20_navegador.js h20 ANFECA_ALMACEN_PRIVADO=$ALM;;
  s2)    nueva; ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_DECLARACION_POSGRADO=false APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php 2>&1 | grep -a -E "^FALLA|RESUMEN" | cut -c1-120
         ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true APP_ENV=local php scripts/anfeca_verificacion/laboratorio/prep_navegador_ui.php | tail -2; php scripts/anfeca_verificacion/laboratorio/prep_navegador_solicitante.php | tail -1
         servir ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true ANFECA_CONSULTA_OPERATIVA_REFRENDO=true; correr pruebas_s2_navegador.js s2 APP_DIR=$LAB;;
  s2sol) nueva; ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true APP_ENV=local php scripts/anfeca_verificacion/laboratorio/prep_navegador_ui.php >/dev/null; php scripts/anfeca_verificacion/laboratorio/prep_navegador_solicitante.php >/dev/null
         servir ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_CONFIRMACION_ANTECEDENTES=true ANFECA_CONSULTA_OPERATIVA_REFRENDO=true; correr pruebas_s2_navegador_solicitante.js s2sol APP_DIR=$LAB;;
  autdatos) for A in false true; do nueva; servir ANFECA_ALMACEN_PRIVADO=$ALM ANFECA_AUTORIZACION_JSON=$A; correr pruebas_f17_autorizacion_navegador.js autdatos_$A ANFECA_ALMACEN_PRIVADO=$ALM AUT_JSON=$A; done;;
  activacion) (cd "$REPO" && env -u ANFECA_LLAVE_PUBLICA_LAB -u ANFECA_ALMACEN_PRIVADO PLANTILLA=$PL bash scripts/anfeca_verificacion/laboratorio/pruebas_f17_activacion_navegador.sh activacion 2>&1 | cut -c1-200 | tee "$OUT_BASE/activacion.txt" | grep -a -E "^OK|^FALLA|RESUMEN") ; grep -a -q ", 0 fallas" "$OUT_BASE/activacion.txt" || rc=1;;
esac; done; pkill -f "artisan serve"; echo "NAVEGADORES rc=$rc"; exit $rc
