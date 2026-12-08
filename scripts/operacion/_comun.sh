#!/bin/bash
# ANFECA · operación · funciones comunes. NO destructivo. Lee la configuración de la aplicación (APP_DIR, por omisión el directorio actual).
APP_DIR="${APP_DIR:-$(pwd)}"
cd "$APP_DIR" || { echo "APP_DIR inválido: $APP_DIR" >&2; exit 2; }
[ -f artisan ] || { echo "No es una aplicación Laravel: $APP_DIR" >&2; exit 2; }
php_art() { php artisan "$@"; }
# Rutas persistentes que una actualización NO debe sustituir (almacén privado y raíz del disco de documentos).
ubicaciones() { php artisan anfeca:etapas ubicaciones 2>/dev/null | tail -n1; }
json_campo() { php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j[$argv[1]] ?? "";' "$1"; }
env_valor() { # valor de una variable: primero el entorno, después .env (solo lectura; nunca se imprime la contraseña)
  local n="$1"; local v="${!n:-}"; if [ -z "$v" ] && [ -f .env ]; then v=$(grep -E "^${n}=" .env | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'); fi; echo "$v"; }
pg_args() { echo "-h $(env_valor DB_HOST) -p $(env_valor DB_PORT) -U $(env_valor DB_USERNAME)"; }
sha_inventario() { # sha_inventario <directorio> → líneas "huella  ruta-relativa" (sin .lock/.tmp), ordenadas
  ( cd "$1" && find . -type f ! -name '*.lock' ! -name '*.tmp' -print0 | sort -z | xargs -0 -r sha256sum ) ; }
