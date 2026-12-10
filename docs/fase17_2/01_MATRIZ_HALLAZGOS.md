# Fase 17.2 · Matriz de hallazgos y clasificación

Clasificaciones: **CV** = CORREGIDO Y VALIDADO (en laboratorio, con prueba determinista que no depende de datos institucionales) · **CP** = CORREGIDO, PENDIENTE DE VALIDACIÓN INSTITUCIONAL · **P** = PENDIENTE · **B** = BLOQUEADO · **NV** = NO VERIFICABLE (falta evidencia institucional).
«Validado» significa validado en el laboratorio aislado (plantilla A: catálogos institucionales sin privilegios artificiales; plantilla B: valores históricos existentes). Nada se declara resuelto en 8097/producción sin su validación institucional.

## AUD005
| Id | Hallazgo | Corrección 17.2 | Evidencia | Clase |
|---|---|---|---|---|
| AUD005-01 | Estados históricos 1–6 en `c_estado_solicitud` | Lectura compatible; H-20 consolida en JSON privado; no se crean estados; el control de liberación falla ante un estado no autorizado. | `pruebas_h20_*`, `pruebas_f172_proteccion_catalogos` P2-est | CV (código) · CP (equivalencias con 8097) |
| AUD005-02 | ~~Rol 4 `admin`~~ **AUTORIZADO por el responsable técnico (deja de ser hallazgo)**; privilegios 1–5 y 7 asignaciones siguen sin autorizar; `InicializacionAdmin` insertaba catálogo | Eliminadas las inserciones (la aplicación **nunca** crea el rol admin); la activación **usa** el rol admin existente y se niega si falta; sin privilegios en la autorización. Los valores de 8097 no se tocan. | `pruebas_f17_inicializacion` F17I-19/27/28; `pruebas_f172_rol_admin`; matriz de 38 tablas | CV (código) · P (privilegios, asignaciones y organismos duplicados: documento 04) |
| AUD005-03 | Organismos duplicados 4–6 | Investigados en solo lectura por la auditoría de catálogos; **no se eliminan**; propuesta separada. | `anfeca:auditar-catalogos`, P2-org | CP · P (decisión institucional) |
| AUD005-04 | `anfeca:catalogos` cargaba valores | Solo lectura (verifica los 3 estados documentales requeridos). | `CargarCatalogosAnfeca` | CV |
| AUD005-05 | Auditoría de catálogos | Cobertura de los 15 catálogos; NO VERIFICABLE si falta referencia; códigos 0/1/2/3/4. | `AuditarCatalogosAnfeca`, P3 | CV · NV (referencia institucional) |
| AUD005-06 | Roles por zona en `config/anfeca_8088.php` | Retirados; el regional es el rol `coordinador` con zona por institución. | `pruebas_f17_regionales` | CV |
| AUD005-07 | Dependencias de privilegios | Eliminadas de `Cuenta`, `AutorizacionAdmin`, `AccesoAdmin`, `SolicitudCertificacionPolicy`, `AlcanceZona`, `RecepcionDocumental`; capacidades por rol. | suites sobre plantilla A | CV |
| AUD005-08 | Convocatorias ficticias | Excluidas del código operativo (solo laboratorio, fuera del paquete). | escaneo estático (L5) y matriz de 38 tablas | CV |

## Bloques del requerimiento
| Bloque | Tema | Clase | Notas |
|---|---|---|---|
| A | Autenticación del superusuario | CP | Causas posibles corregidas y probadas (doc 02). **La causa real del incidente no está demostrada**; validar con el caso real (solo lectura). |
| B | Roles institucionales y Admin técnico firmado | CV | Doc 10. Validación institucional pendiente de la llave pública real y de la emisión de autorizaciones. |
| C | Coexistencia de perfiles | CV | Doc 11. Sin impedimentos físicos para la coexistencia. |
| D | AUD005-01…08 | ver tabla anterior | |
| E | Estados de usuario y DATOS_AUTORIZADOS | CV | Doc 12; las cuatro combinaciones de banderas. |
| F | Coordinadores, versión, auditoría operativa | CV | Doc 13. |
| G | Auditoría relacional de 38 tablas | CV (código) · NV (4 certificados históricos; doc 09) | `MATRIZ_AUDITORIA_38_TABLAS.md`: ninguna escritura a catálogos protegidos. |
| H | Control de liberación permanente | CV | Doc 14; pruebas preventivas. |
| Instalación/reversión | Plan sobre 8097 | CP | Doc 03; no se ejecutó en 8097. |

## Hallazgos adicionales detectados durante la fase
| Hallazgo | Estado |
|---|---|
| `anfeca:version` definía `--version`, que choca con la opción global de Artisan («An option named "version" already exists») | **Corregido** (`--numero`) y cubierto por `pruebas_f172_auditoria` F172F-10/11. |
| La activación rechazaba a una persona con solicitudes (impedía la coexistencia) | **Corregido**: se reutiliza la persona; las solicitudes no se tocan (F17I-30). |
| Fixtures de laboratorio creaban rol `admin`/privilegios (contradice «el desarrollo se adapta al modelo») | **Corregido**: las suites usan superusuario + autorización firmada de laboratorio; no crean roles ni privilegios. |
| El panel «Privilegios efectivos» de `AdminUsuarios.vue` presentaba permisos funcionales como si fueran privilegios del catálogo | **Corregido en el cierre de validación**: «Permisos y facultades efectivas» con rol, estados, alcance, autorización técnica, facultades y causas de bloqueo (doc 08; nueva huella `94b2f876…`). Navegador F17N-06…10. |

## Hallazgos del cierre de validación
| Hallazgo | Estado | Clase |
|---|---|---|
| Suites de navegador sin cobertura de la UI de 8097 (selectores de la interfaz anterior) | Navegador Admin reescrito: 44/44 (nueva cuenta, edición, permisos y diagnóstico, restablecimiento, desactivación/reactivación, reautenticación, validaciones, errores, cierre de modales, restricciones por perfil, autorización técnica diferenciada, revocación) | CV |
| Ocho suites de navegador (Admin, F14, F16, H-20, S2, solicitantes, autorización de datos ×2, activación) ejecutadas con huella de los 15 catálogos antes/después | Todas verdes; catálogos `SIN_CAMBIOS` en cada una | CV |
| Suites de laboratorio relajaban `certificado.cert_id_evaluacion` a NULL | **Superado (N-01):** el modelo institucional admite NULL; ya no hay relajación, variante ni pruebas NA (documento 09) | CV |
| **Fixtures de laboratorio escriben en catálogos de la base desechable**: documentos 6/7 «Fotografías físicas» / «Comprobante de pago original» y estado 9 (suites C5 recepción, F14 evaluaciones, H-20 aceptación y preparados de navegador) y un rol heredado `coordinador_zona_3` en la prueba de compatibilidad regional | **No es código de la aplicación** y no llega al paquete, pero se declara: `RecepcionDocumental` exige los documentos 6/7 con esas descripciones y el catálogo institucional de laboratorio trae otras (p. ej. 6 = «Comprobante de pago»). **Pendiente institucional**: confirmar los documentos 6/7 reales de 8097 (si difieren, la recepción física devolverá 409 «Catálogo documental inconsistente» en vez de adaptar el catálogo) | NV · P |
| Seguridad final (24 verificaciones): separación superusuario nacional/técnico, sin escalamiento ni autoasignación, revocación, llave inexistente/inválida/sustituida, firmas ajenas, copia entre cuentas, HMAC, paquete sin secretos, coexistencia no destructiva, altas concurrentes | Todas verdes (`pruebas_f172_seguridad_final.php`) | CV |
| Límite de acceso por IP (5/min) afectaba a las pruebas de navegador con varios perfiles | Se limpia la caché del laboratorio entre inicios de sesión de prueba; **la defensa no se modificó** | CV |

## Adecuación por autorización institucional del rol `admin` (ID 4)
| Hallazgo / requisito | Resultado | Clase |
|---|---|---|
| Rol `admin` autorizado exclusivamente para Administración técnica; catálogo ROL = 1–4 | Referencia institucional de `rol` actualizada (IDs 1–4); el control de liberación reconoce el ID 4 y falla ante cualquier otro rol (id 5+, duplicado, `coordinador_zona_N`) | CV |
| El admin nunca adquiere facultades académicas (archivo eliminado/alterado/corrupto, revocación, sin llave, llave inválida, almacén no disponible) | `pruebas_f172_rol_admin` F172R-03…12 | CV |
| El superusuario nacional no adquiere facultades técnicas (ni copiando una autorización) | F172R-13/14, F172S-02 | CV |
| La aplicación no inserta el rol admin; si falta, la activación se niega | `rol_admin_no_existe`; P4 de la protección de catálogos | CV |
| Privilegios 1–4 y asignaciones superusuario/coordinador/admin (confirmados); `admin_usuarios`, asignación del solicitante y organismos duplicados 4–6 | Confirmados: **integrados** a la autorización efectiva (`Cuenta::tienePrivilegio`, denegado por defecto; `pruebas_f172_privilegios`). Pendientes de definición: `admin_usuarios` (sin dependencia) y asignación del participante; organismos 4–6: propuesta independiente (`04`) | CV · P |
| SoloSolicitantes: un admin sin autorización podía pasar al flujo de solicitantes | **Corregido** (403) | CV |

## Cierre diferencial (Fase 17.2 · continuación controlada)
| Hallazgo / requisito | Resultado | Clase |
|---|---|---|
| El modo con `ANFECA_AUTORIZACION_JSON=false` escribía `DATOS_AUTORIZADOS` (valor fuera del dominio ACTIVO/INACTIVO) y existía `exportar-a-legado` | **Retirados**: la autorización solo se escribe en el JSON de `AutorizacionDatos`; sin almacenamiento JSON se rechaza con mensaje claro (sin recurso a PostgreSQL). `pruebas_f17_autorizacion` F17-02…07 (bandera apagada), navegador `autdatos` json=false | CV |
| Desactivar una cuenta con el valor histórico `DATOS_AUTORIZADOS` lo sobrescribía a INACTIVO (pérdida de la autorización personal) | Se rechaza (409) en `CuentasAdmin` y `AdministracionCoordinador`; F172P-18 | CV |
| 5 solicitantes con `DATOS_AUTORIZADOS` en 8097 | Compatibilidad histórica: acceso y bloqueo conservados; sin conversión, fechas ni JSON fabricados | CV (lab) · P (decisión institucional sobre su futuro) |
| Capacidades por rol sin consultar privilegios | Integradas con los privilegios institucionales 1–4; `admin_usuarios` sin dependencia | CV |
| `pers_activo` NULL/false | Fail-closed (`Cuenta::personaActiva`) | CV |
| H-20 protegido | Idéntico a `f88fa54` (`scripts/operacion/auditoria/no_regresion_h20.sh`) | CV |
| Dominios no confirmados (documento, estado_documento, nivel, área, artículo, convocatoria, comunicación, tipo de personal, dictamen, `espr_estado`, zonas) | Documentados en `18_MATRIZ_DOMINIOS.md` como observados/incorporados por el desarrollo/pendientes; sin cambios de datos ni valores inventados | P |
| Control de catálogos: clase nueva `PENDIENTE_DE_DEFINICION` (informativa) y `FALTANTE` para asignaciones autorizadas ausentes | `AuditarCatalogosAnfeca`; P1–P4 verdes | CV |

## Cierre definitivo (OBS-17.2-01…07 derivadas de las pruebas institucionales en 8097)
| Id | Hallazgo | Corrección | Evidencia | Clase |
|---|---|---|---|---|
| OBS-17.2-01 | Diagnóstico «NO IDENTIFICABLE» (falta `VERSION_CANDIDATO.json`) | Manifiesto v2 con huella por archivo, origen y correspondencia con el commit (nunca afirmada con ajustes); generador independiente de Laravel; `anfeca:version --declarar-ajustes`; el constructor del paquete lo incluye | `pruebas_f172_cierre_definitivo` CD01-01…13 | CV (lab) · CP (el TAR lo genera ahora; confirmar en 8097) |
| OBS-17.2-02 | `cert_id_evaluacion` tratado como NOT NULL | SQL oficial corregido (SHA-256 ec95c06f…1774), config, PanelTecnico, mensajes, pruebas (25 NA ejecutadas), documentación | CD02-01…12 + regresión sin NA | CV |
| OBS-17.2-03 | Coordinador inactivo con `ALCANCE_DE_ZONA_NO_RESUELTO` | Se distingue cuenta inactiva por decisión (info) de cuenta activa con alcance incorrecto (alta); la inconsistencia no se oculta | CD03-01…06, F17N-66 | CV |
| OBS-17.2-04 | Almacén privado dentro del directorio de la versión | Estrategia + scripts verificables (volumen + enlace), no ejecutada en 8097 | `pruebas_f172_persistencia` P-01…15, doc 20 | CV (lab) · P (ejecución institucional) |
| OBS-17.2-05 | Advertencia de ubicación rotulada «Evidencia de etapas pendiente» y con `etapas recuperar` | Clasificación por naturaleza: persistencia, configuración, pendiente, ambigua, corrupción, desalineación | CD05-01…08 | CV |
| OBS-17.2-06 | Presentación de Usuarios | Columnas Estado/Datos personales, acciones en cuadrícula de dos columnas, tabla adaptable | F17N-67/68 + capturas | CV |
| OBS-17.2-07 | `DATOS_AUTORIZADOS` mostrado como estatus | Laravel entrega estado efectivo ACTIVO/INACTIVO y la situación de autorización por separado; filtros por estado efectivo; el valor solo como antecedente técnico en Auditoría; PostgreSQL no se modifica | CD07-01…14, F17N-60…69 | CV |
