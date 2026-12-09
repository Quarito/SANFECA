# Fase 17.2 · Auditoría de escrituras (cierre diferencial)

Método: `anfeca:verificar-liberacion` (escaneo estático de `app/`, `database/seeders`, `database/migrations`: L5) + revisión manual de cada `update/insert` sobre `usuario.usua_estatus`, catálogos protegidos y JSON privados.

## `usuario.usua_estatus`
| Lugar | Valor escrito | Observación |
|---|---|---|
| `ExpedienteSolicitante` (alta de solicitante), `CuentasAdmin::alta`, `InicializacionAdmin`, `RegistroCoordinador`, `AnfecaCoordinadorAlta` | `ACTIVO` | |
| `CuentasAdmin::desactivar` / `AdministracionCoordinador` (desactivar) | `INACTIVO` | **Rechaza (409)** si la cuenta conserva `DATOS_AUTORIZADOS` |
| `CuentasAdmin::activar` / `AdministracionCoordinador` (activar) | `ACTIVO` | Solo desde `INACTIVO` |
| `AutorizacionDatos::autorizar` | **ninguno** (antes escribía `DATOS_AUTORIZADOS` con la bandera apagada: **retirado**) | Sin JSON disponible: rechazo claro |
| `AutorizacionDatos::exportarALegado` / `anfeca:autorizacion exportar-a-legado` | **eliminados** | Escribían `DATOS_AUTORIZADOS` |
| Recuperación de contraseña (`RecuperacionCuentas`) | no toca el estatus | No se pierde autorización personal |

Lecturas del valor histórico (sin escritura): `Cuenta::estatusHabilitado/estatusHistorico`, `AutorizacionDatos::estado`, `LoginController`, `VerificarDatosAutorizados`, `DiagnosticoAcceso`, `PanelTecnico`, `AutorizacionAnfeca estatus`.

## Catálogos protegidos (15)
Sin `insert/update/delete` en código de aplicación, seeders ni migraciones (L5 = 0). Operaciones autorizadas fuera de esa lista: `estudio_profesional` (registro de títulos) y carga SEPOMEX. Evidencia dinámica: control antes/después (`cambios_frente_a_exportacion_previa = []`) y `pruebas_f172_privilegios` F172P-21 (catálogos idénticos tras las pruebas).

## JSON privados
`autorizacion_datos/p{persona}.json` (solo `AutorizacionDatos`), `etapas` (H-20, protegido), `admin_tecnico/` (lectura de autorizaciones firmadas; las escrituras de revocación/auditoría son operativas), `auditoria_admin/`. Ninguno escribe en catálogos ni se mezcla con otro.
