# Fase 17.2 · Certificados históricos sin evaluación

**Clasificación: NO VERIFICABLE (evidencia institucional no disponible).** El requerimiento indica 4 certificados históricos sin evaluación. Esos registros residen en la base institucional; **no hay copia en este entorno** (en la base de laboratorio el conteo es 0) y **no se inventaron evaluaciones ni registros** para ocultar la inconsistencia.

## Lo que sí se verificó (código)
- El modelo físico oficial (`database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql`) declara `certificado.cert_id_evaluacion integer NOT NULL` con FK a `evaluacion`. Por tanto, **un certificado sin evaluación no es posible bajo el modelo oficial**: si existen 4 en 8097, esa base difiere del modelo en esa columna (o los registros viven en otra tabla, p. ej. `historico_certificado`/`refrendo_certificado`). Esa discrepancia es un hallazgo a confirmar con la consulta de solo lectura de abajo. **No se toca** la nulabilidad ni se crean evaluaciones ficticias.
- `PersistenciaAntecedentes::estructuraAptaParaTransferencia()` detiene la transferencia de antecedentes históricos cuando la estructura no lo permite (`impedimento_estructural`) en lugar de forzarla (véase `docs/fase17/auditoria/CONCILIACION_C04.md`).
- Los antecedentes sin evaluación (`refrendo_certificado.rece_id_evaluacion` admite NULL) se tratan como **antecedentes**: el refrendo no exige puntuación.

## Consulta institucional de solo lectura (plantilla; resultado anonimizado)
```sql
SELECT is_nullable FROM information_schema.columns WHERE table_name='certificado' AND column_name='cert_id_evaluacion';
SELECT c.cert_id_certificado, c.cert_folio, c.cert_anio
FROM public.certificado c
WHERE c.cert_id_evaluacion IS NULL;      -- solo si la columna admite NULL en 8097
SELECT count(*) FROM public.certificado c LEFT JOIN public.evaluacion e ON e.eval_id_evaluacion = c.cert_id_evaluacion WHERE e.eval_id_evaluacion IS NULL;
```
El informe a la institución debe presentar **identificador de fila, folio y año**, sin nombre, CURP ni RFC (anonimizado).

## Decisión pendiente
Qué hacer con esos 4 registros (regularización, marcación o conservación) es una **decisión institucional**; no se automatiza ni se corrige en la instalación.
