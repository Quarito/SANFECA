# ANFECA · Fase 14 — Informe de ejecución (candidato 1.0.7 · CANDIDATO DE PRUEBAS — NO PRODUCCIÓN)

Rama: `integracion/anfeca-fase14` (desde `integracion/anfeca-conciliacion-vue` @ `dc3952f`). No se tocó el 8097 ni producción; no hay DDL, migraciones ni inserciones de catálogo. Todas las pruebas se ejecutaron en laboratorio (PHP 8.3.6, PostgreSQL 16.15, datos ficticios). **No se probó en PHP 8.3.37, PHP 8.5.12, PostgreSQL 18.6 ni PHP-FPM.**

## 1. Estado por hallazgo
| Hallazgo | Estado | Evidencia |
|---|---|---|
| Reconciliación del TAR | Hecho (`reconciliacion/RECONCILIACION_TAR.md`) | 33 archivos del 8097 recuperados |
| H-20 estados vs etapas | **Parcial por diseño** (sin regularizar producción): estado administrativo derivado (En borrador/Enviada/Completada) + seguimiento JSON; los eventos BO/RF/FA/DP/CA/EN/CO se conservan como compatibilidad histórica | `ESTADOS_DEPENDENCIAS.md`, F14-22..31 |
| H-01 menú | Hecho | F14-01..03, N01; capturas `30_menu_*` |
| H-02 menú ampliado | Hecho (220 → 280 px) | F14-04, N02 |
| H-03 visor en borrador | Hecho; sin descarga; `descargar` ignorado | F14-05..14 |
| H-04 edición en borrador | Hecho (servicio y banderas de ficha); recorrido de cada formulario en borrador no automatizado campo por campo | F14-15..19 |
| H-05 acuse | Hecho: borrador no genera acuse/versión/pendiente; enviadas conservan versionado (formato R02 del 8097) | F14-20, R04 |
| H-06 encabezados | **Pendiente** (no se rediseñó) | — |
| H-07 consecutivo | Hecho | EV-23..27, N06 |
| H-08/H-09 numérica y 2 000 | Hecho | EV-01..17, N09..N17 |
| H-10 todas las modalidades | **Impedimento**: no hay regla institucional de modalidades sin puntuación; todas capturan puntuación; lista `modalidades_sin_puntuacion` vacía | `PENDIENTES_E_IMPEDIMENTOS.md` |
| H-11 filtro | Hecho | EV-09/10, N07 |
| H-12 Completada | Hecho en bandeja, detalle, indicadores y filtros | F14-22..26, N03..N05 |
| H-13 integridad / CO | Parcial: la elegibilidad exige además documentación electrónica completa; no se rediseñó la recepción | EV-05..07 |
| H-14 elegibilidad | Hecho (re-comprobada al guardar con bloqueo) | EV-06, EV-18 |
| H-15 persistencia | Hecho en `evaluacion`; **dictamen no integrado** (tipo_dictamen vacío) y folio de evaluación sin formato institucional | EV-13..15, EV-30 |
| Certificados/refrendos | Sin cambios: la aprobación NO emite certificado | EV-28/29 |
| Auditoría de catálogos | Hecha (`auditoria-catalogos/`), solo lectura | comando `anfeca:auditar-catalogos` |
| Zonas (§7) | Sin cambios; se mantiene `institucion.inst_zona` y alcance en `AlcanceZona` | R04 ZON-* |
| COORD-07 (8097) | Adoptado: acceso no autorizado a Coordinación cierra sesión y redirige | `RECONCILIACION_TAR.md` — **riesgo**: un solicitante que abra una URL de coordinación pierde la sesión |

## 2. Pruebas ejecutadas (resultado real)
PHP: C5 148 (22+32+23+14+21+13+23) + concurrencia · AUD 58 · R04 71 · Fase 14 coordinación 31 · Fase 14 evaluaciones 30 · cédula 63 y 67 — **0 fallas**.
Navegador (Chromium): coordinación 48/48 · solicitantes 15/15 · Fase 14 19/19. Estructura PostgreSQL idéntica (tablas, columnas, restricciones, índices, secuencias) antes/después (`evidencias/huella_*`).
Cambios en pruebas por decisiones del 8097: COORD-07 (302 en lugar de 403), formato de acuse R02 (ACU-10a), nuevo diseño de formación y certificados (NAV-12..27). Un fallo intermitente (C5-55) se debió a reutilizar el almacén privado entre corridas: se aísla por suite.
