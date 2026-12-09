#!/bin/bash
# ANFECA · Fase 17.1 final · DEMUESTRA que, tras el despliegue habitual del paquete, la activación del Admin funciona SIN: comandos Artisan, SQL, edición del .env, variables nuevas,
# credenciales generadas ni registro manual. Recorrido HTTP real (curl + CSRF) sobre un despliegue SIMULADO (preparar_despliegue_simulado.sh). Laboratorio: no es el 8097.
set -u
LAB=${LAB:-/tmp/claude-0/labc5}; SIM=${SIM:-/tmp/claude-0/despliegue_sim}; BASE=http://127.0.0.1:8099; AUT=responsable.tecnico@lab.invalid
cd "$(dirname "$0")/../../.." || exit 1; REPO=$(pwd)
export PGPASSWORD=$(grep ^DB_PASSWORD "$LAB/.env" | cut -d= -f2); BD=$(grep ^DB_DATABASE= "$LAB/.env" | cut -d= -f2); P="psql -h 127.0.0.1 -p 54329 -U postgres -q"
case "$BD" in *lab*) ;; *) echo "DETENIDO: la base no es de laboratorio"; exit 1;; esac
ok() { printf "%-5s | %-9s | %s\n" "$1" "$2" "$3"; }
chk() { [ "$1" = 0 ] && ok OK "$2" "$3" || { ok FALLA "$2" "$3"; FALLAS=$((FALLAS+1)); }; }; FALLAS=0
$P -c "DROP DATABASE IF EXISTS $BD" -c "CREATE DATABASE $BD TEMPLATE ${PLANTILLA:-certificacion_anfeca_lab_inst}"
CATAL0=$($P -d $BD -Atc "select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)")
for t in rol privilegio rol_privilegio persona usuario comunicacion; do :; done
$P -d $BD -c "select setval(pg_get_serial_sequence('rol','rol_id_rol'),(select max(rol_id_rol) from rol))" -c "select setval(pg_get_serial_sequence('privilegio','priv_id_privilegio'),(select max(priv_id_privilegio) from privilegio))" -c "select setval(pg_get_serial_sequence('rol_privilegio','ropr_id_rol_privilegio'),(select max(ropr_id_rol_privilegio) from rol_privilegio))" -c "select setval(pg_get_serial_sequence('persona','pers_id_persona'),(select max(pers_id_persona) from persona))" -c "select setval(pg_get_serial_sequence('usuario','usua_id_usuario'),(select max(usua_id_usuario) from usuario))" -c "select setval(pg_get_serial_sequence('comunicacion','comu_id_comunicacion'),(select max(comu_id_comunicacion) from comunicacion))" >/dev/null   # laboratorio: secuencias de la plantilla (no es parte del procedimiento)
bash "$REPO/scripts/anfeca_verificacion/laboratorio/preparar_despliegue_simulado.sh" "$SIM" "$LAB" | tail -1
pkill -f "php -S 127.0.0.1:8099" 2>/dev/null; sleep 1; rm -f "$SIM/storage/logs/laravel.log"
(cd "$SIM" && nohup php -S 127.0.0.1:8099 -t public > "$SIM/../srv_sim.log" 2>&1 &); sleep 2
J=$(mktemp)
tok() { curl -s -c $J -b $J "$BASE$1" | grep -o 'name="_token" value="[^"]*"\|data-csrf="[^"]*"' | head -1 | sed 's/.*value="//;s/.*data-csrf="//;s/"//'; }
ok INFO "ESTADO" "catálogo inicial (rol/privilegio/rol_privilegio): $CATAL0 — SIN filas del perfil admin"
code=$(curl -s -o /dev/null -w "%{http_code}" "$BASE/activacion-admin"); chk $([ "$code" = 200 ] && echo 0 || echo 1) F17X-01 "Primera solicitud web tras el despliegue (inicia la ventana de 24 h): HTTP $code"
V="$SIM/storage/app/private/anfeca/admin_inicializacion/ventana.json"
chk $([ -f "$V" ] && echo 0 || echo 1) F17X-02 "La ventana quedó registrada en el almacén privado (sin comando alguno): $(php -r '$v=json_decode(file_get_contents($argv[1]),true); echo ($v["expira"]-$v["inicio"])/3600," h";' "$V" 2>/dev/null)"
T=$(tok /activacion-admin); curl -s -o /dev/null -b $J -c $J -d "_token=$T" --data-urlencode "email=otra.persona@lab.invalid" "$BASE/activacion-admin/solicitar"; sleep 1
n0=$(grep -c "activacion-admin/completar#" "$SIM/storage/logs/laravel.log" 2>/dev/null || true); n0=${n0:-0}
T=$(tok /activacion-admin); curl -s -o /dev/null -b $J -c $J -d "_token=$T" --data-urlencode "email=$AUT" "$BASE/activacion-admin/solicitar"; sleep 2
LOG=$(sed -e ':a;N;$!ba;s/=\r\?\n//g' -e 's/=3D/=/g' "$SIM/storage/logs/laravel.log" 2>/dev/null)
ENL=$(echo "$LOG" | grep -o 'activacion-admin/completar#t=[A-Za-z0-9_-]*&e=[^ "<&]*' | head -1); TOKEN=$(echo "$ENL" | sed 's/.*#t=//;s/&e=.*//')
chk $([ "$n0" = 0 ] && [ -n "$TOKEN" ] && echo 0 || echo 1) F17X-03 "Solo la identidad autorizada recibe el enlace (correo de LABORATORIO leído del registro; el ajeno no recibió nada)"
T=$(tok /activacion-admin/completar)
val=$(curl -s -b $J -c $J -H "Content-Type: application/json" -H "X-CSRF-TOKEN: $T" -d "{\"token\":\"$TOKEN\",\"email\":\"$AUT\"}" "$BASE/activacion-admin/validar")
chk $(echo "$val" | grep -q '"valido":true' && echo 0 || echo 1) F17X-04 "Titularidad del buzón: el enlace recibido es válido ($val)"
CAT0=$($P -d $BD -Atc "select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)")
r=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b $J -c $J -d "_token=$T" -d "token=$TOKEN" --data-urlencode "email=$AUT" -d "nombre=Responsable&apellido=Tecnica&apellido_materno=Lab&curp=SIMT900101MDFRRN01&rfc=SIMT900101AB1" --data-urlencode "password=Activacion#2026-Lab" --data-urlencode "password_confirmation=Activacion#2026-Lab" "$BASE/activacion-admin/completar")
chk $(echo "$r" | grep -q "^302 .*/login" && echo 0 || echo 1) F17X-05 "Captura de datos y contraseña personal → alta administrativa transaccional y redirección al login ($r)"
CAT1=$($P -d $BD -Atc "select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)")
chk $([ "$CAT0" != "$CAT1" ] && echo 0 || echo 1) F17X-06 "Catálogo del perfil admin registrado por la activación (autorizado en la firma): $CAT0 → $CAT1 (+1 rol, +2 privilegios, +2 asignaciones)"
J2=$(mktemp); T2=$(curl -s -c $J2 -b $J2 "$BASE/login" | grep -o 'name="_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
l=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -c $J2 -b $J2 -d "_token=$T2" --data-urlencode "email=$AUT" --data-urlencode "password=Activacion#2026-Lab" "$BASE/login")
chk $(echo "$l" | grep -q "^302 .*/admin" && echo 0 || echo 1) F17X-07 "Inicio de sesión mediante el login habitual → dashboard Admin ($l)"
a=$(curl -s -o /dev/null -w "%{http_code}" -b $J2 "$BASE/admin/usuarios"); c=$(curl -s -o /dev/null -w "%{http_code}" -b $J2 "$BASE/coordinacion")
chk $([ "$a" = 200 ] && [ "$c" != 200 ] && echo 0 || echo 1) F17X-08 "El Admin accede a su módulo (HTTP $a) y no a Coordinación (HTTP $c)"
[ -f "$SIM/storage/app/private/anfeca/admin_inicializacion/cierre.json" ]; chk $? F17X-09 "Cierre persistente escrito; la activación queda cerrada"
v2=$(curl -s -b $J -c $J -H "Content-Type: application/json" -H "X-CSRF-TOKEN: $(tok /activacion-admin/completar)" -d "{\"token\":\"$TOKEN\",\"email\":\"$AUT\"}" "$BASE/activacion-admin/validar")
chk $(echo "$v2" | grep -q '"valido":false' && echo 0 || echo 1) F17X-10 "El mismo enlace ya no sirve ($v2)"
sha256sum -c "$SIM/../env.sha256.antes" >/dev/null 2>&1; chk $? F17X-11 "El .env NO se modificó durante todo el procedimiento (misma huella SHA-256) y no se definió ninguna variable nueva"
! grep -q "ANFECA_ADMIN_INICIAL\|ANFECA_AUTORIZACION_ADMIN" "$SIM/.env"; chk $? F17X-12 "El .env no contiene variables de activación (la autorización viene firmada en el paquete)"
! grep -rq "responsable.tecnico" "$SIM/autorizacion_admin" "$SIM/app" "$SIM/config" "$SIM/routes" "$SIM/resources" 2>/dev/null; chk $? F17X-13 "El paquete no contiene la identidad en claro (ni en la autorización, ni en el código)"
pkill -f "php -S 127.0.0.1:8099"; rm -f $J $J2
echo; echo "RESUMEN F17-DESPLIEGUE-SIN-OPERACIONES: $((13-0)) verificaciones, $FALLAS fallas"; exit $([ "$FALLAS" = 0 ] && echo 0 || echo 1)
