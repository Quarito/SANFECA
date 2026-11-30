# AUD-003 y AUD-010 · Solución técnica, estado y limitaciones del modelo

Fuente: validación institucional en 8095 y `anfeca_modelo_38_tablas_vigente.sql`. No se modificó la estructura, el histórico ni los servidores.

## AUD-003 · Fecha límite de entrega de documentación — RESUELTO por decisión institucional (texto fijo)

**Decisión.** El compromiso muestra un texto fijo con la fecha en negritas:

> Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.
> La fecha límite de entrega de esta documentación será el **26/02/2027**.

**Implementación.** `App\Services\Anfeca\TextoCompromiso::FECHA_LIMITE = '26/02/2027'` (constante de código).
- **No** hay columna nueva en `convocatoria`, ni variable de `.env` para la fecha.
- **No** usa `conv_fecha_entrega_certificados`, `conv_fecha_fin_registro` ni otras fechas de la convocatoria.
- **No** escribe en `convocatoria`.
- El acuse de recepción usa el mismo texto.

La prueba AUD003.1 cambia las fechas de la convocatoria y comprueba que la fecha del compromiso no cambia. `ANFECA_COMPROMISO_VIGENTE_DESDE` (opcional) solo conserva el texto anterior para aceptaciones previas a esa fecha; no cambia la fecha límite.

**Consecuencia.** Cambiar la fecha en el futuro requiere modificar la constante y publicar una nueva versión (decisión institucional aceptada).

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
| Restricción 1 | `rece_id_certificado` exige un renglón en `certificado`, pero los certificados históricos están en `historico_certificado` y no en `certificado`. Además, `certificado.cert_id_evaluacion` es **NOT NULL** (FK a `evaluacion`) en el modelo vigente: registrar un certificado histórico exigiría una evaluación que no existe, y **no se inventan evaluaciones**. Cargarlos sería en todo caso una **decisión de datos institucional**: definir el folio (`cert_folio` = `hice_folio_certificado`), el año (`cert_anio`), el estado (`cert_estado`) y quién lo carga. `certificado` no tiene índice único por folio, así que habría que evitar duplicados por proceso |
| Restricción 2 | `refrendo_certificado` **no tiene relación con `solicitud`**. Antes de la evaluación, el único vínculo sería indirecto (certificado + año + número), que no es inequívoco si hubiera más de una solicitud para el mismo certificado; hoy la aplicación lo impide dentro del periodo vigente |
| Restricción 3 | No hay campo de estado que distinga «solicitado» de «otorgado». Usar `rece_id_evaluacion` NULL como «solicitado» sería una convención implícita |
| Modificación mínima propuesta | `ALTER TABLE public.refrendo_certificado ADD COLUMN rece_id_solicitud integer NULL REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;` más `CREATE UNIQUE INDEX ON public.refrendo_certificado (rece_id_solicitud) WHERE rece_id_solicitud IS NOT NULL;`. Con eso, el refrendo **solicitado** = renglón con `rece_id_solicitud` y `rece_id_evaluacion` NULL; el **otorgado** = el mismo renglón al asignarse `rece_id_evaluacion` (o el procedimiento que defina el dictamen) |
| Prerrequisito de datos | Que la administración autorice y cargue en `certificado` los certificados históricos reales que se refrendan , lo que exige primero resolver `cert_id_evaluacion` NOT NULL (autorizar NULL para certificados históricos o el origen de su evaluación), con un criterio único de folio |
| Impacto | Una columna nullable y un índice, sin afectar datos existentes. En la aplicación: insertar el refrendo solicitado al **enviar** la solicitud, en la misma transacción. Requiere `INSERT` en `refrendo_certificado` para el rol operativo (GRANT que ejecuta el administrador) |

**ESTADO: LIMITACIÓN PENDIENTE (no resuelta).** **Decisión pendiente de la administración.** Se necesita autorizar (1) la columna `rece_id_solicitud` y (2) el criterio de carga de certificados históricos en `certificado`. Hasta entonces, la entrega conserva el comportamiento validado: el refrendo solicitado queda identificado y vinculado a la solicitud por el folio histórico, sin escribir en tablas de certificación ni crear registros ficticios.

## Verificador del modelo físico

La comparación de nulabilidad es **estricta** (`anfeca_8088.nulabilidad_autorizada = []`): `certificado.cert_id_evaluacion` se espera NOT NULL, igual que en `anfeca_modelo_38_tablas_vigente.sql`. Una base con esa columna NULL se reporta como diferencia y detiene la instalación desde cero.
