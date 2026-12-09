# F17-04 · Diccionario de datos auditado

Referencia: **modelo institucional vigente de 38 tablas** (36/37 solo históricos). Fuente estructural: base de laboratorio (idéntica al modelo de 38 tablas; ver `MATRIZ_ESTRUCTURAL_36_37_38_BASE.md`). Escrituras: escaneo estático de `app/` (`INVENTARIO_OPERACIONES_LECTURA_ESCRITURA.md`). «Escribe» lista las clases que asignan el atributo con literales; vacío = ninguna escritura detectada desde `app/` (puede haber escrituras dinámicas no resueltas). La estructura real de producción no estuvo disponible.


## `acta`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `acta_id_acta` | integer | no | PK | — |  |
| `acta_id_solicitud` | integer | sí | FK→solicitud.soli_id_solicitud | — |  |
| `acta_coordinador` | character varying(1024) | sí |  | — |  |
| `acta_secretario` | character varying(1024) | sí |  | — |  |
| `acta_sede` | character varying(1024) | sí |  | — |  |

## `alcaldia_municipio`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `almu_id_alcaldia` | integer | no | PK | — |  |
| `almu_id_entidad_federativa` | integer | no | FK→entidad_federativa.enfe_id_entidad_federativa | — |  |
| `almu_nombre` | character varying(150) | no |  | — |  |

## `area_certificacion`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `area_id_area_certificacion` | integer | no | PK | — |  |
| `area_descripcion` | character varying(200) | no |  | — |  |

## `articulo_subindice`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `arce_id_articulo` | integer | no | PK | — |  |
| `arce_subindice` | character varying(10) | no |  | — |  |
| `arce_descripcion` | character varying(100) | no |  | — |  |

## `c_estado_solicitud`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `ceso_id_c_estado_solicitud` | integer | no | PK | — |  |
| `ceso_estado_solicitud` | character varying(50) | no |  | — |  |

## `certificacion` (elemento del modelo vigente de 38 tablas; antes A-01/A-09)

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `certi_id_certificacion` | integer | no | PK | — |  |
| `certi_nombre` | character varying(156) | sí |  | — |  |

## `certificado`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `cert_id_certificado` | integer | no | PK | — |  |
| `cert_id_evaluacion` | integer | no | FK→evaluacion.eval_id_evaluacion | — | NOT NULL en las cuatro referencias. El código intenta escribir NULL para antecedentes históricos: sólo con compuerta estructural (H-F17-02). |
| `cert_folio` | character varying(100) | no |  | — |  |
| `cert_anio` | character varying(15) | no |  | — |  |
| `cert_estado` | character varying(5) | sí |  | — |  |

## `colonia`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `colo_id_colonia` | integer | no | PK | — |  |
| `colo_id_alcaldia` | integer | no | FK→alcaldia_municipio.almu_id_alcaldia | — |  |
| `colo_nombre` | character varying(150) | no |  | — |  |
| `colo_codigo_postal` | character varying(5) | no |  | — |  |

## `comunicacion`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `comu_id_comunicacion` | integer | no | PK | — |  |
| `comu_id_persona` | integer | no | PK FK→persona.pers_id_persona | AnfecaCoordinadorAlta, EdicionPersonalController, ExpedienteSolicitante, RegistroCoordinador |  |
| `comu_id_tipo_comunicacion` | integer | no | PK FK→tipo_comunicacion.tico_id_tipo_comunicacion | AnfecaCoordinadorAlta, EdicionPersonalController, ExpedienteSolicitante, RegistroCoordinador |  |
| `comu_valor` | character varying(150) | no |  | AnfecaCoordinadorAlta, EdicionPersonalController, ExpedienteSolicitante, RegistroCoordinador |  |
| `comu_visible` | boolean | sí |  | AnfecaCoordinadorAlta, EdicionPersonalController, ExpedienteSolicitante, RegistroCoordinador |  |

## `convocatoria`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `conv_id_convocatoria` | integer | no | PK | — |  |
| `conv_id_tipo_convocatoria` | integer | no | FK→tipo_convocatoria.tico_id_tipo_convocatoria | — |  |
| `conv_nombre` | character varying(150) | no |  | — |  |
| `conv_monto_recuperacion` | money | no |  | — |  |
| `conv_fecha_inicio_registro` | date | no |  | — |  |
| `conv_fecha_fin_registro` | date | no |  | — |  |
| `conv_fecha_resultado` | date | no |  | — |  |
| `conv_fecha_entrega_certificados` | date | no |  | — |  |
| `conv_puntuacion_max` | integer | no |  | — |  |
| `conv_puntuacion_min` | integer | no |  | — |  |
| `conv_lugar_entrega` | character varying(300) | sí |  | — |  |
| `conv_evento_entrega` | character varying(300) | sí |  | — |  |
| `conv_anio` | integer | sí |  | — |  |
| `conv_id_certificacion` | integer | sí | FK→certificacion.certi_id_certificacion | — |  |

## `dictamen`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `dict_id_dictamen` | integer | no | PK | — |  |
| `dict_id_tipo_dictamen` | integer | no | FK→tipo_dictamen.tidi_id_tipo_dictamen | — |  |
| `dict_id_evaluacion` | integer | sí | FK→evaluacion.eval_id_evaluacion | — |  |
| `dict_encabezado` | character varying(9) | no |  | — |  |
| `dict_folio_dictamen` | character varying(9) | no |  | — |  |
| `dict_fecha_dictamen_creacion` | date | no |  | — |  |
| `dict_hora_dictamen_creacion` | time without time zone | no |  | — |  |
| `dict_fecha_dictamen_ultima_impr` | date | sí |  | — |  |

## `documento`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `docu_id_documento` | integer | no | PK | — |  |
| `docu_descripcion` | character varying(150) | no |  | — |  |
| `docu_estatus` | character varying(3) | no |  | — |  |

## `domicilio`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `domi_id_domicilio` | integer | no | PK | — |  |
| `domi_id_persona` | integer | no | FK→persona.pers_id_persona | ExpedienteSolicitante |  |
| `domi_id_entidad_federativa` | integer | no | FK→entidad_federativa.enfe_id_entidad_federativa | EdicionPersonalController |  |
| `domi_calle` | character varying(170) | no |  | EdicionPersonalController |  |
| `domi_numero_ext` | character varying(6) | no |  | EdicionPersonalController |  |
| `domi_numero_int` | character varying(4) | sí |  | EdicionPersonalController |  |

## `entidad_federativa`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `enfe_id_entidad_federativa` | integer | no | PK | — |  |
| `enfe_nombre` | character varying(85) | no |  | — |  |

## `estado_documento`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `esdo_id_estado_documento` | integer | no | PK | — |  |
| `esdo_estado_documento` | character varying(250) | no |  | — |  |
| `esdo_estado` | character varying(3) | no |  | — |  |

## `estado_solicitud`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `esso_id__estado_solicitud` | integer | no | PK | — |  |
| `esso_id_c_estado_solicitud` | integer | sí | FK→c_estado_solicitud.ceso_id_c_estado_solicitud | EtapasSolicitud, Tramites |  |
| `esso_id_solicitud` | integer | no | FK→solicitud.soli_id_solicitud | EtapasSolicitud, Tramites |  |
| `esso_descripcion` | character varying(55) | no |  | EtapasSolicitud, Tramites |  |
| `esso_siglas` | character varying(2) | no |  | EtapasSolicitud, Tramites | Siglas del estado: BO/EN/CO (IDs 7/8/9) generales; RF/FA/DP/CA son etapas (H-20: JSON con bandera activa; con bandera apagada se siguen escribiendo con IDs 1-6). |
| `esso_fecha` | date | no |  | EtapasSolicitud, Tramites |  |
| `esso_hora` | time without time zone | no |  | EtapasSolicitud, Tramites |  |
| `esso_motivo_rechazo` | character varying(300) | sí |  | Tramites |  |

## `estado_solicitud_documento`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `esdo_id_estado_solicitud_docume` | integer | no | PK | — |  |
| `esdo_id_documentacion` | integer | no | FK→solicitud_documento.socu_id_documentacion | DocumentosPdm, RecepcionDocumental, RevisionDocumental |  |
| `esdo_id_estado_documento` | integer | no | FK→estado_documento.esdo_id_estado_documento | DocumentosPdm, RecepcionDocumental, RevisionDocumental |  |
| `esdo_observacion` | character varying(300) | no |  | DocumentosPdm, RecepcionDocumental, RevisionDocumental |  |
| `esdo_fecha` | date | no |  | DocumentosPdm, RecepcionDocumental, RevisionDocumental |  |
| `esdo_hora` | time without time zone | no |  | DocumentosPdm, RecepcionDocumental, RevisionDocumental |  |

## `estudio_profesional`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `espr_id_estudio_profesional` | integer | no | PK | — |  |
| `espr_id_nivel_profesional` | integer | no | FK→nivel_profesional.nipr_id_nivel_profesional | RegistrarTituloProfesional |  |
| `espr_nombre` | character varying(150) | no |  | RegistrarTituloProfesional |  |
| `espr_estado` | character varying(3) | no |  | RegistrarTituloProfesional | La aplicación inserta registros de este catálogo con un marcador de estado propio (ver H-F17-05). |
| `espr_id_area_certificacion` | integer | sí | FK→area_certificacion.area_id_area_certificacion | RegistrarTituloProfesional |  |

## `evaluacion`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `eval_id_evaluacion` | integer | no | PK | — |  |
| `eval_id_solicitud` | integer | no | FK→solicitud.soli_id_solicitud | EvaluacionNumerica |  |
| `eval_puntuacion` | integer | sí |  | EvaluacionNumerica | NULL para arts. 13/14 (evaluación sin puntuación, «Pendiente de dictamen»); 0..5000 en las demás. |
| `eval_fecha_evaluacion` | date | no |  | EvaluacionNumerica |  |
| `eval_hora_evaluacion` | time without time zone | no |  | EvaluacionNumerica |  |
| `eval_folio_evaluacion` | character varying(15) | sí |  | — | Ampliación A-07; la aplicación NO la escribe (no hay regla institucional de folio). |

## `historico_certificado`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `hice_id_historico_certificado` | integer | no | PK | — |  |
| `hice_anio_certificacion` | character varying(4) | sí |  | SembrarLaboratorioAnfeca |  |
| `hice_numero_certificacion` | character varying(4) | sí |  | SembrarLaboratorioAnfeca |  |
| `hice_tipo` | character varying(15) | sí |  | SembrarLaboratorioAnfeca |  |
| `hice_folio_certificado` | character varying(7) | no | PK | SembrarLaboratorioAnfeca |  |
| `hice_curp` | character varying(18) | sí |  | SembrarLaboratorioAnfeca |  |
| `hice_area_certificacion` | character varying(120) | sí |  | SembrarLaboratorioAnfeca |  |
| `hice_nombre` | character varying(250) | sí |  | — | Ampliación A-06 (nombre separado). |
| `hice_apaterno` | character varying(250) | sí |  | — |  |
| `hice_amaterno` | character varying(250) | sí |  | — |  |

## `institucion`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `inst_id_institucion` | integer | no | PK | — |  |
| `inst_numero_afiliacion` | character varying(7) | sí |  | SembrarLaboratorioAnfeca |  |
| `inst_nombre` | character varying(300) | no |  | SembrarLaboratorioAnfeca |  |
| `inst_facultad` | character varying(500) | sí |  | SembrarLaboratorioAnfeca |  |
| `inst_zona` | character varying(80) | sí |  | SembrarLaboratorioAnfeca |  |
| `inst_coord_regional_cert_academica` | character varying(200) | sí |  | SembrarLaboratorioAnfeca |  |
| `inst_campus` | character varying(255) | sí |  | — |  |
| `inst_sede` | character varying(255) | sí |  | — |  |

## `nivel_profesional`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `nipr_id_nivel_profesional` | integer | no | PK | — |  |
| `nipr_nivel_profesional` | character varying(300) | no |  | — |  |

## `organismo_accede_certificacion` (elemento del modelo vigente de 38 tablas; antes A-01/A-09)

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `orac_id_organismo_accede_certificacion` | integer | no | PK | — |  |
| `orac_organismo` | character varying(225) | sí |  | — |  |
| `orac_siglas` | character varying(7) | sí |  | — |  |
| `orac_estado` | boolean | sí |  | — |  |

## `pago`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `pago_id_pago` | integer | no | PK | — |  |
| `pago_id_solicitud` | integer | no | FK→solicitud.soli_id_solicitud | DocumentosPdm |  |
| `pago_url_comprobante` | character varying(255) | no |  | DocumentosPdm, SustitucionDocumental |  |

## `persona`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `pers_id_persona` | integer | no | PK | — |  |
| `pers_id_institucion` | integer | sí | FK→institucion.inst_id_institucion | AdministracionCoordinador, EdicionFormacionController, ExpedienteSolicitante, RegistroCoordinador | Institución de afiliación; en coordinadores regionales define la zona (reutilización semántica documentada). |
| `pers_nombre` | character varying(150) | no |  | AdministracionCoordinador, AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `pers_apellido_paterno` | character varying(60) | sí |  | AdministracionCoordinador, AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `pers_apellido_materno` | character varying(60) | sí |  | AdministracionCoordinador, AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `pers_curp` | character varying(18) | no |  | AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `pers_rfc` | character varying(13) | no |  | AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `pers_genero` | character varying(1) | sí |  | ExpedienteSolicitante |  |
| `pers_num_afiliacion_institucion` | character varying(10) | sí |  | EdicionFormacionController, ExpedienteSolicitante |  |
| `pers_activo` | boolean | sí |  | AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador | Persona activa; una persona inactiva bloquea el acceso de su cuenta. |
| `pers_id_organismo_accede_certificacion` | integer | sí | FK→organismo_accede_certificacion.orac_id_organismo_accede_certificacion | EdicionCertificacionController, SeleccionCertificacionController | Ampliación A-10 (38 tablas): organismo de certificación elegido por el solicitante. |

## `persona_estudio_profesional`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `pees_id_persona_estudio_profesi` | integer | no | PK | — |  |
| `pees_id_estuido_profesional` | integer | no | PK FK→estudio_profesional.espr_id_estudio_profesional | EdicionFormacionController, FormacionPdm |  |
| `pees_id_persona` | integer | no | PK FK→persona.pers_id_persona | FormacionPdm |  |
| `pees_url_titulo` | character varying(300) | sí |  | FormacionPdm |  |
| `pees_cedula` | character varying(20) | sí |  | FormacionPdm |  |
| `pees_url_cedula` | character varying(180) | sí |  | FormacionPdm |  |

## `privilegio`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `priv_id_privilegio` | integer | no | PK | — |  |
| `priv_nombre` | character varying(150) | no |  | — |  |
| `priv_descripcion` | character varying(150) | no |  | — |  |

## `refrendo_certificado`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `rece_id_refrendo_certificacion` | integer | no | PK | — |  |
| `rece_id_evaluacion` | integer | sí | FK→evaluacion.eval_id_evaluacion | — | Admite NULL en el modelo (antecedentes sin evaluación). |
| `rece_id_certificado` | integer | no | FK→certificado.cert_id_certificado | — |  |
| `rece_numero_refrendo` | integer | no |  | — |  |
| `rece_anio_refrendo` | integer | no |  | — |  |
| `rece_art14` | boolean | sí |  | — |  |
| `rece_art13` | boolean | no |  | — |  |

## `rol`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `rol_id_rol` | integer | no | PK | — |  |
| `rol_nombre` | character varying(150) | no |  | — |  |

## `rol_privilegio`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `ropr_id_rol_privilegio` | integer | no | PK | — |  |
| `ropr_id_rol` | integer | no | FK→rol.rol_id_rol | — |  |
| `ropr_id_privilegio` | integer | no | FK→privilegio.priv_id_privilegio | — |  |

## `sede`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `sede_id_sede` | integer | no | PK | — |  |
| `inst_id_institucion` | integer | no | FK→institucion.inst_id_institucion | SembrarLaboratorioAnfeca |  |
| `sede_descripcion` | character varying(150) | no |  | SembrarLaboratorioAnfeca |  |

## `solicitud`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `soli_id_solicitud` | integer | no | PK | Tramites |  |
| `soli_id_persona` | integer | no | FK→persona.pers_id_persona | Tramites |  |
| `soli_id_area_certificacion` | integer | no | FK→area_certificacion.area_id_area_certificacion | EdicionCertificacionController, Tramites |  |
| `soli_id_tipo_personal_academico` | integer | no | FK→tipo_personal_academico.tipa_id_tipo_personal_academico | EdicionCertificacionController, Tramites |  |
| `soli_id_convocatoria` | integer | sí | FK→convocatoria.conv_id_convocatoria | Tramites |  |
| `soli_id_articulo` | integer | sí | FK→articulo_subindice.arce_id_articulo | Tramites |  |
| `soli_numero_certificado` | character varying(10) | sí |  | CorreccionModalidad, Tramites | Certificado anterior (antecedente) citado en el refrendo; no es folio del certificado nuevo. |
| `soli_fecha_registro_solicitud` | date | no |  | Tramites |  |
| `soli_folio_solicitud` | integer | no |  | Tramites |  |
| `soli_art13` | boolean | no |  | Tramites |  |
| `soli_art14` | boolean | no |  | Tramites |  |

## `solicitud_documento`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `socu_id_documentacion` | integer | no | PK | — |  |
| `socu_id_solicitud` | integer | no | FK→solicitud.soli_id_solicitud | DocumentosPdm, RecepcionDocumental, SustitucionDocumental |  |
| `socu_id_documento` | integer | no | FK→documento.docu_id_documento | DocumentosPdm, RecepcionDocumental, SustitucionDocumental |  |
| `socu_fecha` | date | no |  | DocumentosPdm, RecepcionDocumental, SustitucionDocumental |  |
| `socu_hora` | time without time zone | no |  | DocumentosPdm, RecepcionDocumental, SustitucionDocumental |  |
| `sodo_url` | character varying(300) | sí |  | CorreccionModalidad, DocumentoProbatorioController, DocumentosPdm, RecepcionDocumental, SustitucionDocumental | Ampliación A-08; la aplicación sí la escribe (ruta del archivo). |

## `tipo_comunicacion`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `tico_id_tipo_comunicacion` | integer | no | PK | — |  |
| `tico_tipo_comunicacion` | character varying(50) | no |  | — |  |
| `tico_estado` | character varying(3) | no |  | — |  |

## `tipo_convocatoria`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `tico_id_tipo_convocatoria` | integer | no | PK | — |  |
| `tico_tipo_convocatoria` | character varying(150) | no |  | — |  |
| `tico_estado` | character varying(3) | no |  | — |  |
| `tico_siglas` | character varying(65) | no |  | — |  |

## `tipo_dictamen`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `tidi_id_tipo_dictamen` | integer | no | PK | — |  |
| `tidi_descripcion` | character varying(120) | no |  | — |  |
| `tidi_tipo_dictamen_estado` | boolean | no |  | — |  |

## `tipo_personal_academico`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `tipa_id_tipo_personal_academico` | integer | no | PK | — |  |
| `tipa_descripcion` | character varying(150) | no |  | — |  |
| `tipa_estado` | boolean | no |  | — |  |

## `usuario`

| Atributo | Tipo | Nulo | Llave | Escribe | Observación semántica |
|---|---|---|---|---|---|
| `usua_id_usuario` | integer | no | PK | — |  |
| `usua_id_persona` | integer | no | FK→persona.pers_id_persona | AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `usua_id_rol` | integer | no | FK→rol.rol_id_rol | AnfecaCoordinadorAlta, ExpedienteSolicitante, RegistroCoordinador |  |
| `usua_nombre` | character varying(150) | no |  | AnfecaCoordinadorAlta, EdicionPersonalController, ExpedienteSolicitante, RegistroCoordinador | Correo de acceso (no hay columna de correo). Sin unicidad en el modelo; el acceso rechaza duplicados. |
| `usua_contrasenia` | character varying(255) | no |  | AdministracionCoordinador, AnfecaCoordinadorAlta, ExpedienteSolicitante, RecuperacionCuentas, RegistroCoordinador | Hash bcrypt. Altas por SQL con $2a$/$2b$ se normalizan a $2y$ al ingresar (F17-01). |
| `usua_estatus` | character varying(20) | no |  | AdministracionCoordinador, AnfecaCoordinadorAlta, AutorizacionDatos, ExpedienteSolicitante, RegistroCoordinador | Habilitación de la cuenta. DATOS_AUTORIZADOS es valor histórico (Fase 17). Mezcla histórica de cuenta y autorización: ver F17-03/ADR-003. |
