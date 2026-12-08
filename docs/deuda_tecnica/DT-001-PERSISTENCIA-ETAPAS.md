# DT-001 — Persistencia de etapas fuera de PostgreSQL

- **Origen:** ADR-001. **Prioridad:** alta. **Estado:** abierta. **Responsable de la decisión:** autoridad institucional del modelo de datos.

## Deuda
Las etapas RF, FA, DP y CA (con la bandera activa) viven en JSON privado en lugar de PostgreSQL por falta de estructura autorizada. Debe migrarse a PostgreSQL cuando se autorice una estructura.

## Qué se necesita autorizar
Un lugar relacional para registrar «autorización de etapa de captura» por solicitud con fecha y hora (por ejemplo, la ampliación del catálogo/tabla de eventos o una tabla de evidencia de etapas). No se implementa nada sin esa autorización.

## Plan de sustitución (preparado)
1. Implementar `RepositorioEtapasPostgres` (interfaz `RepositorioEtapas`). 2. Importar las evidencias JSON confirmadas conservando fecha y hora originales (idempotente). 3. Conmutar y ejecutar en paralelo (lectura doble) con verificación. 4. Retirar el JSON tras un periodo de conciliación.

## Riesgos residuales
| Riesgo | Mitigación vigente | Pendiente |
|---|---|---|
| Actualización que sustituya el almacenamiento | Ubicación externa, validación posterior, inventario SHA-256, diagnóstico | **Comprobar `despliega-app`** (institucional) |
| Pérdida física de un archivo | Respaldo coordinado; diagnóstico de «pérdida probable»; no se reconstruye | Respaldo/replicación del almacén en producción |
| Restauración no coordinada (FA/CA sin rastro relacional) | `tras-restauracion`, huérfanas/ambiguas, respaldo conjunto | No detectable en todos los casos |
| PITR en el mismo clúster (xids reutilizados) | `anfeca:etapas tras-restauracion` obligatorio | Procedimiento institucional de PITR |
| Acceso no autorizado a archivos | Permisos 0750/0640, fuera de `public/`, diagnóstico | Verificar propietario/SELinux en el servidor |
| Dependencia de `pg_xact_status` | Sondeo automático; se desactiva sola | Probar en PostgreSQL 18.6 |
| Otros JSON auxiliares heredados (procedencia, auditoría, transferencias, incidencias) | Misma infraestructura y controles | Registrar su propia deuda (DT-002) |

## Criterio de cierre
Estructura relacional autorizada, migración verificada y retiro del JSON.
