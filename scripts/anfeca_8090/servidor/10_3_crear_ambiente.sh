#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · FASE 10.3 · AMBIENTE INDEPENDIENTE /var/www/ANFECA_8090 en Apache :8090 (AlmaLinux 9, nativo).
# Requiere la base certificacion_anfeca_8090 y el rol anfeca_8090 creados en 10.2. NO crea tablas, no ejecuta
# migraciones, seeders ni anfeca:catalogos; no toca 8086, 8088, 8008 ni producción (se detiene si algo ya existe).
# Por omisión SIMULA (imprime cada comando). Para ejecutar:  sudo -E bash 10_3_crear_ambiente.sh --ejecutar
# =====================================================================================================================
set -euo pipefail
EJECUTAR=0; [ "${1:-}" = "--ejecutar" ] && EJECUTAR=1
RAMA="${RAMA:-integracion/anfeca-8090-cierre}"
REPO="${REPO:-/home/servidorweb/anfeca_8088_codigo}"          # checkout existente: solo se lee su URL de origen
APP="${APP:-/var/www/ANFECA_8090}"
PUERTO_WEB="${PUERTO_WEB:-8090}"
IP_SERVIDOR="${IP_SERVIDOR:-}"                                 # obligatorio solo para una subred explícita
RED_PERMITIDA="${RED_PERMITIDA:-}"                               # vacío: solo loopback
PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PG_PUERTO="${PG_PUERTO:-5488}"
BD="${BD:-certificacion_anfeca_8090}"; ROL_BD="${ROL_BD:-anfeca_8090}"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"; PHP_FPM_BIN="${PHP_FPM_BIN:-/usr/sbin/php-fpm}"
FPM_SERVICIO="php-fpm-anfeca8090"; USUARIO_WEB="${USUARIO_WEB:-apache}"
RESPALDO_8090="${RESPALDO_8090:-}"                               # directorio privado verificado por 10.2
COMMIT_8090="${COMMIT_8090:-}"
PAQUETE_8090="${PAQUETE_8090:-}"                                 # sin GitHub: directorio del paquete verificado (crear_paquete_8090.sh)
SQL_VIGENTE_SHA256="3c044d7293592323f9d07406e165b9d0f7ea61af2319030ee203dfa035a14ea2"
DIR="$(cd "$(dirname "$0")" && pwd)"
paso() { printf '\n==> %s\n' "$*"; }
run()  { printf '    $ %s\n' "$*"; [ "$EJECUTAR" = 1 ] && { eval "$@" || alto "Falló: $*"; }; return 0; }
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }

paso "0. Comprobaciones previas (solo lectura)"
[ "$(id -u)" = 0 ] || [ "$EJECUTAR" = 0 ] || alto "Ejecute con sudo -E."
[[ "$COMMIT_8090" =~ ^[0-9a-f]{40}$ ]] || alto "Indique COMMIT_8090 con el SHA completo del candidato."
[[ "$APP" = /var/www/ANFECA_8090 && "$PUERTO_WEB" = 8090 && "$BD" = certificacion_anfeca_8090 && "$ROL_BD" = anfeca_8090 && "$PG_PUERTO" = 5488 ]] ||
    alto "La ruta, puerto web, base o rol no corresponden a 8090."
[ -e "$APP" ] && alto "$APP ya existe: no se sobrescribe."
ss -ltn "( sport = :$PUERTO_WEB )" | grep -q LISTEN && alto "El puerto $PUERTO_WEB ya está en uso."
systemctl list-unit-files | grep -q "^$FPM_SERVICIO" && alto "Ya existe la unidad $FPM_SERVICIO."
[ -e /etc/httpd/conf.d/anfeca-8090.conf ] && alto "Ya existe /etc/httpd/conf.d/anfeca-8090.conf."
[[ "$("$PHP_BIN" -r 'echo PHP_VERSION;')" = 8.5.12 ]] || alto "Se requiere PHP CLI 8.5.12 ($PHP_BIN)."
version_fpm=$("$PHP_FPM_BIN" -v)
[[ "$version_fpm" = "PHP 8.5.12 (fpm-fcgi)"* ]] || alto "Se requiere PHP-FPM 8.5.12 ($PHP_FPM_BIN)."
[[ "$RESPALDO_8090" =~ ^/var/backups/anfeca8090/10_2_[0-9]{8}_[0-9]{6}$ ]] ||
    alto "Indique RESPALDO_8090 con el directorio generado por 10.2."
[ -f "$RESPALDO_8090/SHA256SUMS" ] || alto "Faltan las huellas verificadas de 10.2."
(cd "$RESPALDO_8090" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del respaldo no coinciden."
[[ "$(cat "$RESPALDO_8090/modo.txt")" = catalogos ]] ||
    alto "El candidato 8090 requiere respaldo selectivo de estructura y catálogos."
LISTEN="127.0.0.1:$PUERTO_WEB"
ACCESO="Require local"
if [ -n "$RED_PERMITIDA" ]; then
    RED_PERMITIDA=$(python3 -I -c 'import ipaddress, sys
n = ipaddress.IPv4Network(sys.argv[1])
if n.prefixlen == 0:
    raise SystemExit("Indique una subred específica.")
print(n)' "$RED_PERMITIDA") || alto "RED_PERMITIDA debe ser una subred IPv4 específica."
    [[ "$IP_SERVIDOR" =~ ^[0-9]+(\.[0-9]+){3}$ ]] || alto "Indique la IPv4 institucional del servidor."
    LISTEN="$IP_SERVIDOR:$PUERTO_WEB"
    ACCESO="Require ip $RED_PERMITIDA"
else
    IP_SERVIDOR=127.0.0.1
fi
if [ -n "$PAQUETE_8090" ]; then
    # Instalación sin conexión a GitHub: el código viene del bundle y las dependencias del mismo paquete verificado.
    [ -f "$PAQUETE_8090/SHA256SUMS" ] && (cd "$PAQUETE_8090" && sha256sum --strict --check --quiet SHA256SUMS) ||
        alto "Las huellas del paquete $PAQUETE_8090 no coinciden."
    [[ "$(sed -n 's/^commit=//p' "$PAQUETE_8090/manifiesto.txt")" = "$COMMIT_8090" ]] || alto "El paquete no corresponde a COMMIT_8090."
    [[ "$(sed -n 's/^rama=//p' "$PAQUETE_8090/manifiesto.txt")" = "$RAMA" ]] || alto "El paquete no es de la rama $RAMA."
    git -c safe.directory="$REPO" -C "$REPO" bundle verify "$PAQUETE_8090/repositorio.bundle" > /dev/null 2>&1 || alto "El bundle del paquete no es válido."
    ORIGEN="$PAQUETE_8090/repositorio.bundle"
else
ORIGEN=$(git -c safe.directory="$REPO" -C "$REPO" remote get-url origin) || alto "No se pudo leer el origen de $REPO."
[[ "$ORIGEN" = https://github.com/Quarito/SANFECA.git || "$ORIGEN" = git@github.com:Quarito/SANFECA.git ]] ||
    alto "El origen debe ser la URL del repositorio Quarito/SANFECA sin credenciales embebidas."
fi
git -c safe.directory="$REPO" -C "$REPO" show "$COMMIT_8090:database/modelo_actual_8088/esquema.sql" |
    sha256sum --check --status <(printf '%s  -\n' "$SQL_VIGENTE_SHA256") ||
    alto "El commit indicado no existe en la copia de trabajo o su esquema no coincide."
if command -v getenforce >/dev/null && [ "$(getenforce)" = Enforcing ]; then
    getsebool httpd_can_network_connect_db | grep -q ' on$' ||
        alto "SELinux impide la conexión de PHP-FPM a PostgreSQL. La política requiere revisión institucional."
fi
echo "Rama $RAMA desde $ORIGEN · IP $IP_SERVIDOR · base $BD (rol $ROL_BD) en el puerto $PG_PUERTO"
read -rsp "Contraseña del rol $ROL_BD (definida en 10.2): " CLAVE_ROL; echo
PGPASSWORD="$CLAVE_ROL" "$PG_BIN/psql" -X -h 127.0.0.1 -p "$PG_PUERTO" -U "$ROL_BD" -d "$BD" -Atc "select current_database()" | grep -qx "$BD" \
    || alto "No hay conexión con $BD como $ROL_BD (¿se ejecutó 10.2?)."
PGPASSWORD="$CLAVE_ROL" "$PG_BIN/psql" -X -h 127.0.0.1 -p "$PG_PUERTO" -U "$ROL_BD" -d "$BD" -v ON_ERROR_STOP=1 -Atc "
    SELECT current_user = 'anfeca_8090' AND NOT has_schema_privilege(current_user,'public','CREATE')
        AND NOT has_database_privilege(current_user,current_database(),'CREATE,TEMP')
        AND has_table_privilege(current_user,'public.estudio_profesional','SELECT')
        AND NOT has_table_privilege(current_user,'public.estudio_profesional','INSERT,UPDATE,DELETE,TRUNCATE,TRIGGER')
        AND NOT EXISTS (SELECT 1 FROM pg_class c WHERE c.relnamespace='public'::regnamespace
        AND c.relkind='r' AND c.relowner=(SELECT oid FROM pg_roles WHERE rolname=current_user));" |
    grep -qx t || alto "Los permisos efectivos del rol de 8090 no son los esperados."


paso "1. Código de la rama en $APP (directorio nuevo)"
run "git clone --branch '$RAMA' --single-branch --no-checkout '$ORIGEN' '$APP'"
run "git -C '$APP' merge-base --is-ancestor '$COMMIT_8090' HEAD && git -C '$APP' checkout --detach '$COMMIT_8090'"
run "test \"\$(git -C '$APP' rev-parse HEAD)\" = '$COMMIT_8090'"
run "git -C '$APP' log -1 --oneline"
run "cd '$APP' && echo '$SQL_VIGENTE_SHA256  database/modelo_actual_8088/esquema.sql' | sha256sum -c -"
[ -n "$PAQUETE_8090" ] && run "git -C '$APP' remote set-url origin https://github.com/Quarito/SANFECA.git && echo '$PAQUETE_8090' > '$APP/.paquete_8090'"

if [ -n "$PAQUETE_8090" ]; then
paso "2. Dependencias y compilación (Vite) del paquete: vendor/ y public/build/ del mismo commit, sin red"
run "tar -xzf '$PAQUETE_8090/dependencias.tar.gz' -C '$APP' vendor public/build"
run "test \"\$(sha256sum '$APP/public/build/manifest.json' | cut -d' ' -f1)\" = \"\$(sed -n 's/^sha256_vite_manifest=//p' '$PAQUETE_8090/manifiesto.txt')\""
run "test \"\$(sha256sum '$APP/composer.lock' | cut -d' ' -f1)\" = \"\$(sed -n 's/^sha256_composer_lock=//p' '$PAQUETE_8090/manifiesto.txt')\""
run "cd '$APP' && '$PHP_BIN' -r 'require \"vendor/autoload.php\"; echo \"autoload correcto\", PHP_EOL;'"
else
paso "2. Dependencias y compilación (Vite). Requiere salida a packagist, npm y fonts.bunny.net SOLO durante la compilación"
run "cd '$APP' && '$PHP_BIN' \$(command -v composer) install --no-dev --optimize-autoloader --no-interaction"
run "cd '$APP' && npm ci && npm run build && rm -rf node_modules"
fi

paso "3. Configuración independiente (.env propio, APP_KEY propia, cookie, caché, sesiones y logs propios)"
run "install -m 640 -o root -g $USUARIO_WEB '$DIR/env.8090.example' '$APP/.env'"
run "sed -i -e \"s#^APP_URL=.*#APP_URL=http://$IP_SERVIDOR:$PUERTO_WEB#\" -e \"s#^DB_PORT=.*#DB_PORT=$PG_PUERTO#\" -e \"s#^DB_DATABASE=.*#DB_DATABASE=$BD#\" -e \"s#^DB_USERNAME=.*#DB_USERNAME=$ROL_BD#\" '$APP/.env'"
printf '    $ (DB_PASSWORD se escribe en %s sin mostrarse)\n' "$APP/.env"
[ "$EJECUTAR" = 1 ] && { CLAVE_ROL="$CLAVE_ROL" python3 -I -c 'import os, re, sys
p = sys.argv[1]; c = os.environ["CLAVE_ROL"].replace("\\", "\\\\").replace("\"", "\\\"")
s = open(p).read(); open(p, "w").write(re.sub(r"(?m)^DB_PASSWORD=.*$", lambda m: "DB_PASSWORD=\"" + c + "\"", s))' "$APP/.env" || alto "No se escribió DB_PASSWORD."; }
run "cd '$APP' && '$PHP_BIN' artisan key:generate --force"

paso "4. Almacenamiento privado independiente para datos ficticios"
run "install -d -m 2770 -o root -g $USUARIO_WEB '$APP/storage/app/private'"
paso "5. Permisos y SELinux (storage y bootstrap/cache escribibles solo en 8090)"
run "chown -R root:$USUARIO_WEB '$APP' && chmod -R g+rwX '$APP/storage' '$APP/bootstrap/cache' && chmod 640 '$APP/.env'"
run "semanage fcontext -a -t httpd_sys_content_t '$APP(/.*)?' && semanage fcontext -a -t httpd_sys_rw_content_t '$APP/(storage|bootstrap/cache)(/.*)?' && restorecon -R '$APP'"
# Compuerta: la copia debe coincidir EXACTAMENTE con el modelo físico restaurado de 8088 (37 tablas). La comparación con el
# modelo oficial de 36 tablas es informativa (17 diferencias documentadas; documentarlas no las autoriza).
run "cd '$APP' && sudo -u $USUARIO_WEB '$PHP_BIN' artisan anfeca:verificar-esquema --referencia=fisica"
run "cd '$APP' && { sudo -u $USUARIO_WEB '$PHP_BIN' artisan anfeca:verificar-esquema --referencia=oficial | grep -E 'Documentadas|Modelo físico'; true; }"
run "cd '$APP' && sudo -u $USUARIO_WEB '$PHP_BIN' artisan config:cache && sudo -u $USUARIO_WEB '$PHP_BIN' artisan view:cache"

paso "6. PHP-FPM exclusivo ($FPM_SERVICIO, socket /run/anfeca8090/php-fpm.sock)"
run "install -d -o $USUARIO_WEB -m 750 /var/log/anfeca8090 /etc/anfeca8090"
run "sed 's/USUARIO_WEB/$USUARIO_WEB/g; s/GRUPO_WEB/$USUARIO_WEB/g' '$DIR/php-fpm-anfeca8090.conf' > /etc/anfeca8090/php-fpm.conf"
run "install -m 644 '$DIR/anfeca-8090.ini' /etc/anfeca8090/anfeca-8090.ini"
run "sed 's#PHP_FPM_BIN#$PHP_FPM_BIN#' '$DIR/php-fpm-anfeca8090.service' > /etc/systemd/system/$FPM_SERVICIO.service"
run "systemctl daemon-reload && systemctl enable --now $FPM_SERVICIO"

paso "7. Apache :$PUERTO_WEB (VirtualHost propio; los demás sitios no se editan) y firewall"
run "sed -e 's#RUTA_LOGS#/var/log/httpd#g' -e 's#ESCUCHA_8090#$LISTEN#g' -e 's#ACCESO_8090#$ACCESO#g' '$DIR/anfeca-8090.conf' > /etc/httpd/conf.d/anfeca-8090.conf"
run "semanage port -l | grep -qw $PUERTO_WEB || semanage port -a -t http_port_t -p tcp $PUERTO_WEB"
run "apachectl configtest && systemctl reload httpd"
if [ -n "$RED_PERMITIDA" ]; then
    regla="rule family=ipv4 source address=$RED_PERMITIDA port port=$PUERTO_WEB protocol=tcp accept"
    run "firewall-cmd --permanent --add-rich-rule='$regla' && firewall-cmd --add-rich-rule='$regla'"
fi

paso "8. Validación y aislamiento"
if [ -z "$RED_PERMITIDA" ]; then
    run "test \"\$(curl -fsS -o /dev/null -w '%{http_code}' http://$IP_SERVIDOR:$PUERTO_WEB/login)\" = 200"
else
    echo "Compruebe HTTP 200 desde un equipo de $RED_PERMITIDA antes de dar por validado 8090."
fi
if [ -z "$RED_PERMITIDA" ]; then
    run "codigo=\$(curl -sS -o /dev/null -w '%{http_code}' http://$IP_SERVIDOR:$PUERTO_WEB/.env) && [[ \"\$codigo\" = 403 || \"\$codigo\" = 404 ]]"
fi
run "grep -E '^(APP_URL|DB_DATABASE|DB_USERNAME|SESSION_COOKIE|CACHE_PREFIX|MAIL_MAILER)=' '$APP/.env'"
echo
[ "$EJECUTAR" = 1 ] && echo "Ambiente 8090 creado: http://$IP_SERVIDOR:$PUERTO_WEB" || echo "SIMULACIÓN: no se ejecutó nada. Revise y repita con --ejecutar."
