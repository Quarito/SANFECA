# F17 · Resultados de pruebas consolidados

**Entorno de LABORATORIO** (datos ficticios): PHP **8.3.6**, PostgreSQL **16.15**, Laravel 13.42.0, Chromium/Playwright. **No** se probó en PHP 8.3.37 ni 8.5.12, PostgreSQL 18.6, PHP-FPM, SELinux/permisos reales ni en el 8097/producción; el envío real de correo y la entrega SMTP tampoco se probaron. Nada de lo siguiente es una comprobación de producción.

## Regresión PHP completa (repositorio) — `ANFECA_ETAPAS_JSON` y `ANFECA_AUTORIZACION_JSON` en `false` y en `true`
Ejecutada sobre el código **previo a la simplificación del Admin** (6 secciones): Solicitantes (C5-solicitantes 23, cédula profesional 63/67, AUD 58), Coordinación (C5 22/32/23/14/21/13, R04 71, Fase 14 31), Evaluaciones (30), Dictámenes (10/18), autorización de datos (20/37), acceso (19), Admin (51), seguridad de rutas (21), recuperación (19), H-20 (fallos 26, aceptación 37, operación 22): **0 fallas en ambas combinaciones**.

## Tras la simplificación del Admin (cuatro secciones) — suites afectadas
| Suite | Resultado |
|---|---|
| `pruebas_f17_admin.php` (acceso, perfiles, reautenticación, gestión de cuentas, Artisan, auditoría; menú de 4 secciones; Diagnóstico/Auditoría de solo lectura) | **56/56** |
| `pruebas_f17_admin_persistencia.php` (el Admin no es solicitante; indicadores idénticos; tablas académicas sin cambios; autogestión del superusuario) | **15/15** |
| `pruebas_f17_seguridad.php` (todas las rutas × 6 perfiles, IDOR, alcance por zona, almacenamiento, secretos) | **21/21** |
| Navegador `pruebas_f17_admin_navegador.js` (Chromium) | **15/15**, sin errores de consola ni recursos ≥ 400 |
| Navegador Fase 14 (menú de Coordinación, evaluaciones, OBS-01/OBS-04) | 22/22 |
| Navegador Dictámenes (bandera activa) | 14/14 |
| Navegador H-20 con bandeja JSON activa | 6/6 |
| Compilación Vue/Vite (`vite build`, 13 recursos) | correcta |
**No se repitió** la regresión PHP completa tras la simplificación (el cambio se limita al módulo Admin, sus rutas, Vue y la política de menú); las suites de Solicitantes y Coordinación no se ven afectadas por el cambio y siguen en verde en la ejecución anterior. Pendiente repetirla íntegra antes de liberar.

## Otras pruebas de la fase
`pruebas_f17_autorizacion.php` 20/37 (banderas apagada/activa); `pruebas_f17_acceso.php` 19/19 y recorrido HTTP real con CSRF (altas por SQL con hash `$2a$/$2b$`, por Artisan); `pruebas_f17_recuperacion.php` 19/19 (**envío de correo simulado**) y `pruebas_f17_recuperacion_sesiones.sh` 6/6 (HTTP real: invalidación de sesiones).
**Comparación estructural antes/después:** huella de `information_schema.columns` de la base de laboratorio idéntica (`df7714aec3503321c4542d992cdaabe7`). Las pruebas heredadas que relajan `certificado.cert_id_evaluacion` y las que crean `rol`/`privilegio` de laboratorio lo hacen solo en **copias** y las retiran al terminar.

## No ejecutado / pendiente institucional
Validación en versiones y ambiente institucionales; correo real; estado efectivo de JSON/H-20 en producción; decisión sobre cuentas administrativas históricas, rol/privilegios del Admin y su inicialización; T3 **no autorizado** (no se normalizan históricos).
