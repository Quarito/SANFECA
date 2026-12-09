# ADR-003 — Autorización de datos personales como evidencia independiente del estatus de la cuenta

- **Estado:** propuesta implementada **apagada por omisión** (`ANFECA_AUTORIZACION_JSON=false`); excepción arquitectónica controlada análoga a ADR-001, pendiente de aceptación institucional. Rama `integracion/anfeca-fase17`.
- **Referencia:** `docs/fase17/DIAGNOSTICO.md`, `docs/fase17/PROPUESTA_TRANSICION_Y_REVERSION.md`.

## Contexto
`usuario.usua_estatus` mezclaba la habilitación de la cuenta (`ACTIVO`/`INACTIVO`) con una etapa funcional del solicitante (`DATOS_AUTORIZADOS`), lo que acopló el acceso administrativo a la autorización de datos propia de los solicitantes.

## Decisión
1. `usua_estatus` expresa solo la habilitación de la cuenta; `DATOS_AUTORIZADOS` queda como **valor histórico reconocido** (cuenta habilitada y datos autorizados). El acceso de cualquier perfil depende únicamente de `Cuenta::cuentaHabilitada()`.
2. La autorización es un hecho de la **persona**: se persiste como evidencia JSON privada `autorizacion_datos/p{persona}.json` (`AutorizacionDatos`), con la técnica de ADR-001 (escritura atómica, bloqueo, testigo de commit `pg_current_xact_id`/`pg_xact_status`, huella de integridad, `db_oid`), bloqueando la fila de `USUARIO`.
3. Lectura de transición: valor histórico **o** evidencia confirmada. Nunca se infiere una autorización ni se inventa una fecha; la histórica no tiene fecha.
4. Evidencia ambigua/corrupta/pendiente **no autoriza** pero **mantiene bloqueados los datos**; una persona con solicitudes y sin evidencia no se reautoriza sin revisión administrativa.
5. Bandera apagada: la escritura conserva el comportamiento anterior. Reversión: `anfeca:autorizacion exportar-a-legado`.
6. Sin tablas, columnas, índices, llaves ni secuencias; sin conversión masiva de registros.

## Alternativas descartadas
Reutilizar `EtapasSolicitud` (clave por solicitud; la autorización precede a toda solicitud); crear tabla o columna (prohibido); convertir todos los históricos de inmediato (riesgo de desbloqueo; requiere autorización expresa).

## Riesgos
Dependencia del almacén privado (DT-001, DT-002): respaldo coordinado, permisos y no sustitución en actualizaciones. Cuentas administrativas con el valor histórico cambian de efecto (regionales pasan a habilitadas): decisión institucional previa.
