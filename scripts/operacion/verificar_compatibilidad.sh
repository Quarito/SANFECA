#!/bin/bash
# Verificación de compatibilidad del AMBIENTE (solo lectura): PHP, extensiones, PostgreSQL, funciones del testigo de commit, permisos.
# Úsese en el servidor institucional (PHP 8.3.37 / 8.5.12, PostgreSQL 18.6). Uso: verificar_compatibilidad.sh
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"; RC=0
echo "== PHP"; php -v | head -1; php -r 'echo "versión=", PHP_VERSION, "\n"; exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || { echo "PHP < 8.3"; RC=1; }
for e in pdo_pgsql mbstring openssl json fileinfo dom xml ctype tokenizer gd; do php -m | grep -qix "$e" && echo "ext $e: ok" || { echo "ext $e: FALTA"; RC=1; }; done
php -r 'echo function_exists("fsync") ? "fsync: ok\n" : "fsync: FALTA\n";'
echo "== PostgreSQL"; php scripts/operacion/sonda_pg.php || RC=1
echo "== Etapas JSON"; php artisan anfeca:etapas ubicaciones; php artisan anfeca:etapas diagnosticar || RC=1
echo "== Catálogos (solo lectura)"; php artisan anfeca:auditar-catalogos 2>&1 | head -25
[ $RC -eq 0 ] && echo "COMPATIBILIDAD: sin hallazgos bloqueantes" || echo "COMPATIBILIDAD: HAY HALLAZGOS" >&2; exit $RC
