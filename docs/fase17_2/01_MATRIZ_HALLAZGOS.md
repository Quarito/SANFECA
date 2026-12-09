# Fase 17.2 · Matriz de hallazgos y clasificación

Clasificaciones: **CV** = CORREGIDO Y VALIDADO (en laboratorio, con prueba determinista que no depende de datos institucionales) · **CP** = CORREGIDO, PENDIENTE DE VALIDACIÓN INSTITUCIONAL · **P** = PENDIENTE · **B** = BLOQUEADO · **NV** = NO VERIFICABLE (falta evidencia institucional).
«Validado» significa validado en el laboratorio aislado (plantilla A: catálogos institucionales sin privilegios artificiales; plantilla B: valores históricos existentes). Nada se declara resuelto en 8097/producción sin su validación institucional.

## AUD005
| Id | Hallazgo | Corrección 17.2 | Evidencia | Clase |
|---|---|---|---|---|
| AUD005-01 | Estados históricos 1–6 en `c_estado_solicitud` | Lectura compatible; H-20 consolida en JSON privado; no se crean estados; el control de liberación falla ante un estado no autorizado. | `pruebas_h20_*`, `pruebas_f172_proteccion_catalogos` P2-est | CV (código) · CP (equivalencias con 8097) |
| AUD005-02 | Rol 4 `admin` y privilegios 4/5; `InicializacionAdmin` insertaba catálogo | Eliminadas las inserciones; la activación usa el rol `superusuario`; sin privilegios en la autorización. Los valores de 8097 no se tocan. | `pruebas_f17_inicializacion` F17I-19/27/28; matriz de 38 tablas | CV (código) · P (conciliación de datos: documento 04) |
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
| El panel «Privilegios efectivos» de `AdminUsuarios.vue` conserva su encabezado | Observación de producto (doc 08); no se modificó el archivo para respetar la huella validada. |
