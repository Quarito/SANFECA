# Resultados de pruebas (código consolidado, commit definitivo de la rama)

Laboratorio: PHP 8.3.6 (**no** 8.3.37), Laravel 13.42.0 con `composer.lock` del maestro sin modificar, PostgreSQL **16** (no 18.6) con el volcado institucional de 38 tablas, datos ficticios. Fuente probada = fuente entregada (8 archivos idénticos, verificado con `cmp`).

| Prueba | Resultado |
|---|---|
| `php -l` de los 4 PHP | OK |
| Compilación Vite 8.3.5 portable desde las fuentes consolidadas | OK; `manifest.json` sin `../` ni rutas absolutas; JS idéntico al paquete anterior |
| 51 pruebas HTTP contra PostgreSQL (`evidencias/pruebas_http_consolidado.txt`) | **51 OK, 0 fallas** (autenticación, roles, expediente, acuse, documentos, filtros, 422, aislamiento regional de laboratorio) |
| Integridad estructural antes/después (`evidencias/huella_*.txt`) | **0 diferencias, 516 elementos** (38 tablas, 190 columnas, 38 PK, 38 FK, 98 índices, 38 secuencias) |

**No ejecutado / pendiente:** las 51 pruebas se corrieron con el build compilado en el equipo de desarrollo; el manifest portable final se verificó por inspección y no con una nueva ejecución HTTP. No se repitió Chromium con el CSS nuevo (cambio: una regla `.sticky`). Integridad estructural en 8097; PHP 8.3.37 y 8.5.12; PostgreSQL 18.6; refrendo; PDF reales en visor; regresión de solicitantes; PHPUnit (`tests/` y dev-dependencies no recibidos). Ningún elemento está «Validado en 8097».
