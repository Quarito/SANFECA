# Requisitos de infraestructura · ANFECA, módulo solicitante (etapa 1)

| Componente | Requisito | Notas |
|---|---|---|
| Sistema operativo | AlmaLinux 9 (x86_64) | Probado en laboratorio con Ubuntu 26.04 y 25.10 (Apache y PHP-FPM reales). **AlmaLinux 9 no se probó**: sus repositorios no fueron accesibles desde el laboratorio |
| Servidor web | Apache httpd 2.4 con `mod_proxy_fcgi`, `mod_rewrite`, `mod_headers`, `mod_setenvif` y `mod_ssl` (HTTPS) | VirtualHost propio y `DocumentRoot` = `APP_DIR/public` |
| PHP | 8.4.1 o superior, o 8.5 (CLI y FPM de la **misma** versión) | `vendor/` exige `PHP_VERSION_ID >= 80401`. Probado con 8.4 y 8.5 |
| PHP-FPM | Pool propio con la cuenta web (`apache`) | Socket `/run/php-fpm/anfeca.sock` |
| PostgreSQL | 18 (probado con 18.6) | Base `certificacion_anfeca`, 38 tablas; rol operativo de mínimo privilegio |
| SELinux | Enforcing | Contextos `httpd_sys_content_t` y `httpd_sys_rw_content_t`; `httpd_can_network_connect_db=on`; `http_port_t` para un puerto no estándar. **No se probó** en el laboratorio |
| Herramientas | `tar`, `sha256sum`, `curl`, `python3`, `sudo`, `policycoreutils-python-utils` (`semanage`) | No se requieren Composer, npm, Node, Vite ni Docker |
| Red | Solo PostgreSQL, SMTP institucional (587/STARTTLS) y clientes HTTPS | Sin dependencias de Internet: fuentes, Vue, PDF.js y catálogos son locales |
| Disco | ~250 MB para la aplicación, más los expedientes PDF (≤ 5 MB por archivo) y respaldos | Los expedientes se guardan en `storage/app/private/anfeca/expedientes` (privado) |
| Hora | NTP activo | Las fechas institucionales se calculan en `America/Mexico_City` |

## Extensiones de PHP obligatorias

Según `composer check-platform-reqs --no-dev` y el uso de la aplicación:

`pdo_pgsql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `dom`, `ctype`, `fileinfo` (MIME real de los PDF), `curl`, `intl` (normalización NFC), `session`, `json`, `gd`, `zip`, `iconv`, `simplexml`, `xmlreader`, `xmlwriter`, `zlib`, `filter`, `pcre`, `hash`, `libxml`.

Paquetes en AlmaLinux 9 (PHP 8.4 desde AppStream o Remi, según la política institucional):

```bash
sudo dnf install httpd mod_ssl php php-fpm php-cli php-pgsql php-pdo php-mbstring php-xml php-intl php-gd php-zip php-process php-opcache policycoreutils-python-utils
```

## Directivas efectivas de carga

Las fija el pool propio, no el `php.ini` global, y el instalador las verifica por HTTP:

| Directiva | Valor | Motivo |
|---|---|---|
| `upload_max_filesize` | 20M | La aplicación limita cada PDF a 5 MB; margen para validación propia con mensaje claro |
| `post_max_size` | 25M | Varios archivos en un envío |
| `max_file_uploads` | 10 | — |
| `memory_limit` | 512M | — |
| `max_execution_time` | 60 | — |
| Apache `LimitRequestBody` | 26214400 (25 MB) | Coherente con `post_max_size` |

## Seguridad de producción

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` única generada en el servidor.
- HTTPS con TLS 1.2 o 1.3 y cookies `Secure`, `HttpOnly` y `SameSite=Lax`.
- Solo `public/` es servible. `.env`, `.git`, `vendor`, `storage`, SQL, respaldos, scripts y configuración responden 403/404.
- La cuenta web solo puede escribir en `storage/` y `bootstrap/cache/`. Sin 777.
- El rol de PostgreSQL no es `postgres`, ni superusuario, ni propietario.
- Sin Password Broker y sin tablas de tokens, sesiones o caché. La recuperación usa enlaces firmados de un solo uso.
