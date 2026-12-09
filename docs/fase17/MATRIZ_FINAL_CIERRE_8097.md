# Matriz final de hallazgos · Fase 17.1 (cierre y validación en 8097)

Hereda `MATRIZ_FINAL_FASE17_1.md` (referencia `b0bc87c`); aquí se registran **solo los cambios** de esta entrega. Todo «Resuelto» lo está **en laboratorio**.

## Resueltos
| Id | Hallazgo | Resolución |
|---|---|---|
| C01-final | Activación del Admin sin operaciones del responsable del despliegue (sin `.env`, SQL ni Artisan) | Autorización **firmada por la institución dentro del paquete** + titularidad del buzón; demostrada con despliegue simulado 13/13 |
| Ventana | Ventana de 24 h, enlaces de 30 min, reenvío, intentos fallidos, cierre y no reapertura | Implementado y probado (36 + 17 + 6) |
| Defecto | Un rechazo de negocio confirmaba filas de catálogo | Corregido (reversión completa) |
| F14 | Tres pruebas de Coordinación pendientes (N05, N09, F152-O04) | Causa: datos de laboratorio ausentes; navegador F14 22/22 |
| Aceptación | Regresión final sobre el código final | 0 fallas con ambas banderas JSON; 10 suites de navegador |

## Bloqueantes para liberación / para la activación en 8097
| Id | Bloqueo | Quién |
|---|---|---|
| B1 | **Autorización firmada** (llave y firma de la institución; identidad por canal privado) incluida en el TAR: sin ella la activación no existe. Distinguir `pruebas-8097` y `produccion` | Institución (empaquetado, `EMPAQUETADO_FINAL.md`) |
| B2 | **Transporte de correo efectivo** en el 8097: desconocido; sin él (o con `log`/`array` en producción) no hay activación. Alternativa propuesta (código de un solo uso) **no implementada; requiere autorización previa** | Institución (verificar recepción real) |
| B3 | Catálogo `admin` (5 filas): firma con `--autoriza-catalogo` **o** registro por el DBA; verificar secuencias | Institución |
| B4 | Privilegios del rol `coordinador` (`consultar_solicitudes`, `consultar_expedientes`) para los regionales | Institución |
| B5 | Incidente de autenticación del superusuario en producción (hash `$2y$`): **sin evidencia; no se declara resuelto**. Ejecutar `anfeca:acceso` y revisar sesión/cookie/privilegios | Institución |

## Decisiones pendientes (sin cambios de código)
Transferencia de antecedentes bajo `cert_id_evaluacion` NOT NULL (no se modifica la nulabilidad ni se inventan evaluaciones) · escritura de catálogo `estudio_profesional` y nomenclatura `*Anuies*` · cuentas administrativas con `DATOS_AUTORIZADOS` histórico (**T3 no autorizado**) · conversión de cuentas heredadas `coordinador_zona_N` · criterio de documentos de formación frente a `sodo_url`.

## Verificaciones institucionales (8097)
Correspondencia del SQL de 38 tablas con el `.pdm` · estructura real (`anfeca:verificar-esquema`, `anfeca:auditar-modelo`) · versiones reales (PHP 8.5.12 / PostgreSQL 18.6) y compatibilidad con 8.3.37 · estado efectivo de `ANFECA_ETAPAS_JSON` y `ANFECA_AUTORIZACION_JSON` (OBS-JSON, observación) · entrega real de correo y limpieza de `laravel.log` histórico · SEPOMEX real · recursos Vite por HTTP · activación real con la autorización `pruebas-8097` · secuencias de catálogo.

## Observaciones
OBS-JSON (1.0.8 sin errores reportados) · la ventana empieza con la **primera solicitud web** (una sonda de salud la inicia: coordinar el despliegue con la activación inmediata; si vence, se emite otra autorización con otro `id`) · scripts históricos de 8088/8090 con referencias de 36/37 tablas · la identidad solo existe como KDF PBKDF2: es resistente a lectura casual pero un atacante con el paquete y una lista de correos candidatos podría intentar fuerza bruta offline (600 000 iteraciones); aun así **no puede activar sin el buzón**.
