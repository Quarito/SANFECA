#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · 10.10 · REVERSIÓN DEL AMBIENTE 8090 (deshace 10.3 y, si se pide, retira la copia de 10.2).
# Nada se elimina definitivamente:
#  - el código y los expedientes de /var/www/ANFECA_8090 se MUEVEN a /var/backups/anfeca8090/retirado_<fecha>;
#  - la base certificacion_anfeca_8090 se respalda (pg_dump -Fc) y se RENOMBRA (…_retirada_<fecha>) con CONNECT revocado;
#  - el rol operativo anfeca_8090 queda con NOLOGIN (el propietario anfeca_8090_propietario ya es NOLOGIN).
# No toca 8086, 8088, 8008 ni producción: solo los objetos con nombre «8090» creados por 10.2/10.3.
# Por omisión SIMULA. Ejecutar:   sudo -E bash 10_10_revertir_8090.sh --ejecutar     (+ RETIRAR_BD=si para la base)
# =====================================================================================================================
set -uo pipefail
EJECUTAR=0; [ "${1:-}" = "--ejecutar" ] && EJECUTAR=1
APP="${APP:-/var/www/ANFECA_8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"
PG_BIN="${PG_BIN:-/usr/pgsql-18/bin}"; PG_PUERTO="${PG_PUERTO:-5488}"
BD="${BD:-certificacion_anfeca_8090}"; ROL_BD="${ROL_BD:-anfeca_8090}"
FPM_SERVICIO="php-fpm-anfeca8090"; CONF=/etc/httpd/conf.d/anfeca-8090.conf
FECHA=$(date +%Y%m%d_%H%M%S); DESTINO="${DESTINO:-/var/backups/anfeca8090/retirado_$FECHA}"
paso() { printf '\n==> %s\n' "$*"; }
run()  { printf '    $ %s\n' "$*"; [ "$EJECUTAR" = 1 ] && { eval "$@" || alto "Falló: $*"; }; return 0; }
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
admin() { sudo -u postgres "$PG_BIN/psql" -X -p "$PG_PUERTO" -v ON_ERROR_STOP=1 "$@"; }

paso "0. Comprobaciones (solo lectura)"
[ "$EJECUTAR" = 0 ] || [ "$(id -u)" = 0 ] || alto "Ejecute con sudo -E."
case "$BD" in *_8090) ;; *) alto "BD=$BD no es la copia 8090.";; esac
case "$APP" in */ANFECA_8090) ;; *) alto "APP=$APP no es el ambiente 8090.";; esac
for v in 8086 8088 8008; do grep -qs "$v" "$CONF" && alto "$CONF menciona $v: revise antes de continuar."; done
echo "Se retira: $APP, $CONF, $FPM_SERVICIO, regla de firewall :$PUERTO_WEB${RETIRAR_BD:+, base $BD y rol $ROL_BD}"
echo "Otros sitios activos (no se tocan):"; ls /etc/httpd/conf.d/ | grep -v anfeca-8090 | sed 's/^/    /'

paso "1. Apache: retirar el VirtualHost de 8090 (se conserva una copia)"
run "install -d -m 700 '$DESTINO'"
[ -f "$CONF" ] && run "mv '$CONF' '$DESTINO/anfeca-8090.conf'"
run "apachectl configtest && systemctl reload httpd"

paso "2. PHP-FPM exclusivo"
run "systemctl disable --now $FPM_SERVICIO 2>/dev/null || true"
[ -f "/etc/systemd/system/$FPM_SERVICIO.service" ] && run "mv /etc/systemd/system/$FPM_SERVICIO.service '$DESTINO/'"
[ -d /etc/anfeca8090 ] && run "mv /etc/anfeca8090 '$DESTINO/etc_anfeca8090'"
run "systemctl daemon-reload"

paso "3. Firewall (la etiqueta SELinux del puerto se conserva: es inofensiva sin servicio)"
# En loopback (opción por omisión de 10.3) no hay regla que retirar; con RED_PERMITIDA se retira la regla rica de 8090.
run "firewall-cmd --permanent --list-rich-rules 2>/dev/null | grep 'port=\"$PUERTO_WEB\"' | while read -r r; do firewall-cmd --permanent --remove-rich-rule=\"\$r\"; firewall-cmd --remove-rich-rule=\"\$r\"; done; true"

paso "4. Código, .env y expedientes de la copia: se mueven (no se borran)"
[ -d "$APP" ] && run "mv '$APP' '$DESTINO/ANFECA_8090'"
run "semanage fcontext -d '$APP(/.*)?' 2>/dev/null; semanage fcontext -d '$APP/(storage|bootstrap/cache)(/.*)?' 2>/dev/null; true"
[ -d /var/log/anfeca8090 ] && run "mv /var/log/anfeca8090 '$DESTINO/log_anfeca8090'"

if [ "${RETIRAR_BD:-no}" = si ]; then
    paso "5. Base $BD: respaldo verificable, renombre y bloqueo (sin DROP)"
    run "sudo -u postgres '$PG_BIN/pg_dump' -p $PG_PUERTO -Fc -d '$BD' -f '$DESTINO/$BD.dump' && sha256sum '$DESTINO/$BD.dump' > '$DESTINO/$BD.dump.sha256'"
    run "sudo -u postgres '$PG_BIN/pg_restore' -l '$DESTINO/$BD.dump' > /dev/null && echo 'Respaldo legible'"
    run "admin -c \"select pg_terminate_backend(pid) from pg_stat_activity where datname = '$BD' and pid <> pg_backend_pid()\" > /dev/null"
    run "admin -c \"alter database $BD rename to ${BD}_retirada_$FECHA\" -c \"revoke connect on database ${BD}_retirada_$FECHA from public, $ROL_BD\" -c \"alter role $ROL_BD nologin\""
else
    echo; echo "La base $BD y el rol $ROL_BD se conservan (RETIRAR_BD=si para retirarlos)."
fi

paso "6. Comprobación"
run "ss -ltn '( sport = :$PUERTO_WEB )' | grep -q LISTEN && echo 'AVISO: :$PUERTO_WEB sigue escuchando' || echo ':$PUERTO_WEB libre'"
run "for p in 8086 8088; do curl -s -o /dev/null -w \"\$p → %{http_code}\\n\" http://127.0.0.1:\$p/login; done"
echo
[ "$EJECUTAR" = 1 ] && echo "Reversión completada. Conservado en $DESTINO" || echo "SIMULACIÓN: no se ejecutó nada. Repita con --ejecutar."
