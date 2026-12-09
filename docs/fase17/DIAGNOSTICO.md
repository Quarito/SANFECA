# Fase 17 · Diagnóstico: estatus de la cuenta y autorización de datos personales

Rama `integracion/anfeca-fase17` (desde `integracion/anfeca-h20-1.0.8` @ `8ca623a`). El TAR 1.0.8 entregado (RC1, RC2, RC3) no se modifica; no se interviene producción ni el 8097; no se ejecutó ninguna conversión de registros.

## 1. Hallazgo
`usuario.usua_estatus` (VARCHAR 20) toma tres valores: `ACTIVO`, `DATOS_AUTORIZADOS`, `INACTIVO`. El segundo **no es un estado de cuenta** sino una etapa funcional del solicitante («autorización de datos personales»): mezcla dos conceptos independientes y, además, **cambia el valor que otras reglas comparan** (p. ej. «cuenta activa» frente a «cuenta autorizada»).

## 2. Referencias a `DATOS_AUTORIZADOS` / `AUTORIZADO` (PHP, Vue, Blade, configuración, middleware, consultas, pruebas)
Búsqueda exhaustiva en el árbol (excluye `vendor`, `node_modules`, `public/build`):

| Zona | Archivo | Uso | Efecto |
|---|---|---|---|
| Configuración | `config/anfeca_8088.php` `estatus_usuario` | define `ACTIVO`, `AUTORIZADO`=`DATOS_AUTORIZADOS`, `INACTIVO` | catálogo de valores |
| Modelo | `Cuenta::datosAutorizados()` | `usua_estatus === AUTORIZADO` | **única** definición de «datos autorizados»; la consumen 12 servicios/controladores |
| Autenticación | `ProveedorCuentas::activa()` | permite `ACTIVO` y `AUTORIZADO` | acceso de **todos** los perfiles |
| Autenticación | `LoginController` (rama coordinador) | nacional: `ACTIVO`/`AUTORIZADO`; regional: solo `ACTIVO` | **acceso administrativo** |
| Middleware | `AccesoCoordinacion` | misma regla que el login, en cada petición | **acceso administrativo** |
| Middleware | `VerificarDatosAutorizados` (`datos.autorizados`) | `datosAutorizados()`; 6 grupos de rutas del proceso del solicitante | pantallas de certificación, formación, documentos… |
| Servicios coordinación | `RecepcionDocumental::autorizar`, `AlcanceZona` | nacional: `ACTIVO`/`AUTORIZADO`; regional: solo `ACTIVO` | recepción física, evaluaciones, alcance por zona |
| Servicios coordinación | `AdministracionCoordinador` (desactivar, restablecer, nueva liga) | exige `usua_estatus === ACTIVO` | **no se puede desactivar ni emitir liga** a una cuenta con el valor histórico |
| Solicitante | `ExpedienteSolicitante::autorizar()` | `UPDATE usuario SET usua_estatus='DATOS_AUTORIZADOS'` | **única escritura** del valor |
| Solicitante | `ExpedienteSolicitante::actualizarDomicilioYTelefonos()` | bloquea la edición si el estatus es `AUTORIZADO` | bloqueo de datos autorizados |
| Solicitante | `ExpedienteSolicitante::datos()` → `datos_autorizados` | `datosAutorizados()` | consumido por `SeguimientoRegistros` (etapa «autorización») |
| Solicitante | `DatosSolicitanteController` (`update`, `autorizar`), `sidebar-certificacion.blade.php` | `datosAutorizados()` | pantalla «Mis datos» y menú |
| Solicitante | `SeleccionCertificacionController` (2), `SolicitudActiva`, `ConsultaRefrendo` (2), `ConsultaAntecedentesVigentes`, `TransferenciaAntecedentes` (2), `PersistenciaAntecedentes` (3) | `datosAutorizados()` | candados del trámite y de antecedentes |
| Coordinación | `SeguimientoRegistros` (etapa `autorizacion`) | vía `datos_autorizados` | seguimiento de registros |
| Vue / Blade | ninguna referencia directa al valor | — | solo `datos_autorizados` (booleano) |
| Pruebas / scripts | `pruebas_cedula_profesional.php`, `pruebas_c5_*`, `pruebas_s2_aud.php`, `prep_h20_navegador.php`, `scripts/anfeca_8088/pruebas/e2e_8088.py`, `10_4_perfiles_ficticios.sh` | siembran o comparan `DATOS_AUTORIZADOS` | datos de laboratorio |

## 3. ¿Influye en el acceso de los usuarios administrativos? **Sí.**
1. **Coordinador regional** (`rol = coordinador`): login, `AccesoCoordinacion`, `RecepcionDocumental::autorizar` y `AlcanceZona` exigen `ACTIVO` exacto. Una cuenta regional con el valor histórico **queda bloqueada** (login rechazado y alcance vacío) aunque esté habilitada.
2. **Coordinador nacional** (`superusuario`): se le tolera el valor histórico por una excepción puntual en esos mismos cuatro sitios; es un parche que confirma el acoplamiento.
3. **Administración de coordinadores**: «desactivar», «restablecer» y «nueva liga» exigen `ACTIVO`; una cuenta con el valor histórico no puede desactivarse ni recibir liga (HTTP 409 «La cuenta debe estar activa»).
4. **Evidencia del laboratorio** (`certificacion_anfeca_lab`, datos ficticios derivados del modelo): `solicitante|DATOS_AUTORIZADOS` ×31; `superusuario|DATOS_AUTORIZADOS` ×1; **`coordinador|DATOS_AUTORIZADOS` ×1**; `coordinador|ACTIVO` ×14; roles heredados `coordinador_zona_1/2|DATOS_AUTORIZADOS` ×1 cada uno (no reconocidos como coordinadores por el código actual). Es decir, existen cuentas administrativas con el valor histórico. **La distribución en el 8097/producción no se pudo consultar** (no se interviene); se entrega `anfeca:autorizacion estatus` (solo lectura) y el SQL de la §7 para que la institución la obtenga.

## 4. Aplicabilidad de la arquitectura JSON de H-20 a nivel de persona
`EtapasSolicitud` es **por solicitud**: la clave es `solicitud`, serializa bloqueando la fila de `SOLICITUD` y su directorio es `etapas/s{N}.json`. La autorización de datos es un hecho de la **persona**: ocurre antes de existir una primera solicitud, se hace una sola vez y vale para todas. Por tanto **no es directamente aplicable** (no hay solicitud que bloquear) y tampoco se debe colgar de una solicitud. Lo reutilizable es la **técnica**, no la clase:

| Elemento de H-20 | Aplicable a persona | Adaptación (clase `AutorizacionDatos`) |
|---|---|---|
| `AlmacenPrivado` (atómico, fsync, flock) | Sí, tal cual | `autorizacion_datos/p{persona}.json` |
| Testigo `pg_current_xact_id` + `pg_xact_status` | Sí | evidencia «pendiente» dentro de la transacción; confirmación tras commit; resolución perezosa o por comando |
| Bloqueo de la fila de negocio | Cambia | `SELECT … FOR UPDATE` sobre la fila de `USUARIO` (la cuenta de la persona) |
| Huella de integridad, `db_oid`, `descartes` | Sí | mismos controles |
| Fail-closed ante evidencia ambigua/corrupta | Sí, con matiz | **no autoriza**, pero **mantiene los datos bloqueados** (nunca los desbloquea) |
| Lectura de lo histórico | Sí | `DATOS_AUTORIZADOS` se reconoce siempre; sin fecha (no se inventa) |
| Exportación para reversión | Sí | `anfeca:autorizacion exportar-a-legado` |

## 5. Riesgos identificados y cómo se tratan
| Riesgo | Tratamiento |
|---|---|
| Desbloquear datos ya autorizados al pasar a JSON | La lectura histórica nunca se retira; `datosBloqueados()` es verdadero con evidencia histórica, confirmada, pendiente, ambigua, corrupta **o** si la persona ya tiene solicitudes |
| Inferir autorizaciones o inventar fechas | No existe ninguna lectura que infiera desde datos completos; la autorización histórica no tiene fecha; la nueva usa la fecha real de la operación |
| Pérdida del archivo JSON (restauración, actualización) | Sin evidencia ni solicitud: la persona vuelve a autorizar (acto real nuevo). Con solicitudes y sin evidencia: **no se reautoriza** (revisión administrativa) y el diagnóstico lo reporta como «con solicitud sin evidencia» |
| Concurrencia (doble clic, dos procesos) | Fila de `USUARIO` bloqueada + `flock` del archivo; probado con 4 procesos |
| Restauración no coordinada PostgreSQL ↔ archivos | `db_oid` y estado del xid del testigo → «ambigua»; `tras-restauracion` marca pendientes como ambiguas |
| Reversión a 1.0.8 (código anterior) con autorizaciones nuevas solo en JSON | `exportar-a-legado` (simula por omisión) las convierte a `DATOS_AUTORIZADOS` antes de volver |
| Cuentas administrativas con el valor histórico pasan de «bloqueadas» a «habilitadas» (regional) | Cambio de efecto **deliberado** (requisito 11) y visible: debe revisarse con `anfeca:autorizacion estatus` antes de instalar; si la institución no desea habilitarlas, debe inactivarlas antes (decisión suya) |
| Desactivar una cuenta con el valor histórico sobrescribe el valor | Aceptable solo para cuentas de coordinación (no usan la autorización); documentado |

## 6. Qué cambia y qué no
**Cambia (compatible, sin conversión):** `Cuenta::datosAutorizados()` consulta `AutorizacionDatos`; el acceso de cualquier perfil depende de `Cuenta::cuentaHabilitada()` (ACTIVO o valor histórico; INACTIVO no); `ExpedienteSolicitante::autorizar()` delega en `AutorizacionDatos`. Con `ANFECA_AUTORIZACION_JSON=false` (omisión) **el comportamiento de escritura es el anterior**; con `true` se escribe solo el JSON y `usua_estatus` queda `ACTIVO`.
**No cambia:** estados generales BO/EN/CO (7/8/9), etapas H-20, tablas/columnas/índices/llaves/secuencias, registros históricos, TAR 1.0.8 entregado.

## 7. Consultas de diagnóstico para el servidor institucional (SOLO LECTURA, sin datos personales)
```sql
-- Distribución del estatus por perfil
SELECT r.rol_nombre, u.usua_estatus, count(*) FROM usuario u JOIN rol r ON r.rol_id_rol = u.usua_id_rol GROUP BY 1, 2 ORDER BY 1, 2;
-- Cuentas administrativas con el valor histórico (cuántas, no quiénes)
SELECT r.rol_nombre, count(*) FROM usuario u JOIN rol r ON r.rol_id_rol = u.usua_id_rol WHERE u.usua_estatus = 'DATOS_AUTORIZADOS' AND r.rol_nombre <> 'solicitante' GROUP BY 1;
-- Estatus fuera del catálogo esperado
SELECT usua_estatus, count(*) FROM usuario WHERE usua_estatus NOT IN ('ACTIVO','INACTIVO','DATOS_AUTORIZADOS') GROUP BY 1;
-- Solicitantes con solicitudes pero sin el valor histórico (deberían ser 0 antes de activar el JSON)
SELECT count(*) FROM usuario u JOIN rol r ON r.rol_id_rol = u.usua_id_rol WHERE r.rol_nombre = 'solicitante' AND u.usua_estatus <> 'DATOS_AUTORIZADOS'
  AND EXISTS (SELECT 1 FROM solicitud s WHERE s.soli_id_persona = u.usua_id_persona);
```
Equivalentes con la aplicación: `php /ruta/artisan anfeca:autorizacion estatus` y `… diagnosticar`.
