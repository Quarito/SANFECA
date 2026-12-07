# Referencia de fuentes originales 8097 — 7 de diciembre de 2026

Esta rama es material de conciliación, NO una aplicación desplegable ni una rama de producción. Parte de de6a2232d171eccd858232863dc71a999e725f6f. No hacer merge global de esta rama sobre la rama de Claude.

Origen: ANFECA_8097_FUENTES_20261207_072358.tar.gz e inventario SHA256 entregados por la responsable del proyecto. Se verificaron el archivo original y las huellas de sus 330 archivos. Se seleccionaron 280 archivos textuales, sin alterar sus bytes; se excluyeron 40 recursos de public/build/assets, ocho imágenes, un favicon y un DOCX institucional. Se conservaron ambos manifiestos compilados solo como referencia. Preservar los binarios originales y los formatos institucionales que correspondan en el candidato y regenerar public/build desde las fuentes conciliadas. El TAR de referencia no es un instalador.

No incluye .env, credenciales de despliegue, storage, documentos reales de solicitantes, dumps, SQL, respaldos, vendor, node_modules, logs o cachés. Se efectuó una revisión estática básica de secretos, no una certificación exhaustiva. Puede contener identificadores de entorno de pruebas en código experimental: NO trasladarlos a la entrega funcional. La referencia no autoriza modificaciones estructurales.

## Extraer desde cualquier clon del repositorio (Linux)

```bash
set -euo pipefail
git fetch origin referencia/anfeca-8097-20261207
REF=origin/referencia/anfeca-8097-20261207
TMP=$(mktemp -d)
TAR="$TMP/ANFECA_8097_REFERENCIA_FUENTES.tar.gz"
for N in 01 02 03 04 05 06; do
    git show "$REF:docs/fuentes-8097/parte-$N.b64"
done | base64 -d > "$TAR"
printf '%s  %s\n' '511430b90b4fad1af918c9309c5ac5e55c7587001fc22abee562d2dff3825ee6' "$TAR" | sha256sum -c -
mkdir "$TMP/8097"
tar --no-same-owner -xzf "$TAR" -C "$TMP/8097"
test "$(find "$TMP/8097" -type f | wc -l)" -eq 280
printf 'Fuentes de referencia: %s\n' "$TMP/8097"
```

Las seis partes fueron recuperadas de GitHub y comparadas byte por byte en su representación base64 con las fuentes preparadas. SHA256 del TAR de referencia: 511430b90b4fad1af918c9309c5ac5e55c7587001fc22abee562d2dff3825ee6.

## Conciliación

Comparar TODOS los 280 archivos contra la rama integracion/anfeca-cierre-coordinacion. Clasificar idénticos, diferentes, faltantes y cambios nuevos exclusivos de Claude. Las diferencias de bytes no implican fallos funcionales. No copiar masivamente sobre la rama de trabajo. Conservar ambas aportaciones, integrar por funcionalidades y probar. Excluir docs/fuentes-8097 y docs/reconstruccion-8097 del paquete institucional.

Referencia local de arquitectura: 21 componentes Vue, 52 archivos Blade (26 en Coordinación), 10 Blade de Coordinación con etiquetas script (13 etiquetas en total) y nueve con estilos incrustados. No todas las etiquetas script son necesariamente lógica interactiva; distinguir montaje y carga de recursos de código de comportamiento. Homologar Vue sin reescribir innecesariamente Solicitantes; Blade únicamente como envoltura, datos iniciales y excepciones no interactivas justificadas.
