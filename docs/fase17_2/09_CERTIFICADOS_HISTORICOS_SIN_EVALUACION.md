# Fase 17.2 · Certificados históricos sin evaluación (modelo institucional N-01)

## Definición institucional confirmada
`certificado.cert_id_evaluacion integer` **admite NULL**. Referencia SQL corregida: `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql`, SHA-256 `ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774` (verificado; coincide con la referencia corregida en 8097). Única diferencia con la referencia anterior (`e0275884…6b81`): `NOT NULL` en ese atributo; la FK `fk_certific_relations_evaluaci` y el índice `relationship_36_fk` no cambian. Registro: `database/sql/oficial/CORRECCIONES_AUTORIZADAS.md` (N-01).

## Restricción física ≠ regla de negocio
| Concepto | Qué es | Dónde se aplica |
|---|---|---|
| Nulabilidad de `cert_id_evaluacion` | **Restricción física** del modelo: permite conservar certificados históricos que nunca tuvieron evaluación en este sistema | PostgreSQL / verificador de esquema |
| Toda certificación NUEVA exige su evaluación | **Regla de negocio** | Laravel (`EvaluacionNumerica`, Coordinación) |
| Primera vez y refrendo ordinario: puntuación **entera 0–5000**, mínimo aprobatorio **2000** | Regla de negocio | `EvaluacionNumerica::validar/resultado` (F14: EV-01…) |
| Artículos 13/14 e incisos: **puntuación NULL**, resolución por **dictamen**; nunca aprobación automática | Regla de negocio | Evaluación sin puntuación pendiente de dictamen (F14/F16) |

## Lo que cambia en esta versión
- SQL oficial de 38 tablas corregido; `anfeca:verificar-esquema` ya no reporta diferencia en una base conforme y **sí reporta** una base con `NOT NULL` (la diferencia ya no es una «variante autorizada»: `nulabilidad_autorizada` sigue vacío).
- `PanelTecnico` (Auditoría): «admite NULL (modelo institucional N-01) = sí (conforme)»; los certificados históricos sin evaluación se informan **sin alarma** y sin modificarse.
- `PersistenciaAntecedentes::estructuraAptaParaTransferencia()` se conserva como **defensa**: solo detiene la transferencia si la base difiere del modelo (NOT NULL), con mensaje N-01.
- Pruebas: **desaparecen las 25 pruebas «NA»** y la «variante de laboratorio»: la transferencia de certificados se ejecuta sobre la estructura institucional (C5-02/03/04/58/70–77, AUD06-4…16, TT-1…6); la compuerta se prueba simulando una base no conforme (C5-01, AUD06-2, CD02-10).
- Los **4 certificados históricos sin evaluación de 8097 NO se modifican ni reciben evaluaciones ficticias** (ninguna prueba ni script lo hace: CD02-12).

## Consulta institucional de solo lectura (informativa)
```sql
SELECT is_nullable FROM information_schema.columns WHERE table_name='certificado' AND column_name='cert_id_evaluacion';  -- esperado: YES
SELECT c.cert_id_certificado, c.cert_folio, c.cert_anio FROM public.certificado c WHERE c.cert_id_evaluacion IS NULL;    -- los 4 históricos (sin nombre, CURP ni RFC)
```
