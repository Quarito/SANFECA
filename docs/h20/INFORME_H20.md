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

---
# Fase 15 · Robustecimiento y cierre de H-20 (continuación desde `c8bb389`)

La persistencia JSON se **acepta como excepción arquitectónica controlada** (ADR-001). `ANFECA_ETAPAS_JSON=false` por omisión. No se creó ninguna estructura relacional ni se modificó catálogo alguno.

## Implementación
- `RepositorioEtapas` (interfaz) + `RepositorioEtapasArchivo`: `EtapasSolicitud` ya no conoce el medio de almacenamiento (DT-001: sustituible por PostgreSQL con autorización).
- **Fail-closed:** evidencia corrupta, alterada o ambigua bloquea nuevas autorizaciones y el avance del expediente (formación, documentos, compromiso, refrendo y envío); nunca se reconstruye ni desbloquea.
- `anfeca:etapas diagnosticar`: ubicación, escribibilidad, permisos abiertos, almacén dentro de `public/` o del directorio de la versión, archivos corruptos/huérfanos/ambiguos/pendientes viejos y **pérdida probable** (solicitud enviada con la 1.0.8 sin evidencia). `ubicaciones` para los scripts.
- `scripts/operacion/`: inventario SHA-256, comparación de inventarios, respaldo coordinado (PostgreSQL + almacén + documentos + RESPALDO.sha256, sin sobrescribir), restauración coordinada **solo en destino nuevo** con confirmación, validación posterior, verificación de ambiente (PHP, extensiones, PostgreSQL, testigo de commit), escaneo estático PHP 8.4/8.5 y verificación de recursos Vite. Ninguno modifica `despliega-app` ni actúa sobre servidores.
- Reglas y políticas permanentes en `docs/arquitectura/`, `docs/deuda_tecnica/`, `CLAUDE.md` y `AGENTS.md`.
- Diagnóstico **C5-55**: era una intermitencia de la prueba (el `glob()` devolvía a veces la incidencia no verificada, ≈50 %), no del producto; corregida (8/8 corridas consecutivas correctas).
- Catálogos: `anfeca:auditar-catalogos` reconoce 7/8/9 como autorizados y 1-6 como históricos incorporados; `anfeca:catalogos` ya no inserta estados.

## Validación de laboratorio (PHP 8.3.6, PostgreSQL 16.15, datos sintéticos)
| Control | Resultado |
|---|---|
| Regresión PHP completa, `ETAPAS_JSON=false` | C5 148, AUD 58, R04 71, F14 31, Evaluaciones 30, H-20 fallos 26, aceptación 37, cédula 63/63/67 — 0 fallas |
| Regresión PHP completa, `ETAPAS_JSON=true` | Mismos conjuntos — 0 fallas |
| Navegador (Chromium) con la bandera activa en el servidor | Coordinación 48/48, solicitantes 15/15, Fase 14 19/19, **H-20 6/6** (DP y CA guardados desde la interfaz → JSON, sin filas 1-6) |
| Pérdida, corrupción y recuperación | Aceptación A28-A36 (archivo perdido detectado y no reconstruido, corrupto/ambiguo fail-closed, permisos) y matriz de fallos 26 |
| Actualización, pérdida, restauración y reversión simuladas | `pruebas_h20_operacion.sh` 22/22 (almacén externo sobrevive; almacén interno perdido se detecta; restauración idéntica por SHA-256; respaldo alterado rechazado; reversión idempotente legible por la 1.0.7) |
| Compatibilidad PHP | `php -l` de 8.3.6 sin errores; escaneo estático 8.4/8.5: sin hallazgos reales (1 falso positivo en un comentario) |
| Compatibilidad PostgreSQL | Probado en 16.15; el testigo exige ≥ 13 (`pg_xact_status`, `pg_current_xact_id`) |
| Catálogos | `anfeca:auditar-catalogos` ejecutado en laboratorio |
| TAR 1.0.7 vs GitHub | 312 idénticos / 35 distintos / 2 solo en TAR (`CONCILIACION_TAR_1_0_7.md`) |
| OBS-01..04, matriz H-01..H-20 | `VERIFICACION_OBS01_OBS04.md`, `MATRIZ_H01_H20.md` |

## Validación institucional — NO realizada (requiere acceso; comandos reproducibles)
En el servidor (solo lectura salvo el respaldo, que no modifica datos):
```bash
bash scripts/operacion/verificar_compatibilidad.sh            # PHP 8.3.37/8.5.12, extensiones, PostgreSQL 18.6, pg_xact_status, diagnóstico
php scripts/operacion/escaneo_compatibilidad_php.php
bash scripts/operacion/verificar_recursos_vite.sh http://127.0.0.1:8097
php artisan anfeca:auditar-catalogos --json > auditoria_catalogos_8097.json
bash scripts/operacion/inventario_persistente.sh /ruta/fuera_del_paquete/inventario_antes.sha256
bash scripts/operacion/respaldo_coordinado.sh /ruta/nueva/respaldo_YYYYMMDD --mantenimiento
# tras actualizar con despliega-app (sin modificarlo):
bash scripts/operacion/validar_posterior.sh /ruta/fuera_del_paquete/inventario_antes.sha256
```
Impedimento exacto: `/usr/local/bin/despliega-app certificacion` no existe en el 8097 ni puede inspeccionarse desde aquí; PHP 8.3.37, PHP 8.5.12 y PostgreSQL 18.6 no están instalados en el laboratorio (PHP 8.3.6, PostgreSQL 16.15).

## Riesgos residuales y deuda técnica
Ver `docs/deuda_tecnica/DT-001-PERSISTENCIA-ETAPAS.md` y `MATRIZ_FALLOS_Y_RECUPERACION.md`: depende del almacenamiento privado en cada actualización; pérdida física del archivo = pérdida de la autorización (detectada, no reconstruida); restauración no coordinada y PITR no siempre detectables para FA/CA; otros JSON auxiliares heredados (DT-002 por registrar).

## Bloqueadores
1. Comprobación de `despliega-app` (conservación del almacenamiento privado en actualización y rollback). 2. Validación en PHP 8.3.37/8.5.12 y PostgreSQL 18.6. 3. Cotejo de OBS-01/04 y del manifiesto final con el servidor. 4. Contenido original autorizado de los catálogos. Sin TAR definitivo ni despliegues (instrucción vigente).
