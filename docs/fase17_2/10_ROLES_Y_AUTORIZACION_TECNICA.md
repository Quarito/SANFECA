# Fase 17.2 · B · Roles institucionales y autorización técnica (adecuación: rol `admin` autorizado)

## 1. Catálogo ROL autorizado por el responsable técnico institucional
| ID | Rol | Facultad |
|---|---|---|
| 1 | solicitante | Trámites de certificación |
| 2 | coordinador | Coordinación **regional** |
| 3 | superusuario | Coordinación **nacional** |
| 4 | **admin** | **Administración técnica** (exclusivamente) |

No existen más roles (ni `coordinador_zona_N`). **La aplicación nunca inserta el rol admin**: ni Laravel, ni Artisan, ni seeders, ni instaladores; su existencia es una operación institucional (en 8097 el rol 4 ya existe). Si no existiera, la activación se niega (`rol_admin_no_existe`). La autorización se limita a ese rol: **no** extiende ningún valor a los demás catálogos.

## 2. Separación de facultades
| Capacidad | solicitante | coordinador | superusuario | admin |
|---|---|---|---|---|
| Trámites de certificación | sí | no | no | **no** |
| Consultar solicitudes y expedientes | no | solo su zona | todas | **no** |
| Alcance nacional / acciones administrativas nacionales | no | no | sí | **no** |
| Módulo Admin (consulta técnica / gestión de cuentas) | no | no | **no** | solo con autorización firmada vigente (`tecnico` / `usuarios`) |

- El **admin nunca adquiere facultades académicas**, aunque: desaparezca su archivo privado, se revoque su autorización, se altere el archivo, la firma sea inválida, falte la llave pública o el almacén privado no esté disponible. En todos esos casos se **deniega el acceso técnico** y la cuenta no se convierte en superusuario (pruebas F172R-03…12).
- El **superusuario nacional nunca adquiere facultades técnicas**, ni siquiera si se le copia una autorización firmada de un admin (F172R-13/14, F172S-02).
- Un admin tampoco puede usar el flujo de solicitantes (`SoloSolicitantes`).

## 3. Autorización técnica (mecanismos conservados, adaptados al rol admin)
- **Confianza:** llave pública institucional en `config/institucional/llave_publica_admin.pem` (código; no junto a la autorización).
- **Autorización inicial** (paquete): RSA-SHA256, payload v2 (id, ambiente, origen, identidad KDF, facultades, ventana ≤ 24 h). Habilita **una** activación que crea la cuenta con el rol **admin existente**.
- **Registro por cuenta** (almacén privado `admin_tecnico/cuenta_<id>.json`): «vínculo» (autorización del paquete + HMAC con `APP_KEY`) o «cuenta» (firmada directamente por la institución).
- **Facultades explícitas y diferenciadas** `tecnico` / `usuarios`, validadas en el backend en cada operación; **denegación por defecto**.
- **Revocación** (`anfeca:admin-revocar`, solo quita facultades), **reautenticación**, **auditoría operativa** con cadena de huellas y negativa (503) si no puede conservarse la evidencia, protección de credenciales, coexistencia de perfiles por persona.
- **Privilegios institucionales integrados (cierre diferencial):** los privilegios confirmados 1 `consultar_solicitudes`, 2 `consultar_expedientes`, 3 `alcance_nacional` y 4 `admin_tecnico` (asignaciones: superusuario→1,2,3; coordinador→1,2; admin→4) alimentan la autorización efectiva a través de `Cuenta::tienePrivilegio()` (mismo mecanismo, sin sistema paralelo): rol + privilegio, **denegado por defecto**. Un solo privilegio técnico (`admin_tecnico`) + autorización firmada vigente + facultades `tecnico`/`usuarios`. **`admin_usuarios` no interviene** (sin dependencia funcional; su existencia en 8097 es un hallazgo pendiente de definición). La asignación del solicitante está pendiente de definición: no se inventa y el solicitante no depende de privilegios. Detalle: `17_MATRIZ_AUTORIZACION.md`.

## 4. Gestión desde la interfaz
Las cuentas con rol admin se **muestran** (consulta, permisos y diagnóstico) pero **no se gestionan** desde la interfaz (no hay alta/edición/desactivación de cuentas admin: su alta es la activación firmada o una autorización de cuenta de la institución). La interfaz solo crea/gestiona `superusuario` y `coordinador`.

## 5. Pruebas
`pruebas_f172_privilegios` (21), `pruebas_f172_rol_admin` (22), `pruebas_f172_seguridad_final` (24), `pruebas_f17_admin` (56), `pruebas_f17_inicializacion` (37), `pruebas_f17_acceso_ampliado` (14), navegador Admin (44).
