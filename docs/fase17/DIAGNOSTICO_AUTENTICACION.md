# F17-01 · Diagnóstico de autenticación del superusuario

Incidencia: el superusuario registrado mediante SQL no consigue iniciar sesión y no se muestra un mensaje de error visible.
Metodología: reproducción **por HTTP real** (servidor de laboratorio, `curl` con cookies y CSRF, `scripts/anfeca_verificacion/laboratorio/reproducir_f17_autenticacion.sh`) y por kernel (`pruebas_f17_acceso.php`), con datos ficticios, PHP 8.3.6 y PostgreSQL 16.15 (laboratorio). No se tuvo acceso a la base ni a los registros de producción: **la causa en producción no se pudo confirmar**; se reproduce y corrige la causa más probable y se entrega un diagnóstico de solo lectura para confirmarla.

## 1. Evidencia reproducida (antes de la corrección)
| Alta SQL ficticia | Resultado visible para el usuario |
|---|---|
| Hash bcrypt `$2y$` (Laravel) | Ingresa a Coordinación |
| **Hash `$2a$`** (`crypt(clave, gen_salt('bf'))` de pgcrypto) | **HTTP 500, página de error sin texto** (con `APP_DEBUG=false`, «Server Error») |
| **Hash `$2b$`** (otras herramientas bcrypt) | **HTTP 500 sin texto** |
| Contraseña en texto plano / hash ilegible | **HTTP 500 sin texto** |
| `usua_estatus` en minúsculas o con espacio | «Usuario o contraseña incorrectos.» (visible, pero sin pista) |
| Persona inactiva | «Usuario o contraseña incorrectos.» |
| Más de 5 intentos por minuto | Página «429 Too Many Requests» fuera del formulario |
La excepción registrada: `RuntimeException: This password does not use the Bcrypt algorithm.` — Laravel solo acepta `$2y$` (`hashing.bcrypt.verify=true`) y falla con cualquier otro prefijo antes de poder responder «credenciales incorrectas».

**Causa más probable:** un alta por SQL con pgcrypto o una herramienta bcrypt distinta de PHP deja un hash `$2a$`/`$2b$`; el intento de ingreso termina en error 500 y el formulario no muestra nada. No se afirma que sea la causa en producción hasta ejecutar `anfeca:acceso <correo>` allí (informa la **clase** del hash, nunca el hash).

## 2. Otras causas revisadas (con resultado)
* **Formulario/CSRF/sesión/cookies:** el recorrido con CSRF real y cookie de sesión funciona; `SESSION_SECURE_COOKIE` no está fijado (no es la causa en laboratorio; en producción con HTTPS detrás de proxy debe revisarse `APP_URL`/`SESSION_SECURE_COOKIE`). Sin evidencia de fallo.
* **Redirecciones:** si la sesión de Coordinación no es válida (`AccesoCoordinacion`), la redirección al acceso **no llevaba mensaje** → corregido.
* **Roles y privilegios:** el rol `superusuario` necesita `consultar_solicitudes` y `alcance_nacional` en `ROL_PRIVILEGIO`; sin ellos Coordinación niega el acceso (el diagnóstico lo reporta: `SIN_PRIVILEGIO_CONSULTAR_SOLICITUDES`).
* **Estatus:** la comparación es **exacta** (`ACTIVO`/`INACTIVO`/valor histórico `DATOS_AUTORIZADOS`); `activo`, `ACTIVO ` o cualquier otro valor no habilita la cuenta.
* **Correo:** `USUARIO.USUA_NOMBRE` debe ser un correo válido sin espacios; si hay dos cuentas con el mismo correo (el SQL oficial no impone unicidad) el acceso se rechaza por seguridad.

## 3. Comparación de altas
| Alta | Hash | Rol | Persona / comunicación | Contraseña | ¿Ingresa? |
|---|---|---|---|---|---|
| SQL (pgcrypto) | `$2a$` | el que se escriba | solo si se inserta | la elegida | **No (500) antes; Sí ahora** |
| Artisan `anfeca:coordinador-alta … superusuario` | `$2y$` | `superusuario` | persona + comunicación CORREO | aleatoria en archivo 0600 fuera del proyecto | **Sí** (probado) |
| Artisan `… coordinador_zona --zona=N` | `$2y$` | **`coordinador_zona_N`** | idem | idem | **No**: la aplicación solo reconoce el rol `coordinador` como regional (`Cuenta::esCoordinadorZona`). *Hallazgo H-F17-01 (decisión pendiente; no se cambia sin autorización).* |
| Interfaz (`RegistroCoordinador`) | `$2y$` | `coordinador` | persona + institución + comunicación | aleatoria; el acceso se habilita con la liga de activación (24 h, un uso) | Solo si existen privilegios para el rol `coordinador` en `ROL_PRIVILEGIO` («una cuenta sin privilegios permanece bloqueada») |
Observaciones: la recuperación de contraseña exige además **CURP y una fila de `COMUNICACION` con el correo**; una cuenta dada de alta por SQL sin esas filas no puede recuperarla (respuesta pública idéntica, sin enviar nada) y la liga de activación solo se emite para `coordinador` regional. Para el superusuario la vía de recuperación es `anfeca:coordinador-alta <correo> superusuario --restablecer --credenciales=…`.

## 4. Correcciones (sin tocar datos ni estructuras)
1. `ProveedorCuentas::validateCredentials`: verifica con `password_verify` los hashes bcrypt `$2a$/$2b$/$2y$` y rechaza con el mensaje normal cualquier otro formato (nunca excepción). Al ingresar con la contraseña correcta el hash se **normaliza a `$2y$`** (rehash estándar de Laravel; es la única escritura y solo de esa cuenta).
2. `LoginController`: cualquier fallo inesperado de validación se registra (`report`) y se informa con un mensaje visible.
3. Formulario: muestra también los errores de contraseña y de acceso (`acceso`).
4. `AccesoCoordinacion`: la salida por sesión inválida o cuenta no habilitada lleva un mensaje visible.
5. Límite de intentos: vuelve al formulario con «Demasiados intentos de acceso…».
6. `anfeca:acceso <correo>` y `DiagnosticoAcceso` (también usado por el Admin): causas de acceso en solo lectura, sin secretos.

## 5. Pruebas
`pruebas_f17_acceso.php` **19/19** (hash `$2y$/$2a$/$2b$`; contraseña incorrecta; texto plano, vacío y corrupto; estatus en minúsculas/con espacio/inactivo; persona inactiva; diagnóstico sin secretos; alta por Artisan y acceso efectivo) y recorrido HTTP real con CSRF (tabla §1 tras la corrección: `$2a$` y `$2b$` ingresan; los casos inválidos muestran «Usuario o contraseña incorrectos.»; el límite muestra su mensaje).
Pendiente institucional: ejecutar `anfeca:acceso` con el correo real del superusuario y comprobar el prefijo del hash y los privilegios en producción.
