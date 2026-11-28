# Auditoría de brokers y dependencias prohibidas

Rama `integracion/anfeca-8088-arquitectura-directa`. Búsqueda en todo el repositorio (`git grep`), excluidos `vendor/` y
`node_modules/`. Cada resultado se clasifica; solo se retiraron las dependencias **operativas**.

## Brokers

| Hallazgo | Clasificación | Acción |
|---|---|---|
| `Password::broker('cuentas')` en `app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php` (envío y restablecimiento) | **Dependencia operativa prohibida** | **Retirado.** Recuperación directa con token firmado (ver abajo) |
| `config/auth.php` → `passwords.cuentas` (broker con driver `cache`) y `defaults.passwords` | Dependencia operativa prohibida | **Retirado** |
| `config/cache.php` → almacén `recuperacion` (tokens del broker) | Estructura auxiliar del broker | **Retirado** |
| `Cuenta implements CanResetPassword` (contrato del broker) y `getEmailForPasswordReset()` | Dependencia del broker | **Retirado**; el modelo conserva `routeNotificationForMail()` |
| `docs/anfeca/DIAGNOSTICOS_PENDIENTES_20261126.md` (2 menciones) | Documentación histórica | Se conserva |
| `password_reset_tokens` en documentos y en el texto de una prueba | Documentación / prueba que verifica su **ausencia** | Se conserva |

Evidencia: `git grep -n -E "Password::broker|PasswordBroker|->broker\("` en `app/`, `config/`, `routes/`, `bootstrap/`
no devuelve resultados. La prueba E2E [2] recupera la contraseña sin broker y la prueba [20] confirma que no existen
`users`, `password_reset_tokens`, `sessions`, `cache`, `jobs` ni `migrations`.

### Recuperación de contraseña directa

`RecuperacionCuentas`:
- **Token:** HMAC-SHA256 con una clave derivada de `APP_KEY`. Está ligado a `usua_id_usuario`, al correo, a una caducidad de 60 minutos y al **hash vigente de `usua_contrasenia`**.
- **Sin almacenamiento:** no se guarda en base, caché ni archivos.
- **Uso único:** al cambiar la contraseña, el hash cambia e invalida todo token anterior.
- **Coincidencia de datos:** CURP (`persona`) + correo (`usuario.usua_nombre` y `comunicacion`). La respuesta pública es idéntica exista o no la cuenta.
- **Límite de intentos:** limitadores `recuperacion` y `restablecer`.
- **Validación previa:** el enlace se valida antes de mostrar el formulario.
- **Sesiones anteriores:** se cierran (`AuthenticateSession`, sesiones en archivos).
- **Limitación documentada:** varios enlaces vigentes solicitados por la misma persona son válidos hasta que uno se use o caduquen.

## Modelos paralelos, esquemas y sincronización

| Hallazgo | Clasificación |
|---|---|
| `anfeca_modelo` en `app/Models/Pdm/PdmModel.php` | Comentario histórico (corregido); los modelos usan `public` |
| `anfeca_modelo` / `anfeca_compat` en `scripts/anfeca/**` (ensayo F2, comparadores, huellas, despliegue 8086) y en `docs/anfeca/**` | Referencia histórica de fases anteriores (8086). La operación de 8088 no los usa |
| Esquemas, vistas, disparadores o tablas espejo en la base restaurada | Ninguno: `anfeca:verificar-esquema` código 0 (37 tablas, esquema `public` únicamente) |

## Catálogos externos ANUIES / JSON

| Hallazgo | Clasificación | Acción |
|---|---|---|
| `CatalogoLicenciaturas` y `CatalogoPosgrados` leían JSON (`ruta`, `sha256`, `version`) | Dependencia operativa prohibida | **Retirado**: leen `estudio_profesional` (+ nivel + área) vía `ProgramasAnuiesPostgres` |
| `config/anfeca_catalogos.php` (`ruta`, `sha256`, `version` de los JSON) | Dependencia operativa | **Retirado** |
| Copia de JSON ficticios en el bloque 7B de pruebas | Prueba | **Retirado**: programas sintéticos en `estudio_profesional` (`estudios_sinteticos.sql`) |
| `tests/fixtures/catalogos/*.json`, `scripts/anfeca/catalogos/*.py` | Evidencia histórica / herramientas no operativas | Se conservan |
| `.json` en componentes Vue | Lectura de respuestas JSON de rutas internas (`fetch(...).json()`) | No aplica |

## Contenedores y migraciones

| Hallazgo | Clasificación | Acción |
|---|---|---|
| `.github/workflows/pdm-postgresql18.yml` (PostgreSQL en contenedor y `docker exec`; PHPUnit de la fase PDM anterior) | CI histórico basado en contenedores, **no** es despliegue | **No se modificó**: el retiro fue bloqueado por el control de seguridad del entorno (es un control de supervisión). **Decisión pendiente**: desactivarlo o sustituirlo por CI nativa |
| `scripts/anfeca/**` con Docker (demos, respaldo de 8086) | Histórico (8086) | Se conserva; no se usa en 8088 |
| `composer.json` → `setup` ejecutaba `php artisan migrate --force`; `post-create-project-cmd` ejecutaba `migrate` y creaba SQLite | Migración automática | **Retirado**: `setup` verifica el esquema (`anfeca:verificar-esquema`) |
| `database/migrations/` | No existe en la rama | — |
| `database/seeders/DatabaseSeeder.php` | Seeder por omisión de Laravel; no se ejecuta en ningún script | Se conserva sin uso |
| `anfeca:catalogos`, `anfeca:laboratorio` | Comandos de **laboratorio** (solo bases de prueba); ningún bloque de 8088/8090 los ejecuta | Se conservan |
