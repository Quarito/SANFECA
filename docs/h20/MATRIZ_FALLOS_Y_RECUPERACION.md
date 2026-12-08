# H-20 · Matriz de fallos y recuperación (resultados REALES: procesos PHP, `kill -9`, PostgreSQL 16.15, laboratorio)
Suite: `scripts/anfeca_verificacion/laboratorio/pruebas_h20_fallos.php` — 26/26. Evidencia: `evidencias/regresion_php_etapas_json_ACTIVO.txt`.

| Escenario | Qué ocurre | Resultado verificado |
|---|---|---|
| Commit normal | evidencia pendiente → confirmada | confirmada, fecha/hora originales, 0 filas nuevas con IDs 1-6 (F01) |
| Repetición | idempotente | misma fecha/hora/operación, una sola entrada (F02) |
| Evento histórico | se reconoce por sigla | origen «histórica», sin JSON ni filas nuevas (F03) |
| Rollback de PostgreSQL | pendiente queda en disco | nunca cuenta; la lectura la descarta (xid «aborted») (F04) |
| Almacenamiento no disponible | la escritura lanza | TODA la transacción se revierte (cambio relacional y evidencia) (F05) |
| Muerte del proceso ANTES del commit | `kill -9` con transacción abierta | pendiente no cuenta; se descarta («aborted») (F06) |
| Muerte DESPUÉS del commit, antes de confirmar | `COMMIT` real y `kill -9` | pendiente en disco; la lectura la confirma («committed») con fecha/hora originales, aunque FA/CA no cambien datos relacionales (F07) |
| Fallo al confirmar el JSON tras el commit | bloqueo no disponible | la operación NO se pierde; se confirma al restablecer el almacén (F08) |
| Concurrencia | 6 procesos, misma etapa | una sola evidencia, 6 respuestas correctas (F09); 4 etapas distintas en paralelo: las 4 se conservan (F09b) |
| Transacción abierta (reinicio en curso) | xid «in progress» | no cuenta; al revertirse se descarta (F10) |
| JSON truncado / alterado a mano | detección por parseo y huella | «corrupta»; no se confirma ni se sobrescribe; lo histórico sigue vigente (F11, F12) |
| Restauración COORDINADA (pg_dump \| psql + almacén del mismo instante) | otra OID y xids | lo confirmado sigue confirmado (F13) |
| Base restaurada a un punto anterior con almacén posterior | pendiente de otra base | «ambigua»: NO se confirma; huérfanas y ambiguas reportadas (F14, F14b) |
| Integridad global | | 0 filas nuevas en IDs 1-6; c_estado_solicitud intacto (F15, F16) |

## Límites que NO se resuelven con el modelo actual (documentados, no ocultos)
1. **Evidencia CONFIRMADA y restauración no coordinada**: si la base se restaura a un instante anterior y el almacén conserva una autorización FA/CA confirmada, no es distinguible (FA y CA no dejan rastro relacional). Mitigación: respaldo coordinado obligatorio y `anfeca:etapas tras-restauracion`.
2. **Pérdida física del archivo** tras la confirmación (fallo de disco sin respaldo): la autorización de FA/CA/DP/RF solo-JSON se pierde. Mitigación: respaldo del almacén junto con la base.
3. **PITR dentro del mismo clúster** (misma OID de base) puede reutilizar xids: tras cualquier PITR ejecutar `anfeca:etapas tras-restauracion` antes de abrir tráfico.
4. **No se probó** en PostgreSQL 18.6, PHP 8.3.37 ni PHP 8.5.12 (laboratorio: PG 16.15, PHP 8.3.6), ni con `despliega-app` (bloqueante).
Por estas razones la persistencia JSON queda **apagada por omisión** (`ANFECA_ETAPAS_JSON=false`) hasta la aceptación y la comprobación del despliegue.
