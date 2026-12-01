# Evidencias COORD-013 a COORD-018 (entorno de compilación; sin PostgreSQL)

| Prueba | Resultado |
|---|---|
| `php -l` (PHP 8.4.28) en los 2 archivos PHP | Sin errores de sintaxis |
| Vite 8.3.5 con `package-lock.json` idéntico al maestro | Compila; `manifest.json` consistente |
| Chromium, datos simulados, 1366 px y 390 px | Sin errores de consola; sin desbordamiento de página; fuente 13 px; Núm./Folio/Nombre `sticky` (offsets 0 / 52 / 122 px); en ≤720 px Nombre deja de ser fijo; sin leyenda técnica |
| Parámetros enviados al aplicar filtros | `area=2&tipo_personal=1&…` |
| Aplicar/verificar/revertir en destino simulado | Restaura las huellas originales; detecta archivo local modificado |

**No ejecutado:** consultas contra PostgreSQL, PHP 8.3.37, roles reales, aislamiento regional (403 por zona ajena), regresión de solicitantes, expediente, acuse, dashboard.
