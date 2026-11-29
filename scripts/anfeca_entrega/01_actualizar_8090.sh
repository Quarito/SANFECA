#!/usr/bin/env bash
# Una sola actualización de código/compilados. Conserva los datos y los archivos privados.
set -euo pipefail
raiz=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
cd "$raiz"
sha256sum --strict --check --quiet SHA256SUMS
case "${1:-}" in ''|--ejecutar) ;; *) echo "Uso: $0 [--ejecutar]" >&2; exit 2;; esac

app="${APP:-/var/www/ANFECA_8090}"
sudo -u "${USUARIO_WEB:-apache}" "${PHP_BIN:-/usr/bin/php}" "$raiz/scripts/verificar_catalogo_y_rol.php" "$app"

for variante in estabilizado obs033 obs032 claude institucional; do
    ruta="actualizacion_8090/$variante"
    echo "Verificando predecesor: $variante"
    if bash "$ruta/aplicar_parche.sh"; then
        if [ "${1:-}" = --ejecutar ]; then
            exec bash "$ruta/aplicar_parche.sh" --ejecutar
        fi
        exit 0
    fi
done
echo "DETENIDO: ninguna versión de origen coincide. Preserve las correcciones locales y revise las huellas." >&2
exit 1
