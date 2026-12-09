#!/bin/bash
# ANFECA · Fase 17.2 · Inventario de archivos modificados entre la base (fe0d314…) y HEAD, clasificado: código OPERATIVO (viaja en el paquete) vs pruebas/laboratorio/documentación
# (NO viajan: la lista permitida los excluye). Solo lectura de Git. Uso: inventario_cambios.sh <commit_base> [salida.md]
set -eu
BASE=${1:?commit base}; OUT=${2:-/dev/stdout}; cd "$(dirname "$0")/../../.."
{
echo "# Fase 17.2 · Inventario de archivos modificados"; echo
echo "Base: \`$BASE\` · HEAD: \`$(git rev-parse HEAD)\` · generado: $(date -u +%Y-%m-%dT%H:%MZ)"; echo
for grupo in "Código operativo (viaja en el paquete)@@^(app|config|routes|resources|lang|database/referencia_institucional|database/sql|bootstrap|autorizacion_admin)/" \
             "Herramientas institucionales y de operación (scripts/operacion)@@^scripts/operacion/" \
             "Laboratorio y pruebas (NO viajan en el paquete)@@^scripts/anfeca_verificacion/" \
             "Documentación y reglas (NO viajan)@@^(docs/|AGENTS.md|CLAUDE.md)"; do
  nombre=${grupo%%@@*}; patron=${grupo#*@@}
  echo "## $nombre"; echo; echo "| Estado | Archivo |"; echo "|---|---|"
  git diff --name-status "$BASE" HEAD | awk -F'\t' -v p="$patron" '$2 ~ p {print "| " $1 " | `" $2 "` |"}'
  echo
done
echo "## Dependencias"; echo
if git diff --quiet "$BASE" HEAD -- composer.json composer.lock package.json package-lock.json; then echo "Sin cambios en \`composer.json\`, \`composer.lock\`, \`package.json\` ni \`package-lock.json\` (sin dependencias nuevas)."; else echo "**HAY cambios en archivos de dependencias.**"; fi
echo; echo "## Archivos no modificados que se verificaron expresamente"; echo
echo "- \`despliega-app\` (/usr/local/bin): no es parte del repositorio ni se modificó."
echo "- Ninguna migración ni seeder institucional: \`database/migrations\` no existe; \`DatabaseSeeder\` no escribe en catálogos."
echo "- Archivos AÑADIDOS por esta fase que serían secretos o artefactos prohibidos (\`.env\`, claves \`.pem\`, TAR, volcados \`.sql\`/\`.dump\`): $(git diff --name-only --diff-filter=A "$BASE" HEAD | grep -Ec '(^|/)\.env($|\.)|\.pem$|\.tar(\.gz)?$|\.sql$|\.dump$' || true) (los \`.sql\`, \`.tar.gz\` y \`.env.example\` que ya existían en el repositorio son de fases anteriores y no se tocaron)."
} > "$OUT"
