#!/bin/bash
# ANFECA 1.1.1 · Plan D · validación del candidato en el SERVIDOR 060 sobre una COPIA protegida e AISLADA. No usa, modifica ni detiene ambientes existentes (8097, producción, alta_qa).
# uso: validar060.sh <certificacion_anfeca-1.1.1-plan-d-rc2-qa.tar.gz> <vendor_de_referencia(legible)> <directorio_de_evidencias>
# Variables obligatorias: PLANTILLA = COPIA protegida y poblada del ambiente institucional (restaurada por la institución; la base operativa NUNCA se usa como plantilla ni como destino).
#                         DB_VALIDACION = nombre NUEVO de la base de validación (debe contener _qa o copia; se crea desde la plantilla y se elimina al terminar).
# Opcionales:             PGHOST/PGPORT/PGUSER (autenticación libpq ya configurada; no se piden ni guardan contraseñas) · BANCO_PLANTILLA (plantilla con las cuentas del banco PHP) · NODE_PATH_PW (módulos de Playwright).
set -euo pipefail
umask 077
TAR="$(realpath -e "${1:?TAR del candidato}")"; VEN="$(realpath -e "${2:?vendor de referencia}")"; EV="${3:?directorio de evidencias}"
: "${PLANTILLA:?Defina PLANTILLA (copia protegida y poblada)}"; : "${DB_VALIDACION:?Defina DB_VALIDACION (base nueva de validación)}"
b="$(cd "$(dirname "$0")" && pwd)"
test -r "$VEN/autoload.php"; test -z "$(find "$VEN" -type l -print -quit)" || { echo "El vendor de referencia contiene enlaces simbólicos"; exit 2; }
echo "PHP: $(php -r 'echo PHP_VERSION;')  (versiones objetivo: 8.3.37 y 8.5.12 — repetir con cada CLI; cualquier otra queda como NO PROBADA)"
php -r 'exit(extension_loaded("pdo_pgsql") ? 0 : 2);' || { echo "Falta pdo_pgsql"; exit 2; }
command -v node >/dev/null && command -v openssl >/dev/null && command -v psql >/dev/null && command -v pg_dump >/dev/null
# QA-004: la huella es obligatoria y debe corresponder al archivo recibido.
test -f "$TAR.sha256" || { echo "DETENIDO: falta SHA-256"; exit 2; }
read -r ESPERADA RESTO < "$TAR.sha256"
[[ "$ESPERADA" =~ ^[a-fA-F0-9]{64}$ ]] || { echo "DETENIDO: SHA-256 inválido"; exit 2; }
REAL=$(sha256sum "$TAR" | cut -d' ' -f1)
[[ "${ESPERADA,,}" = "$REAL" ]] || { echo "DETENIDO: SHA-256 no coincide"; exit 2; }
mkdir -p "$EV"; MIN=$(mktemp -d)   # el vendor se copia a un directorio temporal propio; el original no se toca
cp -a "$VEN" "$MIN/vendor"; mkdir -p "$MIN/node_modules"; [ -d "${NODE_PATH_PW:-/opt/node-tools/node_modules}" ] || echo "AVISO: no se encontró Playwright en NODE_PATH_PW; el banco de navegador no podrá ejecutarse"
trap 'rm -rf "$MIN"' EXIT
export DB_VALIDACION PLANTILLA
bash "$b/validar_plan_d.sh" "$TAR" "$MIN" "$EV"
