# AUD-003 y AUD-010 · Solución técnica, estado y limitaciones del modelo

Fuente: validación institucional en 8095 y `anfeca_modelo_38_tablas_vigente.sql`. No se modificó la estructura, el histórico ni los servidores.

## AUD-003 · Fecha límite de entrega de documentación

**Situación del modelo.** `convocatoria` solo tiene `conv_fecha_inicio_registro`, `conv_fecha_fin_registro`, `conv_fecha_resultado` y `conv_fecha_entrega_certificados`. No hay un campo para la fecha límite de entrega de documentación.

**Comportamiento entregado.** El compromiso muestra la fecha límite desde la configuración del ambiente, `ANFECA_COMPROMISO_FECHA_LIMITE`, con valor predeterminado `2027-02-26`. Se presenta como 26/02/2027, según el texto aprobado en H-026.
- **No** usa `conv_fecha_entrega_certificados`.
- **No** iguala la fecha límite con `conv_fecha_fin_registro`.
- **No** escribe en `convocatoria`.

La prueba AUD003.1 cambia ambas fechas de la convocatoria y comprueba que la fecha del compromiso no cambia.

| Elemento | Detalle |
|---|---|
| Tabla | `public.convocatoria` |
| Campo | (inexistente) fecha límite de entrega de documentación |
| Restricción | No hay columna para ese dato; no deben reutilizarse `conv_fecha_entrega_certificados` ni `conv_fecha_fin_registro` |
| Motivo | La fecha límite es distinta por convocatoria y debe administrarse en PostgreSQL |
| Modificación mínima propuesta | `ALTER TABLE public.convocatoria ADD COLUMN conv_fecha_limite_documentacion date NULL;` y, ya autorizada, leerla en `TextoCompromiso` (si es NULL, conservar el valor configurado) |
| Impacto | Una columna nullable, sin llaves ni datos existentes afectados. El cambio de código es pequeño (una consulta). Hasta autorizarla, la fecha es una por ambiente y no por convocatoria |

## AUD-010 · Persistencia del refrendo solicitado

**Hoy (sin cambios estructurales):**
- **Certificado histórico:** `historico_certificado`, identificado por `hice_folio_certificado` y la CURP de la persona. La aplicación solo lo consulta.
- **Refrendo solicitado:** la solicitud guarda el folio histórico en `solicitud.soli_numero_certificado`, junto con `soli_art13`, `soli_art14`, `soli_id_articulo` y la convocatoria de refrendo. El **número de refrendo solicitado** se identifica como el último refrendo del histórico + 1 y se muestra en «Datos de refrendo». Pruebas AUD010.1 a 010.4: 2 para un certificado con refrendo 1, y 3 para uno con refrendo 2 por artículo 14.1.
- **Refrendo otorgado:** no existe hasta que la ANFECA evalúe y dictamine. La aplicación **no** crea `certificado`, `refrendo_certificado`, `evaluacion` ni `dictamen` (prueba AUD010.5) y no modifica el histórico (AUD010.6).

**Por qué no se persiste todavía en `refrendo_certificado`:**

| Elemento | Detalle |
|---|---|
| Tabla | `public.refrendo_certificado` |
| Campos | `rece_id_certificado` NOT NULL (FK a `certificado`); `rece_numero_refrendo`, `rece_anio_refrendo` y `rece_art13` NOT NULL; `rece_id_evaluacion` NULL |
| Restricción 1 | `rece_id_certificado` exige un renglón en `certificado`, pero los certificados históricos están en `historico_certificado` y no en `certificado`. Registrarlos (con `cert_id_evaluacion` NULL, ya permitido en 8095) es una **decisión de datos institucional**: definir el folio (`cert_folio` = `hice_folio_certificado`), el año (`cert_anio`), el estado (`cert_estado`) y quién lo carga. `certificado` no tiene índice único por folio, así que habría que evitar duplicados por proceso |
| Restricción 2 | `refrendo_certificado` **no tiene relación con `solicitud`**. Antes de la evaluación, el único vínculo sería indirecto (certificado + año + número), que no es inequívoco si hubiera más de una solicitud para el mismo certificado; hoy la aplicación lo impide dentro del periodo vigente |
| Restricción 3 | No hay campo de estado que distinga «solicitado» de «otorgado». Usar `rece_id_evaluacion` NULL como «solicitado» sería una convención implícita |
| Modificación mínima propuesta | `ALTER TABLE public.refrendo_certificado ADD COLUMN rece_id_solicitud integer NULL REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;` más `CREATE UNIQUE INDEX ON public.refrendo_certificado (rece_id_solicitud) WHERE rece_id_solicitud IS NOT NULL;`. Con eso, el refrendo **solicitado** = renglón con `rece_id_solicitud` y `rece_id_evaluacion` NULL; el **otorgado** = el mismo renglón al asignarse `rece_id_evaluacion` (o el procedimiento que defina el dictamen) |
| Prerrequisito de datos | Que la administración autorice y cargue en `certificado` los certificados históricos reales que se refrendan (`cert_id_evaluacion` NULL), con un criterio único de folio |
| Impacto | Una columna nullable y un índice, sin afectar datos existentes. En la aplicación: insertar el refrendo solicitado al **enviar** la solicitud, en la misma transacción. Requiere `INSERT` en `refrendo_certificado` para el rol operativo (GRANT que ejecuta el administrador) |

**Decisión pendiente de la administración.** Se necesita autorizar (1) la columna `rece_id_solicitud` y (2) el criterio de carga de certificados históricos en `certificado`. Hasta entonces, la entrega conserva el comportamiento validado: el refrendo solicitado queda identificado y vinculado a la solicitud por el folio histórico, sin escribir en tablas de certificación ni crear registros ficticios.

## Verificador del modelo físico

El `pg_dump` de referencia es anterior al ajuste AUD-010 en 8095 (`certificado.cert_id_evaluacion` aparece como NOT NULL). `anfeca:verificar-esquema --referencia=fisica` acepta las dos nulabilidades **solo** para esa columna (`anfeca_8088.nulabilidad_autorizada`). Cualquier otra diferencia, incluido el tipo de esa misma columna o su FK, se sigue reportando. Conviene que la administración entregue un `pg_dump` actualizado para la referencia definitiva.
