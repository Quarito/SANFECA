# ANFECA · COORD-013 a COORD-018 (bandeja de solicitudes) · SOLO PARA 8097

Contenido: 3 archivos de código (`archivos/app`, `archivos/resources`), recursos Vite compilados (`archivos/public/build`),
`HUELLAS_ORIGINAL.sha256` (SHA-256 esperado de los 3 archivos antes de aplicar), `diff/` y `aplicar_coordinacion.sh`.
No incluye .env, SQL, datos, vendor ni node_modules. No ejecuta migraciones, seeders ni SQL. No reinicia servicios.

## Aplicar (en 132.247.218.60, solo /var/www/ANFECA_8097)
```bash
sha256sum -c SHA256SUMS_ANFECA_COORDINACION_CO013_CO018.txt        # junto al .tar.gz
tar -xzf ANFECA_COORDINACION_CO013_CO018.tar.gz && cd ANFECA_COORDINACION_CO013_CO018
bash aplicar_coordinacion.sh --verificar /var/www/ANFECA_8097      # no modifica nada
bash aplicar_coordinacion.sh --simular   /var/www/ANFECA_8097      # lista lo que cambiaría
bash aplicar_coordinacion.sh --aplicar   /var/www/ANFECA_8097      # respaldo en /var/www/respaldos_coordinacion_CO013_CO018/<fecha>
```
Se detiene si algún archivo tiene modificaciones locales distintas de la base esperada.

## Revertir
```bash
bash aplicar_coordinacion.sh --revertir /var/www/ANFECA_8097
```
Restaura los 3 archivos y `manifest.json` desde el respaldo y retira los recursos Vite nuevos.

## Cambios
- COORD-013: se retira la leyenda «Participación… Calificación… Convocatoria…» de la bandeja.
- COORD-014: filtro «Área de conocimiento» (catálogo `area_certificacion`, vía `solicitud.soli_id_area_certificacion`).
- COORD-015: filtro «Tipo de personal académico» (catálogo `tipo_personal_academico` activos; siglas PTC/PMT/PAES deducidas de la descripción; el filtro muestra la descripción real). Solo consulta administrativa.
- COORD-016: tabla a 13 px, anchos por contenido, desplazamiento horizontal dentro del contenedor.
- COORD-017: Núm., Folio y Nombre fijos (Nombre pasa a la 3.ª columna; en ≤720 px solo Núm. y Folio quedan fijos).
- COORD-018: ambos filtros nuevos se aplican en backend sobre la consulta ya restringida por zona, antes de la paginación; valores fuera del catálogo responden 422.

## Pruebas a ejecutar en 8097 (no ejecutadas aquí: no hay PostgreSQL)
1. Bandeja carga sin error 500; filtros nuevos y combinados con Estado, Modalidad, Organismo, Zona, Institución y búsqueda.
2. Orden, paginación, limpiar filtros y resultado vacío.
3. Con un coordinador regional: ningún filtro amplía su zona; `?zona=` ajena responde 403.
4. Columnas fijas y sin desbordamiento de página en ancho de escritorio y ≤720 px.
5. Expediente, acuse y dashboard sin cambios.
