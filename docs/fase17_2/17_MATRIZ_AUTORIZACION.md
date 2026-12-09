# Fase 17.2 · Matriz de autorización (rol institucional → facultades)

Autoridad: solo el **rol institucional** (y, para `admin`, la **autorización técnica firmada**). Ningún registro de `privilegio`/`rol_privilegio` interviene.

| Recurso / operación | solicitante | coordinador (regional) | superusuario (nacional) | admin (técnico) con autorización vigente | admin SIN autorización vigente |
|---|---|---|---|---|---|
| Flujo de solicitudes (registro, documentos, envío) | sí | no | no | no | no (403) |
| Coordinación: bandeja/expedientes/evaluaciones | no | su zona | todas | **no** | **no** |
| Acciones administrativas nacionales (certificados, coordinadores) | no | no | sí | no | no |
| Administración de cuentas académicas desde la interfaz | no | no | no | solo con facultad `usuarios` | no |
| Módulo Admin: Seguimiento / Diagnóstico / Auditoría | no | no | **no** | con facultad `tecnico` | no |
| Operaciones sensibles del Admin | — | — | — | reautenticación + auditoría (503 si no hay evidencia) | — |
| Recuperación de contraseña | sí | sí | sí | sí | sí (por CURP + correo) |

Casos de denegación del admin (todos sin facultades académicas y sin convertirse en superusuario): sin autorización, revocada, archivo eliminado, archivo alterado/corrupto, firma inválida, llave pública ausente o inválida, almacén privado no disponible — `pruebas_f172_rol_admin` F172R-03…12.
Rutas protegidas: `/admin/*` (middleware `admin` → `AccesoAdmin`), operaciones POST (`admin.reauth`), `/coordinacion/*` (política por rol y alcance), flujo de solicitantes (`SoloSolicitantes`). Matriz de rutas × perfiles: `pruebas_f17_seguridad`.
