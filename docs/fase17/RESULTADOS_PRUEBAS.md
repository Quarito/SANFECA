# Fase 17 · Resultados de pruebas

Laboratorio (PHP 8.3.6, PostgreSQL 16.15, datos ficticios; REAL = aplicación y PostgreSQL de laboratorio). **No** se probó en PHP 8.3.37/8.5.12, PostgreSQL 18.6, PHP-FPM ni en el 8097.

## Suite nueva `pruebas_f17_autorizacion.php` (con `ANFECA_AUTORIZACION_JSON=false` y `=true`)
| Bandera | Verificaciones | Fallas |
|---|---|---|
| apagada (omisión) | 20 | 0 |
| activa | 37 | 0 |

Cubre: cuenta sin autorizar (no se infiere); comportamiento anterior con bandera apagada; con bandera activa el estatus **sigue ACTIVO** y la autorización consta como evidencia confirmada con fecha real y sin CURP/RFC/correo/contraseña; bloqueo de edición de datos autorizados (histórica y nueva); idempotencia; histórica sin fecha y sin modificación; **cuenta INACTIVA no ingresa** (proveedor y HTTP `POST /login`), aunque tenga datos autorizados; cuenta INACTIVA no puede autorizar; coordinadores regional/nacional habilitados con ACTIVO o el valor histórico, INACTIVO no, lista cerrada de estatus, sin leer ni escribir evidencia de autorización; HTTP de coordinación nacional (200 / INACTIVO no); rollback → evidencia pendiente descartada por el testigo y reautorización posterior; archivo corrupto (no autoriza, datos bloqueados, no se sobrescribe); huella alterada; evidencia de otra base → «ambigua»; tras restauración pendientes → ambiguas; **concurrencia con 4 procesos** (una sola autorización confirmada); diagnóstico de solo lectura; exportación a legado (simulación sin cambios; aplicada solo a cuentas ACTIVAS con evidencia confirmada); autorizado por JSON supera `datos.autorizados` y el no autorizado es devuelto a «Mis datos»; sin tablas nuevas; históricos preexistentes intactos; estados 7/8/9 sin alterar.

## Regresión completa (repositorio) con `ANFECA_ETAPAS_JSON` y `ANFECA_AUTORIZACION_JSON` ambas en `false` y ambas en `true`
Solicitantes (C5-solicitantes 23, cédula profesional 63/67, AUD-01..11 58), Coordinación (C5 22/32/23/14/21/13, R04 71, Fase 14 31), Evaluaciones (30), Dictámenes (F16 10/18), **F17 20/37**, H-20 (fallos 26, aceptación 37, operación 22): **0 fallas en ambas combinaciones**.

## No ejecutado / límites
* La conversión de históricos **no se ejecutó** (no autorizada); solo se probó la exportación a legado sobre registros de prueba creados y retirados por la propia suite.
* No se re-ejecutó el navegador: esta fase no cambia vistas ni recursos compilados (sin cambios en Vue/Blade/CSS).
* No se probó el envío del formulario «Mis datos → Autorizar» por interfaz completa (la autorización por servicio, el middleware y el login sí).
* Validación institucional pendiente; no se declara cerrada la Fase 17.
