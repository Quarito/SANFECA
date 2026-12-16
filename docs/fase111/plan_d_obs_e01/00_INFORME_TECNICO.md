# OBS-E01 y concurrencia Plan D — informe técnico

Rama: `integracion/anfeca-1.1.1-plan-d-obs-e01` (desde `integracion/anfeca-1.1.1-plan-d` @ `3f29900`; candidato institucional evaluado `8a8db2b`). **No se genera TAR definitivo.**

## 1. Defecto (OBS-E01)
`OBS: enlace pendiente tras rehabilitacion: VIGENTE`. La validez de un enlace dependía de que su emisor tuviera la facultad **en ese instante**; retirar la facultad bloqueaba el enlace, pero rehabilitar lo reactivaba.

## 2. Solución: generaciones de la facultad (sin firmas, sin PDM, sin dependencias)
* `FacultadEmision::generacion(uid)` — contador por emisor en el registro existente (`admin_invitaciones/emisores.json`, MAC con APP_KEY). Vale 0 sin registro y **avanza en cada otorgamiento, retiro o renuncia**.
* Cada enlace guarda `emisor_gen` (la generación vigente al emitirlo). `InvitacionesAdmin::emisorVigente()` exige **facultad vigente Y misma generación**; se aplica en la **validación del enlace**, en la **conclusión del alta** y en el estado visible (`invalidada`).
* Retirar o renunciar ⇒ los enlaces pendientes quedan muertos **para siempre**; rehabilitar no los reactiva. Solo una **renovación/reenvío autorizado** genera un token nuevo con la generación vigente (el anterior sigue inutilizable). `revocada` y `completada` son estados terminales: no se reabren. Las altas concluidas, sus vínculos y contraseñas no se tocan.
* Las invitaciones creadas con el RC2 (sin `emisor_gen`) fallan cerradas: deben renovarse una vez.

## 3. Cuenta emisora deshabilitada y rehabilitada (revisión solicitada)
**Sí existe** un mecanismo en el aplicativo: Administración técnica → Usuarios → **Desactivar / Activar** (`CuentasAdmin::desactivar/activar`) sobre cuentas de superusuario. Ambas operaciones ahora se ejecutan dentro de `FacultadEmision::protegiendoEmision()`, que respeta el orden de bloqueos y **avanza la generación** de la facultad de esa cuenta (sin cambiar el origen ni el estado de la facultad: entrada `gen`). Resultado probado (E11): deshabilitar invalida los enlaces pendientes; rehabilitar no los reactiva; la renovación autorizada genera un token nuevo; deshabilitar concurrente con la conclusión es atómico.
Los coordinadores regionales (otro servicio) no son emisores y no se modifican. Ningún otro código del aplicativo cambia el estatus de cuentas existentes (`anfeca:coordinador-alta` solo crea cuentas).

### Limitación documentada (intervención externa directa en PostgreSQL)
Un `UPDATE usuario SET usua_estatus …` hecho **fuera de la aplicación** no puede avanzar la generación (el aplicativo no lo ve y no se permitió modificar el PDM ni introducir triggers). Si una cuenta emisora se inhabilita y se rehabilita **solo por SQL**, sus enlaces pendientes recuperan vigencia (probado como E13a). Este es el caso de las cuentas con estatus histórico `DATOS_AUTORIZADOS`, que la aplicación no permite desactivar (409) y requieren operación institucional.
**Procedimiento institucional preventivo (efectivo, probado en E13b):**
1. Antes de cualquier intervención externa sobre la cuenta emisora, **retirar su facultad** en Administración técnica → *Emisores de invitaciones* (esto avanza la generación y deja inutilizables sus enlaces pendientes).
2. Realizar la intervención externa.
3. Si procede, **otorgar de nuevo** la facultad desde la misma pantalla y **renovar** las invitaciones necesarias (aparecen como «Invalidada»).
4. Preferir siempre Usuarios → Desactivar/Activar sobre SQL directo.

## 4. Orden único de bloqueos (sin interbloqueos ni TOCTOU)
Toda operación que cambie facultad, cuenta emisora o invitación sigue **el mismo orden** y retiene el primer bloqueo durante toda la operación:
1. cerradura del almacén privado `admin_invitaciones/cerrojo` (flock) →
2. transacción PostgreSQL →
3. `pg_advisory_xact_lock('anfeca:invitaciones')` →
4. `pg_advisory_xact_lock('anfeca:emisores')` (solo retiro/otorgamiento/renuncia/deshabilitación) o `…'anfeca:inicializacion-admin'` (solo conclusión del alta) →
5. filas (`lockForUpdate`: operador, persona, cuenta objetivo) →
6. (hoja) `admin_tecnico/revocaciones.json` y demás almacenes, solo lectura/escritura atómica sin tomar los bloqueos anteriores.
`FacultadEmision::cambiar/renunciar/protegiendoEmision`, `InvitacionesAdmin::operar/completar` usan esta secuencia; antes el registro de emisores tenía su **propia** cerradura (`emisores.json.lock`), por lo que un retiro podía intercalarse con una conclusión (TOCTOU). Ahora se **serializan**: la conclusión ocurre íntegra antes del retiro (alta válida) o después (denegada, sin escrituras). Ninguna ruta adquiere el bloqueo 1 estando dentro de 2–5 (sin ciclos). `FacultadEmision::tiene/generacion` son de solo lectura.

## 5. Restricciones respetadas
Sin cambios al PDM ni tablas; sin eliminar registros; sin tocar contraseñas existentes; sin quitar mecanismos históricos (planes A, B, C intactos); sin llaves nuevas ni sustitución de las institucionales; sin Artisan/SQL/JSON posteriores al despliegue; instalación por `despliega-app`; sin credenciales/sesiones/autorizaciones sintéticas en el repositorio ni en un TAR (no se generó TAR para entrega).

## 6. Banco concurrente reutilizable
`scripts/anfeca_verificacion/laboratorio/plan_d/concurrencia.php` (25 verificaciones; `RONDAS=n`): procesos PHP independientes (conexión PostgreSQL propia) liberados por barrera con jitter. Entrada también en `ejecutar_regresion.sh`.
