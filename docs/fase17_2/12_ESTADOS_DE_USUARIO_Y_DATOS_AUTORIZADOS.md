# Fase 17.2 · E · Estado de cuenta y autorización de datos personales (cierre diferencial)

## Dominio institucional de `usuario.usua_estatus`: **ACTIVO / INACTIVO** (nada más)
- Las operaciones nuevas (alta, desactivar, reactivar, alta de coordinador, inicialización) escriben **solo** `ACTIVO` o `INACTIVO` (`pruebas_f172_privilegios` F172P-19/20 y escaneo estático F17-07).
- **`DATOS_AUTORIZADOS` NO es válido para nuevas operaciones.** Es un hallazgo histórico de 8097 (5 solicitantes): se **lee** (cuenta habilitada + datos bloqueados) pero nunca se escribe, convierte, fecha ni se sustituye por evidencia fabricada. El diagnóstico lo informa como `ESTATUS_HISTORICO_DATOS_AUTORIZADOS` (info).
- Desactivar una cuenta que conserva el valor histórico se **rechaza (409)** (`CuentasAdmin`, `AdministracionCoordinador`): sobrescribirlo destruiría la evidencia de la autorización personal. La recuperación de contraseña no toca el estatus.
- `persona.pers_activo` es un control **independiente**: NULL, false o persona ausente = no activa → sin capacidades (fail-closed). Cuenta INACTIVA, persona inactiva y estatus fuera de catálogo se diagnostican por separado.

## Autorización de datos personales: solo `AutorizacionDatos` (JSON privado por persona)
Se conservan: evidencia por persona, integridad (huella), escritura atómica, bloqueo, testigo de transacción (`pg_xact_status`), confirmación post-commit, recuperación, trazabilidad y bloqueo de edición.

| Configuración | Comportamiento |
|---|---|
| `ANFECA_AUTORIZACION_JSON=true` + testigo disponible | Nueva autorización → JSON confirmado; `usua_estatus` no cambia (sigue ACTIVO). |
| `ANFECA_AUTORIZACION_JSON=false` o sin testigo | La autorización se **rechaza** con un mensaje claro y no se modifica ningún dato. **No hay recurso a PostgreSQL** (`DATOS_AUTORIZADOS` no se escribe). Lectura histórica intacta. |

Se retiró la reversión «exportar-a-legado» (escribía `DATOS_AUTORIZADOS`); `anfeca:autorizacion` conserva `diagnosticar|estatus|recuperar|tras-restauracion`. El código **no cambia** el interruptor: el responsable institucional lo fija en el `.env`. **Configuración necesaria en 8097 antes de recibir autorizaciones nuevas:** `ANFECA_AUTORIZACION_JSON=true` y almacenamiento privado persistente incluido en el respaldo (ver `03_PLAN_INSTALACION_REVERSION_8097.md`). Mientras esté apagada, el administrador técnico lo ve en Diagnóstico/Auditoría como error de configuración.

## Compatibilidad histórica y relación con H-20
Los 5 solicitantes con `DATOS_AUTORIZADOS` conservan acceso y bloqueo (`pruebas_f17_autorizacion` F17-04…06). H-20 (`EtapasSolicitud`, `ANFECA_ETAPAS_JSON`, BO/EN/CO, RF/FA/DP/CA) es **protegido y no se modificó**: evidencia en `scripts/operacion/auditoria/no_regresion_h20.sh f88fa54`; el JSON de autorización (`autorizacion_datos/`) y el de etapas son independientes.

## Estados de solicitud
Estados históricos 1–6 en lectura; sin crear ni renumerar. Un estado no autorizado nuevo hace fallar el control de liberación (P2-est).
