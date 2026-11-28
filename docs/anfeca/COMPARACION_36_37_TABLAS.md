# Comparación estructural: modelo oficial autorizado (36 tablas) frente al modelo físico restaurado de 8088 (37 tablas)

## Dos referencias, claramente diferenciadas

| | Modelo oficial autorizado | Modelo físico restaurado |
|---|---|---|
| Archivo | `database/sql/oficial/anfeca_modelo_36_tablas_vigente.sql` (sha256 `0d45c625…`): export PowerDesigner **intacto** (`anfeca_modelo_powerdesigner_certificacion_anfeca_sin_esquema.sql`) + la corrección autorizada C-01 | `database/modelo_actual_8088/esquema.sql` (sha256 `3c044d72…`, pg_dump de la base real de 8088) + `catalogos.sql` |
| Tablas / atributos / PK / FK | 36 / 173 / 36 / 35 | 37 / 185 / 37 / 37 |
| Índices | 96 (60 explícitos + 36 de PK) | 97 (60 explícitos + 37 de PK) |
| Secuencias | 36 | 37 |
| UNIQUE / CHECK | 0 / 0 | 0 / 0 |
| Qué acredita | **Autorización** | **Compatibilidad técnica** con 8088. **No** autoriza sus ampliaciones |
| Verificador | `anfeca:verificar-esquema` (por omisión, `--referencia=oficial`) | `anfeca:verificar-esquema --referencia=fisica` |

El verificador, con la referencia oficial, lista las 17 diferencias, las **clasifica** contra el inventario de este
documento y de `AMPLIACIONES_MODELO.md`, y dice si la base coincide además con el modelo físico. El código de salida
sigue siendo **2**: documentar una diferencia no la autoriza. Una diferencia fuera del inventario se marca
**NO DOCUMENTADA**. Prueba de laboratorio: 16/16 (`evidencias_fase10/verificacion_dos_referencias.txt`).

## Corrección autorizada C-01 (no es diferencia frente al SQL vigente)

`institucion.inst_coord_regional_cert_academica`: nombre correcto y autorizado. En el export original de
PowerDesigner se llamaba `ins_coord_regional_cert_academi`. Se conservan el tipo VARCHAR(150), los nulos, la información,
las relaciones (ninguna FK la usa) y la trazabilidad (`database/sql/oficial/CORRECCIONES_AUTORIZADAS.md`). En 8088 la
columna ya tiene el nombre correcto: **no se ejecuta ningún ALTER** en el ambiente original.

## La tabla número 37: `certificacion`

| Aspecto | Detalle |
|---|---|
| Columnas | `certi_id_certificacion integer NOT NULL` (secuencia `certificacion_certi_id_certificacion_seq`, equivalente a SERIAL) · `certi_nombre varchar(156)` (admite nulos) |
| Llave primaria | `certificacion_pkey (certi_id_certificacion)`. Nombre fuera de la convención `pk_<tabla>` del PowerDesigner: indica que se creó fuera del modelo |
| Propósito funcional aparente | Catálogo de certificaciones (ANFECA, CACSLA, CACECA) referido por cada convocatoria |
| Información que contiene | **Desconocida**: no viene en `catalogos.sql`. El rol `anfeca_8088` no tenía SELECT en evidencia previa. Se obtiene con `diagnostico_catalogos_permisos.sql` §3 (solo lectura) o con `exportar_catalogos.sh` |
| Dependencias | La referencia `convocatoria.conv_id_certificacion` (`fk_convocatoria_certificacion`, ON UPDATE/DELETE NO ACTION). Ninguna otra tabla la referencia |
| Relación con domicilio o SEPOMEX | **Ninguna**: no la referencian `domicilio`, `persona`, `colonia`, `alcaldia_municipio` ni `entidad_federativa` |
| Uso en Laravel | **No se usa.** La certificación del trámite se resuelve con `tipo_convocatoria.tico_siglas` (modelo oficial). Las claves `'certificacion'` de los controladores son alias de esa columna, no de esta tabla |
| Riesgo de duplicidad | Repite el concepto de `tipo_convocatoria` (siglas y descripción de la certificación). Decidir cuál es la fuente forma parte del acuerdo estructural |

## Los 12 atributos adicionales

| # | Tabla.columna | Tipo | Nulos | Id | Uso en Laravel |
|---|---|---|---|---|---|
| 1 | `certificacion.certi_id_certificacion` | integer + secuencia | NOT NULL | A-01 | No |
| 2 | `certificacion.certi_nombre` | varchar(156) | sí | A-01 | No |
| 3 | `convocatoria.conv_anio` | integer | sí | A-03 | No (la convocatoria vigente se elige por `conv_fecha_inicio_registro`) |
| 4 | `convocatoria.conv_id_certificacion` | integer | sí | A-02 | No |
| 5 | `estudio_profesional.espr_id_area_certificacion` | integer | sí | A-04 | **Sí, solo lectura**: filtro por área de licenciaturas y posgrados (`ProgramasAnuiesPostgres`) |
| 6 | `evaluacion.eval_folio_evaluacion` | varchar(15) | sí | A-07 | No (evaluación fuera de alcance) |
| 7–9 | `historico_certificado.hice_nombre`, `hice_apaterno`, `hice_amaterno` | varchar(250) cada una | sí | A-06 | No |
| 10 | `institucion.inst_campus` | varchar(255) | sí | A-05 | **Sí, solo lectura**: ficha de institución, solo si tiene valor |
| 11 | `institucion.inst_sede` | varchar(255) | sí | A-05 | **Sí, solo lectura**: ficha; si está vacío se usa la primera `sede` oficial |
| 12 | `solicitud_documento.sodo_url` | varchar(300) | sí | A-08 | No (la ruta se deriva de SOLI/SOCU) |

Todas admiten nulos (salvo la PK de `certificacion`): las filas existentes no dependen de ellas.

## Las dos llaves foráneas adicionales

| FK | Columna → referencia | Reglas | Id | Uso |
|---|---|---|---|---|
| `fk_convocatoria_certificacion` | `convocatoria.conv_id_certificacion → certificacion.certi_id_certificacion` | NO ACTION / NO ACTION | A-02 | No |
| `fk_estudio_area_certificacion` | `estudio_profesional.espr_id_area_certificacion → area_certificacion.area_id_area_certificacion` | NO ACTION / NO ACTION | A-04 | Solo lectura (join) |

Las 35 FK oficiales existen con el mismo nombre, columnas, referencia y reglas.

## Modificaciones de restricciones y de longitudes

| Id | Elemento | Oficial | Físico | Efecto |
|---|---|---|---|---|
| T-01 | `institucion.inst_numero_afiliacion` | NOT NULL | admite nulos | Filas con nulos posibles; la ficha omite atributos nulos |
| T-01 | `institucion.inst_facultad` | NOT NULL | admite nulos | Igual |
| T-01 | `institucion.inst_zona` | NOT NULL | admite nulos | Zona nula = «Sin clasificar»; la coordinación regional no ve esas instituciones |
| T-02 | `tipo_convocatoria.tico_tipo_convocatoria` | VARCHAR(50) | VARCHAR(150) | Lectura. Volver a 50 podría truncar datos: no se hace |

## Llaves primarias, índices y secuencias

- **PK**: las 36 oficiales coinciden en nombre y columnas, incluidas las tres compuestas (`comunicacion`,
  `historico_certificado`, `persona_estudio_profesional`). Única diferencia: `certificacion_pkey`.
- **Índices**: los 60 índices explícitos del PowerDesigner existen con el mismo nombre, tabla, columnas y unicidad. La
  diferencia (97 frente a 96) es solo el índice implícito de `certificacion_pkey`. Las dos FK nuevas **no tienen
  índice** propio.
- **Secuencias**: 37 frente a 36; la adicional es `certificacion_certi_id_certificacion_seq`.
- Sin vistas, funciones, disparadores ni esquemas adicionales en ninguna de las dos.

## Las 17 diferencias (salida literal de `anfeca:verificar-esquema --referencia=oficial` sobre la restauración)

| # | Diferencia | Id | Estado |
|---|---|---|---|
| 1 | Tabla adicional: certificacion | A-01 | ampliación física pendiente de autorización |
| 2 | convocatoria: columna adicional conv_anio | A-03 | pendiente de autorización |
| 3 | convocatoria: columna adicional conv_id_certificacion | A-02 | pendiente de autorización |
| 4 | estudio_profesional: columna adicional espr_id_area_certificacion | A-04 | **dependencia operativa del modelo físico; pendiente de resolución estructural** |
| 5 | evaluacion: columna adicional eval_folio_evaluacion | A-07 | pendiente de confirmar |
| 6–8 | historico_certificado: columnas adicionales hice_nombre, hice_apaterno, hice_amaterno | A-06 | pendiente de confirmar |
| 9–10 | institucion: columnas adicionales inst_campus, inst_sede | A-05 | pendiente de autorización |
| 11–13 | institucion.inst_numero_afiliacion / inst_facultad / inst_zona: nulos permitidos | T-01 | pendiente de decisión |
| 14 | solicitud_documento: columna adicional sodo_url | A-08 | pendiente de confirmar |
| 15 | tipo_convocatoria.tico_tipo_convocatoria: longitud 150, esperada 50 | T-02 | pendiente de decisión |
| 16 | FK adicional: fk_convocatoria_certificacion | A-02 | pendiente de autorización |
| 17 | FK adicional: fk_estudio_area_certificacion | A-04 | dependencia operativa pendiente de resolución estructural |

## Dependencias del código respecto de las ampliaciones

Solo dos, ambas de **lectura**. Si la decisión estructural las retirara, el código ya tiene un camino sin ellas:
- **A-04** (`espr_id_area_certificacion`): el filtro por área de programas. Sin la columna, la consulta se reduce a nivel
  y texto (alternativa B de `ANUIES_AREAS_8090.md`). Las reglas de elegibilidad no dependen de ella: usan el área de la
  solicitud (`solicitud.soli_id_area_certificacion`, oficial).
- **A-05** (`inst_campus`, `inst_sede`): solo presentación. Sin ellas, la ficha usa la tabla oficial `sede`.

Ninguna operación de escritura de la aplicación depende de columnas o tablas fuera del modelo oficial.

## Lo que no se hizo

No se creó, eliminó ni modificó ninguna estructura. No se alteró el export de PowerDesigner ni el SQL vigente. Las
propuestas históricas de eliminación (`propuesta_conciliacion_8088.sql`) no se aplican. **La estructura definitiva queda
pendiente de acuerdo expreso** sobre cada Id de esta tabla.
