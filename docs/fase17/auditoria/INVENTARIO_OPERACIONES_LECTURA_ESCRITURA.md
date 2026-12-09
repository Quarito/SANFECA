# F17-04 · Inventario de operaciones de lectura y escritura por tabla (escaneo estático de `app/`)

Generado por `scripts/operacion/auditoria/escanear_persistencia.py` (heurístico, solo lectura del código). Referencia de tablas: modelo físico de 38 tablas. «Columnas» = literales detectados en el sitio de escritura.

| Tabla | Cols. modelo | Escrituras (sitios) | Operaciones | Archivos que escriben | Lecturas (sitios) | Archivos que leen |
|---|---|---|---|---|---|---|
| `acta` | 5 | 0 | — | — | 0 | 0 |
| `alcaldia_municipio` | 3 | 0 | — | — | 2 | 1 |
| `area_certificacion` | 2 | 0 | — | — | 13 | 10 |
| `articulo_subindice` | 3 | 0 | — | — | 2 | 2 |
| `c_estado_solicitud` | 2 | 0 | — | — | 4 | 3 |
| `certificacion` | 2 | 0 | — | — | 2 | 2 |
| `certificado` | 5 | 1 | insertGetId | Services/Anfeca/PersistenciaAntecedentes.php | 11 | 7 |
| `colonia` | 4 | 0 | — | — | 2 | 1 |
| `comunicacion` | 5 | 7 | insert, update | Console/Commands/AnfecaCoordinadorAlta.php, Http/Controllers/Coordinacion/EdicionPersonalController.php, Services/Anfeca/ExpedienteSolicitante.php, Services/Coordinacion/RegistroCoordinador.php | 9 | 5 |
| `convocatoria` | 14 | 0 | — | — | 8 | 7 |
| `dictamen` | 8 | 0 | — | — | 0 | 0 |
| `documento` | 3 | 0 | — | — | 2 | 2 |
| `domicilio` | 6 | 3 | insert, update | Http/Controllers/Coordinacion/EdicionPersonalController.php, Services/Anfeca/ExpedienteSolicitante.php | 3 | 2 |
| `entidad_federativa` | 2 | 0 | — | — | 3 | 2 |
| `estado_documento` | 3 | 0 | — | — | 4 | 4 |
| `estado_solicitud` | 8 | 2 | insert | Services/Anfeca/EtapasSolicitud.php, Services/Anfeca/Tramites.php | 13 | 5 |
| `estado_solicitud_documento` | 6 | 3 | insert | Services/Anfeca/DocumentosPdm.php, Services/Coordinacion/RecepcionDocumental.php, Services/Coordinacion/RevisionDocumental.php | 7 | 6 |
| `estudio_profesional` | 5 | 1 | insertGetId | Services/Catalogos/RegistrarTituloProfesional.php | 8 | 5 |
| `evaluacion` | 6 | 1 | insert | Services/Coordinacion/EvaluacionNumerica.php | 11 | 8 |
| `historico_certificado` | 10 | 1 | insert | Console/Commands/SembrarLaboratorioAnfeca.php | 10 | 7 |
| `institucion` | 8 | 2 | insertGetId | Console/Commands/SembrarLaboratorioAnfeca.php | 8 | 6 |
| `nivel_profesional` | 2 | 0 | — | — | 7 | 5 |
| `organismo_accede_certificacion` | 4 | 0 | — | — | 7 | 5 |
| `pago` | 3 | 2 | insert, update | Services/Anfeca/DocumentosPdm.php, Services/Coordinacion/SustitucionDocumental.php | 3 | 1 |
| `persona` | 11 | 9 | insertGetId, update | Console/Commands/AnfecaCoordinadorAlta.php, Http/Controllers/Coordinacion/EdicionCertificacionController.php, Http/Controllers/Coordinacion/EdicionFormacionController.php, Http/Controllers/Coordinacion/EdicionPersonalController.php, Http/Controllers/SeleccionCertificacionController.php, Services/Anfeca/ExpedienteSolicitante.php, Services/Coordinacion/AdministracionCoordinador.php, Services/Coordinacion/RegistroCoordinador.php | 34 | 24 |
| `persona_estudio_profesional` | 6 | 4 | delete, insert, update | Http/Controllers/Coordinacion/EdicionFormacionController.php, Services/Anfeca/FormacionPdm.php | 8 | 3 |
| `privilegio` | 3 | 0 | — | — | 2 | 2 |
| `refrendo_certificado` | 7 | 1 | insertGetId | Services/Anfeca/PersistenciaAntecedentes.php | 5 | 5 |
| `rol` | 2 | 0 | — | — | 12 | 10 |
| `rol_privilegio` | 3 | 0 | — | — | 1 | 1 |
| `sede` | 3 | 2 | insert | Console/Commands/SembrarLaboratorioAnfeca.php | 1 | 1 |
| `solicitud` | 11 | 7 | insert, update | Http/Controllers/Coordinacion/EdicionCertificacionController.php, Services/Anfeca/Tramites.php, Services/Coordinacion/CorreccionModalidad.php | 43 | 21 |
| `solicitud_documento` | 6 | 5 | insertGetId, update | Http/Controllers/DocumentoProbatorioController.php, Services/Anfeca/DocumentosPdm.php, Services/Coordinacion/CorreccionModalidad.php, Services/Coordinacion/RecepcionDocumental.php, Services/Coordinacion/SustitucionDocumental.php | 8 | 6 |
| `tipo_comunicacion` | 3 | 0 | — | — | 4 | 4 |
| `tipo_convocatoria` | 4 | 0 | — | — | 6 | 5 |
| `tipo_dictamen` | 3 | 0 | — | — | 0 | 0 |
| `tipo_personal_academico` | 3 | 0 | — | — | 4 | 4 |
| `usuario` | 6 | 12 | insert, insertGetId, update | Console/Commands/AnfecaCoordinadorAlta.php, Http/Controllers/Coordinacion/EdicionPersonalController.php, Services/Anfeca/Autenticacion/RecuperacionCuentas.php, Services/Anfeca/AutorizacionDatos.php, Services/Anfeca/ExpedienteSolicitante.php, Services/Coordinacion/AdministracionCoordinador.php, Services/Coordinacion/RegistroCoordinador.php | 27 | 15 |

## Detalle de escrituras

### `certificado`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Anfeca/PersistenciaAntecedentes.php:225` | insertGetId | — |

### `comunicacion`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Console/Commands/AnfecaCoordinadorAlta.php:108` | insert | comu_id_persona, comu_id_tipo_comunicacion, comu_valor, comu_visible |
| `Http/Controllers/Coordinacion/EdicionPersonalController.php:495` | update | comu_valor |
| `Http/Controllers/Coordinacion/EdicionPersonalController.php:545` | insert | comu_id_persona, comu_id_tipo_comunicacion, comu_valor, comu_visible |
| `Http/Controllers/Coordinacion/EdicionPersonalController.php:557` | update | comu_valor |
| `Services/Anfeca/ExpedienteSolicitante.php:228` | insert | comu_id_persona, comu_id_tipo_comunicacion, comu_valor, comu_visible |
| `Services/Coordinacion/RegistroCoordinador.php:144` | insert | comu_id_persona, comu_id_tipo_comunicacion, comu_valor, comu_visible |
| `Services/Coordinacion/RegistroCoordinador.php:153` | insert | comu_id_persona, comu_id_tipo_comunicacion, comu_valor, comu_visible |

### `domicilio`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Http/Controllers/Coordinacion/EdicionPersonalController.php:411` | update | domi_calle, domi_id_entidad_federativa, domi_numero_ext, domi_numero_int |
| `Services/Anfeca/ExpedienteSolicitante.php:197` | update | domi_id_persona |
| `Services/Anfeca/ExpedienteSolicitante.php:198` | insert | domi_id_persona |

### `estado_solicitud`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Anfeca/EtapasSolicitud.php:461` | insert | esso_descripcion, esso_fecha, esso_hora, esso_id_c_estado_solicitud, esso_id_solicitud, esso_siglas |
| `Services/Anfeca/Tramites.php:147` | insert | esso_descripcion, esso_fecha, esso_hora, esso_id_c_estado_solicitud, esso_id_solicitud, esso_motivo_rechazo, esso_siglas |

### `estado_solicitud_documento`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Anfeca/DocumentosPdm.php:109` | insert | esdo_fecha, esdo_hora, esdo_id_documentacion, esdo_id_estado_documento, esdo_observacion |
| `Services/Coordinacion/RecepcionDocumental.php:437` | insert | esdo_fecha, esdo_hora, esdo_id_documentacion, esdo_id_estado_documento, esdo_observacion |
| `Services/Coordinacion/RevisionDocumental.php:272` | insert | esdo_fecha, esdo_hora, esdo_id_documentacion, esdo_id_estado_documento, esdo_observacion |

### `estudio_profesional`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Catalogos/RegistrarTituloProfesional.php:42` | insertGetId | espr_estado, espr_id_area_certificacion, espr_id_nivel_profesional, espr_nombre |

### `evaluacion`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Coordinacion/EvaluacionNumerica.php:127` | insert | eval_fecha_evaluacion, eval_hora_evaluacion, eval_id_solicitud, eval_puntuacion |

### `historico_certificado`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Console/Commands/SembrarLaboratorioAnfeca.php:54` | insert | hice_anio_certificacion, hice_area_certificacion, hice_curp, hice_folio_certificado, hice_numero_certificacion, hice_tipo |

### `institucion`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Console/Commands/SembrarLaboratorioAnfeca.php:40` | insertGetId | inst_coord_regional_cert_academica, inst_facultad, inst_nombre, inst_numero_afiliacion, inst_zona |
| `Console/Commands/SembrarLaboratorioAnfeca.php:41` | insertGetId | inst_coord_regional_cert_academica, inst_facultad, inst_nombre, inst_numero_afiliacion, inst_zona |

### `pago`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Anfeca/DocumentosPdm.php:100` | insert | pago_id_solicitud, pago_url_comprobante |
| `Services/Coordinacion/SustitucionDocumental.php:309` | update | pago_url_comprobante |

### `persona`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Console/Commands/AnfecaCoordinadorAlta.php:93` | insertGetId | pers_activo, pers_apellido_materno, pers_apellido_paterno, pers_curp, pers_nombre, pers_rfc |
| `Http/Controllers/Coordinacion/EdicionCertificacionController.php:321` | update | pers_id_organismo_accede_certificacion |
| `Http/Controllers/Coordinacion/EdicionFormacionController.php:1061` | update | pers_id_institucion, pers_num_afiliacion_institucion |
| `Http/Controllers/Coordinacion/EdicionPersonalController.php:362` | update | — |
| `Http/Controllers/SeleccionCertificacionController.php:305` | update | pers_id_organismo_accede_certificacion |
| `Services/Anfeca/ExpedienteSolicitante.php:126` | insertGetId | pers_activo, pers_apellido_materno, pers_apellido_paterno, pers_curp, pers_genero, pers_id_institucion, pers_nombre, pers_num_afiliacion_institucion, pers_rfc |
| `Services/Anfeca/ExpedienteSolicitante.php:180` | update | pers_id_institucion, pers_num_afiliacion_institucion |
| `Services/Coordinacion/AdministracionCoordinador.php:139` | update | pers_apellido_materno, pers_apellido_paterno, pers_id_institucion, pers_nombre |
| `Services/Coordinacion/RegistroCoordinador.php:123` | insertGetId | pers_activo, pers_apellido_materno, pers_apellido_paterno, pers_curp, pers_id_institucion, pers_nombre, pers_rfc |

### `persona_estudio_profesional`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Http/Controllers/Coordinacion/EdicionFormacionController.php:1138` | update | pees_id_estuido_profesional |
| `Services/Anfeca/FormacionPdm.php:184` | update | pees_cedula, pees_url_cedula, pees_url_titulo |
| `Services/Anfeca/FormacionPdm.php:195` | insert | pees_cedula, pees_id_estuido_profesional, pees_id_persona, pees_url_cedula, pees_url_titulo |
| `Services/Anfeca/FormacionPdm.php:260` | delete | — |

### `refrendo_certificado`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Services/Anfeca/PersistenciaAntecedentes.php:233` | insertGetId | — |

### `sede`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Console/Commands/SembrarLaboratorioAnfeca.php:45` | insert | inst_id_institucion, sede_descripcion |
| `Console/Commands/SembrarLaboratorioAnfeca.php:46` | insert | inst_id_institucion, sede_descripcion |

### `solicitud`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Http/Controllers/Coordinacion/EdicionCertificacionController.php:397` | update | soli_id_area_certificacion |
| `Http/Controllers/Coordinacion/EdicionCertificacionController.php:499` | update | soli_id_tipo_personal_academico |
| `Services/Anfeca/Tramites.php:193` | insert | soli_art13, soli_art14, soli_fecha_registro_solicitud, soli_folio_solicitud, soli_id_area_certificacion, soli_id_articulo, soli_id_convocatoria, soli_id_persona, soli_id_solicitud, soli_id_tipo_personal_academico, soli_numero_certificado |
| `Services/Anfeca/Tramites.php:226` | update | soli_id_area_certificacion, soli_id_convocatoria, soli_id_tipo_personal_academico |
| `Services/Anfeca/Tramites.php:245` | update | soli_art13, soli_art14, soli_id_articulo |
| `Services/Coordinacion/CorreccionModalidad.php:312` | update | soli_numero_certificado |
| `Services/Coordinacion/CorreccionModalidad.php:719` | update | — |

### `solicitud_documento`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Http/Controllers/DocumentoProbatorioController.php:258` | update | sodo_url |
| `Services/Anfeca/DocumentosPdm.php:81` | insertGetId | socu_fecha, socu_hora, socu_id_documento, socu_id_solicitud, sodo_url |
| `Services/Coordinacion/CorreccionModalidad.php:711` | update | sodo_url |
| `Services/Coordinacion/RecepcionDocumental.php:410` | insertGetId | socu_fecha, socu_hora, socu_id_documento, socu_id_solicitud, sodo_url |
| `Services/Coordinacion/SustitucionDocumental.php:238` | insertGetId | socu_fecha, socu_hora, socu_id_documento, socu_id_solicitud, sodo_url |

### `usuario`

| Archivo:línea | Operación | Columnas literales |
|---|---|---|
| `Console/Commands/AnfecaCoordinadorAlta.php:89` | update | — |
| `Console/Commands/AnfecaCoordinadorAlta.php:101` | insert | usua_contrasenia, usua_estatus, usua_id_persona, usua_id_rol, usua_nombre |
| `Http/Controllers/Coordinacion/EdicionPersonalController.php:490` | update | usua_nombre |
| `Services/Anfeca/Autenticacion/RecuperacionCuentas.php:95` | update | usua_contrasenia |
| `Services/Anfeca/AutorizacionDatos.php:225` | update | usua_estatus |
| `Services/Anfeca/AutorizacionDatos.php:407` | update | usua_estatus |
| `Services/Anfeca/ExpedienteSolicitante.php:138` | insertGetId | usua_contrasenia, usua_estatus, usua_id_persona, usua_id_rol, usua_nombre |
| `Services/Coordinacion/AdministracionCoordinador.php:169` | update | usua_contrasenia |
| `Services/Coordinacion/AdministracionCoordinador.php:194` | update | usua_contrasenia |
| `Services/Coordinacion/AdministracionCoordinador.php:213` | update | usua_contrasenia, usua_estatus |
| `Services/Coordinacion/AdministracionCoordinador.php:249` | update | usua_contrasenia, usua_estatus |
| `Services/Coordinacion/RegistroCoordinador.php:136` | insertGetId | usua_contrasenia, usua_estatus, usua_id_persona, usua_id_rol, usua_nombre |

## Tablas sin escritura desde `app/`

`acta`, `alcaldia_municipio`, `area_certificacion`, `articulo_subindice`, `c_estado_solicitud`, `certificacion`, `colonia`, `convocatoria`, `dictamen`, `documento`, `entidad_federativa`, `estado_documento`, `nivel_profesional`, `organismo_accede_certificacion`, `privilegio`, `rol`, `rol_privilegio`, `tipo_comunicacion`, `tipo_convocatoria`, `tipo_dictamen`, `tipo_personal_academico`
