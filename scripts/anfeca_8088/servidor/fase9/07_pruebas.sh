#!/bin/bash
# BLOQUE 7 · PRUEBAS POSTERIORES.
#  A) Verificaciones NO destructivas sobre el 8088 real (lectura, HTTP de consulta, SELinux, rendimiento SEPOMEX).
#  B) Batería de 81 verificaciones contra una COPIA de prueba ($PRUEBAS, php -S en 127.0.0.1:8189) y una BASE DE PRUEBA
#     NUEVA ($BD_PRUEBAS) en el clúster del 8088, solo con datos ficticios. Nunca usa la base institucional.
# Uso: RESPALDO=/var/backups/anfeca8088/fase9_<fecha> sudo -E bash 07_pruebas.sh        (PARTE=A o PARTE=B para una sola)
# Requisitos de B: python3 con «requests» y Node con Playwright 1.63 + Chromium (ver OPERACION_8088_FASE9.md, §B).
source "$(dirname "$0")/comun.inc.sh"
pedir_clave
PARTE="${PARTE:-AB}"

if [[ "$PARTE" == *A* ]]; then
    paso "A1 · Versión desplegada y estructura"
    cat "$APP/storage/app/version_desplegada.txt" 2>/dev/null; DIR_APP="$APP" verificar_esquema artisan || echo "FALLIDA estructura"
    leer "select count(*) from information_schema.tables where table_schema not in ('pg_catalog','information_schema')"
    paso "A2 · Respuestas HTTP de la aplicación real (solo consulta)"
    for ruta in /login /registro/datos-personales /recuperar /sesion-finalizada /sesion/estado /catalogos/codigo-postal/04510 /.env /storage/../.env; do
        curl -s -o /dev/null -w "%{http_code}  $ruta\n" -H 'Accept: application/json' "http://127.0.0.1:8088$ruta"
    done
    paso "A3 · Compilación Vite servida"
    M=$(python3 -c "import json;print(next(iter(json.load(open('$APP/public/build/manifest.json')).values()))['file'])"); curl -s -o /dev/null -w "%{http_code}  /build/$M\n" "http://127.0.0.1:8088/build/$M"
    paso "A4 · SELinux y permisos"
    getenforce; ls -ldZ "$APP/storage" "$APP/storage/framework/sessions" "$APP/bootstrap/cache" "$APP/public/build"
    ausearch -m avc -ts recent 2>/dev/null | grep -iE 'httpd|php' | tail -5 || echo "Sin denegaciones AVC recientes"
    sudo -u "$USUARIO_WEB" test -w "$APP/storage/framework/sessions" && echo "Apache escribe sesiones: sí"
    paso "A5 · Rendimiento de la consulta por código postal (servidor real)"
    for cp in 01000 04510 06600 20000 44130 64000 72000 97000 99999; do
        curl -s -o /dev/null -w "$cp  %{http_code}  %{time_total}s\n" -H 'Accept: application/json' "http://127.0.0.1:8088/catalogos/codigo-postal/$cp"
    done | tee "$SALIDA/rendimiento_cp.txt"
    leer "explain (analyze, buffers) select c.colo_id_colonia from colonia c join alcaldia_municipio a on a.almu_id_alcaldia = c.colo_id_alcaldia
          join entidad_federativa e on e.enfe_id_entidad_federativa = a.almu_id_entidad_federativa where c.colo_codigo_postal = '44130'" | tail -3
    paso "A6 · Catálogo sin pendientes y conservación de expedientes"
    artisan_prep anfeca:sepomex "$SEPOMEX" | grep -E 'nuev|totales'
    if [ -n "${RESPALDO:-}" ]; then
        while IFS='|' read -r t n; do
            case "$t" in entidad_federativa|alcaldia_municipio|colonia) continue;; esac
            a=$(leer "select count(*) from public.$t"); [ "$a" -ge "$n" ] && echo "ok  $t $n → $a" || echo "FALLIDA $t $n → $a"
        done < "$RESPALDO/conteos.txt"
        find "$APP/storage/app/private" -type f -exec sha256sum {} + 2>/dev/null | sort -k2 > "$SALIDA/huellas_actuales.txt"
        comm -23 "$RESPALDO/huellas_expedientes.txt" "$SALIDA/huellas_actuales.txt" | tee "$SALIDA/expedientes_alterados.txt" | head
        [ -s "$SALIDA/expedientes_alterados.txt" ] && echo "FALLIDA: archivos de expedientes alterados o ausentes" || echo "ok  archivos de expedientes intactos"
    fi
fi

if [[ "$PARTE" == *B* ]]; then
    paso "B0 · Requisitos"
    python3 -c "import requests" || alto "Falta python3-requests (dnf install python3-requests) para la parte B."
    NODE_PATH="${NODE_PATH:-$HOME/anfeca_herramientas/node_modules}"; export NODE_PATH
    node -e "require('playwright')" 2>/dev/null || alto "Falta Playwright en $NODE_PATH (ver OPERACION_8088_FASE9.md §B)."
    paso "B1 · Base de prueba NUEVA $BD_PRUEBAS en el clúster del 8088"
    [ "$(leer "select count(*) from pg_database where datname = '$BD_PRUEBAS'" "$ROL_APP" postgres)" = 0 ] \
        || alto "$BD_PRUEBAS ya existe: use otro nombre (BD_PRUEBAS=…); no se reutiliza ni se borra."
    admin_psql -v ON_ERROR_STOP=1 -c "create database $BD_PRUEBAS owner $ROL_APP" || alto "No se creó $BD_PRUEBAS."
    # Estructura REAL de 8088 (pg_dump 18.6) y sus catálogos exportados: referencia estructural vigente.
    for f in esquema catalogos; do
        "$PG_BIN/psql" -X -U "$ROL_APP" -d "$BD_PRUEBAS" -v ON_ERROR_STOP=1 -q -f "$PREPARACION/database/modelo_actual_8088/$f.sql" > /dev/null || alto "No se restauró $f.sql."
    done
    paso "B2 · Copia de prueba $PRUEBAS (servida solo en 127.0.0.1:8189)"
    [ -e "$PRUEBAS" ] && alto "$PRUEBAS ya existe."
    rsync -a --exclude .git --exclude node_modules --exclude storage "$PREPARACION/" "$PRUEBAS/"
    mkdir -p "$PRUEBAS/storage/framework/"{cache/data,sessions,views} "$PRUEBAS/storage/logs" "$PRUEBAS/storage/app/private/catalogos"
    sed -e "s/^APP_ENV=.*/APP_ENV=${APP_ENV_PRUEBAS:-production}/" -e "s/^APP_DEBUG=.*/APP_DEBUG=false/" -e "s#^APP_URL=.*#APP_URL=http://127.0.0.1:8189#" \
        -e "s/^DB_DATABASE=.*/DB_DATABASE=$BD_PRUEBAS/" -e "s/^LOG_CHANNEL=.*/LOG_CHANNEL=single/" -e "s/^MAIL_MAILER=.*/MAIL_MAILER=log/" -e "/^MAIL_LOG_CHANNEL=/d" \
        -e "/^ANFECA_CATALOGO_.*_RUTA=/d" -e "/^ANFECA_CATALOGO_.*_SHA256=/d" "$PREPARACION/.env" > "$PRUEBAS/.env"; echo "MAIL_LOG_CHANNEL=correo_pruebas" >> "$PRUEBAS/.env"; chmod 600 "$PRUEBAS/.env"
    grep -q "^DB_DATABASE=$BD_PRUEBAS$" "$PRUEBAS/.env" || alto "La copia de prueba no apunta a $BD_PRUEBAS."
    (cd "$PRUEBAS" && "$PHP" artisan key:generate --force -q && "$PHP" artisan config:clear -q)
    paso "B3 · Datos de prueba: SEPOMEX, catálogos, datos ficticios y coordinación ficticia"
    (cd "$PRUEBAS" && "$PHP" -d memory_limit=1024M artisan anfeca:sepomex "$SEPOMEX" --aplicar --base="$BD_PRUEBAS" --sha256="$SEPOMEX_SHA256" | grep -E 'nuev|segundos|memoria' \
        && "$PHP" artisan anfeca:catalogos --convocatoria-anio="${ANIO_CONVOCATORIA:-2027}" && APP_ENV=testing "$PHP" artisan anfeca:laboratorio) || alto "Preparación de datos de prueba fallida."
    # (anfeca:laboratorio solo siembra datos ficticios fuera de production; la copia SERVIDA a las pruebas sigue en production)
    "$PG_BIN/psql" -X -U "$ROL_APP" -d "$BD_PRUEBAS" -v ON_ERROR_STOP=1 -q \
        -f "$PRUEBAS/scripts/anfeca_8088/pruebas/personal_obs_033.sql" || alto "No se cargó el personal académico de prueba."
    # Programas académicos SINTÉTICOS en ESTUDIO_PROFESIONAL (la fuente única; sin JSON ANUIES), solo en la base de prueba.
    "$PG_BIN/psql" -X -U "$ROL_APP" -d "$BD_PRUEBAS" -v ON_ERROR_STOP=1 -q -f "$PRUEBAS/scripts/anfeca_8088/pruebas/estudios_sinteticos.sql" || alto "No se cargaron los programas sintéticos."
    # Convocatorias como en 8090: ANFECA usa las convocatorias 1, 2 y 3 con CONV_ANIO 2027 (Catalogo::convocatoria). Solo base de prueba.
    "$PG_BIN/psql" -X -U "$ROL_APP" -d "$BD_PRUEBAS" -v ON_ERROR_STOP=1 -q \
        -c "UPDATE convocatoria SET conv_anio = ${ANIO_CONVOCATORIA:-2027} WHERE conv_id_convocatoria IN (1, 2, 3) AND conv_anio IS NULL" \
        -c "UPDATE convocatoria SET conv_fecha_inicio_registro = (now() at time zone 'America/Mexico_City')::date - 30, conv_fecha_fin_registro = (now() at time zone 'America/Mexico_City')::date + 60 WHERE conv_id_convocatoria IN (1, 2, 3)" \
        || alto "No se fijaron el año y el periodo de registro de las convocatorias de prueba."
    # OBS-027: el periodo de registro de las convocatorias FICTICIAS cubre la fecha de la prueba (solo base de prueba).
    CRED="$SALIDA/credenciales_ficticias.txt"; install -m 600 /dev/null "$CRED"
    for c in "coord.nacional@example.test coordinador_nacional - FICN800101HDFCRD01" "coord.zona7@example.test coordinador_zona 7 FICZ800101HDFCRD07" \
             "coord.zona6@example.test coordinador_zona 6 FICZ800101HDFCRD06"; do
        set -- $c; Z=""; [ "$3" != "-" ] && Z="--zona=$3"
        (cd "$PRUEBAS" && "$PHP" artisan anfeca:coordinador-alta "$1" "$2" $Z --nombre="Coordinación Ficticia" --apellido=Prueba --curp="$4" --rfc="${4:0:10}AB1" --credenciales="$CRED" >/dev/null)
    done
    paso "B4 · Servidor de la copia de prueba y batería"
    pushd "$PRUEBAS/public" >/dev/null    # server.php de Laravel toma getcwd() como carpeta pública
    PHP_CLI_SERVER_WORKERS=4 nohup "$PHP" -S 127.0.0.1:8189 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php > "$SALIDA/php_s.log" 2>&1 &
    echo $! > "$SALIDA/php_s.pid"; popd >/dev/null
    sleep 2
    COPIA="$PRUEBAS" URL=http://127.0.0.1:8189 PHP="$PHP" PSQL="$PG_BIN/psql" PGDATABASE="$BD_PRUEBAS" PGUSER="$ROL_APP" CREDENCIALES="$CRED" \
        REGISTRO_SERVIDOR="$SALIDA/php_s.log" SALIDA="$SALIDA/bateria" \
        bash "$PRUEBAS/scripts/anfeca_8088/pruebas/ejecutar_bateria.sh"
    pkill -P "$(cat "$SALIDA/php_s.pid")" 2>/dev/null; kill "$(cat "$SALIDA/php_s.pid")" 2>/dev/null
    echo "La copia $PRUEBAS y la base $BD_PRUEBAS se conservan como evidencia; retirarlas requiere autorización."
fi
echo; echo "Resultados en $SALIDA"
