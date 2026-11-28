#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · 10.0 · DIAGNÓSTICO CONSOLIDADO DE SOLO LECTURA (antes de 10.2/10.3).
# Ejecuta el preflight de Work (10_1_diagnostico.sh) y añade: PHP-FPM, Composer, extensiones, Apache, Node/npm/Vite,
# permisos de destino, conteos de catálogos (transacción de solo lectura) y huellas del frontend real de 8086
# (10_9 sin capturas). No instala, no actualiza paquetes, no detiene ni recarga servicios, no escribe en bases.
# Uso (VS Code SSH, desde la copia del candidato):   sudo bash scripts/anfeca_8090/servidor/10_0_diagnostico_consolidado.sh
# Resultado: ~/diagnostico_8090_<fecha>.txt (sin contraseñas ni datos personales: solo conteos y versiones).
# =====================================================================================================================
set -uo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"; REPO="$(git -C "$DIR" rev-parse --show-toplevel)"
PG_BIN=${PG_BIN:-/usr/pgsql-18/bin}; PG_SOCKET=${PG_SOCKET:-/var/run/postgresql}; PHP_BIN=${PHP_BIN:-/usr/bin/php}
CASA=$( [ -n "${SUDO_USER:-}" ] && getent passwd "$SUDO_USER" | cut -d: -f6 || echo "$HOME")
SALIDA="${SALIDA:-$CASA/diagnostico_8090_$(date +%Y%m%d_%H%M).txt}"
export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0='*'   # leer repositorios ajenos sin cambiar su configuración
exec > >(tee "$SALIDA") 2>&1
s() { printf '\n==> %s\n' "$*"; }
ok() { printf '   %-46s %s\n' "$1" "$2"; }

s "1. Preflight de Work (10_1): candidato, 8086, ruta, puertos 8090/5488, espacio, SELinux, base y roles destino, estudios"
bash "$DIR/10_1_diagnostico.sh" || echo "AVISO: 10_1 terminó con código $?"

s "2. PHP CLI, PHP-FPM, Composer y extensiones (sin cambiar versiones)"
ok "PHP CLI" "$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>&1)"
for b in /usr/sbin/php-fpm /opt/remi/php85/root/usr/sbin/php-fpm; do [ -x "$b" ] && ok "PHP-FPM ($b)" "$("$b" -v 2>&1 | head -1)"; done
ok "Composer" "$(command -v composer >/dev/null && "$PHP_BIN" "$(command -v composer)" --version 2>/dev/null | grep -m1 "^Composer" || echo 'NO ENCONTRADO')"
(cd "$REPO" && [ -f composer.lock ] && command -v composer >/dev/null && "$PHP_BIN" "$(command -v composer)" check-platform-reqs --lock --no-dev 2>&1 | grep -vE '^\s*$' | grep -iE 'failed|missing|php |ext-' | head -30)
for e in pdo_pgsql pgsql mbstring openssl tokenizer xml ctype fileinfo gd zip intl bcmath curl dom; do
    "$PHP_BIN" -m 2>/dev/null | grep -qix "$e" && ok "ext $e" "sí" || ok "ext $e" "FALTA"
done
ok "Pools PHP-FPM activos" "$(systemctl list-units --type=service --no-legend 'php*fpm*' 2>/dev/null | awk '{print $1"("$4")"}' | tr '\n' ' ')"

s "3. Apache"
ok "httpd" "$(httpd -v 2>/dev/null | head -1)"; ok "estado" "$(systemctl is-active httpd)"
ok "módulos proxy_fcgi / headers / rewrite" "$(httpd -M 2>/dev/null | grep -Eo 'proxy_fcgi|headers|rewrite' | sort -u | tr '\n' ' ')"
ok "Listen configurados" "$(grep -rhoE '^\s*Listen\s+\S+' /etc/httpd/conf /etc/httpd/conf.d 2>/dev/null | awk '{print $2}' | sort -u | tr '\n' ' ')"
ok "anfeca-8090.conf" "$([ -e /etc/httpd/conf.d/anfeca-8090.conf ] && echo 'YA EXISTE' || echo 'no existe (correcto)')"
ok "SELinux puerto 8090" "$(semanage port -l 2>/dev/null | awk '$1=="http_port_t"' | grep -qw 8090 && echo 'etiquetado' || echo 'sin etiqueta (lo agrega 10.3)')"
ok "firewalld (zona activa)" "$(firewall-cmd --get-active-zones 2>/dev/null | head -1) · 8090 abierto: $(firewall-cmd --list-ports 2>/dev/null | grep -qw 8090/tcp && echo SÍ || echo no)"

s "4. PostgreSQL"
ok "psql" "$("$PG_BIN/psql" --version 2>&1)"; ok "servicios" "$(systemctl list-units --type=service --no-legend 'postgresql*' 'anfeca-pg*' 2>/dev/null | awk '{print $1"("$4")"}' | tr '\n' ' ')"

s "5. Node, npm y Vite (compilación)"
ok "node" "$(node -v 2>&1)"; ok "npm" "$(npm -v 2>&1)"
ok "vite (package.json del candidato)" "$(grep -o '"vite": *"[^"]*"' "$REPO/package.json")"
ok "salida a registry.npmjs.org / fonts.bunny.net" "$(curl -s -o /dev/null -m 8 -w '%{http_code}' https://registry.npmjs.org/ ) / $(curl -s -o /dev/null -m 8 -w '%{http_code}' https://fonts.bunny.net/)"
ok "salida a repo.packagist.org" "$(curl -s -o /dev/null -m 8 -w '%{http_code}' https://repo.packagist.org/packages.json)"

s "6. Permisos y espacio de destino"
ls -ldZ /var/www /var/www/ANFECA_* 2>/dev/null; ls -ld /var/backups/anfeca8090 2>/dev/null || echo "   /var/backups/anfeca8090 no existe (lo crea 10.2)"
id apache 2>/dev/null; df -h /var/www /var/lib/pgsql /var/backups /tmp 2>/dev/null | sed 's/^/   /'

s "7. Catálogos existentes en 8088 (conteos, transacción de solo lectura)"
sudo -u postgres env PGOPTIONS='-c default_transaction_read_only=on' "$PG_BIN/psql" -X -h "$PG_SOCKET" -p 5488 -d certificacion_anfeca -At -F ' · ' -c "
select t, n from (values
 ('area_certificacion',(select count(*) from area_certificacion)), ('c_estado_solicitud',(select count(*) from c_estado_solicitud)),
 ('certificacion',(select count(*) from certificacion)), ('tipo_convocatoria',(select count(*) from tipo_convocatoria)),
 ('convocatoria',(select count(*) from convocatoria)), ('tipo_personal_academico',(select count(*) from tipo_personal_academico)),
 ('articulo_subindice',(select count(*) from articulo_subindice)), ('documento',(select count(*) from documento)),
 ('estado_documento',(select count(*) from estado_documento)), ('tipo_comunicacion',(select count(*) from tipo_comunicacion)),
 ('nivel_profesional',(select count(*) from nivel_profesional)), ('estudio_profesional',(select count(*) from estudio_profesional)),
 ('institucion',(select count(*) from institucion)), ('sede',(select count(*) from sede)), ('rol',(select count(*) from rol)),
 ('privilegio',(select count(*) from privilegio)), ('rol_privilegio',(select count(*) from rol_privilegio)),
 ('entidad_federativa',(select count(*) from entidad_federativa)), ('alcaldia_municipio',(select count(*) from alcaldia_municipio)),
 ('colonia',(select count(*) from colonia)), ('historico_certificado',(select count(*) from historico_certificado))) v(t, n)" 2>&1 | sed 's/^/   /'
sudo -u postgres env PGOPTIONS='-c default_transaction_read_only=on' "$PG_BIN/psql" -X -h "$PG_SOCKET" -p 5488 -d certificacion_anfeca -At -c \
    "select '   roles de coordinación: '||coalesce(string_agg(rol_nombre, ', ' order by rol_nombre), 'ninguno') from rol where rol_nombre ~ '^coordinador'" 2>&1

s "8. Frontend real de 8086 frente al candidato (huellas Git; sin capturas)"
URL_8086=http://127.0.0.1:9 URL_8090=http://127.0.0.1:9 NODE_PATH=/nonexistente SALIDA="/tmp/fase10_9_$$" REPO="$REPO" COMMIT=HEAD SIN_FETCH=si \
    bash "$DIR/10_9_comparar_frontend_8086.sh" 2>&1 | grep -vE '^(8086|8090) ' | head -60
rm -rf "/tmp/fase10_9_$$" "/tmp/fase10_9_$$.tgz"
echo; echo "Diagnóstico guardado en $SALIDA (solo lectura; enviar este archivo)."
