# ANFECA 1.1.1 · Cambios funcionales

Rama `integracion/anfeca-1.1.1` (base: `c0b9b9a2…`, candidato 1.1.0 con habilitador de alta independiente). Issue de seguimiento: Quarito/SANFECA#30.

## Resumen
| Bloque | Qué cambia | Dónde |
|---|---|---|
| H-111-01 · Escenario **C** (prioridad) | Recuperación **web** de una cuenta administrativa **existente** sin acceso: pantalla `https://certificacion.anfeca.unam.mx/activacion-admin/recuperar-cuenta`; la autorización individual firmada viaja **incorporada en el TAR**; la persona recibe una liga de un solo uso por correo, fija su contraseña propia y entra. No recrea persona ni usuario, no copia contraseñas, no asume ids. | `RecuperacionCuentaAdmin`, `AutorizacionRecuperacionCuenta`, `RecuperacionCuentaAdminController`, vista y `AdminActivacion.vue` (`flujo=recuperacion`) |
| H-111-01 · Escenarios **A** y **B** | Alta administrativa autónoma (ya presente en `c0b9b9a2`, `AltaIndependienteAdmin` + `RegistroAdmin`) verificada y ajustada: identificador **alias**, reutilización de persona existente (B) sin tocar su cuenta de solicitante. | `RegistroAdmin`, `CuentasAdmin::identificadorLibre` |
| H-111-02 · Criptografía | Autorización de recuperación **con finalidad exclusiva** (`recuperar_cuenta_admin`, id `rcuenta-<hex32>`), ligada a usuario, persona, identificador, correo (KDF), origen, facultades y vigencia (≤ 7 días). No sirve para crear cuentas; las de alta no sirven para apropiarse de cuentas existentes. Raíz institucional **sin cambios** (huella fijada en producción). | `AutorizacionRecuperacionCuenta` |
| H-111-03/04 · Procedimiento web y consistencia | Liga de un solo uso (solo hash en disco, 30 min, 1/min y 5/h), respuesta pública neutra, CSRF, concurrencia serializada (advisory lock), testigo `pg_current_xact_id()` entre PostgreSQL y almacén privado, reconciliación tras interrupción, rollback sin dejar cuentas inutilizables. | `RecuperacionCuentaAdmin::{solicitar,completar,resolverIntento}` |
| H-111-05/06/07 · Coexistencia, identificadores, recuperación independiente | Una persona puede tener solicitante + coordinador regional/nacional/admin con cuentas totalmente independientes. Recuperación y activación por **identificador de acceso + CURP**, enlace al buzón confirmado de ESA cuenta. | `CuentasAdmin`, `RecuperacionCuentas`, `RecuperacionPasswordController`, `RecuperarPassword.vue` |
| H-111-10 · Empaquetado | `incorporar_en_paquete.sh --recuperacion=<doc.json> [--requiere-recuperacion]` verifica e incorpora autorizaciones **antes** del TAR definitivo y **rechaza** la liberación si falta la autorización. | `scripts/operacion/paquete/` |

## Regla de resolución de identificadores (H-111-06)
Una sola pantalla de acceso. Nuevas cuentas: **solicitante = correo completo**; **coordinador regional / nacional / administrador = parte local** del correo institucional (alias). Las cuentas históricas conservan su identificador (no se renombra nada).
1. Coincidencia **exacta** con `USUARIO.USUA_NOMBRE` → esa cuenta.
2. Sin «@» → cuentas administrativas cuya parte local coincide. Con «@» y sin coincidencia exacta → cuentas administrativas almacenadas como alias.
3. Si quedan varias candidatas **no se elige**: solo entra la única cuenta habilitada cuya contraseña verifica; si hay ambigüedad real, denegación con mensaje genérico (sin autenticar otra cuenta ni mezclar permisos).
4. El rol **nunca** se deduce por la presencia de «@».
5. Alta de una cuenta nueva: si el alias ya lo usa otra cuenta (de cualquier rol) o coincide con la parte local de una cuenta administrativa histórica, la alta se **deniega** (`identificador_no_disponible`); no se renombra ni se elige arbitrariamente.

## Permisos (H-111-08)
Solicitante: solo lo suyo. Regional: su zona, sin acceso técnico. Nacional/superusuario: sin facultades técnicas. Administrador técnico = rol `admin` + privilegio `admin_tecnico` + autorización técnica firmada vigente + facultades autorizadas (sin facultades académicas). No se crean roles ni privilegios; `admin_usuarios` no se agrega a PostgreSQL.

## Restricciones respetadas
Sin tablas/columnas/llaves/roles/privilegios nuevos ni migraciones; sin Password Broker ni ANUIES; PDM y H-20 sin cambios (`AlmacenPrivado` intacto); sesión 120 min + aviso 15 s sin cambios; APP_KEY y llave pública institucional sin cambios; producción y 8097 no tocados.

## Ajustes a pruebas heredadas (cambio legítimo de especificación o defecto de la prueba, no para ocultar regresiones)
- `F17D-02/06/10/11/12`, `F17G-04`, `F17I-*`, `F18A-*`, `F181-*`: buscaban la cuenta nueva por correo completo; ahora se almacena el alias.
- `F18A-43`: obsoleta desde 1.1.0 (rol `admin` exclusivo): un superusuario con registro técnico **no** es administrador técnico.
- `pruebas_f18_activacion.php`: el reloj estaba fijo en 2026-12-10 y la ventana de 24 h vencía con la fecha real; ahora se ancla a «hace 3 horas».
- `pruebas_f181_activacion.php`: el id de autorización de prueba llevaba mayúsculas (formato inválido desde 1.1.0).
- `arnes_http.php`: admite además la base de pruebas `certificacion_anfeca_alta_qa` (necesaria para la ruta QA de alta).
