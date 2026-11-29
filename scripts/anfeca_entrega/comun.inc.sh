# ANFECA · funciones comunes de la entrega final (se incluye con «source»). Lee CONF y valida los parámetros.
paso() { printf '\n==> %s\n' "$*"; }
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
aviso() { printf '   AVISO: %s\n' "$*"; }
ok() { printf '   ok  %s\n' "$*"; }
falla() { printf '   FALLA %s\n' "$*"; FALLAS=$((${FALLAS:-0} + 1)); }

cargar_conf() {
    [ -n "${CONF:-}" ] && [ -f "$CONF" ] || alto "Indique CONF=<archivo de parámetros> (vea instalacion.conf.ejemplo)."
    # Solo asignaciones VARIABLE=valor (sin órdenes): se interpreta línea a línea, nunca se ejecuta.
    local linea clave valor
    while IFS= read -r linea || [ -n "$linea" ]; do
        linea="${linea%%#*}"; linea="${linea%"${linea##*[![:space:]]}"}"
        [ -z "$linea" ] && continue
        [[ "$linea" =~ ^([A-Z_][A-Z0-9_]*)=(.*)$ ]] || alto "Línea no válida en $CONF: $linea"
        clave="${BASH_REMATCH[1]}"; valor="${BASH_REMATCH[2]}"
        valor="${valor#\"}"; valor="${valor%\"}"
        printf -v "$clave" '%s' "$valor"; export "${clave?}"
    done < "$CONF"
    local v
    for v in INSTANCIA APP PUERTO_WEB ESCUCHA_IP DOMINIO APP_URL USUARIO_WEB PHP_BIN PHP_FPM_BIN FPM_SERVICIO PG_BIN \
             PG_SOCKET PG_PUERTO BD ROL_BD PROPIETARIO SESSION_LIFETIME MAIL_MAILER MAIL_FROM_ADDRESS RESPALDOS; do
        [ -n "${!v:-}" ] || alto "Falta $v en $CONF."
    done
    [[ "$INSTANCIA" =~ ^[a-z][a-z0-9_]{2,30}$ ]] || alto "INSTANCIA debe ser minúsculas, números o guion bajo."
    [[ "$BD" =~ ^[a-z][a-z0-9_]{2,62}$ && "$ROL_BD" =~ ^[a-z][a-z0-9_]{2,62}$ && "$PROPIETARIO" =~ ^[a-z][a-z0-9_]{2,62}$ ]] ||
        alto "BD, ROL_BD y PROPIETARIO deben ser identificadores simples en minúsculas."
    [[ "$PUERTO_WEB" =~ ^[0-9]{2,5}$ && "$PG_PUERTO" =~ ^[0-9]{2,5}$ && "$SESSION_LIFETIME" =~ ^[0-9]+$ ]] || alto "Puertos o tiempos no numéricos."
    [[ "$APP" =~ ^/var/www/[A-Za-z0-9_.-]+$ ]] || alto "APP debe ser un directorio directo de /var/www."
    [[ "$FPM_SERVICIO" =~ ^[a-z0-9-]+$ ]] || alto "FPM_SERVICIO no válido."
    [[ "$ESCUCHA_IP" =~ ^[0-9]+(\.[0-9]+){3}$ ]] || alto "ESCUCHA_IP debe ser una IPv4."
    # Nunca sobre los ambientes existentes.
    case "$APP|$PUERTO_WEB|$BD|$FPM_SERVICIO" in
        /var/www/ANFECA_8090\|*|*\|8090\|*|*\|certificacion_anfeca_8090\|*|*\|php-fpm-anfeca8090) alto "Los parámetros apuntan a 8090: use 01_actualizar_8090.sh para 8090." ;;
        /var/www/ANFECA_8088\|*|*\|8088\|*|*\|8086\|*|*\|certificacion_anfeca\|*) alto "Los parámetros apuntan a 8086/8088." ;;
    esac
    PSQL_ADMIN=(sudo -u postgres "$PG_BIN/psql" -X -h "$PG_SOCKET" -p "$PG_PUERTO" -v ON_ERROR_STOP=1)
}

huella() { sha256sum "$1" | cut -d' ' -f1; }
