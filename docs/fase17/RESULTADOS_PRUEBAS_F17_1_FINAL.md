# Fase 17.1 (cierre 8097) · Resultados de pruebas sobre el código final

Laboratorio: PHP **8.3.6**, PostgreSQL **16.15**, Laravel 13 (`composer.lock` sin cambios), Vite 8.3.5 (`ANFECA_SIN_FUENTES_REMOTAS=1`), Chromium. **No es el 8097**: no se probó PHP 8.5.12/8.3.37 ni PostgreSQL 18.6. Evidencia completa en `evidencias/final2/`; matriz por requisito en `MATRIZ_ACEPTACION_8097.md`.

## Cambio evaluado
Activación del Admin con **autorización firmada en el paquete** (sin `.env`, SQL ni Artisan para quien despliega), ventana de 24 h persistente, enlaces de 30 min, reintentos sin consumo y reversión completa (`INICIALIZACION_ADMIN_C01.md`). El middleware de ventana corre en **todas** las peticiones web, por lo que se repitió la regresión completa.

## Resultados
| Bloque | Resultado |
|---|---|
| Regresión PHP completa (`ejecutar_regresion.sh`), `ANFECA_ETAPAS_JSON`/`ANFECA_AUTORIZACION_JSON` = false y = true | **0 fallas** en ambos (C5, AUD, R04 71, F14 31, F14-EVAL 30, F16 10/18, F17 autorización 20/37, acceso 19, Admin 56, persistencia 15, seguridad 21, recuperación 19, regionales 33, **inicialización 36**, acceso ampliado 14, H-20 fallos 26 y aceptación 37, cédula 63/67) |
| Cuatro combinaciones JSON | 4/4 combinaciones, 0 fallas |
| H-20 operación (respaldo/restauración/reversión) | 22/22 (false y true) |
| **Despliegue simulado sin operaciones** (`pruebas_f17_despliegue_sin_operaciones.sh`) | **13/13**: `.env` con huella idéntica, sin Artisan/SQL/variables; activación completa, login, cierre |
| Navegador · **activación** (17) y **ventana vencida** (6) | 17/17 y 6/6 |
| Navegador · autorización de datos (JSON apagado/encendido) | 16/16 y 16/16 |
| Navegador · Admin técnico | 15/15 |
| Navegador · **Coordinación F14** (con sus datos de laboratorio) | **22/22** (antes 10/13: las 3 pendientes se resolvieron; ver matriz #33) |
| Navegador · S2 Coordinación / Solicitantes · F16 · H-20 | 44/44 · 15/15 · 14/14 · 6/6 |
| Integridad estructural | 38/38 tablas, 190/190 atributos, 38 FK, 98 índices, 38 secuencias, **0 diferencias**; sin migraciones ni dependencias nuevas |

## Defectos encontrados y corregidos durante esta fase
1. **Rechazo de negocio con efectos persistentes** (real): en la activación, un rechazo como «datos duplicados» devolvía normalmente dentro de la transacción y **confirmaba las filas de catálogo ya insertadas**. Ahora todo rechazo lanza una excepción y se revierte completo; cubierto por F17I-14.
2. Carrera en la prueba de navegador F14-N16 (leía la base antes de la respuesta del servidor).

## Condiciones de laboratorio identificadas (no son comprobaciones del modelo vigente ni institucionales)
* `ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL` **solo en la base de prueba** en: C5 (transferencia), «Cédula profesional · transferencia transparente por el flujo real» y los preparados de navegador (`reset_ui.sh`, `pruebas_f14_navegador.sh`). **No se declara superada la transferencia de antecedentes con estas pruebas**: bajo la estructura estricta se detiene (`impedimento_estructural`) y la decisión es institucional.
* Fixtures de laboratorio inexistentes en el modelo institucional: privilegios del rol `coordinador`, catálogo `admin`, instituciones de zonas 1–4, catálogo documental 6/7 y estado 9 (F14), llaves y autorizaciones **ficticias**.
* Con `MAIL_MAILER=log` (solo laboratorio) los enlaces se leen del registro; **un correo simulado no es evidencia de entrega real**.
