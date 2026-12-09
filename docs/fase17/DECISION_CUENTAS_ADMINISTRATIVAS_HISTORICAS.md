# F17-03 · Cuentas administrativas con el valor histórico `DATOS_AUTORIZADOS`

## Revisión de los avances de separación de estados
Se revisó y se conserva lo ya publicado (`AutorizacionDatos`, `Cuenta::cuentaHabilitada()`, `ADR-003`, `anfeca:autorizacion`). Estado de cada requisito de F17-03:
| Requisito | Estado | Evidencia |
|---|---|---|
| `usua_estatus` expresa solo ACTIVO/INACTIVO; `DATOS_AUTORIZADOS` histórico | Implementado (lectura); la escritura nueva queda tras `ANFECA_AUTORIZACION_JSON` | `pruebas_f17_autorizacion.php` 20/37 |
| Compatibilidad histórica, datos bloqueados, sin inventar fechas ni autorizaciones, sin desbloquear | Implementado y probado | F17-02..F17-10, F17-33..F17-36 |
| Cuenta inactiva no ingresa aunque tenga datos autorizados | Probado (proveedor y HTTP) | F17-11..F17-13 |
| No afectar trámites ni modificar históricos automáticamente | Sin conversión; solo se normaliza el hash de la cuenta que ingresa (F17-01) | — |
| Cuentas administrativas históricas | **Esta decisión** | abajo |
| Transición, simulación y reversión | `PROPUESTA_TRANSICION_Y_REVERSION.md` + simulación `anfeca:autorizacion estatus` | — |

## Hallazgo
En el laboratorio (datos ficticios del modelo) existen cuentas administrativas con el valor histórico:
| Rol | Cuentas | Acceso antes | Acceso ahora |
|---|---|---|---|
| `superusuario` | 1 | permitido (excepción nacional) | permitido |
| **`coordinador` (regional)** | **1** | **BLOQUEADA** (solo se admitía `ACTIVO`) | **ya no la bloquea el estatus** (sigue sujeta a privilegios y a una zona única) |
| `coordinador_zona_1/2` (rol heredado) | 1 + 1 | no reconocidos como coordinadores | sin cambio |

## Decisión y salvaguardas (para no habilitar silenciosamente)
1. **Decisión técnica:** el acceso depende solo de que la cuenta esté habilitada; la autorización de datos (concepto del solicitante) no puede bloquear a un coordinador (requisito 11 de la fase 17).
2. **No es silencioso:** (a) `anfeca:autorizacion estatus` lista, **sin datos personales**, cada cuenta administrativa con el valor histórico, su acceso antes/ahora y `requiere_decision`; (b) cada ingreso de una de esas cuentas queda registrado (`acceso.cuenta_administrativa_con_valor_historico`, con id de usuario y rol).
3. **Acción institucional previa a instalar:** ejecutar `estatus` en el ambiente real. Para cada cuenta con `requiere_decision = true` la institución decide: *mantener habilitada* (no hacer nada; queda documentado aquí) o *inactivarla antes* con el procedimiento autorizado (esta entrega no modifica registros).
4. Reversión: reinstalar el código anterior restablece el bloqueo previo de esas cuentas regionales.

**Decisión institucional registrada:** pendiente (a cargo de la responsable técnica y de la coordinación nacional).
