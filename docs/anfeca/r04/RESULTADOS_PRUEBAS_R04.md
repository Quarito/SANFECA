# Resultados de pruebas reales (R04 · rc2)

**Entorno:** PHP **8.3.6** (no 8.3.37 ni 8.5.12), PostgreSQL **16.15**, Laravel 13 con `composer.lock` de la base, Vite 8.3.5, Chromium. Base de laboratorio con el esquema institucional de 38 tablas y datos ficticios (`*@lab.invalid`); las filas de catálogo de `estado_documento` del laboratorio se ajustaron a los 3 estados que exige `RevisionDocumental` (Entregado, Rechazado, Validado).
Tipos: **REAL** = HTTP contra PostgreSQL con instancia nueva de la aplicación por petición · **VISUAL** = Chromium · **PENDIENTE**.

| Prueba | Tipo | Resultado |
|---|---|---|
| Pruebas R04 de coordinación (`pruebas_r04_coordinacion.txt`) | REAL | **55 de 55** OK |
| Regresión del solicitante y R03 (`pruebas_cedula_regresion_R03.txt`): primera vez, refrendo, sin posgrado, cédulas, bloqueo, concurrencia, flujo hasta envío y acuse | REAL | **69 de 69** OK |
| Estructura de PostgreSQL antes/después de todo (`huella_*`): 516 elementos | REAL | **0 diferencias** (`5a23d4c7…b8e`) |
| Reproducción de OBS-008 y OBS-014 en la línea base (409) y corrección | REAL | Reproducidos y corregidos |
| Administración de coordinadores, institución por clave, zonas y restricción al superusuario | REAL | OK (zonas con privilegios simulados solo en laboratorio y retirados) |
| Acuses: versionado, caracteres especiales, accesos | REAL | OK (ACU-1…8) |
| Ventanas centradas (acuses, alta de coordinadores; 1366 px y 390 px), buscador, panel de modalidad, clave de institución, distribución de cédulas, sin errores de consola (salvo el 404 intencional de una clave inexistente) | VISUAL | OK |
| Compilación Vite, manifiesto portable, recursos referenciados presentes | REAL | OK |
| Sintaxis PHP (`php -l`) y compilación Blade (vistas renderizadas por HTTP) | REAL | OK |
| Control de sesión, regresión completa de funcionalidades previamente aprobadas (bandeja, seguimiento, revisión documental probatoria, sustitución documental, certificados), refrendo por artículo 13/14 | **PENDIENTE** | No ejecutadas en esta corrida |
| Concurrencia de acuses y de edición administrativa; recuperación tras fallo de acuses | **PENDIENTE** | |
| Revisión documental académica (OBS-004/005) | **No implementada** | Impedimento del modelo (ver matriz) |
| PHP 8.3.37 / 8.5.12, PostgreSQL 18.6, ambiente 8097, PHPUnit | **PENDIENTE** | No disponibles aquí |
