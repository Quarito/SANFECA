# Fase 18 · Resultados de la ejecución final (laboratorio)

Entorno: PHP 8.3.6, PostgreSQL 16.15, Node 22, Laravel 13.42, Chromium (Playwright). `composer check-platform-reqs`: sin fallas. Datos y llaves ficticias. **No es aceptación institucional.**

## PHP (`ejecutar_regresion.sh`, 46 suites con RESUMEN, 0 FALLA)
Incluye: C5 (58 + dashboard 13), S2, R04, F14 coordinación 31 y evaluaciones 30, F16 dictámenes (bandera apagada/activa), F17 autorización/acceso/admin/seguridad/recuperación/regionales/inicialización 37/acceso ampliado, F17.2 (autenticación, seguridad final, auditoría, rol admin 22, privilegios, referencia histórica, cierre definitivo 53, persistencia, ajuste complementario 21, catálogos), H20 (fallos, cédula 63, aceptación 37) y las nuevas F18: **activación 43/43, evidencias 40/40, reportes 40/40**. H-20: «INTACTO frente a f88fa54».

## Navegador (`ejecutar_navegadores.sh` + suites F18)
Coordinación F14 + evidencia Excel + Reportes: 37/37; activación F18 sobre el **TAR real** extraído: 18/18; F17 activación 17/17 y ventana 6/6; admin, solicitantes, H-20, dictámenes y autorización: 0 fallas. (La suite `activacion` de `ejecutar_navegadores.sh` requiere repositorio Git y se ejecutó directamente desde el repositorio.)

## Hallazgos de la ejecución (corregidos)
Menú con «Reportes» (pruebas de menú actualizadas); evidencia obligatoria (pruebas H20/F14 adaptadas); enlace vencido ahora distinto de inválido; una autorización copiada o ajena ya no quita facultades académicas a un coordinador; límites de throttle propios.

## BLOCKED / N/A
PHP 8.5.12, PostgreSQL 18.6, Apache, PHP-FPM, SELinux y SMTP institucional: no disponibles. Autorización real de producción: no probada.
