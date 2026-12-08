# H-20 · Informe de implementación (1.0.8 candidato — NO PRODUCCIÓN)
Rama `integracion/anfeca-h20-1.0.8`. Base: Fase 14 + TAR institucional 1.0.7 auténtico (SHA-256 `89a4ef26…888fc`, 364 archivos) por fusión de tres vías de los 10 archivos de la integración urgente de la liga de evidencias, más `EstadoSolicitud` recuperado del 8097. Detalle en `DISENO_H20.md`, `MATRIZ_FALLOS_Y_RECUPERACION.md`, `INSTALACION_REVERSION_RESPALDO.md`, `DIFERENCIAS_vs_FASE14.txt`.

## Estado de los requisitos
| Requisito | Estado |
|---|---|
| BO→7, EN→8, CO→9 en nuevas escrituras; BO=5/EN=3 históricos reconocidos por sigla | Hecho y probado (A01, A02, A23) |
| RF/FA/DP/CA sin nuevas filas con IDs 1-6 | Hecho **con la bandera activa**; apagada por omisión (A03, A24, F15) |
| Evidencia JSON idempotente, con fecha/hora originales, lectura histórica, detección de corrupción | Hecho (F01-F03, F11-F12) |
| Consistencia PG ↔ archivos | Resuelta con testigo de commit `pg_xact_status`; límites en la matriz |
| Consumidores (refrendo, formación y bloqueo, documentos, compromiso, envío, acuses, transferencia, consulta, seguimiento, indicadores, recepción, evaluaciones) | Actualizados vía `Tramites`/`ConsultaSolicitudes`; probados por el flujo HTTP real (A04-A12, A26) |
| Estado 9 solo con integridad electrónica y física | Hecho (A13-A16) |
| Evaluaciones: puntuación en primera vez y refrendo normal; arts. 13/14 con NULL | Hecho (A17-A22) |
| Sin Evaluadores, dictamen, actas, emisión | Respetado |
| Sin tablas/columnas/llaves/índices/secuencias/catálogos | Respetado; ningún `INSERT` de catálogo en la aplicación |
| PHP 8.3.37 / 8.5.12 | **No verificado** (laboratorio PHP 8.3.6) |
| Despliegue institucional conserva el almacenamiento | **BLOQUEANTE sin comprobar** |

## Pruebas ejecutadas (laboratorio, datos sintéticos, PostgreSQL 16.15)
- Regresión PHP completa con etapas JSON **apagadas** y **activas**: C5 (22+32+23+14+21+13+23), AUD 58, R04 71, Fase 14 31, Evaluaciones 30, matriz H-20 26, aceptación H-20 28, cédula 63/63/67 — 0 fallas en el modo activo; en el modo apagado hubo **una falla intermitente** (C5-55, incidencias abiertas) que se observó una vez y no se reprodujo en la corrida con etapas activas ni en las corridas previas; sigue pendiente de diagnóstico.
- Navegador (Chromium): coordinación 48/48, solicitantes 15/15, Fase 14 19/19 (etapas JSON apagadas, que es la configuración por omisión).
- Ajustes de pruebas por reglas institucionales de 1.0.7: liga de evidencias obligatoria al cambiar a primera vez/refrendo normal y al guardar documentos.

## Limitaciones y pendientes
1. `ANFECA_ETAPAS_JSON` no debe activarse hasta comprobar `despliega-app` (respaldo/rollback conservan `storage/app/private/anfeca`).
2. Los navegadores no se ejecutaron con la bandera activa (sí el HTTP real).
3. `EtapasSolicitud` guarda evidencia por solicitud; no hay purga ni rotación (los archivos son pequeños).
4. Vue final OBS04 y manifiesto final del servidor no se recuperaron: los compilados se regeneran desde las fuentes conciliadas; **cotejar contra el 8097 antes de desplegar**.
5. La integración de `EvaluacionesController`/`EvaluacionesTabla` parte de Fase 14 (con las reglas del 8097 portadas); la versión PRE-OBS04 recuperada no sustituyó nada. OBS-01/02/03 (badges, registro del componente, recursos Vite) deben cotejarse con el servidor.
6. No se generó TAR institucional 1.0.8 (instrucción expresa) ni se publicó en 8097/producción.
