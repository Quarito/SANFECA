# Matriz pantalla – base de datos (integración directa sobre PostgreSQL)

Referencia inicial: `MATRIZ_CAMPOS_LARAVEL_PDM.md` (campo Laravel de 8086 → atributo PDM). Esta matriz parte de la
**pantalla** y llega a la **columna real**.

**Columna «Modelo»:**
- **O**: atributo del modelo oficial autorizado de 36 tablas.
- **F**: depende de una ampliación del modelo físico restaurado (pendiente de autorización; ver
  `COMPARACION_36_37_TABLAS.md`).

**Columna «Op.»:**
- **L**: lectura.
- **E**: escritura (INSERT o UPDATE).
- **H**: inserción de historial (nunca se actualiza ni borra).

Abreviaturas de servicios:
- `Exp` = `App\Services\Anfeca\ExpedienteSolicitante`
- `Tra` = `Tramites`
- `For` = `FormacionPdm`
- `Doc` = `DocumentosPdm`
- `Ins` = `Instituciones`
- `Cat` = `Catalogo`
- `Prog` = `Catalogos\ProgramasAnuiesPostgres`
- `Rec` = `Autenticacion\RecuperacionCuentas`

## Solicitantes

### Login · `auth/login.blade.php` · `Auth\LoginController` · proveedor `anfeca-cuentas`

| Campo | Tabla.columna | Tipo | Oblig. | Validación | Relación | Op. | Modelo | Estado |
|---|---|---|---|---|---|---|---|---|
| Correo electrónico | `usuario.usua_nombre` | varchar(150) | Sí | email; limitador `login` 5/min por IP y 15/h por correo | — | L | O | Operativo |
| Contraseña | `usuario.usua_contrasenia` | varchar(255) | Sí | bcrypt | — | L | O | Operativo |
| Estatus | `usuario.usua_estatus` | varchar(20) | — | ACTIVO o DATOS_AUTORIZADOS | — | L | O | Operativo |
| Perfil | `usuario.usua_id_rol` → `rol` | int | — | rol de solicitante o de coordinación | usuario → rol | L | O | Operativo |

### Registro · `registro/datos-personales.blade.php` + `DatosPersonales.vue` · `DatosSolicitanteController@store` · `Exp`

| Campo | Tabla.columna | Tipo | Oblig. | Validación | Relación | Op. | Modelo | Estado / incompatibilidad |
|---|---|---|---|---|---|---|---|---|
| CURP | `persona.pers_curp` | varchar(18) | Sí | patrón CURP, única | — | E | O | Operativo |
| RFC | `persona.pers_rfc` | varchar(13) | Sí | 12–13, único | — | E | O | Operativo |
| Nombre(s) | `persona.pers_nombre` | varchar(150) | Sí | ≤150 | — | E | O | Operativo |
| Apellido paterno | `persona.pers_apellido_paterno` | varchar(60) | Sí | ≤60 | — | E | O | Operativo |
| Apellido materno | `persona.pers_apellido_materno` | varchar(60) | No | ≤60 | — | E | O | Operativo |
| Género | `persona.pers_genero` | varchar(1) | Sí | Femenino/Masculino → F/M | — | E | O | Operativo |
| Calle | `domicilio.domi_calle` | varchar(170) | Sí | ≤170 | domicilio → persona | E | O | Operativo |
| Número exterior | `domicilio.domi_numero_ext` | varchar(6) | Sí | ≤6 | ídem | E | O | Operativo |
| Número interior | `domicilio.domi_numero_int` | varchar(4) | No | ≤4 | ídem | E | O | Operativo |
| Código postal | `colonia.colo_codigo_postal` | varchar(5) | Sí | 5 dígitos, existe | catálogo SEPOMEX | L | O | **No persistido** (sin columna en `domicilio`) |
| Colonia | `colonia.colo_nombre` | varchar(150) | Sí | pertenece al CP | colonia → alcaldía | L | O | **No persistido** |
| Alcaldía o municipio | `alcaldia_municipio.almu_nombre` | varchar(150) | Sí | corresponde al CP | alcaldía → entidad | L | O | **No persistido** |
| Entidad federativa | `domicilio.domi_id_entidad_federativa` → `entidad_federativa` | int | Sí | corresponde al CP | FK | E | O | Operativo |
| Correo electrónico | `usuario.usua_nombre` + `comunicacion.comu_valor` (tipo «Correo electrónico») | varchar(150) | Sí | email, único | comunicacion → persona, tipo | E | O | Operativo |
| Teléfono particular | `comunicacion.comu_valor` (tipo «Teléfono de casa») | varchar(150) | Uno de los dos | 10 dígitos | ídem | E | O | Operativo (54/54) |
| Teléfono celular | `comunicacion.comu_valor` (tipo celular) | varchar(150) | Uno de los dos | 10 dígitos | ídem | E | O | Operativo |
| Contraseña | `usuario.usua_contrasenia` | varchar(255) | Sí | ≥12, confirmada | — | E | O | Operativo |

### Recuperación de contraseña · `auth/recuperar-password`, `recuperacion-enviada`, `nueva-password` · `RecuperacionPasswordController` · `Rec`

| Campo | Tabla.columna | Tipo | Oblig. | Validación | Op. | Modelo | Estado |
|---|---|---|---|---|---|---|---|
| CURP | `persona.pers_curp` | varchar(18) | Sí | patrón CURP; misma respuesta exista o no | L | O | Operativo |
| Correo | `usuario.usua_nombre` + `comunicacion` (correo) | varchar(150) | Sí | email; limitador `recuperacion` | L | O | Operativo |
| Token (fragmento del enlace) | — (no se almacena; firma sobre `usua_contrasenia`) | — | Sí | HMAC, 60 min, uso único; limitador `restablecer` | L | O | Operativo (`VALIDACION_RECUPERACION_PASSWORD.md`) |
| Nueva contraseña | `usuario.usua_contrasenia` | varchar(255) | Sí | ≥12, confirmada; fila bloqueada | E | O | Operativo |

### Panel principal · `panel.blade.php` · `PanelController`

Lee `persona`, `usuario.usua_estatus`, `solicitud` y `estado_solicitud` (última etapa) para el avance y los
indicadores verdes. Op. L · Modelo O · Operativo.

### Mis datos y autorización · `solicitante/mis-datos.blade.php` + `ActualizarDatos.vue` · `DatosSolicitanteController@update/autorizar` · `Exp`

Mismos campos y columnas que el registro (sin contraseña). Además:

| Campo | Tabla.columna | Op. | Modelo | Estado |
|---|---|---|---|---|
| «Modificar datos» | `persona`, `domicilio`, `comunicacion` (UPDATE de la fila propia; CP revalidado) | E | O | Solo antes de autorizar |
| Confirmación de datos | `usuario.usua_estatus` = `DATOS_AUTORIZADOS` | E | O | Bloquea la edición (`VerificarDatosAutorizados`) |
| Cédula profesional | — | — | — | **Incompatibilidad**: no hay atributo general en `persona`. La cédula se conserva **por estudio** (`persona_estudio_profesional.pees_cedula`, `pees_url_cedula`) |

### Certificación (primera vez y refrendo) · `registro/certificacion.blade.php` · `SeleccionCertificacionController` · `Tra`, `HistoricoCertificados`

| Campo | Tabla.columna | Tipo | Oblig. | Validación | Relación | Op. | Modelo | Estado |
|---|---|---|---|---|---|---|---|---|
| Certificación (ANFECA/CACSLA/CACECA) | `solicitud.soli_id_convocatoria` → `convocatoria` → `tipo_convocatoria.tico_siglas` | int | Sí | siglas existentes; convocatoria vigente por fechas | FK | E | O | Operativo. No usa la tabla `certificacion` (A-01) |
| Tipo de personal | `solicitud.soli_id_tipo_personal_academico` → `tipo_personal_academico` | int | Sí | descripción exacta | FK | E | O | Operativo |
| Área de certificación | `solicitud.soli_id_area_certificacion` → `area_certificacion` | int | Sí | 5 áreas reales (24/24) | FK | E | O | Operativo |
| Número de certificado anterior (refrendo) | `historico_certificado.hice_folio_certificado`, `hice_curp`, `hice_tipo`, `hice_area_certificacion` → `solicitud.soli_numero_certificado` | varchar(7)/(10) | En refrendo | 1–7 dígitos, CURP propia, misma certificación | — | L/E | O | Operativo. No usa `hice_nombre…` (A-06) |
| Folio | `solicitud.soli_folio_solicitud` (= id) | int | — | — | — | E | O | Operativo |
| Evento | `estado_solicitud` BO (5) / RF (1) | — | — | — | — | H | O | `MATRIZ_ESTADOS_TRANSICIONES.md` |

### Refrendo (artículos 13/14) · `registro/refrendo.blade.php` · `DatoRefrendoController` · `Tra`

| Campo | Tabla.columna | Tipo | Oblig. | Validación | Op. | Modelo |
|---|---|---|---|---|---|---|
| ¿Aplica artículo 14? | `solicitud.soli_art14` | boolean | Sí | booleano | E | O |
| Inciso | `solicitud.soli_id_articulo` → `articulo_subindice`; `solicitud.soli_art13` | int / boolean | Si aplica | 13.1, 14.1, 14.2, 14.3 | E | O |

### Formación académica · `registro/formacion-academica.blade.php` + `FormacionAcademica.vue` + `InstitucionProcedencia.vue` · `FormacionAcademicaController` · `For`, `Ins`, `Prog`

| Campo | Tabla.columna | Tipo | Oblig. | Validación | Relación | Op. | Modelo | Estado |
|---|---|---|---|---|---|---|---|---|
| Número de afiliación / institución | `persona.pers_id_institucion` → `institucion`; `persona.pers_num_afiliacion_institucion` | int / varchar(10) | Sí | ≤7, institución existente | FK | E | O | Operativo |
| Ficha: nombre, facultad, zona | `institucion.inst_nombre`, `inst_facultad`, `inst_zona` | varchar | — | se muestran solo con valor | — | L | O (nulos: T-01) | Operativo |
| Ficha: coordinación regional | `institucion.inst_coord_regional_cert_academica` | varchar(200) | — | — | — | L | O (C-01 autorizada) | Operativo |
| Ficha: campus | `institucion.inst_campus` | varchar(255) | — | solo con valor | — | L | **F** (A-05) | Operativo con dependencia |
| Ficha: sede | `institucion.inst_sede`; si está vacío, `sede.sede_descripcion` | varchar | — | solo con valor | sede → institución | L | **F** (A-05) / O | Operativo con dependencia |
| Licenciatura de origen (búsqueda) | `estudio_profesional` ⋈ `nivel_profesional` (Licenciatura) | — | Sí | `espr_estado` activo; clave `EP-<id>` real | — | L | O | Operativo |
| Filtro por área de la búsqueda | `estudio_profesional.espr_id_area_certificacion` → `area_certificacion` | int | — | programas sin área: visibles en todas las áreas | FK física | L | **F** (A-04) | Dependencia pendiente de resolución estructural |
| Programa seleccionado | `persona_estudio_profesional.pees_id_estuido_profesional` | int | Sí | existe, activo, nivel y área compatibles, nombre coincide | FK | E | O | Operativo. El catálogo no se modifica |
| «No encuentro mi título» (captura manual) | `estudio_profesional` (fila propia, estado de 3 letras distinto de ACT) + `persona_estudio_profesional` | varchar(150) | Si no está en el catálogo | nivel y nombre; reutiliza una fila manual idéntica | — | E | O | Operativo (mecanismo previo de 8088). Nunca altera filas ACT |
| Último grado (Maestría, Doctorado, Especialidad) | ídem, niveles de posgrado | — | Según área y certificación | posgrado obligatorio en «Otras Disciplinas…» | — | L/E | O (+F para el filtro) | Operativo |
| Título y cédula (archivos) | `solicitud_documento` (+ `estado_solicitud_documento` CARGADO); `persona_estudio_profesional.pees_url_titulo` (300), `pees_url_cedula` (180) | — | Sí | PDF, JPG o PNG; tamaño | socu → solicitud, documento | H/E | O | Operativo |
| Autorizar formación | `estado_solicitud` FA (2) | — | Sí | todos los requisitos, también en refrendos del art. 14 | — | H | O | Operativo |

### Documentación probatoria · `registro/documentos-probatorios.blade.php` · `DocumentoProbatorioController` · `Doc`

| Campo | Tabla.columna | Oblig. | Validación | Op. | Modelo | Estado |
|---|---|---|---|---|---|---|
| Constancia de antigüedad | `solicitud_documento` + `estado_solicitud_documento` (`documento` por descripción exacta) | Sí | PDF, JPG o PNG | H | O | Operativo |
| Comprobante de pago | ídem + `pago.pago_url_comprobante` varchar(255) | Sí | ídem; ruta ≤255 | H/E | O | Operativo |
| Solicitud y constancia del art. 14 | ídem (`articulo_subindice`) | Si aplica | ídem | H | O | Operativo |
| Formato del artículo 14 (descarga) | — (archivo de la aplicación) | — | — | L | — | Operativo |
| Visor PDF/JPG/PNG | `solicitud_documento` vigente → archivo `{SOLI}/{SOCU}.{ext}` | — | dueño o coordinación con alcance | L | O | Operativo. No usa `sodo_url` (A-08) |
| Evento | `estado_solicitud` DP (4) | — | — | H | O | Operativo |

### Aceptación y compromiso · `registro/aceptacion-compromiso.blade.php` · `AceptacionCompromisoController`

| Campo | Tabla.columna | Oblig. | Op. | Modelo |
|---|---|---|---|---|
| Acepto el compromiso | `estado_solicitud` CA (6), una vez, con la fila bloqueada | Sí | H | O |

### Finalización y acuse · `registro/completado.blade.php`, `registro/acuse-recepcion.blade.php` (PDF) · `RegistroCompletadoController`, `AcuseRecepcionController`

| Elemento | Origen | Op. | Modelo |
|---|---|---|---|
| Confirmar envío | `estado_solicitud` EN (3) | H | O |
| Mensaje de finalización, folio | `solicitud.soli_folio_solicitud`, evento EN (fecha y hora) | L | O |
| Datos del solicitante | `persona`, `comunicacion` | L | O |
| Certificación | `tipo_convocatoria`, `tipo_personal_academico`, `area_certificacion` | L | O |
| Documentación (marca «X» = recibido; «No aplica» cuando corresponde) | `solicitud_documento` vigentes por `documento` | L | O |
| Institución | `institucion` (y A-05 si tiene valor) | L | O/F |

## Coordinación · `coordinacion/*.blade.php` + `CoordinacionInicio.vue`, `BandejaSolicitudes.vue` · `Coordinacion\*Controller`, `Coordinacion\ConsultaSolicitudes`, `SeguimientoRegistros`, `AlcanceZona`

| Pantalla / elemento | Tablas | Op. | Modelo | Estado |
|---|---|---|---|---|
| Acceso por perfil | `usuario.usua_id_rol` → `rol`, `rol_privilegio`, `privilegio` | L | O | Operativo (403 para solicitantes) |
| Alcance por zona | rol `coordinador_zona_<n>` + `institucion.inst_zona` (vía `persona.pers_id_institucion`) | L | O | 404 fuera de zona. Zona nula = «Sin clasificar» (T-01) |
| Dashboard: 6 tarjetas | `usuario`, `persona`, `solicitud`, `estado_solicitud` | L | O | Operativo |
| 4 paneles de distribución (zona, institución, certificación, tipo de trámite) | `institucion`, `tipo_convocatoria`, `solicitud.soli_numero_certificado` (refrendo) | L | O | Operativo |
| Bandeja: numeración, filtros, orden y paginación | ídem + evento EN | L | O | Operativo |
| Detalle: ficha del solicitante | `persona`, `comunicacion`, `institucion` | L | O | No presenta domicilio |
| Detalle: formación académica | `persona_estudio_profesional`, `estudio_profesional`, `nivel_profesional`, `institucion` | L | O (+F ficha) | Operativo |
| Detalle: documentación y visor | `solicitud_documento`, `estado_solicitud_documento`, `documento` | L | O | Operativo |
| Seguimiento de registros, borradores, etapas y avances | `persona`, `usuario`, `solicitud`, `estado_solicitud` | L | O | Operativo (100 % ≠ enviada) |
| Revisión documental | `estado_solicitud_documento` | — | O | **Desactivada** (sin autorización) |
| Evaluación y dictaminación | `evaluacion`, `dictamen`, `tipo_dictamen` | — | O | **Fuera de alcance** |

## Resumen de incompatibilidades

| Campo | Situación |
|---|---|
| Código postal, colonia, municipio | Validados, no persistidos (`DIAGNOSTICO_DOMICILIO_SEPOMEX.md`) |
| Cédula profesional general | Sin atributo en `persona`; se conserva por estudio |
| Filtro por área de programas | Depende de A-04 (física, no autorizada) |
| Campus y sede en la ficha | Dependen de A-05 (física, no autorizada); `sede` oficial como alternativa |
| Estados 7, 8 y 9 | Sin uso (decisión pendiente) |

Ninguna **escritura** de la aplicación usa una columna o tabla fuera del modelo oficial de 36 tablas.
