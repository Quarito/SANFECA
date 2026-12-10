# Fase 18 · Evidencia Excel obligatoria en Evaluaciones

## Regla
Toda evaluación **con puntuación** exige un libro Excel validado: certificación inicial (0–5000, aprobación ≥ 2000) y refrendo numérico. El servidor rechaza el puntaje sin evidencia (`422`, «Debes cargar el archivo Excel que respalda la evaluación antes de guardar el puntaje»); Guardar permanece inhabilitado en Vue hasta que el archivo esté «cargado y validado».
**No requieren evidencia**: refrendo por artículo 13/14 (incisos incluidos), que conserva su evaluación sin puntuación (`EvaluacionNumerica::requierePuntuacion() = false`). No hay modalidades con obligatoriedad indefinida en el modelo.

## Validación (servidor) — `ValidadorExcelEvidencia`
Solo `.xlsx`. Se rechazan: vacío, ejecutables (`MZ`/ELF/`#!`), `.xls` (binario heredado: no verificable sin intérprete), `.xlsm/.xlsb` y cualquier libro con `vbaProject`/`macroEnabled`, cifrados (contenedor OLE), renombrados (extensión ≠ estructura: sin `[Content_Types].xml`/`xl/workbook.xml`), corruptos (ZIP/XML inválidos), con vínculos externos/ActiveX/objetos incrustados/ejecutables internos, bombas ZIP (> 1500 entradas, > 150 MB descomprimidos o razón > 250), libros sin datos y tamaño > `ANFECA_EVIDENCIA_MAX_BYTES` (10 MB por omisión; no modifica límites de PHP/Apache). Las dimensiones se leen en flujo (`listWorksheetInfo`): no se evalúan fórmulas, no se siguen enlaces, sin servicios externos.

## Almacenamiento privado (sin tablas ni columnas nuevas)
`evaluaciones/solicitud_<id>/evidencias/` dentro del almacén privado (`AlmacenPrivado::ruta()`, protegido H-20, no modificado): `tmp_<token>.xlsx|json` (temporal) y `ev_<evaluación>.xlsx|json` (definitiva). El nombre original no forma parte de la ruta. Metadatos: solicitud, evaluación, nombre normalizado, tamaño, SHA-256, fecha/hora, usuario, versión, puntaje, estado, testigo de transacción. Índice `evaluaciones/hashes.json` (SHA-256 → solicitud) rechaza un archivo que ya respalda **otro folio**. Permisos 640/750. Nunca en `public/`, no viaja en el TAR.

## Consistencia evaluación ↔ evidencia
`recibir` (temporal validado) → `preparar` (dentro de la transacción de la evaluación, con la solicitud bloqueada `FOR UPDATE`: copia + metadato *pendiente* + `pg_current_xact_id()`) → `confirmar` (tras el COMMIT: *confirmada*, índice de hash, retiro del temporal) → `compensar` (si la transacción falla se elimina lo preparado y se conserva el temporal para reintentar) → `resolver` (reconciliación perezosa: *pendiente* con evaluación existente → confirma; transacción abortada → purga). Guardado idempotente (un segundo envío recibe 409). Los indicadores solo cambian cuando la respuesta exitosa confirma la evaluación.

## Consulta y descarga
`GET /coordinacion/evaluaciones/{id}/evidencia`: autenticada, con `ConsultaSolicitudes::permite` (alcance por zona) y `consultar_expedientes`; verifica SHA-256 antes de entregar. Evaluaciones históricas: no se modifican ni se les fabrica evidencia («Evaluación histórica sin evidencia Excel»).
