#!/bin/bash
# Validación POSTERIOR a una actualización o restauración. Solo lectura. Uso: validar_posterior.sh <inventario_previo.sha256>
# 1) los datos persistentes siguen íntegros (nada faltante ni modificado); 2) diagnóstico de evidencia; 3) simulación de recuperación;
# 4) auditoría de catálogos; 5) rutas cargan. Código 0 solo si todo es correcto.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"
PREVIO="${1:?inventario previo}"; RC=0; AHORA=$(mktemp -u /tmp/inv_ahora.XXXXXX)
"$DIR_SCRIPT/inventario_persistente.sh" "$AHORA" >/dev/null || exit 2
echo "== 1. Integridad de datos persistentes"; "$DIR_SCRIPT/comparar_inventarios.sh" "$PREVIO" "$AHORA" || RC=1; rm -f "$AHORA"
echo "== 2. Diagnóstico de evidencia (anfeca:etapas diagnosticar)"; php artisan anfeca:etapas diagnosticar || RC=1
echo "== 3. Recuperación (simulación)"; php artisan anfeca:etapas recuperar --simular || RC=1
echo "== 4. Catálogos (solo lectura)"; php artisan anfeca:auditar-catalogos >/dev/null || RC=1
echo "== 5. Rutas"; php artisan route:list >/dev/null || RC=1
[ $RC -eq 0 ] && echo "VALIDACIÓN POSTERIOR CORRECTA" || echo "VALIDACIÓN POSTERIOR CON PROBLEMAS: no active ANFECA_ETAPAS_JSON ni libere la versión" >&2
exit $RC
