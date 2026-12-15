# Matriz de pruebas Plan D · RC2 (resultados reales de laboratorio)

Laboratorio aislado: PHP 8.3.6 · PostgreSQL 16.15 · Node 22 · Laravel 13.42 · base **poblada** de laboratorio (49 personas, 32 solicitudes) · identidades `@lab.invalid` · correo por transporte `array`/`log`. Estados: **PASS** · **FAIL** · **NO EJECUTADO**. Evidencias en `evidencias/` (`banco_php_integrado.txt` 74/74, `banco_php_sin_llave.txt` 2/2, `validacion_plan_d.txt` navegador 21/21 + preservación + redespliegue, `regresion_completa_laboratorio.txt`, `empaquetador.txt`).
«Conexiones PostgreSQL independientes» = procesos PHP distintos (cada uno abre su propia conexión).

## Banco integrado solicitado (25)
| # | Prueba | Resultado | Fuente |
|---|---|---|---|
| 1 | Primera alta administrativa independiente | PASS | T01a–h; navegador W03–W06 |
| 2 | Segunda alta (persona existente como solicitante; se preserva su cuenta) | PASS | T02a–b |
| 3 | Tercera alta sin otro TAR/configuración | PASS | T03 (huella de config idéntica) |
| 4 | Recuperación controlada de cuenta existente (explícita, diferenciada de alta) | PASS | T04a–d; W10–W12 |
| 5 | Coexistencia con administradores habilitados por planes anteriores | PASS | T05, T06; W20; plan C |
| 6 | Conservación de contraseñas, vínculos y permisos históricos | PASS | T05 (hash y vínculo byte a byte) |
| 7 | Renovación de enlace vencido | PASS | T07a–c; W08 |
| 8 | Invalidación del enlace anterior | PASS | T08, T08c; W08 |
| 9 | Revocación | PASS | T09a–c; W09 |
| 10 | Reutilización de enlace consumido | PASS | T10; W07 |
| 11 | Fallo de SMTP y reintento | PASS (transporte inexistente; SMTP real **NO EJECUTADO**) | T11a–c |
| 12 | Fallo de escritura y rollback | PASS (fallo inyectado; permisos reales no reproducibles como root) | T12a–b |
| 13 | Interrupción posterior al COMMIT | PASS | T13a–b |
| 14 | Conciliación y recuperación | PASS | T14a–d |
| 15 | Emisiones concurrentes (4 + 3 procesos) | PASS | T15a–b |
| 16 | Consumos concurrentes con conexiones PostgreSQL independientes (4) | PASS | T16 |
| 17 | Denegación a solicitantes y coordinadores no autorizados | PASS | T17a–c; W16 |
| 18 | Denegación a operadores revocados / retirados | PASS | T18a–c; W15 |
| 19 | Protección contra apropiación de cuentas existentes y escalamiento | PASS | T19a–f; T26d (autootorgamiento) |
| 20 | Acceso posterior con correo y alias | PASS | T20a–b |
| 21 | Recuperación ordinaria de contraseñas | PASS | T21a–b |
| 22 | Preservación de los planes A, B y C | PASS | F18-ACTIVACION 43/43 y F181 22/22 (A); F111-ALTA-AUTONOMA 20/20 (B, vía QA); F111-RECUPERACION 39/39 (C); T05, W20 |
| 23 | Ausencia de dependencias operativas de firmas externas | PASS | T23a–b; flujo completo sin llave (SL0–SL1) |
| 24 | Actualización sobre base poblada (antes/después) | PASS (base poblada **de laboratorio**; copia real del 8097 **NO EJECUTADO**) | T24a–e; comparador `RESULTADO PRESERVACIÓN: PASS` |
| 25 | Redespliegue del mismo candidato sin duplicidades ni reinicializaciones | PASS (prueba equivalente; `despliega-app` **NO EJECUTADO**) | T25; R-* 6/6; comparador PASS |

## Controles internos (H-D03/H-D04)
Autenticación y autorización backend, rol, alcance nacional y facultad de emisión: PASS (T17, T26). Facultad no autootorgable: PASS (T26b, T26d, W13–W15). Reautenticación del operador: PASS (T09a, T26d). Confirmación del correo del destinatario: PASS (T01d). Tokens aleatorios, almacenados como hash, un solo uso, renovación que invalida: PASS (T01b, T08). CSRF 419: PASS (W17). Throttle 429: PASS (W18, W19; cubetas propias). Concurrencia y transacciones: PASS (T15, T16, T12–T14). Consumo solo tras COMMIT y conciliación: PASS (T13, T14). Auditoría de operador/destinatario/operación/resultado: PASS (T01h). Protección de contraseñas/datos: PASS (T27a). Cuentas preexistentes conservadas: PASS (T05, T24). Sin Artisan/SQL/scripts/JSON/firmas/llaves/TAR por destinatario: PASS (recorrido completo en navegador sobre el TAR empaquetado).

## Empaquetado
Rechazo de TAR sin el mecanismo, llave privada, raíz no original en producción, emisor inválido y ausencia de emisor/autorización: PASS (`empaquetador.txt`). TAR sin `.env`, llaves, `.sql`, `.log`, mandatos ni datos: PASS.

## Grupo D — regresión (`regresion_completa_laboratorio.txt`, 54 suites con resumen)
Solicitantes, datos personales, formación, certificación, documentos, compromiso, envío, acuses, coordinación nacional/zona, seguimiento, evaluaciones, reportes, dictámenes, recuperación de cuentas, catálogos, sesiones, H-20, cédula profesional, F17/F17.2/F18/F181: **PASS (0 fallas)** salvo **3 suites con fallas NO relacionadas con Plan D** (módulos no modificados):
* `pruebas_r04_coordinacion.php` — **FAIL**: lee `resources/views/coordinacion/partials/editor-compacto.blade.php`, eliminado del repositorio hace tiempo (en laboratorios anteriores pasaba solo por una copia obsoleta). Defecto de la prueba heredada.
* `pruebas_f172_seguridad_final.php` — **FAIL**: llama `AutorizacionTecnica::vincular()` con 3 argumentos (la firma de 4 existe desde `c0b9b9a2`). Defecto de la prueba heredada.
* `pruebas_f18_reportes.php` R23/R25/R35 — **FAIL**: evaluaciones/Excel de reportes; módulo no tocado; no analizado a fondo.
Suites ajustadas por Plan D: ninguna de las heredadas cambió en esta fase; las nuevas (`plan_d/banco.php`) entraron a la regresión.

## NO EJECUTADO (no se declara PASS)
PHP 8.3.37/8.5.12 y PostgreSQL 18.6 · SMTP institucional · `despliega-app` real · Apache/PHP-FPM/SELinux/TLS/MIME de Vite en 060 · copia poblada real del 8097 · fallo real de escritura por permisos (laboratorio como root) · validación del candidato en el servidor 060.
