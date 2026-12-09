# Diferencias entre el antecedente de 36 tablas y el modelo vigente (histórico)

> **Precisión institucional (Fase 17.1):** el modelo PowerDesigner vigente es el de **38 tablas**. Los elementos de esta tabla que figuran en él son **parte del modelo vigente**, no «ampliaciones no autorizadas»; la clasificación «ampliación pendiente de autorización» corresponde al antecedente de 36 tablas y se conserva solo como trazabilidad. Matriz vigente: `docs/fase17/auditoria/MATRIZ_ESTRUCTURAL_36_37_38_BASE.md`.

Base: `anfeca:verificar-esquema --referencia=pdm` sobre la restauración de `esquema.sql` (17 diferencias). Todas se
**conservan físicamente**; ninguna se elimina ni se modifica. El export de PowerDesigner no se altera.

| Id | Elemento | Clasificación | Uso en el código |
|---|---|---|---|
| C-01 | `institucion.inst_coord_regional_cert_academica` | **Corrección formalmente autorizada** (28/11/2026) | Ficha de institución |
| A-01 | Tabla `certificacion` (`certi_id_certificacion`, `certi_nombre`) | Ampliación físicamente existente, conservación instruida; autorización formal por documentar | No se usa aún: catálogo no exportado y el rol `anfeca_8088` carecía de SELECT (evidencia previa) |
| A-02 | `convocatoria.conv_id_certificacion` + FK `fk_convocatoria_certificacion` (P-02/P-12) | Ampliación físicamente existente, conservación instruida | Pendiente de A-01 |
| A-03 | `convocatoria.conv_anio` (P-01) | Ampliación físicamente existente, conservación instruida | No se usa aún |
| A-04 | `estudio_profesional.espr_id_area_certificacion` + FK `fk_estudio_area_certificacion` (P-03/P-13) | Ampliación físicamente existente; **uso operativo instruido** (filtro por área de programas, §13 de la instrucción). Autorización estructural formal pendiente de documentar | Búsqueda de licenciaturas y posgrados por área |
| A-05 | `institucion.inst_campus`, `institucion.inst_sede` (P-05/P-06) | Ampliación físicamente existente, conservación instruida | Ficha de institución (solo si tienen valor) |
| A-06 | `historico_certificado.hice_nombre`, `hice_apaterno`, `hice_amaterno` | **Ampliación físicamente existente pendiente de confirmar** (nueva respecto al análisis previo) | No se usa |
| A-07 | `evaluacion.eval_folio_evaluacion` (P-04) | Pendiente de confirmar | No se usa (evaluación fuera de alcance) |
| A-08 | `solicitud_documento.sodo_url` (P-10) | Pendiente de confirmar | No se usa (la ruta se deriva de SOLI/SOCU) |
| A-09 | tabla `organismo_accede_certificacion` (modelo físico de 38 tablas; ausente en el de 37) | Pendiente de autorización (F17-04) | Solo lectura desde la aplicación |
| A-10 | `persona.pers_id_organismo_accede_certificacion` y `fk_persona_organismo_accede_certificacion` (38 tablas) | Pendiente de autorización (F17-04) | Solo lectura desde la aplicación |
| T-01 | `institucion.inst_numero_afiliacion`, `inst_facultad`, `inst_zona` aceptan nulos (P-07..P-09) | Diferencia técnica | La ficha omite atributos nulos; zona nula = «Sin clasificar» |
| T-02 | `tipo_convocatoria.tico_tipo_convocatoria` VARCHAR(150) (P-11) | Diferencia técnica (longitud mayor) | Lectura |

Propuestas anteriores de eliminar columnas o relaciones (`propuesta_conciliacion_8088.sql`) **no se aplican**: quedan
como referencia histórica. Pendiente estructural sin autorizar: `domicilio.domi_id_colonia` (ver
`PENDIENTES_AUTORIZACION.md`).
