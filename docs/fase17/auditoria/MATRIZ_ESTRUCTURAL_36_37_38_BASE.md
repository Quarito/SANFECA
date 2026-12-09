# Auditoría estructural · referencia principal: modelo institucional vigente de 38 tablas (generada por `anfeca:auditar-modelo`)

| Fuente | Tablas | Atributos |
|---|---|---|
| pdm36 | 36 | 173 |
| fisico37 | 37 | 185 |
| fisico38 | 38 | 190 |
| base | 38 | 190 |

Fuentes: **`fisico38` = `anfeca_modelo_38_tablas_vigente.sql` (REFERENCIA VIGENTE)**; `base` = base conectada; antecedentes históricos (solo trazabilidad): `pdm36` = `anfeca_modelo_36_tablas_vigente.sql`, `fisico37` = `database/modelo_actual_8088/esquema.sql`.

## Diferencias (23)

| Tipo | Tabla | Atributo | Detalle | Clasificación frente al modelo vigente (38) | FK / índices / secuencia (38 → base) |
|---|---|---|---|---|---|
| tabla | `certificacion` | — | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | FK fk_convocatoria_certificacion → certificacion.certi_id_certificacion: en la base |
| columna | `certificacion` | `certi_id_certificacion` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | secuencia: sí |
| columna | `certificacion` | `certi_nombre` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `convocatoria` | `conv_anio` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `convocatoria` | `conv_id_certificacion` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | FK fk_convocatoria_certificacion → certificacion.certi_id_certificacion: en la base |
| columna | `estudio_profesional` | `espr_id_area_certificacion` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | FK fk_estudio_area_certificacion → area_certificacion.area_id_area_certificacion: en la base |
| columna | `evaluacion` | `eval_folio_evaluacion` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `historico_certificado` | `hice_nombre` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `historico_certificado` | `hice_apaterno` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `historico_certificado` | `hice_amaterno` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| nulo | `institucion` | `inst_numero_afiliacion` | {"pdm36":false,"fisico37":true,"fisico38":true,"base":true} | definición del modelo vigente (38); la base coincide; difiere del antecedente de 36 | — |
| nulo | `institucion` | `inst_facultad` | {"pdm36":false,"fisico37":true,"fisico38":true,"base":true} | definición del modelo vigente (38); la base coincide; difiere del antecedente de 36 | — |
| nulo | `institucion` | `inst_zona` | {"pdm36":false,"fisico37":true,"fisico38":true,"base":true} | definición del modelo vigente (38); la base coincide; difiere del antecedente de 36 | — |
| columna | `institucion` | `inst_campus` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `institucion` | `inst_sede` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| tabla | `organismo_accede_certificacion` | — | no existe en: pdm36, fisico37 | incorporado al modelo vigente (38); presente en la base | FK fk_persona_organismo_accede_certificacion → organismo_accede_certificacion.orac_id_organismo_accede_certificacion: en la base |
| columna | `organismo_accede_certificacion` | `orac_id_organismo_accede_certificacion` | no existe en: pdm36, fisico37 | incorporado al modelo vigente (38); presente en la base | secuencia: sí |
| columna | `organismo_accede_certificacion` | `orac_organismo` | no existe en: pdm36, fisico37 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `organismo_accede_certificacion` | `orac_siglas` | no existe en: pdm36, fisico37 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `organismo_accede_certificacion` | `orac_estado` | no existe en: pdm36, fisico37 | incorporado al modelo vigente (38); presente en la base | — |
| columna | `persona` | `pers_id_organismo_accede_certificacion` | no existe en: pdm36, fisico37 | incorporado al modelo vigente (38); presente en la base | FK fk_persona_organismo_accede_certificacion → organismo_accede_certificacion.orac_id_organismo_accede_certificacion: en la base |
| columna | `solicitud_documento` | `sodo_url` | no existe en: pdm36 | incorporado al modelo vigente (38); presente en la base | — |
| longitud | `tipo_convocatoria` | `tico_tipo_convocatoria` | {"pdm36":50,"fisico37":150,"fisico38":150,"base":150} | definición del modelo vigente (38); la base coincide; difiere del antecedente de 36 | — |

> La referencia principal es el modelo institucional vigente de 38 tablas; los de 36 y 37 son antecedentes históricos. Los elementos incorporados al modelo vigente no se clasifican como ampliaciones no autorizadas. La base conectada no es necesariamente la de producción.
