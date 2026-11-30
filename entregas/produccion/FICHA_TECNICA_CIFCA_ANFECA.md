# Ficha técnica de despliegue · ANFECA 2027 (Sistema de Certificación Académica)

Paquete `ANFECA-2027-1.0.0.tar.gz` para el procedimiento institucional de despliegue de aplicaciones Laravel (estructura `releases/`, `shared/` y `current/`). Esta ficha no contiene credenciales ni instrucciones de acceso al servidor. Los valores marcados «institucional» los define el administrador del servidor.

| Concepto | Valor |
|---|---|
| Aplicación | ANFECA, Sistema de Certificación Académica 2027 (módulo del participante, etapa 1). Nombre corto: institucional |
| Paquete | `ANFECA-2027-1.0.0.tar.gz`: proyecto Laravel en la raíz (`./artisan`, `./composer.json`, `./composer.lock`, `./public/build/manifest.json`), sin TAR interno |
| Tecnología (sin cambios) | Laravel 13.42, Vue 3 + Vite (compilado en `public/build`), PDF.js local, dompdf (PHP puro) |
| PHP | **≥ 8.4.1**: lo exige `composer.lock` (dependencias vigentes; probado con 8.4 y 8.5). El procedimiento de referencia menciona PHP 8.3; con 8.3, `composer install` se detiene por plataforma. Por indicación del área usuaria, las versiones no se modifican |
| Base de datos | **Existente**: `certificacion_anfeca` (38 tablas, 190 atributos, 38 PK, 38 FK, 38 secuencias, 98 índices). Propietario `anfeca_propietario` |
| Usuario operativo | `anfeca_app`: no propietario, no superusuario, con privilegios mínimos (los otorga el administrador de PostgreSQL) |
| Migraciones | **`MIGRAR=0`**. La aplicación no tiene migraciones ni tabla `migrations` y bloquea `migrate`, `db:wipe` y `schema:dump`. `migrate:status` no aplica |
| Seeders y datos | Ninguno. El paquete no crea tablas, columnas, llaves ni secuencias, ni modifica catálogos |
| Colas y tareas programadas | No usa `queue:work` ni el scheduler (`QUEUE_CONNECTION=sync`) |
| Programas externos | Ninguno. No usa `exec`, `shell_exec`, `system`, `passthru`, `popen`, `proc_open` ni `pcntl_exec` |
| Conexiones salientes | Solo PostgreSQL y SMTP. SEPOMEX y los catálogos son locales; no usa ANUIES externo, Google Drive ni CDN |
| Primera cuenta | No aplica: los participantes se registran desde la pantalla de acceso |

## Variables de entorno (`shared/.env`)

Plantilla completa en `.env.example` (sin secretos). `APP_KEY` y `DB_*` las fija el administrador; **no se sobrescriben**.

| Grupo | Variables |
|---|---|
| Aplicación | `APP_NAME=ANFECA`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` (existente), `APP_URL=https://DOMINIO_AUTORIZADO`, `APP_LOCALE=es`, `APP_TIMEZONE=America/Mexico_City` (\*), `LOG_CHANNEL=daily`, `LOG_LEVEL=warning` |
| PostgreSQL | `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=certificacion_anfeca`, `DB_USERNAME=anfeca_app`, `DB_PASSWORD`, `DB_SSLMODE`, `DB_SSLROOTCERT`. `config/database.php` lee `sslmode` y `sslrootcert` del `.env` |
| Sesiones | `SESSION_DRIVER=file`, `SESSION_LIFETIME=120`, `SESSION_ENCRYPT=true`, `SESSION_COOKIE=anfeca_session`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `ANFECA_SESION_CONTROL=true`, `ANFECA_SESION_AVISO_SEGUNDOS=15`, `ANFECA_SESION_MARGEN_SEGUNDOS=5` |
| Caché y colas | `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` |
| Almacenamiento | `FILESYSTEM_DISK=local`, `ANFECA_DISCO_EXPEDIENTES=local` (disco **privado**) |
| Correo | `MAIL_MAILER`, `MAIL_HOST=postal.fca.unam.mx`, `MAIL_PORT=587`, `MAIL_SCHEME=smtp`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAIL_EHLO_DOMAIN` (cuenta propia de la aplicación: institucional) |
| Funcionalidad aprobada | `ANFECA_DECLARACION_POSGRADO=true`, `ANFECA_COORDINACION_PROTOTIPOS=false` (sin etapa 2 ni PDM), `ANFECA_COMPROMISO_VIGENTE_DESDE` (opcional, vacío) |

(\*) `config/app.php` conserva UTC, como en el comportamiento validado. Las fechas institucionales (convocatorias, compromiso y acuse) se calculan explícitamente en America/Mexico_City.

## Extensiones de PHP

`pdo_pgsql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `dom`, `ctype`, `fileinfo` (MIME real de los PDF), `curl`, `intl`, `session`, `json`, `gd` (acuse con dompdf), `zip`, `iconv`, `simplexml`, `xmlreader`, `xmlwriter`, `zlib`, `filter`. No requiere redis, imagick, sqlite ni mysql.

## Correo y recuperación de contraseña

- **Flujo conservado sin cambios:** sin Password Broker ni tablas de tokens, con enlaces firmados de un solo uso que caducan a los 60 minutos, protección contra reutilización y enumeración, mensajes institucionales y límite de intentos.
- **Solución validada:** `MAIL_MAILER=anfeca-smtp` (`EsmtpTransport` en el puerto 587 con STARTTLS automático y autenticación **CRAM-MD5**).
- **Diferencia con el procedimiento de referencia.** El procedimiento usa `MAIL_MAILER=smtp` con `MAIL_SCHEME=smtp`, que negocia STARTTLS y el mecanismo de autenticación que ofrezca el servidor. `anfeca-smtp` solo usa CRAM-MD5 e ignora `MAIL_EHLO_DOMAIN`.
  - Si `postal.fca.unam.mx` no admite CRAM-MD5 con la cuenta asignada, el administrador puede usar `MAIL_MAILER=smtp` (también disponible en `config/mail.php`) sin cambiar código.
  - No se sustituyó automáticamente la solución validada.
- **No usar `MAIL_MAILER=log` en producción:** los correos no se envían.
- El remitente debe ser la cuenta autorizada de la aplicación, no una cuenta personal.
- **El envío real no se probó en esta entrega** (sin acceso al servidor de correo).

## Almacenamiento privado persistente

- `storage/` de cada release es el enlace a `shared/storage`, y `.env` es el enlace a `shared/.env`. El paquete no incluye `storage/`.
- **Documentos de participantes:** disco **privado** `local`, en `shared/storage/app/private/anfeca/expedientes/<solicitud>/`.
  - Documentos del trámite: `solicitud_documento` y `documento`.
  - Documentos académicos (título y cédula de origen y del último grado): `persona_estudio_profesional.pees_url_titulo` y `pees_url_cedula`, en `…/academicos/`.
- **No usan el disco `public`** ni `public/storage` y no tienen URL pública. Solo se consultan por el visor con sesión del propietario; sin sesión, la respuesta es 302 al acceso.
- **Se conservan entre releases y al revertir.** Probado: nueva release y reversión con documentos idénticos (SHA-256).
- **Estructura requerida en `shared/storage`** (la de Laravel): `app/private`, `app/public`, `framework/cache/data`, `framework/sessions`, `framework/views` y `logs`, escribibles por el usuario de la aplicación.
  - Los subdirectorios de expedientes los crea la aplicación con modo 0700.
  - Los temporales del acuse se crean en `storage/framework/cache/dompdf`.
- `bootstrap/cache` de la release debe ser escribible por el usuario de la aplicación para `artisan optimize`.

## Límites

- **Documentos:** solo PDF de hasta **5 MB** cada uno. Se valida la extensión, el MIME real y el contenido (`%PDF-` / `%%EOF`).
- **Por petición:** hasta 4 PDF por envío (≤ 20 MB más formulario). Cabe en los límites de referencia de 20 MB por archivo, 25 MB por petición, 256 MB de memoria y 120 s; no requiere excepción.

## Seguridad

- `APP_DEBUG=false`, HTTPS y `SESSION_SECURE_COOKIE=true`.
- `DocumentRoot` = `current/public`. `.env`, `storage`, `vendor` y `composer.lock` no son accesibles; probado: 404.
- Sin 777. El usuario de la aplicación no puede escribir en el código; solo en `shared/storage` y `bootstrap/cache`. SELinux no se desactiva.
- Funciona con `open_basedir` limitado a la carpeta de la aplicación y con `exec`, `shell_exec`, `system`, `passthru`, `popen`, `proc_open` y `pcntl_exec` deshabilitadas. Probado en laboratorio.
- El paquete no contiene credenciales, `APP_KEY`, `.env`, datos personales ni documentos de participantes.

## Visor PDF y manual

- **Visor documental:** PDF.js local (`public/build/assets/pdf.worker…`), en ventana modal y por ruta controlada con autorización. No depende de servicios externos.
- **Manual del participante:**
  - Ubicación: `public/documentos/Manual_ANFECA_2027_Final_Version.pdf` (14 páginas), idéntico al original, SHA-256 `827f73a5af7ab5b71ecfe998d5bd1da5e49740616fbb6015dfe10facc566593f`.
  - El botón existente **«Guía paso a paso»** de la pantalla de acceso lo abre en una pestaña nueva, sin sesión (`/guia` → PDF; 200, `application/pdf`, con soporte de rangos).
  - El procedimiento interno de despliegue **no** se publica.

## Acuse

- Se genera con dompdf, en PHP puro y sin programas externos.
- Probado con `open_basedir` y la caché de configuración de `artisan optimize`. En esa prueba se corrigió el directorio temporal para que quede dentro del almacenamiento de la aplicación.

## Verificaciones posteriores al despliegue

Como usuario de la aplicación, sobre `current`:

1. `php artisan about --only=environment`: debe mostrar `production` y Debug Mode `OFF`.
2. `php artisan db:show`: base `certificacion_anfeca`, usuario `anfeca_app`.
3. `php artisan anfeca:verificar-esquema --referencia=fisica`: «Sin diferencias». Acepta `certificado.cert_id_evaluacion` NULL, autorizado por H-INST-002. Solo lectura.
4. `php scripts/anfeca_produccion/verificar_instalacion.php <ruta de current> certificacion_anfeca`: catálogos, privilegios efectivos del rol, permisos y configuración. Solo lectura; termina en «instalación verificada».
5. Por HTTPS:
   - `/login` responde 200;
   - `/guia` lleva al manual (200, `application/pdf`);
   - `/.env` responde 404.
6. Envío real de recuperación de contraseña con una cuenta autorizada de prueba, y revisión del log del día.
