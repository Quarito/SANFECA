# Matriz de estados y transiciones de la solicitud

Catálogo **real** `c_estado_solicitud` (`catalogos.sql` de 8088, 9 registros). No se elimina, fusiona, renombra ni
duplica ninguno, y no se agregan estados. Cada transición inserta una fila nueva en `estado_solicitud` (historial
completo, nunca se actualiza ni se borra):
- `esso_id_c_estado_solicitud`: id real del catálogo.
- `esso_descripcion`: descripción exacta del catálogo.
- `esso_siglas`: siglas internas.
- `esso_fecha`, `esso_hora`: momento del evento.

El id se resuelve por la **descripción exacta** (`Catalogo::estadoSolicitud`); si falta, la operación falla (no se crea).

## Catálogo y uso

| Id real | `ceso_estado_solicitud` | Siglas | Uso en la aplicación |
|---|---|---|---|
| 1 | Datos de refrendo registrados | RF | Refrendo: certificado anterior validado (art. 13/14) |
| 2 | Formación académica autorizada | FA | La persona autoriza su formación académica |
| 3 | Enviada | EN | **Envío formal** confirmado por la persona |
| 4 | Documentos probatorios registrados | DP | Constancia de antigüedad y comprobante de pago (más los del art. 14 cuando aplica) |
| 5 | Borrador | BO | Se crea la solicitud al seleccionar la certificación |
| 6 | Compromiso de entrega aceptado | CA | Aceptación del compromiso |
| 7 | En borrador | — | **No se usa.** Posible duplicado semántico de 5 |
| 8 | Enviado | — | **No se usa.** Posible duplicado semántico de 3 |
| 9 | Completado | — | **No se usa.** Ninguna acción de la persona ni de la coordinación lo origina: un «trámite concluido» requiere revisión documental o dictaminación, que **no están autorizadas** |

**Decisión pendiente** (`PENDIENTES_AUTORIZACION.md` #3): definir si 7, 8 y 9 tienen un papel distinto o son residuos.
Mientras tanto no se escriben ni se ocultan; los reportes que lean el catálogo deben agruparlos con cuidado.

## Situaciones del proceso, distinguidas

| Situación | Cómo se determina (sin estados nuevos) | Estado de la solicitud |
|---|---|---|
| Registro en proceso | Hay `persona`/`usuario`, pero aún no hay `solicitud` (datos sin autorizar o certificación no seleccionada) | Sin solicitud |
| Expediente incompleto | Hay `solicitud` con BO y faltan etapas aplicables (FA, DP, CA y, en refrendo, RF) | Borrador (5) |
| Expediente listo para envío | Están todas las etapas aplicables (avance de captura **100 %**), sin EN | Borrador (5) |
| Solicitud formalmente enviada | Existe el evento EN, registrado solo por la acción «Confirmar envío» | Enviada (3) |
| Trámite concluido por coordinación | **No existe en esta fase** (revisión documental y evaluación sin autorizar) | — (9 sin uso) |

**Un avance del 100 % no es un envío.** El seguimiento de coordinación calcula el avance sin la etapa de envío y
clasifica la solicitud como «Listo para envío» hasta que exista EN (`SeguimientoRegistros`).

## Transiciones (acción real del usuario → evento)

| # | Desde | Acción del usuario | Validaciones del servidor | Evento (id) | Controlador / servicio |
|---|---|---|---|---|---|
| T1 | Sin solicitud | Selecciona certificación, tipo de personal y área | Datos personales autorizados; sin otra solicitud en proceso; primera vez permitida o certificado anterior válido | BO (5) | `SeleccionCertificacionController@store` → `Tramites::crear` |
| T2 | BO | (Refrendo) valida su certificado anterior | El certificado existe, pertenece a su CURP y certificación, y está en periodo | RF (1) | `Tramites` (refrendo) |
| T3 | BO/RF | Autoriza su formación académica | Origen y último grado completos, institución válida, documentos académicos cargados (también en refrendos del art. 14) | FA (2) | `FormacionAcademicaController` |
| T4 | FA | Registra los documentos probatorios | Formación autorizada; archivos válidos (PDF, JPG o PNG); los del art. 14 cuando aplica | DP (4) | `DocumentoProbatorioController` |
| T5 | DP | Acepta el compromiso de entrega | Solicitud en borrador (fila bloqueada); se registra una sola vez | CA (6) | `AceptacionCompromisoController@guardar` |
| T6 | CA | **Confirma el envío** | Todos los requisitos, compromiso aceptado, selección completa; dentro de una transacción con la fila bloqueada; solo desde borrador | EN (3) | `RegistroCompletadoController@confirmar` |
| — | EN | Cualquier modificación | La solicitud queda bloqueada: formularios en solo lectura; acuse disponible | — | Todas las pantallas |

No hay transiciones automáticas ni regresiones: un evento no se borra y un envío no se revierte desde la aplicación.

## Comparación con ANFECA_ENSAYO (8086)

En 8086, `solicitudes_certificacion.estado` vale `borrador` o `enviado`. Las etapas se marcan con atributos propios de
Laravel (`formacion_completada_at`, `compromiso_aceptado`, `fecha_envio`). En la integración directa, la misma
secuencia se registra como eventos del historial oficial:

| 8086 | Modelo institucional |
|---|---|
| `estado = borrador` al crear | BO (5) |
| Certificado anterior validado | RF (1) |
| `formacion_completada_at` | FA (2) |
| Documentos probatorios guardados | DP (4) |
| `compromiso_aceptado = true` | CA (6) |
| `estado = enviado`, `fecha_envio` | EN (3) con fecha y hora |

Las reglas visibles (no avanzar sin la etapa previa, 100 % ≠ enviada, bloqueo tras el envío) son las mismas. Las cubre
la prueba E2E (envío, folio, acuse y bloqueo) y la prueba de pantallas.
