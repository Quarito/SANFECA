# Matriz pantalla – tabla – campo · ANFECA, módulo solicitante (etapa 1, modelo de 38 tablas)

Fuente: el código del commit entregado (controladores y servicios `app/Services/Anfeca`) y `anfeca_modelo_38_tablas_vigente.sql`.

Las columnas **Guarda** se refieren a la escritura del rol operativo (ver `POSTGRESQL_PRIVILEGIOS.md`). Las columnas **Lee** se refieren a la consulta en servidor. La matriz de captura por sección, con ejemplos, está en `ANFECA_MATRIZ_PANTALLA_CAPTURA_SECCION.xlsx`.

| Pantalla (ruta) | Campo en pantalla | Tabla.campo que guarda | Lee / valida contra | Observaciones |
|---|---|---|---|---|
| Registro (`/registro/datos-personales`) | CURP, RFC, nombre(s), apellidos, género | `persona.pers_curp`, `pers_rfc`, `pers_nombre`, `pers_apellido_paterno`, `pers_apellido_materno`, `pers_genero`, `pers_activo` | Unicidad de CURP y RFC en `persona` | Normalización de nombre propio (NFC) |
| Registro | Institución, número de afiliación | `persona.pers_id_institucion`, `pers_num_afiliacion_institucion` | `institucion` | — |
| Registro | Correo (usuario), contraseña | `usuario.usua_nombre`, `usua_contrasenia` (hash), `usua_estatus`, `usua_id_rol`, `usua_id_persona` | `rol` | Sin tablas de sesión ni de tokens |
| Registro | Teléfonos (al menos uno) y correo de contacto | `comunicacion.comu_valor`, `comu_id_tipo_comunicacion`, `comu_visible`, `comu_id_persona` | `tipo_comunicacion` | El mensaje «al menos un teléfono» se muestra una sola vez |
| Registro | Entidad, calle, número exterior e interior | `domicilio.domi_id_entidad_federativa`, `domi_calle`, `domi_numero_ext`, `domi_numero_int`, `domi_id_persona` | `entidad_federativa` | — |
| Registro | Código postal, alcaldía/municipio, colonia | **No se guardan** (el modelo no tiene esas columnas en `domicilio`) | `colonia`, `alcaldia_municipio` (SEPOMEX local) | Sin FK `domi_id_colonia`. No se usa `comunicacion` para CP, municipio ni colonia (SEPOMEX sin cambios) |
| Mis datos (`/mis-datos`) | Los de Registro | Los mismos (UPDATE) | — | Solo lectura tras el envío de una solicitud |
| Selección de certificación (`/registro/certificacion`) | Organismo por el que accede (ANFECA, CACECA, CACSLA; sin preselección) | `persona.pers_id_organismo_accede_certificacion` | `organismo_accede_certificacion` (activos, `orac_estado`) | Validado también en servidor |
| Selección de certificación | Área de certificación (5) | `solicitud.soli_id_area_certificacion` | `area_certificacion` | — |
| Selección de certificación | Tipo de personal académico (PTC, PMT, PAES) | `solicitud.soli_id_tipo_personal_academico` | `tipo_personal_academico`, `convocatoria`, `tipo_convocatoria` | PAES visible e inhabilitado sin convocatoria aplicable (validado en frontend y backend) |
| Selección de certificación | Convocatoria vigente (no visible: se determina en servidor) | `solicitud.soli_id_convocatoria`, `soli_folio_solicitud`, `soli_fecha_registro_solicitud`, `soli_id_persona` | `convocatoria` (fechas de registro, hora de `America/Mexico_City`) | Sin excepciones temporales ni fechas simuladas; no se modifica `convocatoria` |
| Refrendo (`/registro/refrendo`) | Certificado previo (folio), artículos 13 y 14 e inciso | `solicitud.soli_numero_certificado`, `soli_art13`, `soli_art14`, `soli_id_articulo` | `historico_certificado` (fuente; solo lectura), `articulo_subindice` | Refrendo solicitado = último del histórico + 1 (cálculo dinámico, **no persistido**: AUD-010 pendiente). «No aplica» para primera vez |
| Formación académica (`/registro/formacion-academica`) | Licenciatura y último grado (nivel, título, institución, cédula) | `persona_estudio_profesional.pees_id_persona`, `pees_id_estuido_profesional`, `pees_cedula` | `estudio_profesional`, `nivel_profesional`, `institucion` | Obligatoria para todos los solicitantes |
| Formación académica | Título no catalogado | `estudio_profesional.espr_nombre`, `espr_id_nivel_profesional`, `espr_estado`, `espr_id_area_certificacion` (INSERT por columna) | Clave de equivalencia (sin duplicados) | — |
| Formación académica | Título y cédula de origen y último grado (4 PDF) | `persona_estudio_profesional.pees_url_titulo`, `pees_url_cedula` y un archivo privado | `PdfValido` (extensión, MIME, `%PDF-`/`%%EOF`, ≤ 5 MB) | Criterio aprobado OBS-007/012 (ver la discrepancia anotada abajo) |
| Documentos probatorios (`/registro/documentos-probatorios`) | Constancia de antigüedad; documentos de los artículos 13/14; comprobante de pago | `solicitud_documento.socu_id_solicitud`, `socu_id_documento`, `socu_fecha`, `socu_hora`; `estado_solicitud_documento.esdo_id_documentacion`, `esdo_id_estado_documento` (CARGADO), `esdo_observacion`, `esdo_fecha`, `esdo_hora`; comprobante: `pago.pago_id_solicitud`, `pago_url_comprobante` | `documento`, `estado_documento` | Archivo en `storage/app/private/anfeca/expedientes/<solicitud>/<socu>.pdf`; visor modal con PDF.js local, solo para su propietario |
| Documentos probatorios | Enlace de evidencias | `solicitud_documento.sodo_url` | — | No aplica a refrendos |
| Compromiso (`/registro/compromiso`) | Aceptación | `estado_solicitud.esso_*` (estado de la solicitud) | `c_estado_solicitud` | Texto fijo con la fecha **26/02/2027** en negritas (AUD-003) |
| Enviar y acuse (`/registro/completado`) | Confirmación de envío | `estado_solicitud.esso_id_solicitud`, `esso_id_c_estado_solicitud`, `esso_fecha`, `esso_hora`, `esso_descripcion`, `esso_siglas` | `c_estado_solicitud` | Una solicitud enviada queda en consulta (409 ante intentos de modificarla) |
| Inicio de sesión y recuperación | Correo, contraseña, enlace | `usuario.usua_contrasenia` (al restablecer) | `usuario` | Sin Password Broker y sin tablas de tokens. Enlace firmado de un solo uso, que caduca. Sin enumeración |
| Control de sesión | — | — (sesión en archivos) | — | Modal con cuenta regresiva de 15 s |

**Tablas que la aplicación nunca escribe:**
- `certificado`, `refrendo_certificado`, `evaluacion`, `dictamen`, `historico_certificado`;
- los catálogos `area_certificacion`, `tipo_personal_academico`, `organismo_accede_certificacion`, `institucion`, `entidad_federativa`, `alcaldia_municipio`, `colonia`, `convocatoria`, `tipo_convocatoria`, `articulo_subindice`, `documento`, `estado_documento`, `c_estado_solicitud`, `nivel_profesional`, `tipo_comunicacion` y `rol`.

**Discrepancia que debe confirmarse.** La solicitud de entrega indica conservar los cuatro documentos de formación «utilizando `solicitud_documento` y `documento`… `sodo_url`».
- La implementación aprobada (OBS-007/012) los guarda en `persona_estudio_profesional.pees_url_titulo` y `pees_url_cedula`, no en `solicitud_documento`.
- No se cambió el comportamiento aprobado. Se requiere confirmar cuál de los dos criterios rige.
