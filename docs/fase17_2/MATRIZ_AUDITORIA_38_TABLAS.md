# Fase 17.2 · G · Matriz de auditoría relacional de las 38 tablas

Generada por `scripts/operacion/auditoria/matriz_38_tablas.py` (escaneo estático de `app/`, `database/seeders`, `database/migrations` y `scripts/operacion`; excluye el laboratorio). Referencia: modelo físico oficial de 38 tablas. «Protegida» = catálogo institucional de solo lectura para la aplicación. Las operaciones cuentan **archivos** con el uso detectado (Query Builder, SQL en cadenas y Eloquent por modelo).

| Tabla | Prot. | Modelo(s) | Controladores | Servicios | Comandos | Otros (pol./mw/prov./modelos/app) | R | I | U | D | Escr. con transacción |
|---|---|---|---|---|---|---|---|---|---|---|---|
| `acta` |  | Acta | — | — | — | — | 0 | 0 | 0 | 0 | 0/0 |
| `alcaldia_municipio` |  | AlcaldiaMunicipio | — | ConsultaCodigoPostal | — | — | 1 | 0 | 0 | 0 | 0/0 |
| `area_certificacion` | sí | AreaCertificacion | EdicionCertificacionController, SolicitudesController, SeleccionCertificacionController | Catalogo, CertificadosOperativos, FormacionPdm, Tramites (+3) | — | — | 10 | 0 | 0 | 0 | 0/0 |
| `articulo_subindice` | sí | ArticuloSubindice | — | Catalogo, Tramites | CargarCatalogosAnfeca | — | 3 | 0 | 0 | 0 | 0/0 |
| `c_estado_solicitud` | sí | CEstadoSolicitud | — | Catalogo, EtapasSolicitud | CargarCatalogosAnfeca | — | 3 | 0 | 0 | 0 | 0/0 |
| `certificacion` |  | — | — | CertificadosOperativos, Convocatorias | — | — | 2 | 0 | 0 | 0 | 0/0 |
| `certificado` |  | Certificado | CertificadosController | CertificadosOperativos, ConsultaAntecedentesVigentes, ConsultaRefrendo, PersistenciaAntecedentes (+2) | — | — | 7 | 1 | 0 | 0 | 1/1 |
| `colonia` |  | Colonia | — | ConsultaCodigoPostal | — | — | 1 | 0 | 0 | 0 | 0/0 |
| `comunicacion` |  | Comunicacion | EdicionPersonalController | AutorizacionTecnica, CuentasAdmin, InicializacionAdmin, RecuperacionCuentas (+3) | AnfecaCoordinadorAlta | — | 8 | 6 | 1 | 0 | 6/6 |
| `convocatoria` | sí | Convocatoria | — | CertificadosOperativos, ConsultaRefrendo, Convocatorias, Tramites (+2) | CargarCatalogosAnfeca | — | 7 | 0 | 0 | 0 | 0/0 |
| `dictamen` |  | Dictamen | — | — | — | — | 0 | 0 | 0 | 0 | 0/0 |
| `documento` | sí | Documento | — | Catalogo, RecepcionDocumental | CargarCatalogosAnfeca | — | 3 | 0 | 0 | 0 | 0/0 |
| `domicilio` |  | Domicilio | EdicionPersonalController | ExpedienteSolicitante | — | — | 2 | 1 | 2 | 0 | 2/2 |
| `entidad_federativa` |  | EntidadFederativa | — | ExpedienteSolicitante, ConsultaCodigoPostal | — | — | 2 | 0 | 0 | 0 | 0/0 |
| `estado_documento` | sí | EstadoDocumento | RevisionDocumentalController | Catalogo, RecepcionDocumental, RevisionDocumental | CargarCatalogosAnfeca | — | 5 | 0 | 0 | 0 | 0/0 |
| `estado_solicitud` |  | EstadoSolicitud | — | EstadoSolicitud, EtapasSolicitud, FormacionPdm, Tramites (+1) | — | — | 5 | 2 | 0 | 0 | 1/2 |
| `estado_solicitud_documento` |  | EstadoSolicitudDocumento | RevisionDocumentalController | PanelTecnico, DocumentosPdm, EstadoSolicitud, RecepcionDocumental (+2) | — | — | 7 | 3 | 0 | 0 | 2/3 |
| `estudio_profesional` |  | EstudioProfesional | EdicionFormacionController | FormacionPdm, ProgramasAnuiesPostgres, RegistrarTituloProfesional, SustitucionAcademica | — | — | 5 | 1 | 0 | 0 | 0/1 |
| `evaluacion` |  | Evaluacion | CertificadosController, ExpedienteController, DatoRefrendoController | CertificadosOperativos, EdicionAdministrativa, EvaluacionNumerica, RecepcionDocumental (+1) | — | — | 8 | 1 | 0 | 0 | 1/1 |
| `historico_certificado` |  | HistoricoCertificado | CertificadosController | HistoricoCertificados, PersistenciaAntecedentes, ProcedenciaCertificados, TransferenciaAntecedentes (+1) | SembrarLaboratorioAnfeca | — | 7 | 1 | 0 | 0 | 1/1 |
| `institucion` |  | Institucion | PanelAdminController, EdicionFormacionController | CuentasAdmin, ExpedienteSolicitante, Instituciones, AdministracionCoordinador (+2) | AnfecaCoordinadorAlta, CoordinadoresCompatibilidadAnfeca, SembrarLaboratorioAnfeca | — | 10 | 1 | 0 | 0 | 1/1 |
| `nivel_profesional` | sí | NivelProfesional | EdicionFormacionController | Catalogo, FormacionPdm, ProgramasAnuiesPostgres, SustitucionAcademica | CargarCatalogosAnfeca | — | 6 | 0 | 0 | 0 | 0/0 |
| `organismo_accede_certificacion` | sí | — | AntecedentesPendientesController, SeguimientoController, SolicitudesController | Catalogo, ConsultaSolicitudes | — | — | 5 | 0 | 0 | 0 | 0/0 |
| `pago` |  | Pago | — | DocumentosPdm, SustitucionDocumental | — | — | 1 | 1 | 1 | 0 | 0/2 |
| `persona` |  | Persona | AntecedentesPendientesController, CertificadosController, CoordinadoresController, EdicionCertificacionController (+6) | AutorizacionAdmin, AutorizacionTecnica, CuentasAdmin, InicializacionAdmin (+16) | AnfecaCoordinadorAlta, CoordinadoresCompatibilidadAnfeca | Cuenta | 32 | 5 | 8 | 0 | 8/10 |
| `persona_estudio_profesional` |  | PersonaEstudioProfesional | EdicionFormacionController | FormacionPdm, SustitucionAcademica | — | — | 3 | 1 | 2 | 1 | 0/2 |
| `privilegio` | sí | Privilegio | — | — | AuditarCatalogosAnfeca, CoordinadoresCompatibilidadAnfeca | Cuenta | 3 | 0 | 0 | 0 | 0/0 |
| `refrendo_certificado` |  | RefrendoCertificado | DatoRefrendoController | CertificadosOperativos, PersistenciaAntecedentes, ProcedenciaCertificados, CorreccionCertificados | — | — | 5 | 1 | 0 | 0 | 1/1 |
| `rol` | sí | Rol | CoordinadoresController, IndicadoresController | CuentasAdmin, InicializacionAdmin, PanelTecnico, DiagnosticoAcceso (+8) | AuditarCatalogosAnfeca, AutorizacionAnfeca, CargarCatalogosAnfeca, CoordinadoresCompatibilidadAnfeca | — | 18 | 0 | 0 | 0 | 0/0 |
| `rol_privilegio` | sí | RolPrivilegio | — | — | CoordinadoresCompatibilidadAnfeca | Cuenta | 2 | 0 | 0 | 0 | 0/0 |
| `sede` |  | Sede | — | Instituciones | SembrarLaboratorioAnfeca | — | 1 | 1 | 0 | 0 | 1/1 |
| `solicitud` |  | Solicitud | CertificadosController, EdicionCertificacionController, ExpedienteController, RegistroCompletadoController | DiagnosticoAcceso, AutorizacionDatos, CertificadosOperativos, ConsultaRefrendo (+13) | AnfecaCoordinadorAlta | — | 22 | 1 | 3 | 0 | 0/3 |
| `solicitud_documento` |  | SolicitudDocumento | DocumentoProbatorioController | PanelTecnico, DocumentosPdm, EstadoSolicitud, CorreccionModalidad (+2) | — | — | 7 | 3 | 2 | 0 | 2/5 |
| `tipo_comunicacion` | sí | TipoComunicacion | EdicionPersonalController | Catalogo, ConsultaSolicitudes | CargarCatalogosAnfeca | — | 4 | 0 | 0 | 0 | 0/0 |
| `tipo_convocatoria` | sí | TipoConvocatoria | — | ConsultaRefrendo, Convocatorias, Tramites, ConsultaSolicitudes | CargarCatalogosAnfeca | — | 5 | 0 | 0 | 0 | 0/0 |
| `tipo_dictamen` | sí | TipoDictamen | — | — | — | — | 0 | 0 | 0 | 0 | 0/0 |
| `tipo_personal_academico` | sí | TipoPersonalAcademico | SolicitudesController | Catalogo, Tramites, ConsultaSolicitudes | — | — | 4 | 0 | 0 | 0 | 0/0 |
| `usuario` |  | Usuario | AntecedentesPendientesController, CoordinadoresController, EdicionPersonalController, IndicadoresController (+1) | CuentasAdmin, InicializacionAdmin, PanelTecnico, DiagnosticoAcceso (+9) | AdminAltaAnfeca, AnfecaCoordinadorAlta, AutorizacionAnfeca, CoordinadoresCompatibilidadAnfeca | — | 20 | 5 | 6 | 0 | 8/9 |

## Relaciones, riesgos, correcciones, evidencia y pendientes

### `acta`

- **FK salientes:** acta_id_solicitud→solicitud
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `alcaldia_municipio`

- **FK salientes:** almu_id_entidad_federativa→entidad_federativa
- **Referenciada por:** colonia.colo_id_alcaldia
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `area_certificacion` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** estudio_profesional.espr_id_area_certificacion, solicitud.soli_id_area_certificacion
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `articulo_subindice` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** solicitud.soli_id_articulo
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `c_estado_solicitud` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** estado_solicitud.esso_id_c_estado_solicitud
- **Riesgos:** Catálogo protegido con estados históricos 1–6 en el modelo; H-20 los consolida en JSON.
- **Correcciones 17.2:** Lectura compatible de estados históricos; no se crean estados; sin escritura.
- **Evidencia:** anfeca:catalogos (solo lectura), pruebas H-20
- **Pendientes:** Confirmar institucionalmente la equivalencia de estados históricos.

### `certificacion`

- **FK salientes:** —
- **Referenciada por:** convocatoria.conv_id_certificacion
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `certificado`

- **FK salientes:** cert_id_evaluacion→evaluacion
- **Referenciada por:** refrendo_certificado.rece_id_certificado
- **Riesgos:** CERT_ID_EVALUACION es nulable en el modelo; existen 4 certificados históricos sin evaluación (anonimizados en el informe).
- **Correcciones 17.2:** No se toca la nulabilidad ni se inventan evaluaciones; el sistema tolera la ausencia de evaluación en lectura.
- **Evidencia:** pruebas_f14_*, pruebas_c5_*
- **Pendientes:** Documentado como hallazgo histórico; decisión institucional pendiente.
- **Sitios de escritura:** `app/Services/Anfeca/PersistenciaAntecedentes.php:225` (insertGetId)

### `colonia`

- **FK salientes:** colo_id_alcaldia→alcaldia_municipio
- **Referenciada por:** —
- **Riesgos:** Escritura autorizada (carga SEPOMEX).
- **Correcciones 17.2:** Conservada tal cual (operación autorizada).
- **Evidencia:** comando de carga SEPOMEX
- **Pendientes:** —

### `comunicacion`

- **FK salientes:** comu_id_persona→persona, comu_id_tipo_comunicacion→tipo_comunicacion
- **Referenciada por:** —
- **Riesgos:** Correo del titular; se usa para recuperación y diagnóstico.
- **Correcciones 17.2:** Se inserta solo si el correo no existe para la persona.
- **Evidencia:** pruebas_f17_recuperacion
- **Pendientes:** —
- **Sitios de escritura:** `app/Console/Commands/AnfecaCoordinadorAlta.php:146` (insert); `app/Http/Controllers/Coordinacion/EdicionPersonalController.php:495` (update); `app/Http/Controllers/Coordinacion/EdicionPersonalController.php:545` (insert); `app/Http/Controllers/Coordinacion/EdicionPersonalController.php:557` (update); `app/Services/Admin/CuentasAdmin.php:192` (insert); `app/Services/Admin/CuentasAdmin.php:193` (insert); `app/Services/Admin/InicializacionAdmin.php:265` (insert); `app/Services/Admin/InicializacionAdmin.php:266` (insert); `app/Services/Anfeca/ExpedienteSolicitante.php:228` (insert); `app/Services/Coordinacion/RegistroCoordinador.php:144` (insert); `app/Services/Coordinacion/RegistroCoordinador.php:153` (insert)

### `convocatoria` · catálogo protegido

- **FK salientes:** conv_id_certificacion→certificacion, conv_id_tipo_convocatoria→tipo_convocatoria
- **Referenciada por:** solicitud.soli_id_convocatoria
- **Riesgos:** Catálogo protegido; convocatorias ficticias de laboratorio no deben formar parte del código operativo.
- **Correcciones 17.2:** Excluidas del código operativo (solo laboratorio); sin escritura.
- **Evidencia:** escaneo estático (matriz) y verificación de liberación
- **Pendientes:** —

### `dictamen`

- **FK salientes:** dict_id_evaluacion→evaluacion, dict_id_tipo_dictamen→tipo_dictamen
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `documento` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** solicitud_documento.socu_id_documento
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `domicilio`

- **FK salientes:** domi_id_entidad_federativa→entidad_federativa, domi_id_persona→persona
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Http/Controllers/Coordinacion/EdicionPersonalController.php:411` (update); `app/Services/Anfeca/ExpedienteSolicitante.php:197` (update); `app/Services/Anfeca/ExpedienteSolicitante.php:198` (insert)

### `entidad_federativa`

- **FK salientes:** —
- **Referenciada por:** alcaldia_municipio.almu_id_entidad_federativa, domicilio.domi_id_entidad_federativa
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `estado_documento` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** estado_solicitud_documento.esdo_id_estado_documento
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `estado_solicitud`

- **FK salientes:** esso_id_c_estado_solicitud→c_estado_solicitud, esso_id_solicitud→solicitud
- **Referenciada por:** —
- **Riesgos:** Historial de estados BO/EN/CO.
- **Correcciones 17.2:** Sin cambios; escritura solo desde el flujo del solicitante/coordinación.
- **Evidencia:** pruebas_h20_*
- **Pendientes:** —
- **Sitios de escritura:** `app/Services/Anfeca/EtapasSolicitud.php:461` (insert); `app/Services/Anfeca/Tramites.php:147` (insert)

### `estado_solicitud_documento`

- **FK salientes:** esdo_id_documentacion→solicitud_documento, esdo_id_estado_documento→estado_documento
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Services/Anfeca/DocumentosPdm.php:109` (insert); `app/Services/Coordinacion/RecepcionDocumental.php:435` (insert); `app/Services/Coordinacion/RevisionDocumental.php:272` (insert)

### `estudio_profesional`

- **FK salientes:** espr_id_area_certificacion→area_certificacion, espr_id_nivel_profesional→nivel_profesional
- **Referenciada por:** persona_estudio_profesional.pees_id_estuido_profesional
- **Riesgos:** Escritura autorizada (registro de títulos profesionales).
- **Correcciones 17.2:** Conservada tal cual (operación autorizada).
- **Evidencia:** pruebas_cedula_profesional
- **Pendientes:** —
- **Sitios de escritura:** `app/Services/Catalogos/RegistrarTituloProfesional.php:42` (insertGetId)

### `evaluacion`

- **FK salientes:** eval_id_solicitud→solicitud
- **Referenciada por:** certificado.cert_id_evaluacion, dictamen.dict_id_evaluacion, refrendo_certificado.rece_id_evaluacion
- **Riesgos:** Evaluaciones 0–5000; aprobado ≥ 2000; refrendo sin puntuación.
- **Correcciones 17.2:** Sin cambios.
- **Evidencia:** pruebas_f14_evaluaciones
- **Pendientes:** 4 certificados históricos sin evaluación: ver tabla `certificado`.
- **Sitios de escritura:** `app/Services/Coordinacion/EvaluacionNumerica.php:127` (insert)

### `historico_certificado`

- **FK salientes:** —
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Console/Commands/SembrarLaboratorioAnfeca.php:54` (insert)

### `institucion`

- **FK salientes:** —
- **Referenciada por:** persona.pers_id_institucion, sede.inst_id_institucion
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Console/Commands/SembrarLaboratorioAnfeca.php:40` (insertGetId); `app/Console/Commands/SembrarLaboratorioAnfeca.php:41` (insertGetId)

### `nivel_profesional` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** estudio_profesional.espr_id_nivel_profesional
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `organismo_accede_certificacion` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** persona.pers_id_organismo_accede_certificacion
- **Riesgos:** Catálogo protegido. 8097 tiene organismos duplicados 4–6 (investigar, no eliminar).
- **Correcciones 17.2:** Sin escritura; diagnóstico solo lectura de duplicados en la auditoría de catálogos.
- **Evidencia:** anfeca:auditar-catalogos
- **Pendientes:** Propuesta separada de conciliación de organismos duplicados.

### `pago`

- **FK salientes:** pago_id_solicitud→solicitud
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Services/Anfeca/DocumentosPdm.php:100` (insert); `app/Services/Coordinacion/SustitucionDocumental.php:309` (update)

### `persona`

- **FK salientes:** pers_id_institucion→institucion, pers_id_organismo_accede_certificacion→organismo_accede_certificacion
- **Referenciada por:** comunicacion.comu_id_persona, domicilio.domi_id_persona, persona_estudio_profesional.pees_id_persona, solicitud.soli_id_persona, usuario.usua_id_persona
- **Riesgos:** Sin unicidad física de CURP/RFC: riesgo de duplicidad.
- **Correcciones 17.2:** Altas administrativas reutilizan la persona (CURP+RFC) y rechazan CURP/RFC en conflicto; nunca modifican persona existente.
- **Evidencia:** pruebas_f17_inicializacion F17I-29..31b
- **Pendientes:** —
- **Sitios de escritura:** `app/Console/Commands/AnfecaCoordinadorAlta.php:107` (update); `app/Console/Commands/AnfecaCoordinadorAlta.php:127` (insertGetId); `app/Http/Controllers/Coordinacion/EdicionCertificacionController.php:321` (update); `app/Http/Controllers/Coordinacion/EdicionFormacionController.php:1061` (update); `app/Http/Controllers/Coordinacion/EdicionPersonalController.php:362` (update); `app/Http/Controllers/SeleccionCertificacionController.php:305` (update); `app/Services/Admin/CuentasAdmin.php:184` (insertGetId); `app/Services/Admin/CuentasAdmin.php:284` (update); `app/Services/Admin/InicializacionAdmin.php:259` (insertGetId); `app/Services/Anfeca/ExpedienteSolicitante.php:126` (insertGetId); `app/Services/Anfeca/ExpedienteSolicitante.php:180` (update); `app/Services/Coordinacion/AdministracionCoordinador.php:142` (update) … (+1)

### `persona_estudio_profesional`

- **FK salientes:** pees_id_estuido_profesional→estudio_profesional, pees_id_persona→persona
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Http/Controllers/Coordinacion/EdicionFormacionController.php:1138` (update); `app/Services/Anfeca/FormacionPdm.php:184` (update); `app/Services/Anfeca/FormacionPdm.php:195` (insert); `app/Services/Anfeca/FormacionPdm.php:260` (delete)

### `privilegio` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** rol_privilegio.ropr_id_privilegio
- **Riesgos:** Catálogo protegido: privilegios 1 consultar_solicitudes, 2 consultar_expedientes, 3 alcance_nacional y 4 admin_tecnico confirmados; admin_usuarios (5, observado en 8097) pendiente de definición.
- **Correcciones 17.2:** Solo lectura: Cuenta::tienePrivilegio alimenta la autorización efectiva (denegado por defecto); sin dependencia de admin_usuarios; sin escrituras.
- **Evidencia:** pruebas_f172_privilegios (F172P-01…13); anfeca:auditar-catalogos
- **Pendientes:** Definir admin_usuarios (propuesta independiente 04).

### `refrendo_certificado`

- **FK salientes:** rece_id_certificado→certificado, rece_id_evaluacion→evaluacion
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Services/Anfeca/PersistenciaAntecedentes.php:233` (insertGetId)

### `rol` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** rol_privilegio.ropr_id_rol, usuario.usua_id_rol
- **Riesgos:** Catálogo institucional protegido: 1 solicitante, 2 coordinador, 3 superusuario y **4 admin** (autorizado por el responsable técnico exclusivamente para Administración técnica). Riesgo histórico: altas insertaban roles (admin dev, coordinador_zona_N).
- **Correcciones 17.2:** Sin inserciones desde la aplicación (el rol admin lo crea la institución; si falta, la activación se niega); lectura únicamente; el control de liberación falla ante cualquier rol NO autorizado (id 5+, duplicados, coordinador_zona_N); alta de regional usa el rol «coordinador».
- **Evidencia:** pruebas_f172_rol_admin, pruebas_f17_regionales, pruebas_f172_proteccion_catalogos (P2/P4), anfeca:verificar-liberacion
- **Pendientes:** Rol 4 de 8097: conforme a la referencia; conciliar solo roles no autorizados (si existen).

### `rol_privilegio` · catálogo protegido

- **FK salientes:** ropr_id_privilegio→privilegio, ropr_id_rol→rol
- **Referenciada por:** —
- **Riesgos:** Catálogo protegido: asignaciones confirmadas superusuario→1,2,3, coordinador→1,2, admin→4; la del participante (solicitante) pendiente de definición.
- **Correcciones 17.2:** Solo lectura (Cuenta::privilegios); sin asignación el acceso administrativo se deniega; el solicitante no depende de ella.
- **Evidencia:** pruebas_f172_privilegios; anfeca:verificar-liberacion (FALTANTE / PENDIENTE_DE_DEFINICION)
- **Pendientes:** Definir la asignación del solicitante; confirmar asignaciones en 8097 (solo lectura).

### `sede`

- **FK salientes:** inst_id_institucion→institucion
- **Referenciada por:** —
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Console/Commands/SembrarLaboratorioAnfeca.php:45` (insert); `app/Console/Commands/SembrarLaboratorioAnfeca.php:46` (insert)

### `solicitud`

- **FK salientes:** soli_id_area_certificacion→area_certificacion, soli_id_articulo→articulo_subindice, soli_id_convocatoria→convocatoria, soli_id_persona→persona, soli_id_tipo_personal_academico→tipo_personal_academico
- **Referenciada por:** acta.acta_id_solicitud, estado_solicitud.esso_id_solicitud, evaluacion.eval_id_solicitud, pago.pago_id_solicitud, solicitud_documento.socu_id_solicitud
- **Riesgos:** Núcleo del trámite; estados administrativos y etapas en JSON (H-20).
- **Correcciones 17.2:** Sin cambios de esquema; lectura compatible.
- **Evidencia:** pruebas_c5_*, pruebas_h20_*
- **Pendientes:** —
- **Sitios de escritura:** `app/Http/Controllers/Coordinacion/EdicionCertificacionController.php:397` (update); `app/Http/Controllers/Coordinacion/EdicionCertificacionController.php:499` (update); `app/Services/Anfeca/Tramites.php:193` (insert); `app/Services/Anfeca/Tramites.php:226` (update); `app/Services/Anfeca/Tramites.php:245` (update); `app/Services/Coordinacion/CorreccionModalidad.php:312` (update); `app/Services/Coordinacion/CorreccionModalidad.php:719` (update)

### `solicitud_documento`

- **FK salientes:** socu_id_documento→documento, socu_id_solicitud→solicitud
- **Referenciada por:** estado_solicitud_documento.esdo_id_documentacion
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —
- **Sitios de escritura:** `app/Http/Controllers/DocumentoProbatorioController.php:258` (update); `app/Services/Anfeca/DocumentosPdm.php:81` (insertGetId); `app/Services/Coordinacion/CorreccionModalidad.php:711` (update); `app/Services/Coordinacion/RecepcionDocumental.php:408` (insertGetId); `app/Services/Coordinacion/SustitucionDocumental.php:238` (insertGetId)

### `tipo_comunicacion` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** comunicacion.comu_id_tipo_comunicacion
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `tipo_convocatoria` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** convocatoria.conv_id_tipo_convocatoria
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `tipo_dictamen` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** dictamen.dict_id_tipo_dictamen
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `tipo_personal_academico` · catálogo protegido

- **FK salientes:** —
- **Referenciada por:** solicitud.soli_id_tipo_personal_academico
- **Riesgos:** Sin hallazgos específicos en la Fase 17.2.
- **Correcciones 17.2:** Sin cambios en la Fase 17.2.
- **Evidencia:** Regresión integral (suites 1–7)
- **Pendientes:** —

### `usuario`

- **FK salientes:** usua_id_persona→persona, usua_id_rol→rol
- **Referenciada por:** —
- **Riesgos:** Tabla crítica: sin unicidad física en persona/usua_nombre → ambigüedad de acceso; perfiles coexistentes; cuentas admin/coordinador_zona_N históricas.
- **Correcciones 17.2:** ResolucionIdentificador (identificador local/completo sin ambigüedad ni revelar cuentas), CuentasAdmin::identificadorLibre, coexistencia por persona sin conversión destructiva; cuentas técnicas no gestionables desde la UI.
- **Evidencia:** pruebas_f17_acceso, pruebas_f17_admin, pruebas_f17_inicializacion, pruebas_f17_regionales
- **Pendientes:** Validar con el caso real del superusuario en 8097 (sin reproducir aquí).
- **Sitios de escritura:** `app/Console/Commands/AdminAltaAnfeca.php:53` (update); `app/Console/Commands/AnfecaCoordinadorAlta.php:105` (update); `app/Console/Commands/AnfecaCoordinadorAlta.php:136` (insert); `app/Http/Controllers/Coordinacion/EdicionPersonalController.php:490` (update); `app/Services/Admin/CuentasAdmin.php:188` (insertGetId); `app/Services/Admin/CuentasAdmin.php:234` (update); `app/Services/Admin/CuentasAdmin.php:253` (update); `app/Services/Admin/CuentasAdmin.php:269` (update); `app/Services/Admin/InicializacionAdmin.php:263` (insertGetId); `app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php:100` (update); `app/Services/Anfeca/ExpedienteSolicitante.php:138` (insertGetId); `app/Services/Coordinacion/AdministracionCoordinador.php:172` (update) … (+4)

## Escrituras a catálogos protegidos detectadas en el código

**Ninguna** en `app/`, seeders, migraciones ni scripts operativos.

## Consultas con tabla dinámica (no resolubles estáticamente)

- `app/Console/Commands/AuditarCatalogosAnfeca.php` líneas 57, 229
- `app/Console/Commands/VerificarLiberacionAnfeca.php` líneas 30, 89
- `app/Http/Controllers/Coordinacion/EdicionFormacionController.php` líneas 392, 408, 502
- `app/Services/Anfeca/Catalogo.php` líneas 374
- `app/Services/Coordinacion/CorreccionCertificados.php` líneas 456, 513
- `scripts/operacion/diagnostico_institucional.sh` líneas 21
- `scripts/operacion/snapshot_instalacion.sh` líneas 9
