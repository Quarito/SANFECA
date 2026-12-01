# Bitácora técnica acumulativa · ANFECA (versión de producción 1.0.4; desarrollo hacia 1.0.5)

Estados: Pendiente · En desarrollo · Implementado · Probado en laboratorio · Pendiente de auditoría independiente · Validado en 8097 · Autorizado para producción · Liberado en producción.

| ID | Requerimiento | Fecha | Origen | Rama | Commit | Archivos | Solución | Pruebas / resultado | Limitaciones | TAR · SHA-256 | Estado |
|---|---|---|---|---|---|---|---|---|---|---|---|
| COORD-013 | Retirar leyendas técnicas de la bandeja | 2026-12-01 | Maestro 8097 (paquete 20261201_112027) | desarrollo/coord-013-018-v1.0.5 | commit «feat(coordinacion)» | `BandejaSolicitudes.vue` | Se elimina la nota; dashboard no se toca | Interfaz simulada: OK | Sin PostgreSQL | `ANFECA_COORDINACION_CO013_CO018.tar.gz` · `5ca6fb3e4f31533a274148806e94f2dc1748f1ac9302109ceaba2449d429e81d` | Implementado · Probado en laboratorio (parcial) · Pendiente de auditoría independiente |
| COORD-014 | Filtro por área de conocimiento | 2026-12-01 | idem | idem | idem | `SolicitudesController.php`, `ConsultaSolicitudes.php`, `BandejaSolicitudes.vue` | Catálogo `area_certificacion` vía `soli_id_area_certificacion`; validación `Rule::in` | Sintaxis y UI: OK; consulta SQL sin ejecutar | Sin PostgreSQL | idem | idem |
| COORD-015 | Filtro por tipo de personal | 2026-12-01 | idem | idem | idem | idem | Catálogo `tipo_personal_academico` activos; siglas PTC/PMT/PAES deducidas de la descripción | idem | Siglas deducidas por texto | idem | idem |
| COORD-016 | Optimización de columnas | 2026-12-01 | idem | idem | idem | `BandejaSolicitudes.vue` | 13 px, anchos por contenido, scroll en contenedor | 1366 y 390 px OK | Falta `coordinacion.css` para confirmar colores | idem | idem |
| COORD-017 | Columnas fijas | 2026-12-01 | idem | idem | idem | idem | Núm., Folio, Nombre `sticky`; Nombre pasa a 3.ª columna | Offsets medidos | Visual completo pendiente en 8097 | idem | idem |
| COORD-018 | Filtros y ordenamiento | 2026-12-01 | idem | idem | idem | `SolicitudesController.php` | Filtros nuevos en backend sobre consulta con alcance por zona, antes de paginar | No ejecutado contra BD ni con roles | Pendiente aislamiento regional | idem | idem |
| COORD-019…026 | Entrega física | — | — | — | — | — | Solo matriz de correspondencia (`entregas/preliminares/CO013_CO018/MATRIZ_COORD019_026.md`) | Análisis de lectura | Sin autorización para estados, privilegios, fechas ni escrituras | — | Pendiente |

## Línea base (commit «baseline»)
Paquete depurado de 201 archivos, verificado contra `codigo_actual.sha256`. 179 idénticos al repositorio y 22 distintos (`BASELINE_archivos_distintos_al_repositorio.txt`); incluye un `composer.lock` distinto del anterior del repositorio. No se eliminó nada. 13 archivos de `app/config/resources/routes` permanecen en GitHub **sin validar contra el maestro** (`BASELINE_archivos_en_github_sin_validar_contra_maestro.txt`): respaldos `.antes_*`/`.bak*`/`.respaldo*`, `SembrarLaboratorioAnfeca.php` y una plantilla DOCX. Se conservan; su depuración queda para la actividad autorizada de organización.
