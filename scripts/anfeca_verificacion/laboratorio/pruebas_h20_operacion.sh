#!/bin/bash
# ANFECA · H-20 / Fase 15 · Pruebas SIMULADAS de actualización, pérdida, restauración coordinada y reversión (solo laboratorio; /tmp y bases «lab»).
# Usa los scripts de scripts/operacion. Prerrequisito: ejecutar desde el directorio de la aplicación de laboratorio.
set -u; cd "$(dirname "$0")/../../.." || exit 1; APP=$(pwd); OP="$APP/scripts/operacion"
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2); case "$BASE" in *lab*) ;; *) echo "DETENIDO: base no de laboratorio"; exit 1;; esac
export PGPASSWORD="${PGPASSWORD:-}"; P="psql -h 127.0.0.1 -p 54329 -U postgres -q"
F=0; N=0; ok() { N=$((N+1)); if [ "$2" = "0" ]; then printf 'OK    | %-8s | %s\n' "$1" "$3"; else F=$((F+1)); printf 'FALLA | %-8s | %s\n' "$1" "$3"; fi; }
T=$(mktemp -d); S="$T/almacen"; mkdir -p "$S"; chmod 750 "$S"
preparar_release() { mkdir -p "$1/storage/framework/cache" "$1/storage/framework/sessions" "$1/storage/framework/views" "$1/storage/logs" "$1/bootstrap/cache"; }
$P -c "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}" -d postgres
export ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO="$S" APP_ENV=testing ANFECA_DECLARACION_POSGRADO=false
php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php 2>&1 | grep -E "^FALLA|RESUMEN" | cut -c1-120
ok OP-00 $([ "$(ls $S/etapas/*.json 2>/dev/null | wc -l)" -ge 2 ] && echo 0 || echo 1) "Prerrequisito: el flujo HTTP real dejó evidencia JSON en el almacén"
PV=$($P -d $BASE -Atc "select s.soli_id_solicitud from solicitud s join usuario u on u.usua_id_persona=s.soli_id_persona where u.usua_nombre='cedB_flujo_pv@lab.invalid'")

# 1. Inventario y diagnóstico sano
"$OP/inventario_persistente.sh" "$T/M1.sha256" >/dev/null; ok OP-01 $? "Inventario SHA-256 de los datos persistentes (almacén privado y documentos)"
php artisan anfeca:etapas diagnosticar >/dev/null; ok OP-02 $? "Diagnóstico sano: sin problemas graves"
"$OP/inventario_persistente.sh" "$T/M1.sha256" >/dev/null 2>&1; ok OP-03 $([ $? -ne 0 ] && echo 0 || echo 1) "El inventario NO sobrescribe un archivo existente"

# 2. Respaldo coordinado
"$OP/respaldo_coordinado.sh" "$T/B" >/dev/null; ok OP-04 $? "Respaldo coordinado (pg_dump + almacén + inventario + RESPALDO.sha256)"
( cd "$T/B" && sha256sum -c RESPALDO.sha256 >/dev/null ); ok OP-05 $? "Las huellas del respaldo se verifican"
"$OP/respaldo_coordinado.sh" "$T/B" >/dev/null 2>&1; ok OP-06 $([ $? -ne 0 ] && echo 0 || echo 1) "El respaldo se niega a escribir sobre un destino existente"

# 3. Actualización CORRECTA: nueva versión del código, mismo almacén externo
R2="$T/release2"; mkdir -p "$R2" && cp -a artisan composer.json app bootstrap config database lang public resources routes vendor .env scripts "$R2/" 2>/dev/null; echo "v-nueva" > "$R2/VERSION"; preparar_release "$R2"; mkdir -p "$R2/storage/app"; ln -s "$APP/storage/app/private" "$R2/storage/app/private"   # volumen compartido: documentos y acuses se conservan entre versiones
APP_DIR="$R2" "$OP/validar_posterior.sh" "$T/M1.sha256" >"$T/val_ok.txt" 2>&1; ok OP-07 $? "Actualización con almacén EXTERNO: la validación posterior es correcta (nada faltante ni modificado)"

# 4. Actualización DEFECTUOSA: almacén dentro de la versión que se sustituye (control negativo: debe detectarse)
R1="$T/release1"; mkdir -p "$R1/storage/app/private/anfeca" && cp -a "$S/." "$R1/storage/app/private/anfeca/" && cp -a artisan composer.json app bootstrap config database lang public resources routes vendor .env scripts "$R1/" 2>/dev/null; preparar_release "$R1"
ANFECA_ALMACEN_PRIVADO="$R1/storage/app/private/anfeca" APP_DIR="$R1" "$OP/inventario_persistente.sh" "$T/M2.sha256" >/dev/null
DG=$(cd "$R1" && ANFECA_ALMACEN_PRIVADO="$R1/storage/app/private/anfeca" php artisan anfeca:etapas diagnosticar 2>&1)
mv "$R1" "$T/release1_vieja"; mkdir -p "$R1/storage/app/private" && cp -a "$T/release1_vieja/artisan" "$T/release1_vieja/composer.json" "$T/release1_vieja/app" "$T/release1_vieja/bootstrap" "$T/release1_vieja/config" "$T/release1_vieja/database" "$T/release1_vieja/lang" "$T/release1_vieja/public" "$T/release1_vieja/resources" "$T/release1_vieja/routes" "$T/release1_vieja/vendor" "$T/release1_vieja/.env" "$T/release1_vieja/scripts" "$R1/"; preparar_release "$R1"   # «actualización» que reemplaza el directorio y NO conserva storage
ANFECA_ALMACEN_PRIVADO="$R1/storage/app/private/anfeca" APP_DIR="$R1" "$OP/validar_posterior.sh" "$T/M2.sha256" >"$T/val_mal.txt" 2>&1; ok OP-08 $([ $? -ne 0 ] && echo 0 || echo 1) "Control negativo: si la actualización elimina el almacén, la validación posterior FALLA"
ok OP-09 $(grep -q "FALTANTES" "$T/val_mal.txt" && echo 0 || echo 1) "…y lista los archivos de evidencia faltantes"
ok OP-10 $(echo "$DG" | grep -qi "dentro del directorio de la versión" && echo 0 || echo 1) "El diagnóstico previo ya advertía que el almacén estaba dentro del directorio de la versión"

# 5. Pérdida de un archivo de evidencia en el almacén vigente
ARCH=$(ls $S/etapas/s$PV.json); cp "$ARCH" "$T/copia_s$PV.json"; rm "$ARCH"
"$OP/validar_posterior.sh" "$T/M1.sha256" >"$T/val_perdida.txt" 2>&1; ok OP-11 $([ $? -ne 0 ] && echo 0 || echo 1) "Pérdida de un archivo: la validación posterior FALLA y lo señala"
ok OP-12 $(grep -q "ENVIADA sin evidencia" "$T/val_perdida.txt" && echo 0 || echo 1) "El diagnóstico señala la pérdida probable de la solicitud enviada (no reconstruye nada)"
ok OP-13 $([ ! -f "$ARCH" ] && echo 0 || echo 1) "Ninguna herramienta recreó el archivo perdido (no se inventan autorizaciones ni fechas)"

# 6. Restauración coordinada en destino nuevo
BN="${BASE}_rest"; $P -c "DROP DATABASE IF EXISTS $BN" -d postgres
"$OP/restaurar_coordinado.sh" "$T/B" "$BN" "$T/almacen_rest" --confirmo-restaurar >"$T/rest.txt" 2>&1; ok OP-14 $? "Restauración coordinada en base y directorio NUEVOS (con verificación del respaldo y diagnóstico)"
"$OP/restaurar_coordinado.sh" "$T/B" "$BN" "$T/otro" --confirmo-restaurar >/dev/null 2>&1; ok OP-15 $([ $? -ne 0 ] && echo 0 || echo 1) "La restauración exige confirmación y no pisa una base existente"
"$OP/restaurar_coordinado.sh" "$T/B" "${BN}2" "$T/otro2" --confirmo-restaurar >/dev/null 2>&1 && $P -c "DROP DATABASE IF EXISTS ${BN}2" -d postgres
ANFECA_ALMACEN_PRIVADO="$T/almacen_rest" "$OP/inventario_persistente.sh" "$T/M_rest.sha256" >/dev/null; "$OP/comparar_inventarios.sh" "$T/M1.sha256" "$T/M_rest.sha256" >/dev/null; ok OP-16 $? "Lo restaurado es idéntico (SHA-256) al inventario previo, incluido el archivo que se había perdido"
echo '{"x":1}' > "$T/B/almacen_privado.tar.gz.bak"; echo "corrupto" >> "$T/B/base.dump"
"$OP/restaurar_coordinado.sh" "$T/B" "${BN}3" "$T/otro3" --confirmo-restaurar >/dev/null 2>&1; ok OP-17 $([ $? -ne 0 ] && echo 0 || echo 1) "Un respaldo alterado se rechaza antes de restaurar (huellas no coinciden)"; $P -c "DROP DATABASE IF EXISTS ${BN}3" -d postgres

# 7. Reversión a la 1.0.7: exportar la evidencia JSON a eventos (IDs 1-6) en la base restaurada y leer SIN etapas JSON
export DB_DATABASE="$BN" ANFECA_ALMACEN_PRIVADO="$T/almacen_rest"
SIM=$(php artisan anfeca:etapas exportar-eventos); ok OP-18 $(echo "$SIM" | grep -q '"insertadas":[1-9]' && echo 0 || echo 1) "Reversión (simulación): informa las etapas solo-JSON que se exportarían"
php artisan anfeca:etapas exportar-eventos --aplicar >/dev/null; ok OP-19 $? "Reversión aplicada en la base restaurada (solo inserta lo que falta)"
SEG=$(php artisan anfeca:etapas exportar-eventos --aplicar); ok OP-20 $(echo "$SEG" | grep -q '"insertadas":0' && echo 0 || echo 1) "La exportación es idempotente (segunda ejecución no inserta)"
L=$(ANFECA_ETAPAS_JSON=false ANFECA_ALMACEN_PRIVADO="$T/vacio" php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $t=app(App\Services\Anfeca\Tramites::class); echo json_encode([$t->tieneEvento('$PV',"FA"),$t->tieneEvento('$PV',"DP"),$t->tieneEvento('$PV',"CA")]);')
ok OP-21 $([ "$L" = "[true,true,true]" ] && echo 0 || echo 1) "Con la versión anterior (sin etapas JSON ni almacén) las etapas se reconocen por los eventos exportados: $L"
$P -c "DROP DATABASE IF EXISTS $BN" -d postgres; unset DB_DATABASE
printf '\nRESUMEN H20-OPERACION: %d verificaciones, %d fallas\n' "$N" "$F"; echo "(temporal: $T)"; [ $F -eq 0 ]
