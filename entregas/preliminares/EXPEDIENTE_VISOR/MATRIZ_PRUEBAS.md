# Matriz de pruebas (estado real)

Laboratorio: PHP 8.3.6 (no 8.3.37), Laravel 13.42.0 con el `composer.lock` del maestro sin modificar, PostgreSQL 16 con el volcado institucional de 38 tablas, datos ficticios, Chromium. Evidencias en `docs/evidencias/`.

| Prueba | Estado | Detalle |
|---|---|---|
| Sintaxis PHP 8.3.6 de los archivos modificados | **Ejecutada, OK** | `php -l` |
| `composer install --no-dev` con el lock del maestro en PHP 8.3, sin `--ignore-platform-reqs` | **Ejecutada, OK** | gd, zip, intl, pdo_pgsql presentes |
| Vite (build portable, sin fuentes remotas, `manifest.json` sin `../`, PDF.js worker) | **Ejecutada, OK** | |
| Pruebas HTTP reales contra PostgreSQL (51) | **Ejecutadas, 51 OK** | `pruebas_http_lab.txt`: autenticación, roles, expediente, acuse, documentos, filtros, 422, aislamiento regional |
| Autorización: solicitante y rol `coordinador` → 403; sin sesión → no autenticado | **Ejecutada, OK** | |
| Aislamiento regional (roles `coordinador_zona_N` creados SOLO en el laboratorio) | **Ejecutada, OK en laboratorio** | No demuestra nada sobre 8097, donde esos roles no existen |
| Visor modal (abrir y cerrar con Esc) y expediente en 1366 px y 390 px, sin errores JS ni desbordamiento | **Ejecutada, OK** | Chromium; PDF de laboratorio mínimo (no se probó render de PDF reales) |
| Cabeceras de documento: `inline`, `nosniff`, `no-store` | **Ejecutada, OK** | |
| Integridad estructural antes/después de las pruebas | **Ejecutada en laboratorio: 0 diferencias** (516 elementos) | `huella_estructura_ANTES/DESPUES.txt` |
| Integridad estructural en 8097 | **Pendiente** | `bash verificacion/integridad_estructural.sh --huella …` |
| PHP 8.3.37 e institucional 8.5.12 | **Pendiente** | Solo 8.3.6 y 8.4.28 (sin PostgreSQL) disponibles |
| PostgreSQL 18.6 | **Pendiente** | Laboratorio con 16 |
| Pruebas con cuentas y datos reales de 8097 (primera vez y refrendo con documentos reales) | **Pendiente** | |
| Refrendo en el expediente | **No ejecutada** | El laboratorio solo tiene solicitudes de primera vez |
| Regresión del módulo de solicitantes (flujo completo) | **No ejecutada** | No se modificó código de solicitantes; el acuse del solicitante se reutiliza sin cambios |
| Render de PDF reales en el visor, documentos grandes | **Pendiente** | |
| Aplicación y reversión del TAR | **Ejecutadas en destino simulado** (ver LEEME) | No en 8097 |
| Pruebas unitarias (PHPUnit) | **No ejecutadas** | Las dependencias de desarrollo y `tests/` no forman parte de lo recibido |
