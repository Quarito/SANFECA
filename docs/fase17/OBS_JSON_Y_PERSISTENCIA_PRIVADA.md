# OBS-JSON · Seguimiento y observación (sin falla confirmada)

La 1.0.8 se desplegó en producción **sin errores reportados relacionados con JSON**; este asunto **no es una falla confirmada**: permanece **en observación**. No se reconstruyó H-20 ni se modificó el almacenamiento que funciona.

## 1. Incluida · configurada · efectiva · verificada
| Funcionalidad | Incluida en el código | Configurada **por omisión** | Efectiva (condición) | Verificada (laboratorio) | Cómo se ve en producción |
|---|---|---|---|---|---|
| Etapas RF/FA/DP/CA en JSON (H-20) | Sí (1.0.8) | **false** (`ANFECA_ETAPAS_JSON`) | Solo si la bandera es true **y** PostgreSQL ofrece `pg_xact_status` | H-20 fallos 26, aceptación 37 y navegador 6/6, con bandera activa y apagada | Admin → *Estado del sistema*: «configurada → efectiva» |
| Autorización de datos en JSON (ADR-003) | Sí (Fase 17) | **false** (`ANFECA_AUTORIZACION_JSON`) | Misma condición | F17 autorización 20/37 | Ídem |
| Confirmación de antecedentes | Sí | false (`ANFECA_CONFIRMACION_ANTECEDENTES`) | Con la bandera | C5 | `.env` |
| Dictámenes demostrativos | Sí (RC3) | false (`ANFECA_DICTAMENES_DEMO`) | Con la bandera | F16 | Menú |
**Estado efectivo en producción: desconocido** (no se consultó). Lo que el código entrega «apagado» se informa explícitamente en el módulo Admin; no hay funcionalidades entregadas silenciosamente desactivadas. **No se cambió ningún valor predeterminado.** Sobre banderas nuevas: `ANFECA_AUTORIZACION_JSON` (Fase 17, ya publicada) se justifica en ADR-003 (la lectura reconoce siempre la evidencia; la escritura nueva queda apagada hasta autorización); el módulo Admin **no** añade banderas (su acceso lo concede el rol y los privilegios).

## 2. Inventario JSON (continúa DT-002)
| # | Ruta relativa al almacén | Mecanismo | Clave | Estado |
|---|---|---|---|---|
| 1 | `etapas/s{solicitud}.json` | `EtapasSolicitud` | solicitud | H-20 |
| 11 | `autorizacion_datos/p{persona}.json` | `AutorizacionDatos` | **persona** | Fase 17 (nuevo) |
| 2-8 | `procedencia/`, `auditoria-certificados/`, `transferencias-pendientes/`, `incidencias/`, `confirmaciones/`, `acuses/…` | ver `docs/deuda_tecnica/DT-002-PERSISTENCIA-AUXILIAR.md` | — | sin cambios |

## 3. Integridad, concurrencia, respaldo y recuperación
* Escritura atómica (temporal + fsync + rename + fsync del directorio) y `flock` por archivo (`AlmacenPrivado`); huella de integridad por entrada; `db_oid` y testigo de commit; lectura que lanza ante corrupción; fail-closed (no reconstruye ni sobrescribe).
* Concurrencia probada: etapas (matriz de fallos H-20), autorización (4 procesos), recuperación de contraseñas (2 usos simultáneos).
* Respaldo/recuperación: `scripts/operacion/respaldo_coordinado.sh` (PostgreSQL + almacén del mismo instante); `anfeca:etapas …` y `anfeca:autorizacion …` (`diagnosticar`, `recuperar`, `tras-restauracion`, `exportar-…`).
* Diagnósticos de solo lectura **en el módulo Admin** (*Diagnóstico*, *Estado del sistema*, *Incidencias*): archivos, pendientes, ambiguos, corruptos, huérfanos, permisos del almacén, ubicación fuera de `public/`.

## 4. Riesgos que siguen abiertos
Persistencia entre despliegues (que una actualización no sustituya el almacén; REGLAS_DESPLIEGUE), almacenamiento compartido entre nodos, respaldos coordinados y la dependencia de rutas fijas de acuses (DT-002 #7/#8). La decisión de migrar a PostgreSQL requiere autorización institucional.
