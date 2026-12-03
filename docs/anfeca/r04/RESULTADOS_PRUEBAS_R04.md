# Resultados de pruebas reales (R05 · rc3)

**Entorno:** PHP **8.3.6** (no 8.3.37 ni 8.5.12), PostgreSQL **16.15**, Laravel 13 con `composer.lock` de la base, Vite 8.3.5, Chromium. Base de laboratorio con el esquema institucional de 38 tablas y datos ficticios (`*@lab.invalid`); las filas de catálogo de `estado_documento` del laboratorio se ajustaron a los 3 estados que exige `RevisionDocumental` (Entregado, Rechazado, Validado).
Tipos: **REAL** = HTTP contra PostgreSQL con instancia nueva de la aplicación por petición · **VISUAL** = Chromium · **PENDIENTE**.

| Prueba | Tipo | Resultado |
|---|---|---|
| Pruebas R04/R05 de coordinación (`pruebas_r04_coordinacion.txt`): institución por clave, 409, corrección académica, modalidad y certificado anterior, coordinadores, zonas, acuses (ACU-1…11), mensajes (015a-d), sesión (SES-1,2) | REAL | **64 verificaciones OK, 0 fallas**; 3 líneas «no ejecutada» (004/005, ACU-9, SES-3) |
| Regresión del solicitante y R03 (`pruebas_cedula_regresion_R03.txt`): primera vez, refrendo, sin posgrado, cédulas, bloqueo, concurrencia, flujo hasta envío y acuse | REAL | **69 de 69** OK |
| Estructura de PostgreSQL antes/después de todo (`huella_*`): 516 elementos | REAL | **0 diferencias** (`5a23d4c7…b8e`) |
| Reproducción de OBS-008 y OBS-014 en la línea base (409) y corrección | REAL | Reproducidos y corregidos |
| Administración de coordinadores, institución por clave, zonas y restricción al superusuario | REAL | OK (zonas con privilegios simulados solo en laboratorio y retirados) |
| Acuses: versionado, caracteres especiales, accesos | REAL | OK (ACU-1…8) |
| Ventanas centradas (acuses, alta de coordinadores; 1366 px y 390 px), buscador, panel de modalidad, clave de institución, distribución de cédulas, sin errores de consola (salvo el 404 intencional de una clave inexistente) | VISUAL | OK |
| Compilación Vite, manifiesto portable, recursos referenciados presentes | REAL | OK |
| Sintaxis PHP (`php -l`) y compilación Blade (vistas renderizadas por HTTP) | REAL | OK |
| Control de sesión: sin sesión (302/401) y operaciones sin sesión (401) | REAL | OK (SES-1, SES-2) |
| Vencimiento por inactividad y aviso previo; regresión completa de bandeja, seguimiento, revisión documental probatoria, sustitución documental y certificados; datos personales y datos de solicitud (envío con error); refrendo por artículo 13/14 | **PENDIENTE** | No ejecutadas en esta corrida |
| Concurrencia de acuses y de edición administrativa; recuperación tras fallo de acuses; sustitución documental y corrección de datos personales frente al versionado de acuses | **PENDIENTE** | |
| Revisión documental académica (OBS-004/005) | **No implementada** | Impedimento del modelo (ver `ANALISIS_VIABILIDAD_004_005.md`) |
| Protección del módulo solicitante (PROD-SOL-001) | REAL + inspección | Regresión R03 69/69; los únicos archivos del solicitante modificados respecto de la base son visuales (ver informe de arquitectura) |
| PHP 8.3.37 / 8.5.12, PostgreSQL 18.6, ambiente 8097, PHPUnit | **PENDIENTE** | No disponibles aquí |
