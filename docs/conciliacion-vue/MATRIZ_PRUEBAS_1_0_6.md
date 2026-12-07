# Matriz de pruebas 1.0.6 (laboratorio; datos ficticios)

Entorno: PHP 8.3.6, PostgreSQL 16.15, Node 22.23.5, Chromium (Playwright). **No se probó con PHP 8.3.37 ni PostgreSQL 18.6, ni en el servidor institucional.**

| Suite | Resultado |
|---|---|
| C5 antecedentes / confirmación / correcciones / recepción / coordinadores / dashboard / solicitantes | 22 + 32 + 23 + 14 + 21 + 13 + 23 = 148, 0 fallas; concurrencia de transferencia OK |
| AUD-01..11 y transferencia transparente | 56/56 |
| R04 coordinación (incl. acuse original/actualizado, roles, zonas) | 71/71 |
| Cédula profesional (estructura estricta: transferencia omitida) | 63/63 |
| Cédula profesional + transferencia transparente por flujo real | 67/67 |
| Navegador · Coordinación (Vue) | 48/48 |
| Navegador · Solicitantes (reporte, confirmación, refrendo enviado, navegación) | 15/15 |
| Estructura PostgreSQL (516 elementos) tras la regresión de cédula | 0 diferencias (`evidencias/huella_*.txt`) |
| Vite | compila; manifiesto sin archivos faltantes |

**Simulado:** correo (transporte `log`), privilegio de consulta del rol regional (como en R04), catálogo institucional de documentos 6/7 y estado 9, nulabilidad de `cert_id_evaluacion` (solo en las pruebas de transferencia).
**No ejecutado:** 8097, PG 18.6, PHP 8.3.37, Node 24.22.1, SMTP real, carga, otros navegadores.
**Los scripts de prueba aplican `ALTER TABLE` solo en la copia de laboratorio; la aplicación no ejecuta DDL.**
