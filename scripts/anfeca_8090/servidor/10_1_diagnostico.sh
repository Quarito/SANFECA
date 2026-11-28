#!/bin/bash
# Preflight para 8090. Solo lee el servidor, Git y PostgreSQL.
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
REPO="$(git -C "$DIR" rev-parse --show-toplevel)"
PG_BIN=${PG_BIN:-/usr/pgsql-18/bin}
PG_SOCKET=${PG_SOCKET:-/var/run/postgresql}
ENSAYO=/var/www/ANFECA_ENSAYO

printf 'Candidato %s\n' "$(git -C "$REPO" rev-parse HEAD)"
if [[ -d "$ENSAYO" ]]; then
    git -c safe.directory="$ENSAYO" -C "$ENSAYO" log -1 --format='8086 %h %s'
    git -c safe.directory="$ENSAYO" -C "$ENSAYO" status --short -- resources public/css public/images
fi
printf '\nInstalación y puertos\n'
test -d /var/www/ANFECA_8090 && echo 'Ya existe /var/www/ANFECA_8090' || echo 'Ruta 8090 disponible'
ss -ltn '( sport = :8090 or sport = :5488 )'
df -h /var/www /var/lib/pgsql /var/backups
command -v getenforce >/dev/null && getenforce
command -v getsebool >/dev/null && getsebool httpd_can_network_connect_db
php -r 'echo "PHP ", PHP_VERSION, PHP_EOL;'

origen() { sudo -u postgres env PGOPTIONS='-c default_transaction_read_only=on' \
    "$PG_BIN/psql" -X -h "$PG_SOCKET" -p 5488 -d certificacion_anfeca -v ON_ERROR_STOP=1 "$@"; }
origen -c "SELECT current_database(), current_setting('port'), current_setting('server_version');"
origen -c "SELECT count(*) AS tablas FROM pg_tables WHERE schemaname='public';"
origen -c "SELECT datname FROM pg_database WHERE datname='certificacion_anfeca_8090';" \
    -c "SELECT rolname FROM pg_roles WHERE rolname IN ('anfeca_8090','anfeca_8090_propietario');"
origen -f "$DIR/10_8_diagnostico_anuies_areas.sql"
