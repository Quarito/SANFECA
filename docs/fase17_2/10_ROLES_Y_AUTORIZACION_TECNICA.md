# Fase 17.2 · B · Roles institucionales y autorización técnica del Admin

## 1. Roles
Solo existen los tres roles del catálogo institucional: **1 solicitante, 2 coordinador (regional), 3 superusuario (coordinador nacional)**. No hay rol `admin` ni roles por zona: la zona del regional la determina la institución de su persona (`AlcanceZona`).

## 2. Capacidades por rol (sin privilegios)
| Capacidad | solicitante | coordinador (regional) | superusuario |
|---|---|---|---|
| Consultar solicitudes / expedientes | no | solo su zona | todas |
| Alcance nacional / acciones administrativas | no | no | sí |
| Módulo Admin técnico | no | no | **solo** con autorización técnica firmada vigente |

Se eliminó la dependencia de `consultar_solicitudes`, `consultar_expedientes`, `alcance_nacional`, `admin_tecnico` y `admin_usuarios`: `Cuenta`, `AutorizacionAdmin`, `AccesoAdmin`, `SolicitudCertificacionPolicy`, `AlcanceZona` y `RecepcionDocumental` deciden por **rol institucional** y, en el perfil técnico, por la **autorización firmada**. Ninguna comprobación devuelve `true` de forma indiscriminada. `PRIVILEGIO`/`ROL_PRIVILEGIO` solo se leen de forma **informativa**.

## 3. Admin técnico = superusuario + autorización explícita, diferenciada y firmada
- **Confianza:** llave pública institucional versionada con el código (`config/institucional/llave_publica_admin.pem`). Cambiar la autorización no sustituye la confianza.
- **Autorización inicial** (paquete): `autorizacion_admin/autorizacion.json` (RSA-SHA256, payload v2): id, ambiente, origen (`APP_URL`), identidad como PBKDF2-SHA256, facultades, ventana ≤ 24 h. Habilita **una** activación por correo con enlace de 30 min.
- **Registro por cuenta** (almacén privado): `admin_tecnico/cuenta_<id>.json`, tipo «vínculo» (autorización del paquete + HMAC con `APP_KEY`) o «cuenta» (firmada directamente por la institución para ese usuario/persona).
- **Facultades diferenciadas:** `tecnico` (consulta técnica) y `usuarios` (gestión de cuentas administrativas), validadas en backend en **cada** operación; denegación por defecto.
- **Revocación:** `anfeca:admin-revocar` (solo quita facultades; sin firma). Una cuenta técnica (vigente o revocada) **no** adquiere facultades académicas.
- **Sin escritura de catálogos:** la activación no inserta roles, privilegios ni asignaciones; si el rol superusuario no existe se niega (`rol_superusuario_no_existe`).

## 4. Pruebas
`pruebas_f17_admin`, `pruebas_f17_admin_persistencia`, `pruebas_f17_seguridad`, `pruebas_f17_inicializacion`, `pruebas_f17_acceso_ampliado` (véase RESULTADOS).
