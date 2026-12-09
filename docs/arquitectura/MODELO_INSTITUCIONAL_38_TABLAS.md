# Modelo institucional vigente de 38 tablas

**Decisión institucional (confirmada expresamente):** el modelo PowerDesigner vigente tiene **38 tablas** y es la referencia principal de auditoría de todas las entregas. Las referencias de 36 y 37 tablas son **antecedentes históricos** (solo trazabilidad).

## Referencias y comandos
| Referencia | Archivo | Papel | Comando |
|---|---|---|---|
| **Vigente (38 tablas · 190 atributos · 38 PK · 38 FK · 38 secuencias · 98 índices)** | `database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql` | **Principal** | `anfeca:verificar-esquema` (por omisión), `--referencia=vigente` (alias `fisica`, `38`) |
| Histórica 36 tablas (+C-01) | `…_36_tablas_vigente.sql`, export original sin esquema | Trazabilidad | `--referencia=oficial` (alias `pdm`) |
| Histórica 37 tablas (8088) | `database/modelo_actual_8088/esquema.sql` | Trazabilidad | `--referencia=fisica37` |

Scripts y documentos antiguos que invocan `--referencia=oficial` o sin opción deben leerse así: lo que antes era «por omisión = 36» ahora es 38. Los códigos de salida no cambian.

## Correspondencia del SQL con el PowerDesigner (verificación honesta)
* El archivo de 38 tablas **no es un export de PowerDesigner**: es la estructura exportada con `pg_dump` (PostgreSQL 18.6) de la instancia institucional de 8095 (commit `2159ba8`). SHA-256 `e0275884…f6b81` (coincide con su `.sha256`).
* Comprobado: 38 tablas, 190 atributos, 38 PK, 38 FK, 38 secuencias, 98 índices; la base de laboratorio coincide sin diferencias; el vacío de objetos adicionales (vistas, funciones, disparadores, esquemas) también.
* **No comprobable desde el repositorio:** que este SQL sea idéntico al `.pdm` de 38 tablas, porque el `.pdm` o su export original de 38 tablas no está en el repositorio. **Pendiente de validación institucional:** aportar el export SQL original de PowerDesigner de 38 tablas para comparar tabla por tabla (la herramienta `anfeca:auditar-modelo` puede apuntar a él sin cambios de código). Hasta entonces se usa el SQL de 38 tablas como referencia vigente.

## Reglas
1. Un elemento del modelo de 38 tablas es institucional: no se clasifica como «ampliación no autorizada» por no existir en 36/37.
2. La verificación individual de cada elemento (atributo, tipo, longitud, nulabilidad, PK, FK y reglas, índices, secuencias) la hace `anfeca:verificar-esquema` contra el SQL vigente y `anfeca:auditar-modelo` la reporta por elemento incorporado (FK/índice/secuencia asociados).
3. La auditoría **semántica y funcional** de cada atributo sigue siendo obligatoria (`docs/fase17/auditoria/DICCIONARIO_DATOS_AUDITADO.md`).
4. No se modifica PostgreSQL ni los originales de PowerDesigner; no se crean estructuras.
