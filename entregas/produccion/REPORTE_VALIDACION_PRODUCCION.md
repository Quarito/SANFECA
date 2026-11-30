# Reporte de validación · ANFECA-2027-1.0.0.tar.gz (producción)

| Dato | Valor |
|---|---|
| Paquete | `ANFECA-2027-1.0.0.tar.gz` |
| SHA-256 | `1f7272348ad119bff55fe69716e980cccc74e10fe99b64123281d186bb65beac` |
| Tamaño exacto | 2 810 525 bytes (273 archivos, 342 entradas) |
| Commit empaquetado | `f056f1a93be57eaaf0a14b601d761dbe41bccdf4` (rama `claude/festive-mccarthy-8f9oa3`) |
| Manual del participante | `public/documentos/Manual_ANFECA_2027_Final_Version.pdf`, SHA-256 `827f73a5af7ab5b71ecfe998d5bd1da5e49740616fbb6015dfe10facc566593f`, **idéntico** al original adjunto |

Todas las pruebas se hicieron sobre **este mismo archivo** (verificado con `sha256sum -c` y `gzip -t` antes de desplegar), en laboratorio y con datos ficticios.
- **Base de laboratorio:** copia `anfeca_cifca_lab` con el estado autorizado: `documento` con 6 filas, sin académicos, y `cert_id_evaluacion` NULL. **No** se usó la base institucional.
- **Servidor:** Apache 2.4 y PHP-FPM 8.5 con las restricciones del procedimiento de referencia: `open_basedir` limitado a la aplicación; `exec`, `shell_exec`, `system`, `passthru`, `popen`, `proc_open` y `pcntl_exec` deshabilitadas; 20 MB por archivo y 25 MB por petición; 256 MB de memoria; 120 s.
- **Despliegue simulado:** fases del procedimiento con `releases/`, `shared/.env`, `shared/storage` y `current/`:
  - `composer install --no-dev` con el `composer.lock` del paquete;
  - `MIGRAR=0`;
  - `artisan optimize` como usuario de la aplicación, con el código de solo lectura para ese usuario.

No se conectó a ningún servidor institucional, ni se usaron 8090, 8095 u 8096.

## Correcciones de esta entrega (respecto del commit estable `35591ad`)

| Id | Cambio | Archivos |
|---|---|---|
| Manual | Manual definitivo incorporado tal cual. El botón **existente** «Guía paso a paso» lo abre en una pestaña nueva (`target="_blank"`), sin cambiar el diseño | `public/documentos/…pdf`, `resources/views/auth/login.blade.php`, `routes/web.php` (`/guia` → PDF) |
| PostgreSQL | `'sslrootcert' => env('DB_SSLROOTCERT')` junto a `sslmode` | `config/database.php` |
| `.env.example` | Plantilla de producción completa sin secretos | `.env.example` |
| H-INST-001 | Los 4 documentos académicos se retiran del mapa del catálogo `documento`: viven en `pees_url_titulo` y `pees_url_cedula`. El verificador y `anfeca:catalogos` ya no los exigen ni los insertan | `config/anfeca_8088.php` |
| H-INST-002 | `certificado.cert_id_evaluacion` NULL autorizado; el verificador acepta ambas nulabilidades solo en esa columna. No se ejecuta `ALTER TABLE` | `config/anfeca_8088.php` |
| Acuse con `open_basedir` | **Error real encontrado en la prueba CIFCA.** dompdf usaba `/tmp` (fijado por la caché de configuración del CLI) y fallaba con `open_basedir`. Ahora usa `storage/framework/cache/dompdf` | `app/Http/Controllers/AcuseRecepcionController.php` |
| Verificador | **Error real encontrado:** bloqueaba por `public/storage`, que el despliegue institucional crea. Ahora lo admite solo como enlace al disco público y sin expedientes | `scripts/anfeca_entrega/verificar_instalacion.php` (en el paquete: `scripts/anfeca_produccion/`) |
| Paquete | Constructor de producción con el proyecto en la raíz, sin vendor ni storage | `scripts/anfeca_entrega/crear_produccion_cifca.sh` |

Por esos dos errores, el paquete se regeneró **una vez** (antes: `d02926da…`, descartado) y se volvió a validar completo. **El TAR validado no se regeneró después.**

## Pruebas prioritarias

| # | Prueba | Resultado | Evidencia |
|---|---|---|---|
| 1 | Pantalla inicial: `/` 302 → `/login`; `/login` 200 | Aprobada | `03_http_focalizado.txt` |
| 2 | Botón «Guía paso a paso»: único (no se creó otro), `target="_blank"`, abre pestaña nueva; el formulario de acceso conserva lo capturado. Probado en Chromium con resoluciones de computadora, tableta y teléfono | Aprobada | `04_boton_guia_navegador.txt`, `capturas/` |
| 3 | Apertura y descarga del PDF: `/guia` → PDF; 200 `application/pdf`, 1 263 683 bytes; rangos (206), sin sesión ni servicios externos | Aprobada | `03_http_focalizado.txt` |
| 4 | Integridad del PDF: SHA-256 igual en el original, el TAR y la respuesta HTTP; 14 páginas; 47 destinos internos (índice) | Aprobada | `03`, `09` |
| 5 | Recursos compilados: `manifest.json`, JS, CSS y PDF.js con su worker (6 verificados: 200, MIME y SHA-256), imágenes institucionales y CSS | Aprobada | `10_recursos_vite.txt`, `03` |
| 6 | Catálogo `documento`: 6 filas, ninguna académica, antes y después de las suites; ninguna inserción | Aprobada | `07_h_inst_almacenamiento.txt` |
| 7 | Documentos académicos: 194 de 194 registros con `pees_url_titulo` y `pees_url_cedula` en el almacenamiento privado; 0 en `solicitud_documento` | Aprobada | `07` |
| 8 | Nulabilidad de `cert_id_evaluacion`: base con NULL → `verificar-esquema` «Sin diferencias» (38/190/38/98/38) | Aprobada | `05_configuracion_verificadores.txt` |
| 9 | Almacenamiento privado persistente: release nueva y reversión con documentos idénticos (SHA-256) en la misma sesión y en una nueva; sin sesión, 302; otra cuenta no los obtiene; 0 archivos en el disco público; el usuario web no escribe en el código | Aprobada (11/11) | `08_releases.txt`, `07`, `05` |
| 10 | Configuración de Laravel: `production`, Debug `OFF`, `sslmode` y `sslrootcert` desde `.env`, sesiones en archivos cifradas, disco privado; `optimize` (config, eventos, rutas y vistas) | Aprobada | `02`, `05` |
| 11 | Ausencia de credenciales: 0 `APP_KEY`, llaves o contraseñas; `.env.example` sin valores secretos | Aprobada | `09_inspeccion_tar.txt` |
| 12 | Ausencia de datos personales: 0 CURP, 0 correos personales, 0 documentos de participantes | Aprobada | `09` |
| 13 | Estructura del TAR: `gzip -t`; todo bajo `./`; sin `..`, rutas absolutas ni enlaces; presentes `artisan`, `composer.json`, `composer.lock`, `public/build/manifest.json`, `.env.example` y el manual; ausentes `vendor`, `node_modules`, `.git`, `.env`, `storage`, pruebas, migraciones, seeders y laboratorio; sin TAR interno | Aprobada | `09` |
| 14 | Conservación de correcciones anteriores (pruebas focalizadas sobre la release desplegada): AUD-003/010 9/9; H-023 a H-027 27/27 (organismo, áreas, PAES, compromiso, PDF de 5 MB); H-020 11/11 (envío, consulta, acuse); navegador 44/44 (visor PDF.js, sesiones, pantallas) | Aprobada (91/91) | `06_suites_resumen.txt`, `suites/` |
| 15 | Compatibilidad con la estructura de despliegue: fases simuladas completas, `artisan optimize` con caché de rutas, `open_basedir` y funciones deshabilitadas; verificador «instalación verificada» | Aprobada | `02`, `05`, `08` |

Evidencias: `docs/anfeca/evidencias_produccion/`.

## No probado o pendiente (no se declara aprobado)

- **Despliegue en el servidor institucional.** No se usaron `despliega-app` ni `revierte-app` reales: se reprodujeron sus fases.
  - `composer install` se ejecutó con el `composer.lock` del paquete; en el laboratorio las dependencias se obtuvieron por git (sin acceso de descarga directa) y la comprobación de plataforma se hizo en tiempo de ejecución con PHP 8.5.
  - **El servidor debe tener PHP ≥ 8.4.1** (lo exige `composer.lock`; el procedimiento de referencia menciona 8.3). Por indicación del área usuaria no se cambian versiones.
- **PostgreSQL con `verify-full` y certificado raíz:** solo se comprobó que `config/database.php` los lee del `.env`. El laboratorio usó `prefer`.
- **Envío real por `postal.fca.unam.mx`:** no probado. La recuperación (10/10) se validó con el transporte de prueba en la entrega anterior; el flujo no cambió. Diferencia documentada: `anfeca-smtp` (CRAM-MD5) frente a `smtp` del procedimiento.
- **HTTPS, DNS y certificado:** a cargo del personal responsable; el laboratorio usó HTTP local.
- **SELinux:** no disponible en el laboratorio.
- **Visor nativo de PDF del navegador** (índice y botón de descarga): Chromium sin interfaz no lo muestra. Se verificaron la apertura en una pestaña nueva, la respuesta 200 `application/pdf`, el contenido íntegro, los 47 destinos internos y el soporte de rangos.
- **Manual con un nombre visible.** Las capturas tienen CURP, RFC, correo, teléfonos y calle ocultos con barras, pero muestran un nombre de ejemplo («Adriana García Vargas») y un número de afiliación institucional. No se puede determinar si el nombre es real. El manual no se modificó, por instrucción; se recomienda confirmarlo antes de la publicación.
- **AUD-010:** sigue como limitación pendiente (el refrendo solicitado no se persiste en `refrendo_certificado`).
- **Permisos de los PDF en el laboratorio:** quedaron 0666 porque el PHP-FPM del contenedor tenía umask 0000. Los directorios que crea la aplicación son 0700, así que no son accesibles para otros usuarios. En el servidor institucional, PHP-FPM con umask 0022 o 0027 los dejará en 0644 o 0640.
