# Correcciones autorizadas al modelo de 36 tablas (ANTECEDENTE HISTÓRICO)

> **Precisión institucional:** el modelo PowerDesigner vigente es el de **38 tablas** (`anfeca_modelo_38_tablas_vigente.sql`), referencia principal de auditoría. Este documento y los modelos de 36 y 37 tablas se conservan solo para trazabilidad histórica.

> **Actualización (28/11/2026):** la referencia ESTRUCTURAL vigente es la base real de 8088
> (`database/modelo_actual_8088/esquema.sql`, 37 tablas). `anfeca:verificar-esquema` la usa por omisión; este
> modelo de 36 tablas (con C-01) queda como **referencia histórica** (`--referencia=pdm`). Las ampliaciones físicas
> se clasifican en `docs/anfeca/AMPLIACIONES_MODELO.md`. La única corrección **formalmente autorizada** sigue siendo C-01.

| Archivo | Papel | SHA-256 |
|---|---|---|
| `anfeca_modelo_powerdesigner_certificacion_anfeca_sin_esquema.sql` | Export original de PowerDesigner. **No se modifica** (trazabilidad). | `5798ce839af01339018536155ab17698c7cb953c7f150e2b9c6b268aab978285` |
| `anfeca_modelo_36_tablas_vigente.sql` | **Referencia vigente**: el original con las correcciones de esta tabla. La usan `anfeca:verificar-esquema`, los instaladores de laboratorio y las pruebas. | ver `anfeca_modelo_36_tablas_vigente.sql.sha256` |

| Id | Tabla | Original | Vigente | Tipo y restricciones | Autorización | Comprobación en 8088 |
|---|---|---|---|---|---|---|
| C-01 | `institucion` | `INS_COORD_REGIONAL_CERT_ACADEMI` | `INST_COORD_REGIONAL_CERT_ACADEMICA` | Sin cambio: `VARCHAR(200) null`, misma posición, sin índices ni FK | Responsable del proyecto, 28/11/2026 («el nombre definitivo y autorizado es `inst_coord_regional_cert_academica`») | Reportada por el bloque 1; confirmar con `diagnostico_diferencias_8088.sql` §2 (no debe aparecer) |

Reglas: la corrección es de nomenclatura (no agrega atributos: siguen siendo 36 tablas, 173 atributos, 36 PK y 35 FK).
En 8088 la columna ya tiene el nombre autorizado: **no se ejecuta ningún ALTER TABLE**. Una base creada con el SQL
original (solo laboratorio) se corrige con
`ALTER TABLE public.institucion RENAME COLUMN ins_coord_regional_cert_academi TO inst_coord_regional_cert_academica;`
(conserva los valores). Cualquier otra diferencia con el original requiere autorización propia y una fila nueva aquí.

## Modelo de 38 tablas · corrección institucional de nulabilidad (Fase 17.2, cierre definitivo)
| Id | Tabla.atributo | Antes (referencia anterior) | Vigente (confirmado institucionalmente) | Autorización | SHA-256 del SQL corregido |
|---|---|---|---|---|---|
| N-01 | `certificado.cert_id_evaluacion` | `integer NOT NULL` | **`integer`** (admite NULL) | Responsable técnico institucional (corrección verificada en 8097) | `ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774` |

Única diferencia entre la referencia anterior (`e0275884…6b81`) y la vigente: la palabra `NOT NULL` de ese atributo. La FK `fk_certific_relations_evaluaci` y el índice `relationship_36_fk` no cambian. **Regla de negocio ≠ restricción física:** que el atributo admita NULL permite conservar certificados históricos sin evaluación (4 en 8097, que NO se modifican ni reciben evaluaciones ficticias); toda certificación nueva sigue exigiendo su evaluación conforme a las reglas de negocio.
