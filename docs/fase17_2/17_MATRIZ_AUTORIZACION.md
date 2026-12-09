# Fase 17.2 · Matriz de autorización (rol institucional + privilegio institucional → facultades)

Autoridad efectiva = **rol institucional** (1 solicitante, 2 coordinador, 3 superusuario, 4 admin) **+ privilegio institucional asignado en `rol_privilegio`** (`Cuenta::tienePrivilegio`) y, para `admin`, la **autorización técnica firmada**. Se reutilizan `Cuenta`, `AutorizacionAdmin`, `AutorizacionTecnica`, middleware y políticas existentes: **no hay sistema paralelo**. Sin asignación → **denegado por defecto** (la aplicación no crea asignaciones).

| Rol | Privilegios institucionales confirmados (ROL_PRIVILEGIO) | Capacidades efectivas |
|---|---|---|
| solicitante (1) | **ninguno** (asignación pendiente de definición; no se inventa ni se exige) | Solo sus propios registros (titularidad); no depende de privilegios |
| coordinador (2) | 1 `consultar_solicitudes`, 2 `consultar_expedientes` | Consulta dentro de su **zona** (`AlcanceZona`); sin alcance nacional |
| superusuario (3) | 1, 2 y 3 `alcance_nacional` | Consulta nacional académica; **sin** facultades técnicas |
| admin (4) | 4 `admin_tecnico` | Administración técnica **solo** con autorización firmada vigente + privilegio; **sin** facultades académicas |

`admin_usuarios` (privilegio 5, observado en 8097) **no está autorizado y no interviene**: la gestión de cuentas depende de la facultad `usuarios` de la autorización firmada (`pruebas_f172_privilegios` F172P-11…13).

| Recurso / operación | solicitante | coordinador (regional) | superusuario (nacional) | admin (técnico) vigente + priv. 4 | admin sin autorización o sin priv. 4 |
|---|---|---|---|---|---|
| Flujo de solicitudes (registro, documentos, envío) | sí (propias) | no | no | no | no (403) |
| Coordinación: bandeja/expedientes/evaluaciones | no | su zona (priv. 1 y 2) | todas (priv. 1, 2, 3) | **no** | **no** |
| Acciones administrativas nacionales | no | no | sí (priv. 3) | no | no |
| Administración de cuentas académicas | no | no | no | solo con facultad `usuarios` | no |
| Módulo Admin: Seguimiento / Diagnóstico / Auditoría | no | no | **no** | con facultad `tecnico` | no |
| Operaciones sensibles del Admin | — | — | — | reautenticación + auditoría (503 sin evidencia) | — |
| Recuperación de contraseña | sí | sí | sí | sí | sí (CURP + correo) |

Condiciones comunes: cuenta habilitada (`ACTIVO`; el valor histórico `DATOS_AUTORIZADOS` se lee como habilitada) y persona activa (`pers_activo = true`; NULL o false deniega). El rol manda: asignar un privilegio académico al rol admin **no** lo convierte en coordinador (F172P-10).

Casos de denegación del admin (sin facultades académicas, sin convertirse en superusuario): sin autorización, revocada, archivo eliminado/alterado, firma inválida, llave pública ausente, almacén no disponible, **sin el privilegio `admin_tecnico`** — `pruebas_f172_rol_admin` F172R-03…12 y `pruebas_f172_privilegios` F172P-09.
Rutas protegidas: `/admin/*` (`AccesoAdmin`), POST (`admin.reauth`), `/coordinacion/*` (política por rol, privilegio y alcance), flujo de solicitantes (`SoloSolicitantes`).
