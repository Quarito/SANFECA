#!/bin/bash
# =====================================================================================================================
# ANFECA · Comprobaciones de seguridad de SOLO LECTURA en el servidor (las ejecuta el administrador autorizado).
# No modifica Apache, PHP, PostgreSQL, SELinux, firewall ni archivos. No escanea otros equipos.
#   sudo APP=/var/www/ANFECA_8090 URL=http://127.0.0.1:8090 PG_SOCKET=/run/anfeca-pg8088 PG_PUERTO=5488 BD=certificacion_anfeca_8090 \
#        ROL_BD=anfeca_8090 bash verificar_seguridad_servidor.sh > ~/seguridad_anfeca_$(date +%Y%m%d).txt
# =====================================================================================================================
set -uo pipefail
APP="${APP:-/var/www/ANFECA_8090}"; URL="${URL:-http://127.0.0.1:8090}"; PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"
PG_SOCKET="${PG_SOCKET:-/run/anfeca-pg8088}"; PG_PUERTO="${PG_PUERTO:-5488}"; BD="${BD:-certificacion_anfeca_8090}"; ROL_BD="${ROL_BD:-anfeca_8090}"
echo "== Fecha $(date -Is) · $(hostname) · $(grep PRETTY_NAME /etc/os-release)"
echo "== Cabeceras HTTP de /login"; curl -sI "$URL/login" | grep -iE 'HTTP/|set-cookie|x-frame|x-content|content-security|strict-transport|referrer|server|x-powered' | sed 's/=[^;]*;/=…;/'
echo "== Rutas que deben estar protegidas (esperado 403/404)"
for r in /.env /.git/config /composer.json /composer.lock /vendor/autoload.php /storage/logs/laravel.log /storage/app/private /artisan /phpinfo.php; do
    printf '   %-32s %s\n' "$r" "$(curl -s -o /dev/null -w '%{http_code}' "$URL$r")"; done
echo "== Esquema (esperado https en producción)"; grep -E '^APP_URL=' "$APP/.env" | sed 's#//.*@#//…@#'
echo "== Configuración efectiva (sin secretos)"; grep -E '^(APP_ENV|APP_DEBUG|SESSION_DRIVER|SESSION_LIFETIME|SESSION_ENCRYPT|SESSION_SECURE_COOKIE|SESSION_COOKIE|MAIL_MAILER|MAIL_SCHEME|MAIL_PORT|LOG_CHANNEL|LOG_LEVEL)=' "$APP/.env"
echo "== Permisos"; stat -c '%a %U:%G %n' "$APP/.env" "$APP/storage" "$APP/storage/app/private" "$APP/storage/logs" "$APP/bootstrap/cache" 2>/dev/null
find "$APP/storage/logs" -maxdepth 1 -type f -printf '%m %u:%g %s %p\n' 2>/dev/null | head -20
echo "== Archivos escribibles por el servidor web fuera de storage y bootstrap/cache (esperado: ninguno)"
find "$APP" -path "$APP/storage" -prune -o -path "$APP/bootstrap/cache" -prune -o -perm -o+w -print 2>/dev/null | head -10
echo "== DocumentRoot del VirtualHost"; grep -rhE 'DocumentRoot|<Directory|Require|Options' /etc/httpd/conf.d/anfeca*.conf 2>/dev/null
echo "== SELinux"; command -v getenforce >/dev/null && getenforce; ls -Zd "$APP" "$APP/storage" 2>/dev/null
echo "== Puertos en escucha"; ss -ltnp 2>/dev/null | grep -E ':(80|443|8090|5488|8088)\b'
echo "== PHP"; php -v | head -1; php -i 2>/dev/null | grep -E '^(expose_php|display_errors|session.cookie_httponly|upload_max_filesize|post_max_size) ' | head
echo "== Rol PostgreSQL de la aplicación (esperado: sin superusuario, sin CREATE en public)"
sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD" -Atc "
  select rolname, rolsuper, rolcreatedb, rolcreaterole, rolbypassrls from pg_roles where rolname = '$ROL_BD';
  select 'CREATE en public: ' || has_schema_privilege('$ROL_BD', 'public', 'CREATE');
  select 'tablas con escritura: ' || string_agg(c.relname, ', ' order by c.relname) from pg_class c
   where c.relnamespace = 'public'::regnamespace and c.relkind = 'r' and has_table_privilege('$ROL_BD', c.oid, 'INSERT,UPDATE,DELETE');"
echo "== Respaldos (permisos)"; find /var/backups -maxdepth 2 -name '*anfeca*' -printf '%m %u:%g %p\n' 2>/dev/null | head -20
echo "== Fin (solo lectura)"
