#!/bin/bash
# =====================================================================================================================
# ANFECA · DIAGNÓSTICO PREVIO (SOLO LECTURA). No instala, no escribe en PostgreSQL ni en /etc.
#   Servidor nuevo:  sudo CONF=/root/anfeca_pruebas.conf bash scripts/00_diagnostico.sh
#   8090 existente:  sudo bash scripts/00_diagnostico.sh 8090
# Revisa SO, PHP y extensiones, compatibilidad de vendor/, PostgreSQL, Apache, PHP-FPM, espacio, puertos, permisos,
# SELinux, rutas y servicios existentes, y las dependencias locales del paquete. Termina con código 0 si no hay
# impedimentos, 1 si hay alguno. El informe se guarda en ~/diagnostico_anfeca_<fecha>.txt.
# =====================================================================================================================
set -uo pipefail
D="$(cd "$(dirname "$0")" && pwd)"; RAIZ="$(dirname "$D")"
source "$D/comun.inc.sh"
INFORME="${HOME:-/root}/diagnostico_anfeca_$(date +%Y%m%d_%H%M%S).txt"
exec > >(tee "$INFORME") 2>&1
FALLAS=0
if [ "${1:-}" = 8090 ]; then
    MODO=8090; APP=/var/www/ANFECA_8090; PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PG_SOCKET="${PG_SOCKET:-/run/anfeca-pg8088}"
    PG_PUERTO="${PG_PUERTO:-5488}"; BD=certificacion_anfeca_8090; PHP_BIN="${PHP_BIN:-/usr/bin/php}"; FPM_SERVICIO=php-fpm-anfeca8090
    USUARIO_WEB="${USUARIO_WEB:-apache}"; PUERTO_WEB=8090
else
    MODO=nuevo; cargar_conf
fi
echo "ANFECA · diagnóstico ($MODO) · $(date -Is) · $(hostname)"

paso "1. Paquete"
if (cd "$RAIZ" && sha256sum --strict --check --quiet SHA256SUMS 2>/dev/null); then ok "huellas internas del paquete"; else falla "SHA256SUMS del paquete"; fi
sed -n 's/^\(commit\|rama\|generado\|php_vendor\)=/   \1=/p' "$RAIZ/manifiesto.txt" 2>/dev/null

paso "2. Sistema operativo y espacio"
grep -E '^(PRETTY_NAME)=' /etc/os-release | sed 's/^/   /'
grep -qE '^ID="?(almalinux|rhel|rocky)' /etc/os-release && ok "familia RHEL 9" || aviso "no es AlmaLinux/RHEL: revise rutas de servicios"
libre=$(df -Pm "$(dirname "$APP")" | awk 'NR==2 {print $4}'); echo "   libre en $(dirname "$APP"): ${libre} MB"
[ "${libre:-0}" -ge 2048 ] && ok "espacio ≥ 2 GB" || falla "menos de 2 GB libres en $(dirname "$APP")"
libre=$(df -Pm /var/backups 2>/dev/null | awk 'NR==2 {print $4}'); echo "   libre en /var/backups: ${libre:-?} MB"

paso "3. PHP y extensiones"
if [ -x "$PHP_BIN" ]; then
    v=$("$PHP_BIN" -r 'echo PHP_VERSION;'); echo "   PHP CLI $v ($PHP_BIN)"
    [[ "$v" =~ ^8\.(4|5)\. ]] && ok "PHP 8.4/8.5" || falla "se requiere PHP 8.4.x u 8.5.x"
    for e in pdo_pgsql pgsql mbstring openssl tokenizer xml ctype fileinfo dom curl zip gd intl bcmath session filter; do
        "$PHP_BIN" -m | grep -qix "$e" && ok "extensión $e" || { case $e in zip|gd|intl|bcmath|curl) aviso "extensión $e ausente (no indispensable)";; *) falla "extensión $e";; esac; }
    done
    # Compatibilidad del vendor del paquete con este PHP (platform_check de Composer, sin red).
    T=$(mktemp -d); tar -xzf "$RAIZ/aplicacion/dependencias.tar.gz" -C "$T" vendor/composer/platform_check.php vendor/composer/installed.json 2>/dev/null
    if [ -f "$T/vendor/composer/platform_check.php" ] && "$PHP_BIN" "$T/vendor/composer/platform_check.php" > /dev/null 2>&1; then
        ok "vendor/ del paquete compatible con PHP $v (platform_check)"; else falla "vendor/ del paquete no supera platform_check con PHP $v"; fi
    rm -rf "$T"
else falla "no existe $PHP_BIN"; fi
if [ "$MODO" = nuevo ]; then
    if [ "${ENSAYO_SIN_SERVICIOS:-}" != 1 ]; then
        [ -x "$PHP_FPM_BIN" ] && { fv=$("$PHP_FPM_BIN" -v | head -1); echo "   $fv"; [[ "$fv" =~ ^PHP\ 8\.(4|5)\. ]] || falla "PHP-FPM debe ser 8.4/8.5"; } || falla "no existe PHP-FPM $PHP_FPM_BIN"
    fi
fi

paso "4. PostgreSQL"
for herramienta in psql pg_dump pg_restore; do
    if [ -x "$PG_BIN/$herramienta" ] && "$PG_BIN/$herramienta" --version | grep -Eq "\b18\.[0-9]+"; then
        ok "$herramienta compatible con PostgreSQL 18"
    else
        falla "Se requiere $PG_BIN/$herramienta de PostgreSQL 18."
    fi
done
if [ -x "$PG_BIN/psql" ]; then
    echo "   cliente $("$PG_BIN/psql" --version)"
    sv=$(sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -Atc 'show server_version' 2>/dev/null)
    [ -n "$sv" ] && ok "servidor PostgreSQL $sv en $PG_SOCKET:$PG_PUERTO" || falla "sin conexión a PostgreSQL en $PG_SOCKET:$PG_PUERTO como postgres"
    [[ "$sv" =~ ^18\. ]] || aviso "la referencia es PostgreSQL 18.6"
    existe=$(sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -Atc "select count(*) from pg_database where datname='$BD'" 2>/dev/null)
    if [ "$MODO" = 8090 ]; then
        [ "$existe" = 1 ] && ok "base $BD existente" || falla "no existe $BD"
        sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -d "$BD" -Atc "select concat_ws(' | ', 'tablas '||(select count(*) from pg_tables where schemaname='public'),
            'atributos '||(select count(*) from information_schema.columns where table_schema='public'),
            'PK '||(select count(*) from pg_constraint where contype='p' and connamespace='public'::regnamespace),
            'FK '||(select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace),
            'índices '||(select count(*) from pg_indexes where schemaname='public'),
            'secuencias '||(select count(*) from pg_sequences where schemaname='public'),
            'histórico '||(select count(*) from historico_certificado), 'instituciones '||(select count(*) from institucion),
            'estudios '||(select count(*) from estudio_profesional), 'colonias '||(select count(*) from colonia),
            'solicitudes '||(select count(*) from solicitud))" 2>/dev/null | sed 's/^/   /'
    else
        [ "$existe" = 0 ] && ok "la base $BD no existe" || falla "la base $BD ya existe: no se sobrescribe"
        r=$(sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -Atc "select count(*) from pg_roles where rolname in ('$ROL_BD','$PROPIETARIO')" 2>/dev/null)
        [ "$r" = 0 ] && ok "los roles $ROL_BD y $PROPIETARIO no existen" || falla "ya existe $ROL_BD o $PROPIETARIO"
    fi
else falla "no existe $PG_BIN/psql"; fi

paso "5. Apache, PHP-FPM, puertos y rutas"
if [ "${ENSAYO_SIN_SERVICIOS:-}" = 1 ]; then
    aviso "ENSAYO_SIN_SERVICIOS=1 (solo laboratorio): no se revisan Apache ni PHP-FPM"
else
    command -v httpd > /dev/null && echo "   $(httpd -v | head -1)" || falla "Apache (httpd) no instalado"
    systemctl is-active --quiet httpd && ok "httpd activo" || aviso "httpd inactivo"
    modulos=$(httpd -M 2>/dev/null)
    grep -q proxy_fcgi_module <<< "$modulos" && ok "mod_proxy_fcgi" || falla "falta mod_proxy_fcgi"
    grep -q headers_module <<< "$modulos" && ok "mod_headers" || falla "falta mod_headers"
fi
if [ "$MODO" = 8090 ]; then
    systemctl is-active --quiet "$FPM_SERVICIO" && ok "$FPM_SERVICIO activo" || falla "$FPM_SERVICIO inactivo"
    [ -f "$APP/artisan" ] && ok "$APP instalado" || falla "no existe $APP"
    c=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:8090/login"); [ "$c" = 200 ] && ok "/login 200" || falla "/login → $c"
    [ -f "$APP/app/Services/Anfeca/RequisitosArticulo.php" ] && echo "   parche OBS-017 a OBS-024: aplicado" || echo "   parche OBS-017 a OBS-024: pendiente"
else
    [ -e "$APP" ] && falla "$APP ya existe" || ok "$APP disponible"
    if (exec 3<>"/dev/tcp/$ESCUCHA_IP/$PUERTO_WEB") 2>/dev/null; then falla "el puerto $PUERTO_WEB ya responde en $ESCUCHA_IP"; else ok "puerto $PUERTO_WEB libre"; fi
    systemctl list-unit-files 2>/dev/null | grep -q "^$FPM_SERVICIO\.service" && falla "ya existe $FPM_SERVICIO" || ok "servicio $FPM_SERVICIO disponible"
    [ -e "/etc/httpd/conf.d/$INSTANCIA.conf" ] && falla "ya existe /etc/httpd/conf.d/$INSTANCIA.conf" || ok "VirtualHost $INSTANCIA disponible"
    id "$USUARIO_WEB" > /dev/null 2>&1 && ok "usuario web $USUARIO_WEB" || falla "no existe el usuario $USUARIO_WEB"
    for b in git tar sha256sum curl python3 rsync; do command -v $b > /dev/null && ok "$b" || falla "falta $b"; done
    command -v semanage > /dev/null && ok "semanage" || aviso "sin semanage (policycoreutils-python-utils): necesario si SELinux está en Enforcing"
fi

paso "6. SELinux"
if command -v getenforce > /dev/null; then
    echo "   modo $(getenforce)"
    if [ "$(getenforce)" = Enforcing ]; then
        getsebool httpd_can_network_connect_db 2>/dev/null | grep -q ' on$' && ok "httpd_can_network_connect_db=on" || aviso "httpd_can_network_connect_db=off: el socket local de PostgreSQL sigue funcionando; TCP requiere revisión institucional"
    fi
else echo "   sin SELinux"; fi

paso "7. Otros ambientes ANFECA en este servidor (solo se listan; no se tocan)"
ls -d /var/www/ANFECA_* 2>/dev/null | sed 's/^/   /'
systemctl list-units --type=service --no-legend 2>/dev/null | awk '/anfeca|php-fpm/ {print "   " $1 " " $4}'

echo; echo "Impedimentos: $FALLAS · informe: $INFORME"
[ "$FALLAS" = 0 ]
