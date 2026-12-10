#!/bin/bash
# ANFECA · Fase 18.1 · ACTUALIZACIÓN REAL 1.0.9 → 1.1.0 en el laboratorio (no es producción ni 8097). Uso: pruebas_f181_actualizacion.sh <certificacion_anfeca-1.1.0.tar.gz>
# Reproduce: 1.0.9 instalada con activación FALLIDA (alta revertida + JSON huérfano) → vencen liga y autorización → autorización renovada incorporada al TAR 1.1.0 → actualización conservando
# PostgreSQL, .env/APP_KEY y almacenamiento (storage persistente compartido) → nueva liga por navegador → alta → login → Reportes/Evaluaciones → reinicio → verificación.
set -u
TAR=${1:?TAR 1.1.0}; REPO=$(cd "$(dirname "$0")/../../.." && pwd); LAB=${LAB:-/tmp/claude-0/labc5}; U=${U:-/tmp/claude-0/up}; PORT=8099
export PGPASSWORD=$(grep ^DB_PASSWORD "$LAB/.env" | cut -d= -f2); BD=$(grep ^DB_DATABASE= "$LAB/.env" | cut -d= -f2); case "$BD" in *lab*) ;; *) echo DETENIDO; exit 1;; esac
P="psql -h 127.0.0.1 -p 54329 -U postgres -q"; CORREO=responsable.tecnico@lab.invalid
pkill -f "php -S 127.0.0.1:$PORT"; sleep 1
$P -c "DROP DATABASE IF EXISTS $BD" -c "CREATE DATABASE $BD TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst4p}" || exit 1
rm -rf "$U/persist" "$U/v110" "$U/llaves" "$U/tar_institucional.tar.gz"; rm -rf "$U/v109/storage"; mkdir -p "$U/persist/storage"/{app,framework/{cache,sessions,views},logs} "$U/llaves"
# --- 1.0.9 instalada (código = commit institucional 6f12a35) con storage PERSISTENTE y el .env existente
rm -rf "$U/v109/vendor"; cp -al "$LAB/vendor" "$U/v109/vendor"   # vendor PROPIO por release: el autoloader de Composer resuelve App\\ desde su ubicación real (un symlink mezclaría 1.0.9 y 1.1.0)
ln -sfn "$U/persist/storage" "$U/v109/storage"; mkdir -p "$U/v109/bootstrap/cache"
sed "s#^APP_URL=.*#APP_URL=http://127.0.0.1:$PORT#; s#^MAIL_MAILER=.*#MAIL_MAILER=log#" "$LAB/.env" > "$U/persist/.env"; grep -q '^MAIL_MAILER=' "$U/persist/.env" || echo MAIL_MAILER=log >> "$U/persist/.env"
cp "$U/persist/.env" "$U/v109/.env"; sha256sum "$U/persist/.env" | cut -d' ' -f1 > "$U/env.sha256"; grep ^APP_KEY "$U/persist/.env" | sha256sum | cut -d' ' -f1 > "$U/appkey.sha256"
php "$REPO/scripts/operacion/autorizacion_admin/emitir_autorizacion.php" claves --privada="$U/llaves/privada.pem" --publica="$U/llaves/llave_publica_admin.pem" >/dev/null
cp "$U/llaves/llave_publica_admin.pem" "$U/v109/config/institucional/llave_publica_admin.pem"
printf '%s\n' "$CORREO" | php "$REPO/scripts/operacion/autorizacion_admin/emitir_autorizacion.php" firmar --privada="$U/llaves/privada.pem" --salida="$U/v109/autorizacion_admin" --id=prod-original-0001 --ambiente=pruebas-lab --puertos=$PORT --facultades=tecnico,usuarios >/dev/null 2>&1
# expedientes ficticios (documentos) del laboratorio en el almacenamiento PERSISTENTE (sin marcas de activación ni vínculos de otras pruebas)
cp -a "$LAB/storage/app/." "$U/persist/storage/app/"; rm -rf "$U/persist/storage/app/private/anfeca/admin_inicializacion" "$U/persist/storage/app/private/anfeca/admin_tecnico" "$U/persist/storage/app/private/anfeca/evaluaciones" "$U/persist/storage/app/private/anfeca/admin_auditoria" 2>/dev/null
# datos previos: evaluación HISTÓRICA, expediente y un acuse centinela (se comprueba su conservación)
$P -d "$BD" -c "insert into evaluacion(eval_id_solicitud,eval_puntuacion,eval_fecha_evaluacion,eval_hora_evaluacion) select min(soli_id_solicitud),2100,'2026-01-10','10:00:00' from solicitud where soli_id_solicitud in (select esso_id_solicitud from estado_solicitud where esso_siglas='EN')"
mkdir -p "$U/persist/storage/app/private/anfeca/acuses"; echo '{"centinela":true}' > "$U/persist/storage/app/private/anfeca/acuses/centinela.json"
# el 1.0.9 de producción exige la asignación admin_tecnico: se reproduce el escenario SIN ella (la causa que el laboratorio comprobó)
FILA=$($P -d "$BD" -Atc "select rp.ropr_id_rol||','||rp.ropr_id_privilegio from rol_privilegio rp join rol r on r.rol_id_rol=rp.ropr_id_rol join privilegio p on p.priv_id_privilegio=rp.ropr_id_privilegio where r.rol_nombre='admin' and p.priv_nombre='admin_tecnico'")
$P -d "$BD" -c "delete from rol_privilegio where ropr_id_rol=${FILA%,*} and ropr_id_privilegio=${FILA#*,}"
echo "### 1) Intento de activación con 1.0.9 SIN la asignación admin_tecnico"; (cd "$U/v109" && APP_ENV=testing php "$REPO/scripts/anfeca_verificacion/laboratorio/up_109_prep.php" "$CORREO") | tee "$U/paso1.txt"
# el administrador institucional asigna el privilegio; después vencen la liga (30 min) y la autorización (24 h): el laboratorio solo puede SIMULAR el paso del tiempo desplazando las marcas
$P -d "$BD" -c "insert into rol_privilegio(ropr_id_rol,ropr_id_privilegio) values (${FILA%,*},${FILA#*,})" 2>/dev/null || $P -d "$BD" -c "insert into rol_privilegio values (${FILA%,*},${FILA#*,})"
ALM="$U/persist/storage/app/private/anfeca"; python3 - "$ALM" <<'PY'
import json,sys,glob,datetime
a=sys.argv[1]; d=90000
v=json.load(open(a+'/admin_inicializacion/ventana.json')); v['inicio']-=d; v['expira']-=d; json.dump(v,open(a+'/admin_inicializacion/ventana.json','w'))
e=json.load(open(a+'/admin_inicializacion/enlace.json')); e['expira']-=d; json.dump(e,open(a+'/admin_inicializacion/enlace.json','w'))
for f in glob.glob(a+'/admin_tecnico/cuenta_*.json'):
    r=json.load(open(f)); t=datetime.datetime.fromisoformat(r['vinculado'])-datetime.timedelta(seconds=d); r['vinculado']=t.isoformat(); json.dump(r,open(f,'w'))
PY
echo "### 2) Autorización original vencida; se firma la recuperación acotada y se incorpora al TAR 1.1.0"
mapfile -t VINCULOS < <(find "$ALM/admin_tecnico" -maxdepth 1 -name 'cuenta_*.json' -type f)
test "${#VINCULOS[@]}" -eq 1
printf '%s\n' "$CORREO" | php "$REPO/scripts/operacion/autorizacion_admin/emitir_autorizacion.php" firmar --privada="$U/llaves/privada.pem" --salida="$U/llaves/renovada" --id=prod-renovada-0002 --ambiente=pruebas-lab --puertos=$PORT --facultades=tecnico,usuarios --recuperar-vinculo="${VINCULOS[0]}" --recuperar-origen="http://127.0.0.1:$PORT" --recuperar-hasta="$(date -u -d '+12 hours' +%FT%TZ)" >/dev/null 2>&1
bash "$REPO/scripts/operacion/paquete/incorporar_en_paquete.sh" "$TAR" --llave="$U/llaves/llave_publica_admin.pem" --autorizacion="$U/llaves/renovada/autorizacion.json" --salida="$U/tar_institucional.tar.gz" | tail -1
echo "### 3) Actualización: se extrae el TAR en un release NUEVO; .env, APP_KEY, PostgreSQL y storage se CONSERVAN (no se tocan)"
mkdir -p "$U/v110" && tar -xzpf "$U/tar_institucional.tar.gz" -C "$U/v110" && cp -al "$LAB/vendor" "$U/v110/vendor" && rm -rf "$U/v110/storage" && ln -sfn "$U/persist/storage" "$U/v110/storage" && cp "$U/persist/.env" "$U/v110/.env" && mkdir -p "$U/v110/bootstrap/cache"
ls "$U/v110" | tr '\n' ' '; echo; test ! -e "$U/v110/autorizacion_admin/autorizacion.json" && test ! -e "$U/v110/config/institucional" && echo "sin directorios adicionales: OK"
CAT0=$($P -d "$BD" -Atc "select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)||'/'||(select count(*) from evaluacion)||'/'||(select count(*) from solicitud)")
(cd "$U/v110" && nohup php -S 127.0.0.1:$PORT -t public > "$U/srv.log" 2>&1 &); sleep 2
cp "$REPO/scripts/anfeca_verificacion/laboratorio/pruebas_f181_actualizacion.js" /tmp/claude-0/f17/up.cjs
export REPO LAB; cd /tmp/claude-0/f17 && CAT0=$CAT0 FASE=1 U=$U NODE_PATH=$(dirname $(find / -type d -name playwright -path "*node_modules/playwright" 2>/dev/null | head -1)) node up.cjs 2>&1 | cut -c1-300; RC=${PIPESTATUS[0]}
echo "### 4) REINICIO del ambiente (servidor web) y verificación posterior"
pkill -f "php -S 127.0.0.1:$PORT"; sleep 1; (cd "$U/v110" && nohup php -S 127.0.0.1:$PORT -t public > "$U/srv2.log" 2>&1 &); sleep 2
CAT0=$CAT0 FASE=2 U=$U NODE_PATH=$(dirname $(find / -type d -name playwright -path "*node_modules/playwright" 2>/dev/null | head -1)) node up.cjs 2>&1 | cut -c1-300; RC2=${PIPESTATUS[0]}
pkill -f "php -S 127.0.0.1:$PORT"; exit $((RC||RC2))
