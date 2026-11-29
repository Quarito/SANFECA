#!/bin/bash
# =====================================================================================================================
# ANFECA · MODALIDAD 2 · INSTALACIÓN COMPLETA SIN INTERNET EN UN SERVIDOR NUEVO (pruebas institucionales o producción).
#   sudo CONF=/root/anfeca_pruebas.conf REFERENCIA=/ruta/referencia_<fecha> bash scripts/03_instalar_nuevo.sh             simula
#   sudo CONF=/root/anfeca_pruebas.conf REFERENCIA=/ruta/referencia_<fecha> bash scripts/03_instalar_nuevo.sh --ejecutar
# Pasos: base nueva con propietario sin login y rol operativo de mínimo privilegio (como 8090) → restauración de la
# referencia (estructura física + catálogos institucionales; sin datos personales) → verificación 37/185/37/37/37/97 y
# huellas de los catálogos, incluido el SEPOMEX de la referencia → código del bundle + vendor/ + public/build del paquete →
# .env propio (APP_KEY nueva) → permisos/SELinux → PHP-FPM y VirtualHost propios → comprobaciones.
# No toca otras bases, roles, sitios ni servicios; se detiene si algo ya existe. No ejecuta migraciones, seeders ni
# anfeca:catalogos. Cada recurso creado se anota para 05_revertir_instalacion.sh. El histórico se carga después
# con 06_historico.sh (procedimiento protegido OBS-016).
# =====================================================================================================================
set -euo pipefail
D="$(cd "$(dirname "$0")" && pwd)"; RAIZ="$(dirname "$D")"
source "$D/comun.inc.sh"
EJECUTAR=0; [ "${1:-}" = --ejecutar ] && EJECUTAR=1
cargar_conf
REFERENCIA="${REFERENCIA:-}"
COMMIT=$(sed -n 's/^commit=//p' "$RAIZ/manifiesto.txt"); RAMA=$(sed -n 's/^rama=//p' "$RAIZ/manifiesto.txt")
R="$RESPALDOS/instalacion_${INSTANCIA}_$(date +%Y%m%d_%H%M%S)"
run() { printf '    $ %s\n' "$*"; [ "$EJECUTAR" = 1 ] && { eval "$@" || alto "Falló: $*"; }; return 0; }
creado() { [ "$EJECUTAR" = 1 ] && echo "$1" >> "$R/creados.txt"; return 0; }
admin() { "${PSQL_ADMIN[@]}" "$@"; }

paso "0. Comprobaciones (solo lectura)"
[ "$EJECUTAR" = 0 ] || [ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
(cd "$RAIZ" && sha256sum --strict --check --quiet SHA256SUMS) || alto "El paquete no supera sus huellas."
[[ "$COMMIT" =~ ^[0-9a-f]{40}$ ]] || alto "Manifiesto sin commit."
[ -n "$REFERENCIA" ] && [ -f "$REFERENCIA/SHA256SUMS" ] || alto "Indique REFERENCIA=<directorio de 02_exportar_referencia.sh>."
(cd "$REFERENCIA" && sha256sum --strict --check --quiet SHA256SUMS) || alto "La referencia no supera sus huellas."
: "${ESTRUCTURA_APROBADA:=38|190|38|38|38|98}"   # firma del modelo institucional vigente (anfeca_modelo_38_tablas_vigente.sql)
[ "$(cat "$REFERENCIA/estructura.txt")" = "$ESTRUCTURA_APROBADA" ] || alto "La referencia no tiene la estructura aprobada."
for tabla_postal in entidad_federativa alcaldia_municipio colonia; do
    awk -F '|' -v tabla="$tabla_postal" '$1 == tabla && $2 ~ /^[0-9]+$/ && $2 > 0 { valido=1 } END { exit !valido }' "$REFERENCIA/catalogos.txt" ||
        alto "La referencia no contiene el catálogo postal $tabla_postal."
done
bash "$D/00_diagnostico.sh" > /dev/null 2>&1 || alto "El diagnóstico previo encontró impedimentos: ejecute 00_diagnostico.sh y revise el informe."
if [ "${MODO_PRODUCCION:-0}" = 1 ]; then
    [[ "$APP_URL" = "https://$DOMINIO" || "$APP_URL" = "https://$DOMINIO:$PUERTO_WEB" ]] ||
        alto "Producción requiere una URL HTTPS del VirtualHost autorizado."
    for certificado in "${TLS_CERTIFICADO:-}" "${TLS_CLAVE:-}"; do
        [[ "$certificado" =~ ^/[A-Za-z0-9_./-]+$ && -r "$certificado" ]] || alto "Certificado o clave TLS sin verificar."
    done
    openssl x509 -in "$TLS_CERTIFICADO" -noout -checkhost "$DOMINIO" | grep -q 'does match' ||
        alto "El certificado no corresponde al dominio."
    openssl x509 -in "$TLS_CERTIFICADO" -noout -checkend 0 || alto "El certificado no está vigente."
    [ "$MAIL_MAILER" = log ] || alto "SMTP requiere validación y autorización independientes."
    [ "${ENSAYO_SIN_SERVICIOS:-0}" = 0 ] || alto "No se pueden omitir servicios en producción."
fi
v=$("$PHP_BIN" -r 'echo PHP_VERSION;'); echo "   PHP $v · commit ${COMMIT:0:12} ($RAMA) · base $BD en $PG_SOCKET:$PG_PUERTO · $APP en $ESCUCHA_IP:$PUERTO_WEB"
if [ "$EJECUTAR" = 1 ]; then
    install -d -m 700 "$R"; : > "$R/creados.txt"; cp "$CONF" "$R/instalacion.conf"; cp "$REFERENCIA/manifiesto.txt" "$R/referencia.txt"
    read -rsp "Contraseña nueva del rol $ROL_BD (no se muestra ni se guarda fuera del .env): " CLAVE_ROL; echo
    [ "${#CLAVE_ROL}" -ge 16 ] || alto "Use una contraseña de al menos 16 caracteres."
fi

paso "1. Roles y base (propietario sin login; rol operativo sin superusuario, sin crear bases ni roles)"
run "admin -c \"create role $PROPIETARIO nologin nosuperuser nocreatedb nocreaterole noreplication\""; creado "rol $PROPIETARIO"
run "admin -c \"create role $ROL_BD nologin nosuperuser nocreatedb nocreaterole noinherit noreplication connection limit 20\""; creado "rol $ROL_BD"
run "admin -c \"create database $BD owner $PROPIETARIO template template0 encoding 'UTF8'\""; creado "base $BD"
run "admin -d $BD -c \"revoke all on database $BD from public; revoke all on schema public from public; alter schema public owner to $PROPIETARIO\""

paso "2. Estructura física y catálogos institucionales de la referencia"
run "sudo -u postgres '$PG_BIN/pg_restore' -h '$PG_SOCKET' -p '$PG_PUERTO' -d '$BD' --role='$PROPIETARIO' --no-owner --no-privileges --single-transaction --exit-on-error < '$REFERENCIA/base.dump'"
# Las tablas sin datos (personas, solicitudes, …) empiezan sus secuencias en 1; las de catálogos conservan su valor.
run "admin -d $BD -qAt -c \"select format('select setval(%L, 1, false);', s.schemaname||'.'||s.sequencename) from pg_sequences s join pg_depend d on d.objid = (s.schemaname||'.'||s.sequencename)::regclass and d.deptype='a' join pg_class t on t.oid = d.refobjid where s.schemaname='public' and t.relname not in ($(sed -n 's/^catalogos=//p' "$REFERENCIA/manifiesto.txt" | sed "s/ /','/g; s/^/'/; s/$/'/"))\" | admin -d $BD -q"
paso "3. Permisos del rol operativo (idénticos a 8090: lectura de catálogos y escritura solo en las tablas del trámite)"
SQL_PERMISOS=$(cat <<SQL
GRANT CONNECT ON DATABASE $BD TO $ROL_BD;
GRANT USAGE ON SCHEMA public TO $ROL_BD;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO $ROL_BD;
GRANT INSERT ON public.persona, public.usuario, public.domicilio, public.comunicacion, public.solicitud, public.estado_solicitud,
  public.solicitud_documento, public.estado_solicitud_documento, public.pago, public.persona_estudio_profesional TO $ROL_BD;
GRANT UPDATE ON public.persona, public.usuario, public.domicilio, public.comunicacion, public.solicitud, public.persona_estudio_profesional TO $ROL_BD;
GRANT DELETE ON public.comunicacion, public.persona_estudio_profesional TO $ROL_BD;
GRANT INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion)
  ON public.estudio_profesional TO $ROL_BD;
GRANT USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq TO $ROL_BD;
SELECT format('GRANT USAGE ON SEQUENCE %I.%I TO $ROL_BD;', ns.nspname, seq.relname) FROM pg_depend d
  JOIN pg_class seq ON seq.oid = d.objid AND seq.relkind = 'S' JOIN pg_namespace ns ON ns.oid = seq.relnamespace AND ns.nspname = 'public'
  JOIN pg_class t ON t.oid = d.refobjid AND t.relnamespace = 'public'::regnamespace
  WHERE d.classid = 'pg_class'::regclass AND d.refclassid = 'pg_class'::regclass AND d.deptype = 'a' AND has_table_privilege('$ROL_BD', t.oid, 'INSERT')
\gexec
SQL
)
printf '%s\n' "$SQL_PERMISOS" | sed 's/^/    | /'
[ "$EJECUTAR" = 1 ] && { printf '%s\n' "$SQL_PERMISOS" | admin -d "$BD" --single-transaction -q -f - || alto "No se aplicaron los permisos."; }
if [ "$EJECUTAR" = 1 ]; then
    paso "4. Verificación de la base: estructura, catálogos y mínimo privilegio"
    e=$(admin -d "$BD" -Atc "select concat_ws('|', (select count(*) from pg_tables where schemaname='public'),
        (select count(*) from information_schema.columns where table_schema='public'),
        (select count(*) from pg_constraint where contype='p' and connamespace='public'::regnamespace),
        (select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace),
        (select count(*) from pg_sequences where schemaname='public'), (select count(*) from pg_indexes where schemaname='public'))")
    [ "$e" = "$ESTRUCTURA_APROBADA" ] && ok "estructura $e" || alto "Estructura distinta: $e"
    while IFS='|' read -r t n m; do
        r=$(admin -d "$BD" -Atc "select count(*)||'|'||md5(coalesce(string_agg(to_jsonb(x)::text, chr(10) order by to_jsonb(x)::text collate \"C\"), '')) from public.$t x")
        [ "$r" = "$n|$m" ] && ok "$t ($n filas)" || alto "El catálogo $t no coincide con la referencia."
    done < "$REFERENCIA/catalogos.txt"
    [ "$(admin -d "$BD" -Atc "select has_schema_privilege('$ROL_BD','public','CREATE') or has_database_privilege('$ROL_BD',current_database(),'CREATE,TEMP')")" = f ] ||
        alto "El rol operativo tiene privilegios de creación."
    # La contraseña viaja como variable de psql (sin interpolarla en el texto SQL) y sin registro de la sentencia.
    printf "set log_statement = 'none';\nalter role %s password :'clave';\nalter role %s login;\n" "$ROL_BD" "$ROL_BD" |
        admin -q -v clave="$CLAVE_ROL" -f - > /dev/null || alto "No se fijó la contraseña del rol."
fi

paso "6. Código (bundle verificado), vendor/ y public/build/ del paquete, sin red"
umask 022
run "git clone -q --branch '$RAMA' --no-checkout '$RAIZ/aplicacion/repositorio.bundle' '$APP'"; creado "directorio $APP"
run "git -C '$APP' checkout -q --detach '$COMMIT' && test \"$(git -C '$APP' rev-parse HEAD)\" = '$COMMIT'"
run "git -C '$APP' remote set-url origin https://github.com/Quarito/SANFECA.git"
run "tar -xzf '$RAIZ/aplicacion/dependencias.tar.gz' -C '$APP' vendor public/build"
run "test \"$(sha256sum '$APP/public/build/manifest.json' | cut -d' ' -f1)\" = \"$(sed -n 's/^sha256_vite_manifest=//p' '$RAIZ/manifiesto.txt')\""
run "test \"$(sha256sum '$APP/composer.lock' | cut -d' ' -f1)\" = \"$(sed -n 's/^sha256_composer_lock=//p' '$RAIZ/manifiesto.txt')\""

paso "7. Configuración propia (.env nuevo, APP_KEY nueva, cookie, caché, sesiones, correo)"
run "install -m 640 -o root -g '$USUARIO_WEB' '$D/env.instalacion.ejemplo' '$APP/.env'"
run "sed -i -e 's#^APP_URL=.*#APP_URL=$APP_URL#' -e 's#^DB_HOST=.*#DB_HOST=${DB_HOST:-127.0.0.1}#' -e 's#^DB_PORT=.*#DB_PORT=$PG_PUERTO#' -e 's#^DB_DATABASE=.*#DB_DATABASE=$BD#' -e 's#^DB_USERNAME=.*#DB_USERNAME=$ROL_BD#' -e 's#^SESSION_LIFETIME=.*#SESSION_LIFETIME=$SESSION_LIFETIME#' -e 's#^SESSION_COOKIE=.*#SESSION_COOKIE=${INSTANCIA}_session#' -e 's#^CACHE_PREFIX=.*#CACHE_PREFIX=$INSTANCIA#' -e 's#^ANFECA_SESION_AVISO_SEGUNDOS=.*#ANFECA_SESION_AVISO_SEGUNDOS=${SESSION_AVISO_SEGUNDOS:-15}#' -e 's#^ANFECA_SESION_MARGEN_SEGUNDOS=.*#ANFECA_SESION_MARGEN_SEGUNDOS=${SESSION_MARGEN_SEGUNDOS:-5}#' -e 's#^MAIL_MAILER=.*#MAIL_MAILER=$MAIL_MAILER#' -e 's#^MAIL_HOST=.*#MAIL_HOST=${MAIL_HOST:-}#' -e 's#^MAIL_PORT=.*#MAIL_PORT=${MAIL_PORT:-587}#' -e 's#^MAIL_SCHEME=.*#MAIL_SCHEME=${MAIL_SCHEME:-}#' -e 's#^MAIL_FROM_ADDRESS=.*#MAIL_FROM_ADDRESS=\"$MAIL_FROM_ADDRESS\"#' '$APP/.env'"
if [[ "$APP_URL" = https://* ]]; then run "sed -i 's#^SESSION_SECURE_COOKIE=.*#SESSION_SECURE_COOKIE=true#' '$APP/.env'"; fi
if [ "$EJECUTAR" = 1 ]; then
    CLAVE_ROL="$CLAVE_ROL" python3 -I -c 'import os, re, sys
p = sys.argv[1]; c = os.environ["CLAVE_ROL"].replace("\\", "\\\\").replace("\"", "\\\"")
s = open(p).read(); open(p, "w").write(re.sub(r"(?m)^DB_PASSWORD=.*$", lambda m: "DB_PASSWORD=\"" + c + "\"", s))' "$APP/.env" || alto "No se escribió DB_PASSWORD."
fi
run "cd '$APP' && '$PHP_BIN' artisan key:generate --force -q"

paso "8. Almacenamiento, permisos y SELinux (escritura solo en storage y bootstrap/cache)"
run "install -d -m 2770 -o root -g '$USUARIO_WEB' '$APP/storage/app/private' '$APP/storage/framework/sessions' '$APP/storage/framework/views' '$APP/storage/framework/cache/data' '$APP/storage/logs'"
run "chown -R root:'$USUARIO_WEB' '$APP' && chmod -R g+rwX '$APP/storage' '$APP/bootstrap/cache' && chmod 640 '$APP/.env'"
if command -v getenforce > /dev/null && [ "$(getenforce)" != Disabled ]; then
    run "semanage fcontext -a -t httpd_sys_content_t '$APP(/.*)?' && semanage fcontext -a -t httpd_sys_rw_content_t '$APP/(storage|bootstrap/cache)(/.*)?' && restorecon -R '$APP'"; creado "selinux $APP"
fi
run "cd '$APP' && sudo -u '$USUARIO_WEB' '$PHP_BIN' artisan anfeca:verificar-esquema --referencia=fisica"
run "cd '$APP' && sudo -u '$USUARIO_WEB' '$PHP_BIN' artisan config:cache -q && sudo -u '$USUARIO_WEB' '$PHP_BIN' artisan view:cache -q"

if [ "${ENSAYO_SIN_SERVICIOS:-}" = 1 ]; then
    paso "9-10. OMITIDOS (ENSAYO_SIN_SERVICIOS=1, solo laboratorio sin systemd/Apache): PHP-FPM y VirtualHost no se crearon"
else
paso "9. PHP-FPM exclusivo ($FPM_SERVICIO)"
run "install -d -o '$USUARIO_WEB' -m 750 '/var/log/$INSTANCIA' '/etc/$INSTANCIA'"; creado "directorio /var/log/$INSTANCIA"; creado "directorio /etc/$INSTANCIA"
run "sed -e 's#INSTANCIA#$INSTANCIA#g' -e 's#USUARIO_WEB#$USUARIO_WEB#g' -e 's#GRUPO_WEB#$USUARIO_WEB#g' '$D/plantillas/php-fpm.conf' > '/etc/$INSTANCIA/php-fpm.conf'"
run "install -m 644 '$D/plantillas/anfeca.ini' '/etc/$INSTANCIA/anfeca.ini'"
run "sed -e 's#INSTANCIA#$INSTANCIA#g' -e 's#PHP_FPM_BIN#$PHP_FPM_BIN#g' '$D/plantillas/php-fpm.service' > '/etc/systemd/system/$FPM_SERVICIO.service'"; creado "servicio $FPM_SERVICIO"
run "systemctl daemon-reload && systemctl enable --now '$FPM_SERVICIO'"

paso "10. Apache: VirtualHost propio en $ESCUCHA_IP:$PUERTO_WEB (no edita otros sitios)"
ACCESO="Require local"; [ -n "${RED_PERMITIDA:-}" ] && ACCESO="Require ip $RED_PERMITIDA"
run "sed -e 's#INSTANCIA#$INSTANCIA#g' -e 's#ESCUCHA#$ESCUCHA_IP:$PUERTO_WEB#g' -e 's#DOMINIO#$DOMINIO#g' -e 's#RUTA_APP#$APP#g' -e 's#ACCESO#$ACCESO#g' '$D/plantillas/vhost.conf' > '/etc/httpd/conf.d/$INSTANCIA.conf'"; creado "vhost /etc/httpd/conf.d/$INSTANCIA.conf"
if [ "${MODO_PRODUCCION:-0}" = 1 ]; then
    run "sed -i '/ServerName/a\\    SSLEngine on\\n    SSLCertificateFile $TLS_CERTIFICADO\\n    SSLCertificateKeyFile $TLS_CLAVE' '/etc/httpd/conf.d/$INSTANCIA.conf'"
fi
if command -v semanage > /dev/null; then run "semanage port -l | grep -qw '$PUERTO_WEB' || { semanage port -a -t http_port_t -p tcp '$PUERTO_WEB' && echo 'puerto $PUERTO_WEB' >> '$R/creados.txt'; }"; fi
run "apachectl configtest && systemctl reload httpd"
fi

paso "11. Comprobación final"
run "CONF='$CONF' bash '$D/04_verificar.sh'"
[ "$EJECUTAR" = 1 ] && { (cd "$R" && sha256sum ./* 2>/dev/null > SHA256SUMS || true); echo; echo "Aplicación preparada. Registro y reversión: $R"; echo "Pendiente de liberación: importar y verificar el histórico, HTTPS y las pruebas funcionales."; } \
    || { echo; echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; }
