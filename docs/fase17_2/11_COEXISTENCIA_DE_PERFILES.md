# Fase 17.2 · C · Coexistencia de perfiles por persona

## 1. Restricciones físicas revisadas (modelo oficial de 38 tablas)
| Elemento | Restricción física | Consecuencia |
|---|---|---|
| `usuario.usua_id_persona` | FK a `persona`; **sin UNIQUE** | Una persona puede tener varias cuentas. |
| `usuario.usua_nombre` | `NOT NULL varchar(150)`; **sin UNIQUE** | El identificador no es único por el modelo; la unicidad es política de la aplicación. |
| `persona.pers_curp` / `pers_rfc` | `NOT NULL`; **sin UNIQUE** | No hay protección física contra duplicar persona/CURP/RFC. |
| `usuario.usua_id_rol` | FK a `rol` | Una cuenta tiene exactamente un rol. |

**Impedimentos:** ninguno que impida la coexistencia (varias cuentas por persona con distinto rol). **Alternativa adoptada:** una persona, varias cuentas; identificador completo para solicitante y local para administrativo (si el correo ya está en uso, parte local), sin duplicar persona, CURP ni RFC ni convertir cuentas existentes.

## 2. Política implementada
- Alta administrativa (`CuentasAdmin`, `InicializacionAdmin`, `anfeca:coordinador-alta`): **reutiliza** la persona cuando CURP **y** RFC coinciden; rechaza CURP con RFC distinto o RFC en otra persona (`datos_duplicados`); no modifica la persona ni la cuenta de un solicitante; no convierte cuentas de solicitantes ni personas con solicitudes. Solo una cuenta **administrativa ya existente** (coordinador) puede actualizar su propia adscripción por la acción de edición.
- `CuentasAdmin::identificadorLibre`: correo completo si está libre; si no, parte local; si la parte local ya la usa otra cuenta administrativa → `identificador_no_disponible` (no se crea una cuenta ambigua).
- Un regional debe tener la adscripción de la zona; la persona de un solicitante no se modifica.
- Acceso: ver `02_MATRIZ_DIAGNOSTICO_AUTENTICACION.md` (A2, multicuenta).

## 3. Escenarios probados
| Escenario | Prueba |
|---|---|
| Solicitante sin solicitudes + alta administrativa de la misma persona | `pruebas_f17_inicializacion` F17I-29 |
| Solicitante con solicitudes + alta administrativa | F17I-30 (solicitudes intactas) |
| Otra cuenta administrativa con el mismo identificador | F17I-31 (rechazo `identificador_no_disponible`) |
| CURP existente con RFC distinto | F17I-31b (`datos_duplicados`) |
| Multicuenta por persona y acceso por identificador | `pruebas_f172_autenticacion` F172A-11/12 |
| Regional por clave de afiliación y zona | `pruebas_f17_regionales`, `pruebas_c5_coordinadores` |
