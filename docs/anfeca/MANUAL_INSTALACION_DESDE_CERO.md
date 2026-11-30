# Manual de instalación desde cero · ANFECA, módulo solicitante (etapa 1)

Instala ANFECA en un servidor donde nunca ha existido la aplicación, a partir de `ANFECA_SISTEMA_FINAL.tar.gz`.

**Alcance del paquete:**
- No depende de 8008, 8086, 8088, 8090 ni 8095.
- No requiere Composer, npm, Vite, Docker ni Internet en el servidor: `vendor/` y `public/build/` (Vue, Vite y PDF.js locales) vienen incluidos.
- No ejecuta SQL, migraciones, seeders, `GRANT` ni restauraciones.

Plataforma institucional: AlmaLinux 9, Apache (httpd), PHP-FPM 8.4.1+ o 8.5, PostgreSQL 18 y SELinux en modo enforcing. Los requisitos detallados están en `REQUISITOS_INFRAESTRUCTURA.md`.

## 0. Responsabilidades

| Quién | Qué |
|---|---|
| Administrador de PostgreSQL | Restaurar y validar `certificacion_anfeca` (38 tablas); crear el rol operativo; aplicar `sql/permisos_minimos_rol_operativo.sql` (`POSTGRESQL_PRIVILEGIOS.md`) |
| Administrador del servidor | Paquetes del SO, certificado TLS, booleanos de SELinux, puerto en el firewall, ejecutar `instalar_anfeca.sh` |
| Responsable institucional | Cuenta SMTP, decisión de publicación, pruebas funcionales con cuenta ficticia |

## 1. Base de datos (antes de instalar; por separado)

1. Restaure `certificacion_anfeca` con el procedimiento institucional. El paquete **no** restaura bases.
   - `referencia/anfeca_modelo_38_tablas_vigente.sql` es solo **referencia** de la estructura y no se ejecuta automáticamente. Su huella está en `.sha256`.
2. Cree el rol operativo, por ejemplo `anfeca_app`, con `LOGIN`, `NOSUPERUSER`, `NOCREATEDB` y `NOCREATEROLE`.
   - No puede ser `postgres` ni el propietario de las tablas.
3. Simule y aplique los privilegios mínimos:
   ```bash
   psql -X -d certificacion_anfeca -v rol=anfeca_app -v simular=1 -f instalacion_nueva/sql/permisos_minimos_rol_operativo.sql
   ```
   ```bash
   psql -X -d certificacion_anfeca -v rol=anfeca_app -f instalacion_nueva/sql/permisos_minimos_rol_operativo.sql
   ```
4. Si `pg_hba.conf` no admite al rol desde el servidor web, ajústelo (decisión del administrador de PostgreSQL).

Si la base no existe, no tiene 38 tablas, su firma no es `38|190|38|38|38|98` o faltan catálogos o privilegios, **la instalación se detiene** y no cambia nada fuera de su propio directorio.

## 2. Paquete e integridad

```bash
sha256sum -c SHA256SUMS_ANFECA_FINAL.txt
```
```bash
sudo mkdir -p /opt/anfeca_paquete && sudo tar -xzf ANFECA_SISTEMA_FINAL.tar.gz -C /opt/anfeca_paquete
```
```bash
cd /opt/anfeca_paquete/ANFECA_SISTEMA_FINAL && sha256sum --strict -c SHA256SUMS
```

## 3. Configuración de la instalación

```bash
sudo install -m 0600 instalacion_nueva/instalacion_anfeca.conf.ejemplo /root/anfeca_instalacion.conf
```

Edite el archivo `/root/anfeca_instalacion.conf`:
- Rutas (`APP_DIR`), puerto (`PUERTO`), dominio (`SERVIDOR_NOMBRE`, `APP_URL`), base (`DB_*`).
- Cuenta web (`apache`), directorios de Apache y FPM, certificado TLS y comandos de servicio.

Ningún valor requiere cambiar código.

Las contraseñas **no** se escriben en el CONF: van en archivos de una línea con modo 0600.

```bash
sudo install -m 0600 /dev/null /root/anfeca_bd.clave && sudo vi /root/anfeca_bd.clave
```

Para SMTP, opcional, use `/root/anfeca_smtp.clave` con `MAIL_PASSWORD_ARCHIVO`.

## 4. Verificación de requisitos (no cambia nada)

```bash
cd /opt/anfeca_paquete/ANFECA_SISTEMA_FINAL/instalacion_nueva && sudo bash instalar_anfeca.sh --verificar /root/anfeca_instalacion.conf
```

Comprueba:
- SO, Apache (`configtest`), que el VirtualHost no exista y que el puerto esté libre;
- PHP ≥ 8.4.1 y sus extensiones; PHP-FPM y que el pool no exista;
- la conexión a PostgreSQL con el rol operativo (38 tablas); y las huellas del paquete.

## 5. Instalación (escucha solo en 127.0.0.1)

```bash
sudo bash instalar_anfeca.sh --instalar /root/anfeca_instalacion.conf
```

| Paso | Acción del instalador | Detiene si |
|---|---|---|
| 1–6 | Requisitos (sección 4) | Falta algo |
| 7–8 | Crea `APP_DIR`, extrae `aplicacion/anfeca_aplicacion.tar.gz` y verifica `HUELLAS_APLICACION.txt` | `APP_DIR` existe y no está vacío; una huella no coincide |
| 9 | Permisos (ver tabla siguiente) | — |
| 10 | SELinux: `semanage fcontext` (`httpd_sys_content_t` y `httpd_sys_rw_content_t` en storage y bootstrap/cache) y `restorecon` | `httpd_can_network_connect_db` apagado y `SELINUX_PERMITIR_BD=0` |
| 11–13 | `.env` desde `env.produccion.ejemplo`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` **nueva**, `DB_*`, cookie segura con HTTPS | No se genera `APP_KEY` |
| 14 | `anfeca:verificar-esquema --referencia=fisica`: tablas, columnas, tipos, nulabilidad, PK, FK e índices | Cualquier diferencia |
| 15–16 | `verificar_instalacion.php` (ver la lista siguiente) | Algún BLOQUEA |
| 19, 21 | `config:cache`, `view:cache`; sesiones en `storage/framework/sessions` (sin tablas) | — |
| 18 | Pool PHP-FPM propio (`plantillas/php-fpm-pool.conf`): cuenta web, límites de carga 20M/25M, `open_basedir`, `display_errors=off` | `php-fpm -t` falla (se retira el pool) |
| 17 | VirtualHost propio (`plantillas/apache-vhost.conf`) en `LISTEN_VALIDACION:PUERTO`. `DocumentRoot` = `public`; niega todo lo de fuera, archivos ocultos, SQL, respaldos y scripts; `LimitRequestBody` 25 MB; TLS si se configuró | `configtest` falla (se retira el VirtualHost) |
| 20, 24–25 | HTTP local (ver la lista siguiente) | Algún código distinto del esperado |
| 26 | Respaldo inicial: aplicación, `.env`, VirtualHost y pool (0600, con SHA-256). No incluye datos de la base | — |

**Permisos que aplica el paso 9:**

| Elemento | Propietario | Modo |
|---|---|---|
| Código de la aplicación | `root:apache` | 0750 / 0640 (solo lectura para la cuenta web) |
| `storage` y `bootstrap/cache` | `apache` | 0770 / 0660 |
| Expedientes | `storage/app/private/anfeca/expedientes` | privado |

Nunca se usa 777.

**`verificar_instalacion.php` (pasos 15–16) comprueba:**
- Base esperada, PostgreSQL ≥ 18 y firma del modelo.
- El rol no es superusuario ni propietario de tablas.
- Catálogos: 5 áreas, tipos de personal 1–3, ANFECA/CACECA/CACSLA activos, institución, estudio profesional, entidades, alcaldías, colonias, convocatorias, tipos, artículos, documentos y estados.
- Privilegios efectivos completos y sin privilegios de más.

**Validación HTTP local (pasos 20, 24–25):**
- `/login` responde 200 y una ruta protegida sin sesión responde 302.
- `.env`, `.git`, `vendor`, `storage`, `composer.json`, `artisan`, el SQL y los `.bak` responden 403/404.
- Los recursos de Vite, Vue y PDF.js responden 200, con MIME y SHA-256 correctos.
- **Límites efectivos de PHP-FPM:** un envío de 20 MB llega a Laravel (419) y uno de 30 MB lo corta Apache (413).

Al terminar, la aplicación **sigue sin ser pública**. El registro queda en `RESPALDOS/instalacion_anfeca.manifiesto`.

## 6. Pruebas funcionales antes de publicar (paso 25)

Hágalas con una cuenta **ficticia**, por túnel SSH o desde el propio servidor (`curl`/navegador a `127.0.0.1:PUERTO`):

1. Registro y datos personales. Valide el código postal contra SEPOMEX; el mensaje de teléfono obligatorio aparece una sola vez.
2. Selección de certificación. Organismo sin preselección (ANFECA, CACECA o CACSLA). PAES visible e inhabilitado si no hay convocatoria aplicable.
3. Formación académica (todos los solicitantes). Documentos PDF de hasta 5 MB, con visor en ventana modal.
4. Compromiso con el texto fijo y la fecha **26/02/2027** en negritas.
5. Acuse y consulta de la solicitud enviada (solo lectura).
6. Cierre por inactividad: modal con cuenta regresiva de 15 s.
7. Recuperación de contraseña: mensaje genérico (sin enumeración) y enlace de un solo uso con caducidad.

Elimine después las cuentas ficticias con el procedimiento institucional de datos; el instalador no borra datos.

## 7. HTTPS, SMTP y publicación (paso 23)

- **HTTPS es condición para la apertura pública.**
  - Configure `TLS_CERTIFICADO` y `TLS_LLAVE` (requiere `mod_ssl`) y `APP_URL=https://…`; `SESSION_SECURE_COOKIE=true` queda activo.
  - Sin TLS solo debe usarse la validación local.
- **SMTP:**
  - Para el envío real: `MAIL_MAILER=anfeca-smtp` (587, STARTTLS, CRAM-MD5), host, usuario y `MAIL_PASSWORD_ARCHIVO`.
  - El envío real **no** está acreditado por estas pruebas (`SEGURIDAD_PENDIENTE_HTTPS_SMTP.md`).
- **Publicar**, cuando todo lo anterior esté validado:
  ```bash
  sudo bash instalar_anfeca.sh --publicar /root/anfeca_instalacion.conf
  ```
  Cambia el `Listen` del VirtualHost propio a `LISTEN_PUBLICO` y recarga Apache. Abra el puerto en firewalld:
  ```bash
  sudo firewall-cmd --permanent --add-port=8443/tcp
  ```
  ```bash
  sudo firewall-cmd --reload
  ```
  Si el puerto no es estándar con SELinux, el administrador lo autoriza:
  ```bash
  sudo semanage port -a -t http_port_t -p tcp 8443
  ```

## 8. Recuperación ante una instalación fallida (paso 27)

```bash
sudo bash desinstalar_anfeca.sh /root/anfeca_instalacion.conf
```
```bash
sudo bash desinstalar_anfeca.sh /root/anfeca_instalacion.conf --ejecutar
```

El primer comando solo simula. Con `--ejecutar`:
- retira **solo** el VirtualHost y el pool que creó el instalador (si su huella no cambió);
- **mueve** `APP_DIR` a `RESPALDOS/retirada_*`, sin borrarlo.

No toca la base, otros sitios, otros pools ni booleanos de SELinux. Después puede repetir la instalación.

## 9. Lo que el instalador nunca hace

- Ejecutar SQL, `GRANT`, migraciones, seeders o restauraciones.
- Sobrescribir VirtualHosts, pools, `APP_DIR` o `.env` existentes.
- Usar 777 o el usuario `postgres`.
- Deshabilitar SELinux.
- Publicar antes de validar.
- Usar Password Broker o tablas de tokens, sesiones o caché en PostgreSQL.
