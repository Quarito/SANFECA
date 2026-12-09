# Fase 17.1 · Resultados de pruebas (código FINAL de la rama `integracion/anfeca-fase17`)

**Entorno de laboratorio (no es producción ni 8097):** PHP **8.3.6** (no 8.3.37 ni 8.5.12), PostgreSQL **16.15** (no 18.6), Laravel 13 con `composer.lock` sin cambios, Vite 8.3.5 (`ANFECA_SIN_FUENTES_REMOTAS=1`: sin salida a fuentes remotas), Chromium/Playwright. Datos ficticios (`*@lab.invalid`). **Código evaluado:** el último commit de la fase, después de las últimas correcciones (renombrado de la ruta de confirmación de la activación, que el control F17S-45 detectó en la primera pasada). Cada bloque PHP corre sobre una base recién creada desde la plantilla de laboratorio. Los resultados completos están en `evidencias/final/`.

## 1. Regresión PHP completa (`ejecutar_regresion.sh`), con `ANFECA_ETAPAS_JSON` y `ANFECA_AUTORIZACION_JSON` = false y = true
| Área | Suite | Resultado (false y true) |
|---|---|---|
| Solicitantes, antecedentes, confirmación, correcciones, recepción, coordinadores, dashboard, concurrencia (C5) | `pruebas_c5_*` | 22 + … + 58 (todas 0 fallas; 206 verificaciones agregadas) |
| Acuses, transferencia, AUD-01..11 | `ejecutar_s2.sh`, R04 | R04 71/71; AUD 0 fallas |
| Seguimiento, Evaluaciones | F14 31/31, F14-EVAL 30/30 | 0 fallas |
| Dictámenes (prototipo, bandera apagada/activa) | F16 | 10/10 y 18/18 |
| Autorización de datos (DATOS_AUTORIZADOS), bandera apagada/activa | `pruebas_f17_autorizacion.php` | 20/20 y 37/37 |
| Autenticación y superusuario | `pruebas_f17_acceso.php` | 19/19 |
| Admin (cuatro secciones) y persistencia | `pruebas_f17_admin.php`, `_admin_persistencia.php` | 56/56 y 15/15 |
| Seguridad (rutas × perfiles, parámetros, secretos) | `pruebas_f17_seguridad.php` | 21/21 |
| Recuperación de contraseñas | `pruebas_f17_recuperacion.php` | 19/19 |
| **Siete zonas / roles regionales (C02)** | `pruebas_f17_regionales.php` | 33/33 |
| **Inicialización del Admin (C01)** | `pruebas_f17_inicializacion.php` | 27/27 |
| **Diagnóstico de acceso ampliado y logs (C03/C07)** | `pruebas_f17_acceso_ampliado.php` | 14/14 |
| **Cuatro combinaciones JSON (C06)** | `ejecutar_combinaciones_json.sh` | E/A = ff, ft, tf, tt: 7/7 · 20|37 · 31/31 · 63/63 · (H-20 aceptación 37/37 con E=true) |
| H-20 fallos/recuperación y aceptación | `pruebas_h20_fallos.php`, `_aceptacion.php` | 26/26 y 37/37 |
| H-20 operación (inventario, respaldo/restauración, reversión) | `pruebas_h20_operacion.sh` | 22/22 (false y true) |
| Cédula profesional (estructura estricta y transferencia) | `pruebas_cedula_profesional.php` | 63/63 y 67/67 |
| Recuperación por HTTP real (sesiones) | `pruebas_f17_recuperacion_sesiones.sh` | 6/6 (ver nota) |

**Nota:** en una primera ejecución aislada del script de recuperación por HTTP, `F17RS-04` falló por el **limitador de intentos de acceso** (5/min por IP) con estado residual de pruebas anteriores; con `cache:clear` el script pasó 6/6. Es un artefacto de laboratorio (el limitador funciona), registrado aquí y no ocultado.

## 2. Navegador (Chromium/Playwright)
| Suite | Resultado |
|---|---|
| **Activación del Admin (C01)** | 16/16 |
| **DATOS_AUTORIZADOS: flujo completo, JSON apagado / encendido (C05)** | 16/16 y 16/16 (T3 no ejecutado) |
| Admin técnico (cuatro secciones, reautenticación, seguimiento, diagnóstico, auditoría) | 15/15 |
| Coordinación S2 (Vue) | 44/44 |
| Solicitantes S2 | 15/15 |
| Dictámenes F16 (`ANFECA_DICTAMENES_DEMO=true`) | 14/14 |
| H-20 con `ANFECA_ETAPAS_JSON=true` | 6/6 |
| Coordinación F14 | **10/13: 3 fallas (F14-N05, F14-N09, F152-O04) IDÉNTICAS a las del commit base `4e2640a` ejecutado en el mismo entorno** (`evidencias/final/navegador_base_*`): dependen de datos del laboratorio de navegador («Completada», expediente evaluable) que este entorno de regresión no prepara; no son regresiones de esta fase. **No se declaran superadas.** |

## 3. Integridad estructural, Vite y dependencias
* `anfeca:verificar-esquema` (referencia vigente de 38 tablas): **38/38 tablas, 190/190 atributos, 38/38 FK, 98 índices, 38 secuencias, 0 diferencias** sobre la base de laboratorio; ninguna suite crea estructuras.
* `database/` solo difiere del commit base en un documento (`CORRECCIONES_AUTORIZADAS.md`): sin migraciones. `composer.json`, `composer.lock`, `package.json`, `package-lock.json` sin cambios; sin dependencias nuevas.
* Vite: compilación correcta (`ANFECA_SIN_FUENTES_REMOTAS=1`) y recursos servidos por HTTP en las suites de navegador.

## 4. Condiciones de laboratorio identificadas (no son comprobaciones del modelo vigente)
* Los bloques de la regresión que ejercen la **transferencia de antecedentes** (C5 y «Cédula profesional · transferencia transparente por el flujo real») ejecutan `ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL` **únicamente en su base de prueba**; `reset_ui.sh` hace lo mismo para las suites de navegador. El resto corre con la estructura estricta (NOT NULL).
* Algunas suites usan fixtures de laboratorio que no existen en el modelo institucional (privilegios del rol `coordinador`, filas de catálogo `admin`, instituciones de zonas 1–4); se retiran al terminar.
* Con `MAIL_MAILER=log` (solo laboratorio) los enlaces se leen del registro de correo simulado; en producción se enmascaran y la activación se niega con transporte simulado.
