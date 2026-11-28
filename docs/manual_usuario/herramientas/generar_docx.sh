#!/bin/bash
# Genera los tres manuales en Word (.docx) con pandoc a partir de los Markdown y las capturas de ../capturas.
set -euo pipefail
cd "$(dirname "$0")/.."
for m in solicitante/manual_solicitante coordinacion_nacional/manual_coordinacion_nacional coordinacion_regional/manual_coordinacion_regional; do
    (cd "$(dirname "$m")" && pandoc "$(basename "$m").md" -o "$(basename "$m").docx" --resource-path=.:../capturas --toc --toc-depth=2 -M toc-title="Contenido")
    echo "$m.docx"
done
