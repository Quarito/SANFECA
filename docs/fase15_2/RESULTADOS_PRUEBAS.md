# Fase 15.2 · Resultados de pruebas (candidato 1.0.8-rc2-qa)

Entorno: **laboratorio** (PHP 8.3.6, PostgreSQL 16.15, Chromium/Playwright, datos ficticios). **No** se ejecutó en PHP 8.3.37, PHP 8.5.12, PostgreSQL 18.6, PHP-FPM ni en el 8097: la validación institucional sigue **pendiente**.

Tipo: **REAL** = ejecución contra aplicación y PostgreSQL de laboratorio; **ESTÁTICA** = inspección/verificación de archivos; **SIMULADA** = fallos inyectados (kill -9, restauración).

## Regresión PHP completa (`ejecutar_regresion.sh` + `pruebas_h20_operacion.sh`), ejecutada con `ANFECA_ETAPAS_JSON=false` y con `=true`

| Bloque | Tipo | Bandera false | Bandera true |
|---|---|---|---|
| C5 antecedentes / confirmación / correcciones / recepción / coordinadores / dashboard / solicitantes | REAL | 22 · 32 · 23 · 14 · 21 · 13 · 23 → 0 fallas | idéntico, 0 fallas |
| AUD-01..11 y transferencia transparente | REAL | 58 → 0 | 58 → 0 |
| R04 coordinación (acuses original/actualizado, zonas) | REAL | 71 → 0 | 71 → 0 |
| Fase 14 coordinación (menú, visor, estado Completada, seguimiento JSON, alcance por zona) | REAL | 31 → 0 | 31 → 0 |
| Fase 14 evaluaciones numéricas (existentes) | REAL | 30 → 0 | 30 → 0 |
| H-20 fallos y recuperación | REAL/SIMULADA | 26 → 0 | 26 → 0 |
| H-20 aceptación (flujo HTTP real) | REAL | 37 → 0 | 37 → 0 |
| Cédula profesional (estructura y transferencia) | REAL | 63 · 67 → 0 | 63 · 67 → 0 |
| H-20 operación (inventario, respaldo/restauración, validación) | SIMULADA | 22 → 0 | 22 → 0 |

## Navegador (Chromium)

| Suite | Resultado |
|---|---|
| Fase 14 navegador + **F152-O01a/b (OBS-01)** + **F152-O04 (OBS-04)**, sin errores de consola | 22/22, 0 fallas (REAL) |
| H-20 navegador con bandeja JSON activa (DP/CA desde la interfaz del solicitante) | 6/6, 0 fallas (REAL) |
| `pruebas_s2_navegador.js` (flujo de solicitante UI) | **No re-ejecutada**: exige un estado de datos previo que no se reconstruyó; los flujos de Solicitantes se cubren con C5-solicitantes y la regresión HTTP. Ningún archivo de Solicitantes cambió en esta fase (ESTÁTICA) |

## Controles específicos de la fase

| Control | Tipo | Resultado |
|---|---|---|
| OBS-01: columna «Estado de solicitud», filtro «Situación del registro», insignias solo En borrador/Enviado/Completado/Sin solicitud | REAL | OK |
| OBS-02: `EvaluacionesTabla` montado desde `app.js`; rutas GET/POST operativas | REAL | OK (suite F14 evaluaciones) |
| OBS-03: manifiesto Vite con todos sus recursos presentes; ninguna compilación del 8097 reutilizada | ESTÁTICA | OK |
| OBS-04: `coord-tabla`, `coord-boton`, `coord-insignia ev-resultado`, columna de acciones | REAL | OK |
| Reglas de evaluación íntegras (mín. 2 000, máx. 5 000, arts. 13/14 «Pendiente de dictamen», sin dictámenes/certificados) | REAL | N09–N18 OK |
| Archivos de Solicitantes modificados en la fase | ESTÁTICA | 0 |
| `GeneradorAcuse`, `PublicacionAcuse`, `PdfNativo` | ESTÁTICA | sin cambios (ver comparación vs TAR 1.0.7) |

## Notas de honestidad
* Las primeras ejecuciones del navegador de Fase 14 fallaron por **datos del laboratorio** (catálogo documental ausente, evaluaciones previas de otra suite): se reconstruyó el estado con las propias suites y se repitió; no se modificó ninguna aserción para forzar el resultado (solo se corrigió la ruta del botón Guardar a `.ev-guardar` por OBS-04).
* Inferencia pendiente de cotejo: línea `estado_general` de `SeguimientoController::api` (ver conciliación §4).
