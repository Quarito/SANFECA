#!/bin/bash
# ANFECA 1.1.1 · Escenario C en NAVEGADOR REAL sobre el TAR EMPAQUETADO (rc1-qa + autorización SINTÉTICA incorporada con el empaquetador institucional).
# Laboratorio aislado: raíz/llaves/identidades sintéticas, BD de laboratorio, servidor php -S local. NO es `despliega-app` ni toca producción/8097.
# uso: pruebas_f111_navegador.sh <TAR_rc1_qa> <directorio_laboratorio_con_vendor> <salida_evidencias>
set -euo pipefail
TAR="$(realpath "$1")"; LAB="$(realpath "$2")"; EVID="$3"; mkdir -p "$EVID"; EVID="$(realpath "$EVID")"
REPO="$(cd "$(dirname "$0")/../../.." && pwd)"
W="$(mktemp -d)"; PSQL=(psql -h 127.0.0.1 -p 54329 -U postgres -q -t -A)
DB=certificacion_anfeca_lab_c5; PLANT="${PLANTILLA:-certificacion_anfeca_lab_inst4p}"
bash /tmp/claude-0/pgup.sh >/dev/null
"${PSQL[@]}" -c "DROP DATABASE IF EXISTS $DB" -c "CREATE DATABASE $DB TEMPLATE $PLANT"
# Cuenta administrativa EXISTENTE creada «a mano» (hash de otra contraseña) y persona con correo registrado
H=$(php -r 'echo password_hash("Otra-persona#2026-xx", PASSWORD_BCRYPT);')
RID=$("${PSQL[@]}" -d $DB -c "select rol_id_rol from rol where rol_nombre='admin'")
TC=$("${PSQL[@]}" -d $DB -c "select tipo_id from (select 1 as tipo_id) x" 2>/dev/null || true)
PID=$("${PSQL[@]}" -d $DB -c "insert into persona(pers_nombre,pers_apellido_paterno,pers_curp,pers_rfc,pers_activo) values('Tec','Navegador','NAVT900101HDFRRN01','NAVT900101AB1',true) returning pers_id_persona" | head -1)
UID_=$("${PSQL[@]}" -d $DB -c "insert into usuario(usua_id_persona,usua_id_rol,usua_nombre,usua_contrasenia,usua_estatus) values($PID,$RID,'resp.nav','$H','ACTIVO') returning usua_id_usuario" | head -1)
TCOM=$(cd "$LAB" && php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Services\Anfeca\Catalogo::tipoComunicacion("CORREO");')
"${PSQL[@]}" -d $DB -c "insert into comunicacion(comu_id_persona,comu_id_tipo_comunicacion,comu_valor,comu_visible) values($PID,$TCOM,'resp.nav@lab.invalid',true)" >/dev/null
echo "cuenta existente: usuario=$UID_ persona=$PID" | tee "$EVID/preparacion.txt"
# Emisión SINTÉTICA fuera de línea (origen = el servidor de laboratorio)
cd "$W"; openssl genrsa -out raiz.pem 2048 2>/dev/null; openssl rsa -in raiz.pem -pubout -out pub.pem 2>/dev/null
cat > in.json <<EOF
{"usuario_id":$UID_,"persona_id":$PID,"identificador":"resp.nav","correo":"resp.nav@lab.invalid","facultades":["tecnico","usuarios"],"horas":72,"origen_lab":{"hosts":["127.0.0.1"],"puertos":[8099]}}
EOF
php "$REPO/scripts/operacion/seguridad/emitir_recuperacion_cuenta.php" recuperacion-sintetica in.json raiz.pem rec.json </dev/null | tee -a "$EVID/preparacion.txt"
# Incorporación con el empaquetador institucional (el TAR de origen NO trae autorizaciones)
bash "$REPO/scripts/operacion/paquete/incorporar_en_paquete.sh" "$TAR" --llave=pub.pem --recuperacion=rec.json --requiere-recuperacion --salida="$W/paquete.tar.gz" | tee -a "$EVID/preparacion.txt"
# Release de laboratorio: código del TAR + vendor/.env/storage del laboratorio (no vienen en el TAR)
REL="$W/release"; mkdir -p "$REL"; tar -xzf "$W/paquete.tar.gz" -C "$REL"
cp -al "$LAB/vendor" "$REL/vendor"; cp "$LAB/.env" "$REL/.env"; mkdir -p "$REL/storage/framework/"{sessions,views,cache/data} "$REL/storage/logs" "$REL/storage/app/private-lab" "$REL/bootstrap/cache"
sed -i 's#^ANFECA_ALMACEN_PRIVADO=.*##' "$REL/.env"; echo "ANFECA_ALMACEN_PRIVADO=$REL/storage/app/private-lab" >> "$REL/.env"
cd "$REL"; php artisan config:clear >/dev/null 2>&1 || true
cat > "$W/router.php" <<'PHPR'
<?php
$u = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($u !== '/' && is_file(__DIR__.'/public'.$u)) { return false; }
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/public/index.php'; chdir(__DIR__.'/public'); require __DIR__.'/public/index.php';
PHPR
cp "$W/router.php" "$REL/router.php"
( php -S 127.0.0.1:8099 -t public router.php >"$W/server.log" 2>&1 & echo $! >"$W/server.pid" )
sleep 2
trap 'kill $(cat "$W/server.pid") 2>/dev/null || true' EXIT
export REL EVID NODE_PATH="${NODE_PATH_PW:-/opt/node-tools/node_modules}:$LAB/node_modules"
node "$REPO/scripts/anfeca_verificacion/laboratorio/pruebas_f111_navegador.cjs" 2>&1 | tee "$EVID/navegador_f111.txt"
RES=${PIPESTATUS[0]}
echo "hash_en_bd: $("${PSQL[@]}" -d $DB -c "select left(usua_contrasenia,4) from usuario where usua_id_usuario=$UID_")" | tee -a "$EVID/navegador_f111.txt"
exit $RES
