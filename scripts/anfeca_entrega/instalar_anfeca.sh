#!/bin/bash
# =====================================================================================================================
# ANFECA · INSTALACIÓN DESDE CERO del módulo solicitante (etapa 1) a partir de ANFECA_SISTEMA_FINAL.
#
#   sudo bash instalar_anfeca.sh --verificar  CONF   requisitos: SO, Apache, PHP y extensiones, PHP-FPM, PostgreSQL, integridad
#   sudo bash instalar_anfeca.sh --instalar   CONF   instala en APP_DIR (nuevo), .env, APP_KEY, permisos, SELinux, cachés,
#                                                     verificación de base/catálogos/privilegios, PHP-FPM y Apache ESCUCHANDO
#                                                     SOLO EN LISTEN_VALIDACION, pruebas HTTP y respaldo inicial
#   sudo bash instalar_anfeca.sh --publicar   CONF   tras validar, cambia el VirtualHost a LISTEN_PUBLICO y recarga Apache
#
# NUNCA: ejecuta SQL, restauraciones, migraciones, seeders ni GRANT; sobrescribe VirtualHosts, pools, APP_DIR existentes;
#        modifica otras aplicaciones; usa chmod 777; deshabilita SELinux; requiere Composer, npm, Vite ni Internet.
# La base certificacion_anfeca (38 tablas) la restaura y administra por separado el administrador de PostgreSQL.
# Recuperación ante fallo: desinstalar_anfeca.sh CONF (retira solo lo que este instalador creó).
# =====================================================================================================================
set -euo pipefail
MODO="${1:-}"; CONF="${2:-}"
D="$(cd "$(dirname "$0")" && pwd)"; PAQUETE="$(cd "$D/.." && pwd)"
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
paso() { printf '\n==> %s\n' "$*"; }
ok() { printf '   ok       %s\n' "$*"; }
aviso() { printf '   AVISO    %s\n' "$*"; }
case "$MODO" in --verificar|--instalar|--publicar) ;; *) alto "Uso: sudo bash instalar_anfeca.sh --verificar|--instalar|--publicar <archivo.conf>";; esac
[ -n "$CONF" ] && [ -f "$CONF" ] || alto "Indique el archivo de configuración (copie instalacion_anfeca.conf.ejemplo)."
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
# shellcheck disable=SC1090
source "$CONF"
: "${APP_DIR:?}" "${USUARIO_WEB:?}" "${GRUPO_WEB:?}" "${PHP_BIN:?}" "${PHP_FPM_BIN:?}" "${FPM_POOL_DIR:?}" "${FPM_SOCKET:?}" \
  "${APACHE_CONF_DIR:?}" "${PUERTO:?}" "${LISTEN_VALIDACION:?}" "${LISTEN_PUBLICO:?}" "${APP_URL:?}" "${DB_HOST:?}" "${DB_PORT:?}" \
  "${DB_DATABASE:?}" "${DB_USERNAME:?}" "${DB_PASSWORD_ARCHIVO:?}" "${RESPALDOS:?}" "${CMD_PROBAR_APACHE:?}" "${CMD_RECARGAR_APACHE:?}" \
  "${CMD_PROBAR_FPM:?}" "${CMD_RECARGAR_FPM:?}"
NOMBRE="${NOMBRE_INSTANCIA:-anfeca}"
VHOST="$APACHE_CONF_DIR/$NOMBRE.conf"; POOL="$FPM_POOL_DIR/$NOMBRE.conf"
REGISTRO="$RESPALDOS/instalacion_$NOMBRE.manifiesto"
como_web() { (cd "$APP_DIR" && sudo -u "$USUARIO_WEB" "$PHP_BIN" "$@"); }

verificar_requisitos() {
    paso "1. Sistema operativo"
    . /etc/os-release 2> /dev/null && ok "$PRETTY_NAME" || aviso "sin /etc/os-release"
    [ "${ID:-}" = almalinux ] || [ "${ID:-}" = rhel ] || [ "${ID:-}" = rocky ] || aviso "plataforma institucional: AlmaLinux 9 (detectado ${ID:-?})"
    for p in tar sha256sum curl python3 sudo; do command -v "$p" > /dev/null && ok "$p" || alto "falta $p"; done
    paso "2. Apache"
    sh -c "$CMD_PROBAR_APACHE" > /dev/null 2>&1 && ok "configuración actual de Apache válida" || alto "Apache no supera su prueba de configuración ($CMD_PROBAR_APACHE)."
    [ -d "$APACHE_CONF_DIR" ] || alto "No existe $APACHE_CONF_DIR."
    [ ! -e "$VHOST" ] || [ "$MODO" = --publicar ] || alto "Ya existe $VHOST: no se sobrescriben VirtualHosts."
    en_uso=0
    if command -v ss > /dev/null; then ss -ltnH "( sport = :$PUERTO )" | grep -q . && en_uso=1; fi
    [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 "http://127.0.0.1:$PUERTO/" || true)" != 000 ] && en_uso=1
    grep -rqsE "^[[:space:]]*Listen[[:space:]]+([^[:space:]]*:)?$PUERTO([[:space:]]|$)" "$(dirname "$APACHE_CONF_DIR")" && en_uso=1
    [ "$en_uso" = 0 ] || alto "El puerto $PUERTO ya está en uso o declarado en la configuración de Apache."
    ok "puerto $PUERTO libre"
    paso "3. PHP y extensiones"
    "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' || alto "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;') < 8.4.1."
    ok "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;')"
    for e in pdo_pgsql mbstring openssl tokenizer xml dom ctype fileinfo curl intl session json gd zip iconv simplexml xmlreader xmlwriter zlib filter; do
        "$PHP_BIN" -m | grep -qix "$e" && ok "extensión $e" || alto "falta la extensión PHP $e"
    done
    paso "4. PHP-FPM"
    [ -x "$PHP_FPM_BIN" ] || command -v "$PHP_FPM_BIN" > /dev/null || alto "No existe $PHP_FPM_BIN."
    [ -d "$FPM_POOL_DIR" ] || alto "No existe $FPM_POOL_DIR."
    [ ! -e "$POOL" ] || [ "$MODO" = --publicar ] || alto "Ya existe $POOL: no se sobrescriben pools."
    ok "$("$PHP_FPM_BIN" -v | head -1)"
    paso "5. PostgreSQL (conectividad con el rol operativo; sin escribir)"
    [ -f "$DB_PASSWORD_ARCHIVO" ] || alto "No existe DB_PASSWORD_ARCHIVO ($DB_PASSWORD_ARCHIVO, modo 0600)."
    [ "$(stat -c %a "$DB_PASSWORD_ARCHIVO")" = 600 ] || alto "$DB_PASSWORD_ARCHIVO debe tener modo 0600."
    DB_PASSWORD_ARCHIVO="$DB_PASSWORD_ARCHIVO" DB_HOST="$DB_HOST" DB_PORT="$DB_PORT" DB_DATABASE="$DB_DATABASE" DB_USERNAME="$DB_USERNAME" "$PHP_BIN" -r '
        $c = rtrim(file_get_contents(getenv("DB_PASSWORD_ARCHIVO")), "\r\n");
        $p = new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), $c);
        $r = $p->query("select current_database(), current_setting(\x27server_version\x27), (select count(*) from pg_tables where schemaname=\x27public\x27)")->fetch(PDO::FETCH_NUM);
        printf("   ok       base %s · PostgreSQL %s · %d tablas\n", ...$r); exit($r[2] == 38 ? 0 : 3);' \
        || alto "Sin conexión a $DB_DATABASE o el modelo no tiene 38 tablas. Restaure/valide la base por separado e informe al administrador."
    [ "$DB_DATABASE" = certificacion_anfeca ] || aviso "la instalación definitiva usa certificacion_anfeca (configurado: $DB_DATABASE)"
    paso "6. Integridad del paquete"
    (cd "$PAQUETE" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del paquete no coinciden."
    ok "SHA256SUMS ($(wc -l < "$PAQUETE/SHA256SUMS") archivos)"
}

if [ "$MODO" = --publicar ]; then
    [ -f "$REGISTRO" ] || alto "No hay registro de instalación ($REGISTRO)."
    grep -q "^validada=si" "$REGISTRO" || alto "La instalación no superó la validación; no se publica."
    sed -i "s/^Listen $LISTEN_VALIDACION:$PUERTO$/Listen $LISTEN_PUBLICO:$PUERTO/; s/<VirtualHost $LISTEN_VALIDACION:$PUERTO>/<VirtualHost $LISTEN_PUBLICO:$PUERTO>/" "$VHOST"
    sh -c "$CMD_PROBAR_APACHE" || alto "Configuración de Apache inválida tras publicar."
    sh -c "$CMD_RECARGAR_APACHE"; sleep 1
    echo "publicada=$(date -u +%FT%TZ) $LISTEN_PUBLICO:$PUERTO" >> "$REGISTRO"
    echo "Aplicación publicada en $LISTEN_PUBLICO:$PUERTO ($APP_URL)."; exit 0
fi

verificar_requisitos
[ "$MODO" = --verificar ] && { echo; echo "VERIFICACIÓN DE REQUISITOS COMPLETA. Para instalar: --instalar"; exit 0; }

paso "7-8. Extracción del paquete y directorios de la aplicación"
[ ! -e "$APP_DIR" ] || [ -z "$(ls -A "$APP_DIR" 2> /dev/null)" ] || alto "$APP_DIR ya existe y no está vacío: no se sobrescribe."
install -d -m 0700 "$RESPALDOS"
{ echo "instancia=$NOMBRE"; echo "fecha=$(date -u +%FT%TZ)"; echo "app_dir=$APP_DIR"; echo "paquete_commit=$(sed -n 's/^commit=//p' "$PAQUETE/manifiesto.txt")"; } > "$REGISTRO"
install -d -m 0750 -o root -g "$GRUPO_WEB" "$APP_DIR"; echo "creado_dir=$APP_DIR" >> "$REGISTRO"
tar -xzf "$PAQUETE/aplicacion/anfeca_aplicacion.tar.gz" -C "$APP_DIR" --no-same-owner
(cd "$APP_DIR" && sha256sum --strict --check --quiet "$PAQUETE/aplicacion/HUELLAS_APLICACION.txt") || alto "Los archivos extraídos no coinciden con HUELLAS_APLICACION.txt."
ok "aplicación extraída y verificada en $APP_DIR"

paso "9. Permisos (código de solo lectura para la cuenta web; escritura solo en storage y bootstrap/cache; sin 777)"
chown -R root:"$GRUPO_WEB" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 0750 {} + && find "$APP_DIR" -type f -exec chmod 0640 {} + && chmod 0750 "$APP_DIR/artisan"
install -d -m 0770 -o "$USUARIO_WEB" -g "$GRUPO_WEB" "$APP_DIR/storage/app/private/anfeca/expedientes"
chown -R "$USUARIO_WEB":"$GRUPO_WEB" "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 0770 {} + && find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type f -exec chmod 0660 {} +
ok "root:$GRUPO_WEB 0750/0640; storage y bootstrap/cache $USUARIO_WEB 0770/0660"

paso "10. SELinux"
if command -v selinuxenabled > /dev/null && selinuxenabled; then
    semanage fcontext -a -t httpd_sys_content_t "$APP_DIR(/.*)?" 2> /dev/null || semanage fcontext -m -t httpd_sys_content_t "$APP_DIR(/.*)?"
    for rw in storage bootstrap/cache; do
        semanage fcontext -a -t httpd_sys_rw_content_t "$APP_DIR/$rw(/.*)?" 2> /dev/null || semanage fcontext -m -t httpd_sys_rw_content_t "$APP_DIR/$rw(/.*)?"
    done
    restorecon -R "$APP_DIR"; echo "selinux_fcontext=$APP_DIR" >> "$REGISTRO"
    if [ "$(getsebool httpd_can_network_connect_db | awk '{print $3}')" != on ]; then
        [ "${SELINUX_PERMITIR_BD:-0}" = 1 ] && setsebool -P httpd_can_network_connect_db on && ok "httpd_can_network_connect_db activado (autorizado en CONF)" \
            || alto "SELinux bloquearía la conexión a PostgreSQL: el administrador debe activar httpd_can_network_connect_db (o SELINUX_PERMITIR_BD=1)."
    fi
    ok "contextos httpd_sys_content_t / httpd_sys_rw_content_t aplicados"
else
    aviso "SELinux no está activo en este equipo: en AlmaLinux 9 institucional debe estar en modo enforcing (ver MANUAL_INSTALACION_DESDE_CERO)"
fi

paso "11-13. .env de la nueva instalación (APP_KEY propia, certificacion_anfeca)"
PLANTILLA="$PAQUETE/instalacion_nueva/env.produccion.ejemplo"
[ -f "$PLANTILLA" ] || alto "Falta $PLANTILLA."
umask 077
sed -e "s#^APP_URL=.*#APP_URL=$APP_URL#" -e "s#^DB_HOST=.*#DB_HOST=$DB_HOST#" -e "s#^DB_PORT=.*#DB_PORT=$DB_PORT#" \
    -e "s#^DB_DATABASE=.*#DB_DATABASE=$DB_DATABASE#" -e "s#^DB_USERNAME=.*#DB_USERNAME=$DB_USERNAME#" \
    -e "s#^SESSION_SECURE_COOKIE=.*#SESSION_SECURE_COOKIE=$([[ $APP_URL == https://* ]] && echo true || echo false)#" "$PLANTILLA" > "$APP_DIR/.env"
escribir_clave() {   # escribe VARIABLE="contenido del archivo 0600" en .env sin pasar el secreto por la línea de órdenes
    python3 - "$APP_DIR/.env" "$1" "$2" <<'PY'
import sys
env, variable, archivo = sys.argv[1:4]
clave = open(archivo, encoding='utf-8').read().rstrip('\r\n').replace('\\', '\\\\').replace('"', '\\"')
lineas = open(env, encoding='utf-8').read().split('\n')
open(env, 'w', encoding='utf-8').write('\n'.join(variable + '="' + clave + '"' if l.startswith(variable + '=') else l for l in lineas))
PY
}
escribir_clave DB_PASSWORD "$DB_PASSWORD_ARCHIVO"
for v in MAIL_MAILER MAIL_HOST MAIL_PORT MAIL_USERNAME MAIL_FROM_ADDRESS MAIL_FROM_NAME SESSION_LIFETIME; do
    [ -n "${!v:-}" ] && sed -i "s#^$v=.*#$v=${!v}#" "$APP_DIR/.env"
done
[ -n "${MAIL_PASSWORD_ARCHIVO:-}" ] && escribir_clave MAIL_PASSWORD "$MAIL_PASSWORD_ARCHIVO"
chown root:"$GRUPO_WEB" "$APP_DIR/.env" && chmod 0640 "$APP_DIR/.env"; umask 022
CLAVE=$(como_web artisan key:generate --show --no-interaction)
[[ "$CLAVE" == base64:* ]] || alto "No se generó APP_KEY."
sed -i "s#^APP_KEY=.*#APP_KEY=$CLAVE#" "$APP_DIR/.env"; unset CLAVE
ok ".env creado (0640 root:$GRUPO_WEB) con APP_KEY nueva; contraseñas leídas de archivos 0600, no del CONF"

paso "14-16. Estructura institucional, catálogos y privilegios efectivos (solo lectura)"
como_web artisan config:clear -q
como_web artisan anfeca:verificar-esquema --referencia=fisica || alto "La estructura de $DB_DATABASE no coincide con el modelo institucional de 38 tablas."
(cd "$APP_DIR" && sudo -u "$USUARIO_WEB" "$PHP_BIN" -- "$APP_DIR" "$DB_DATABASE" < "$D/verificar_instalacion.php") || alto "La verificación de instalación tiene impedimentos (ver arriba). Corríjalos (base, catálogos, privilegios: sql/permisos_minimos_rol_operativo.sql) y repita."

paso "19 y 21. Cachés de configuración y vistas (sesiones en storage/framework/sessions)"
como_web artisan config:cache -q && como_web artisan view:cache -q && ok "config:cache y view:cache"

paso "18. PHP-FPM: pool exclusivo $NOMBRE"
sed -e "s#@NOMBRE@#$NOMBRE#g" -e "s#@USUARIO@#$USUARIO_WEB#g" -e "s#@GRUPO@#$GRUPO_WEB#g" -e "s#@SOCKET@#$FPM_SOCKET#g" \
    -e "s#@APP_DIR@#$APP_DIR#g" -e "s#@SOCKET_PROPIETARIO@#${FPM_SOCKET_PROPIETARIO:-$USUARIO_WEB}#g" "$D/plantillas/php-fpm-pool.conf" > "$POOL"
chmod 0644 "$POOL"; echo "creado_archivo=$POOL $(sha256sum "$POOL" | cut -d' ' -f1)" >> "$REGISTRO"
sh -c "$CMD_PROBAR_FPM" || { rm -f "$POOL"; alto "PHP-FPM rechaza el pool."; }
sh -c "$CMD_RECARGAR_FPM"; sleep 2
[ -S "$FPM_SOCKET" ] || alto "PHP-FPM no creó el socket $FPM_SOCKET."
ok "pool $POOL activo ($FPM_SOCKET)"

paso "17. Apache: VirtualHost propio en $LISTEN_VALIDACION:$PUERTO (no público hasta --publicar)"
sed -e "s#@NOMBRE@#$NOMBRE#g" -e "s#@LISTEN@#$LISTEN_VALIDACION#g" -e "s#@PUERTO@#$PUERTO#g" -e "s#@APP_DIR@#$APP_DIR#g" \
    -e "s#@SOCKET@#$FPM_SOCKET#g" -e "s#@SERVIDOR@#${SERVIDOR_NOMBRE:-localhost}#g" -e "s#@LOGS@#${APACHE_LOGS:-/var/log/httpd}#g" "$D/plantillas/apache-vhost.conf" > "$VHOST"
if [ -n "${TLS_CERTIFICADO:-}" ] && [ -n "${TLS_LLAVE:-}" ]; then
    sed -i -e "s|#TLS ||" -e "s#@TLS_CERTIFICADO@#$TLS_CERTIFICADO#" -e "s#@TLS_LLAVE@#$TLS_LLAVE#" "$VHOST"
fi
chmod 0644 "$VHOST"; echo "creado_archivo=$VHOST $(sha256sum "$VHOST" | cut -d' ' -f1)" >> "$REGISTRO"
sh -c "$CMD_PROBAR_APACHE" || { rm -f "$VHOST"; alto "Apache rechaza el VirtualHost; se retiró."; }
sh -c "$CMD_RECARGAR_APACHE"; sleep 2

paso "20, 24-25. Validación por HTTP (local)"
ESQ=http; [ -n "${TLS_CERTIFICADO:-}" ] && ESQ=https
URL_LOCAL="$ESQ://$LISTEN_VALIDACION:$PUERTO"
fallo=0
codigo() { curl -ks -o /dev/null -w '%{http_code}' --max-time 15 "$URL_LOCAL$1"; }
c=$(codigo /login); [ "$c" = 200 ] && ok "/login → 200" || { aviso "/login → $c"; fallo=1; }
c=$(codigo /registro/certificacion); [ "$c" = 302 ] && ok "/registro/certificacion sin sesión → 302" || { aviso "ruta protegida → $c"; fallo=1; }
for r in /.env /.git/config /vendor/autoload.php /storage/logs/laravel.log /composer.json /artisan /database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql /index.php.bak; do
    c=$(codigo "$r"); { [ "$c" = 403 ] || [ "$c" = 404 ]; } && ok "$r → $c" || { aviso "$r accesible ($c)"; fallo=1; }
done
# Límites EFECTIVOS de carga en PHP-FPM y Apache (no los del CLI): 20 MB deben llegar a Laravel (419 por CSRF; un
# post_max_size menor daría 413 de Laravel) y 30 MB deben cortarse en Apache (LimitRequestBody 25 MB → 413).
T20=$(mktemp); head -c 20000000 /dev/zero > "$T20"
c=$(curl -s -o /dev/null -w '%{http_code}' --max-time 60 -F "archivo=@$T20;type=application/pdf" "$URL_LOCAL/login"); rm -f "$T20"
[ "$c" = 419 ] && ok "PHP-FPM acepta un envío de 20 MB (post_max_size/upload_max_filesize efectivos ≥ 20 MB)" || { aviso "envío de 20 MB → $c (se esperaba 419)"; fallo=1; }
c=$(head -c 30000000 /dev/zero | curl -s -o /dev/null -w '%{http_code}' --max-time 60 -H 'Content-Type: application/octet-stream' --data-binary @- "$URL_LOCAL/login")
[ "$c" = 413 ] && ok "Apache rechaza 30 MB (LimitRequestBody)" || { aviso "envío de 30 MB → $c (se esperaba 413)"; fallo=1; }
"$PHP_FPM_BIN" -tt 2>&1 | grep -E "upload_max_filesize|post_max_size" | grep -q 20M && ok "php-fpm -tt: límites del pool $NOMBRE cargados" || aviso "php-fpm -tt no muestra los límites del pool"
python3 -B "$D/verificar_recursos.py" "$APP_DIR/public" "$URL_LOCAL" > "$RESPALDOS/recursos_$NOMBRE.txt" 2>&1 \
    && ok "recursos Vite, Vue y PDF.js por HTTP: $(grep -c Verificado "$RESPALDOS/recursos_$NOMBRE.txt") (200, MIME, SHA-256)" || { aviso "recursos Vite"; fallo=1; }
rp=$(curl -sI --max-time 15 "$URL_LOCAL/restablecer" | tr -d '\r' | grep -i '^referrer-policy:' | tr '\n' ' ')
[ "$rp" = "Referrer-Policy: no-referrer " ] && ok "/restablecer conserva Referrer-Policy no-referrer de la aplicación" || { aviso "/restablecer: ${rp:-sin Referrer-Policy}"; fallo=1; }
[ "$fallo" = 0 ] || alto "La validación HTTP falló. Revise y, si procede, ejecute desinstalar_anfeca.sh $CONF."
echo "validada=si" >> "$REGISTRO"

paso "26. Respaldo inicial (aplicación, .env y configuración; sin datos de la base)"
R="$RESPALDOS/respaldo_inicial_${NOMBRE}_$(date +%Y%m%d_%H%M%S).tar.gz"
tar -C / -czf "$R" --exclude="${APP_DIR#/}/storage/framework/sessions/*" --exclude="${APP_DIR#/}/storage/logs/*" "${APP_DIR#/}" "${VHOST#/}" "${POOL#/}"
chmod 0600 "$R"; sha256sum "$R" > "$R.sha256"; echo "respaldo_inicial=$R" >> "$REGISTRO"
ok "$R (0600) · $(cut -d' ' -f1 "$R.sha256")"
echo
echo "INSTALACIÓN VALIDADA en $URL_LOCAL (solo local). Registro: $REGISTRO"
echo "Pendiente antes de publicar: pruebas funcionales con cuenta ficticia, HTTPS/TLS y SMTP cifrado (SEGURIDAD_PENDIENTE_HTTPS_SMTP.md)."
echo "Publicar:  sudo bash $0 --publicar $CONF      ·      Retirar:  sudo bash $D/desinstalar_anfeca.sh $CONF"
