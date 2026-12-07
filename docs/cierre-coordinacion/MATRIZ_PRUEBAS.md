# Matriz de pruebas (laboratorio, datos ficticios)

Entorno: PHP 8.3.6, PostgreSQL 16.15, Node 22.23.5. **Ninguna prueba se ejecutó en 8097 ni con PHP 8.3.37 / PostgreSQL 18.6.**
Salida completa en `evidencias/`. Se ejecutan con `scripts/anfeca_verificacion/laboratorio/ejecutar_c5.sh` (recrea la base de laboratorio).

| Suite | Resultado | Cubre |
|---|---|---|
| pruebas_c5_antecedentes | 22/22 ejecutadas, aprobadas | impedimento estructural, transferencia individual, titular ajeno, duplicados, repetición, folios corregidos, atomicidad PG + evidencia, conciliación, higiene |
| pruebas_c5_confirmacion | 32/32 | huella, sin permiso ajeno, incidencias (sin solicitud/duplicadas), bandeja, regional excluido, escape XSS, atención/resolución, reconfirmación, huella obsoleta, persistencia fallida, bandera apagada |
| pruebas_c5_correcciones | 23/23 | permisos, motivo/confirmación/versión, conflictos, cronología, aplicación, evidencia, solicitudes señaladas no canceladas, rollback, pendientes, concurrencia |
| pruebas_c5_recepcion | 14/14 | tarjetas, idempotencia, sin evaluaciones, catálogo inconsistente, no enviada, concurrencia |
| pruebas_c5_coordinadores | 21/21 | liga 24 h, un uso, nueva liga, recuperación, desactivar/reactivar, sin contraseña visible, correo no entregable |
| pruebas_c5_dashboard | 13/13 | seis indicadores contra consultas independientes, recálculo, menú |
| pruebas_c5_solicitantes | 23/23 | enviada: todas las etapas en 200, sin escritura, acuse PDF, aislamiento |
| pruebas_c5_concurrencia.sh | aprobada | dos transferencias simultáneas → 1 certificado |
| Regresión R04 coordinación | 66/66 | (017b actualizada al nuevo contrato; la base requirió restablecer una solicitud de laboratorio) |
| Regresión cédula profesional (bandera inactiva) | 63/63 | |
| Vite | compila; `public/build` sin archivos faltantes | Node 22.23.5, no 24.22.1 |
| Estructura PostgreSQL | 516 elementos: tras R04 y cédula **0 diferencias**; tras la suite C5 **1 diferencia** = `ALTER ... DROP NOT NULL` que el propio script de prueba aplica a la copia de laboratorio | la aplicación no ejecuta DDL (revisado) |
| Primera vez | cubierta por regresión (cédula/R04) y por pruebas de etapas; sin cambios de código | |

**Simulado:** correo (transporte `log`), privilegio de consulta del rol regional (como en R04), catálogo institucional de documentos 6/7 y estado 9, nulabilidad de `cert_id_evaluacion`.
**No ejecutado:** 8097, PG 18.6, PHP 8.3.37, navegador distinto de Chromium, carga, SMTP real, pruebas con datos reales.
**Fallas observadas durante el desarrollo (corregidas):** redirección de Formación académica en enviada sin datos de refrendo; pruebas con fixtures obsoletos.
Capturas del componente de confirmación: `evidencias/capturas/`.
