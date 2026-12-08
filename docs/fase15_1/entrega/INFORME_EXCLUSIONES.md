# Informe de exclusiones y verificación de contenido

Patrones prohibidos comprobados sobre cada archivo del paquete y búsqueda de secretos en archivos de texto.

| Categoría prohibida | Regla |
|---|---|
| repositorio .git | `(^|/)\.git(/|$)` |
| node_modules | `(^|/)node_modules(/|$)` |
| vendor (el TAR institucional 1.0.7 no lo incluye) | `(^|/)vendor(/|$)` |
| scripts heredados o de operación (no viajan en el TAR institucional) | `^scripts/` |
| documentación (se entrega aparte) | `^docs/` |
| pruebas | `^tests?/` |
| archivo .env | `(^|/)\.env($|\.)` |
| SQL de referencia | `\.sql(\.sha256)?$` |
| volcado/respaldo | `\.(dump|bak|backup|orig|rej)$` |
| log | `\.log$` |
| storage (datos operativos, sesiones, cachés, acuses, JSON) | `^storage/` |
| evidencia/acuses operativos | `(^|/)(etapas|procedencia|auditoria-certificados|transferencias-pendientes|incidencias|confirmaciones|acuses)/` |
| database distinto de .gitignore (SQL/modelos de referencia) | `^database/(?!\.gitignore$)` |
| caché de arranque | `^bootstrap/cache/` |
| residuos de editor | `(^|/)\.DS_Store$|\.swp$|~$` |
| datos sintéticos de laboratorio | `(^|/)SembrarLaboratorioAnfeca\.php$` |
| archivo comprimido anidado | `\.(zip|tar|gz|tgz|7z|rar)$` |

## Resultado
- Archivos revisados: 370
- Violaciones: **0**
