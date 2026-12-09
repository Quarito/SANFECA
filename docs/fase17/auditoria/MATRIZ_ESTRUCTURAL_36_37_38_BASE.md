# F17-04 · Auditoría estructural de cuatro fuentes (generada por `anfeca:auditar-modelo`)

| Fuente | Tablas | Atributos |
|---|---|---|
| pdm36 | 36 | 173 |
| fisico37 | 37 | 185 |
| fisico38 | 38 | 190 |
| base | 38 | 190 |

Fuentes: `pdm36` = `anfeca_modelo_36_tablas_vigente.sql`; `fisico37` = `database/modelo_actual_8088/esquema.sql`; `fisico38` = `anfeca_modelo_38_tablas_vigente.sql`; `base` = base conectada.

## Diferencias (23)

| Tipo | Tabla | Atributo | Detalle |
|---|---|---|---|
| tabla | `certificacion` | — | no existe en: pdm36 |
| columna | `certificacion` | `certi_id_certificacion` | no existe en: pdm36 |
| columna | `certificacion` | `certi_nombre` | no existe en: pdm36 |
| columna | `convocatoria` | `conv_anio` | no existe en: pdm36 |
| columna | `convocatoria` | `conv_id_certificacion` | no existe en: pdm36 |
| columna | `estudio_profesional` | `espr_id_area_certificacion` | no existe en: pdm36 |
| columna | `evaluacion` | `eval_folio_evaluacion` | no existe en: pdm36 |
| columna | `historico_certificado` | `hice_nombre` | no existe en: pdm36 |
| columna | `historico_certificado` | `hice_apaterno` | no existe en: pdm36 |
| columna | `historico_certificado` | `hice_amaterno` | no existe en: pdm36 |
| nulo | `institucion` | `inst_numero_afiliacion` | {"pdm36":false,"fisico37":true,"fisico38":true,"base":true} |
| nulo | `institucion` | `inst_facultad` | {"pdm36":false,"fisico37":true,"fisico38":true,"base":true} |
| nulo | `institucion` | `inst_zona` | {"pdm36":false,"fisico37":true,"fisico38":true,"base":true} |
| columna | `institucion` | `inst_campus` | no existe en: pdm36 |
| columna | `institucion` | `inst_sede` | no existe en: pdm36 |
| tabla | `organismo_accede_certificacion` | — | no existe en: pdm36, fisico37 |
| columna | `organismo_accede_certificacion` | `orac_id_organismo_accede_certificacion` | no existe en: pdm36, fisico37 |
| columna | `organismo_accede_certificacion` | `orac_organismo` | no existe en: pdm36, fisico37 |
| columna | `organismo_accede_certificacion` | `orac_siglas` | no existe en: pdm36, fisico37 |
| columna | `organismo_accede_certificacion` | `orac_estado` | no existe en: pdm36, fisico37 |
| columna | `persona` | `pers_id_organismo_accede_certificacion` | no existe en: pdm36, fisico37 |
| columna | `solicitud_documento` | `sodo_url` | no existe en: pdm36 |
| longitud | `tipo_convocatoria` | `tico_tipo_convocatoria` | {"pdm36":50,"fisico37":150,"fisico38":150,"base":150} |

> Compatibilidad física NO es autorización institucional. La base conectada no es necesariamente la de producción.
