# ANFECA · Sistema final del módulo solicitante (ANFECA_SISTEMA_FINAL.tar.gz)

Este es el paquete **único de la aplicación**. Incluye OBS-001 a OBS-033, H-013 a H-027, H-020.1 y la integración SMTP institucional.

**La base de datos se administra por separado.** Este paquete **no ejecuta SQL**, migraciones, restauraciones ni cargas de datos. Tampoco usa Docker, Composer ni npm en el servidor, ni requiere Internet. No incluye `.env`, `APP_KEY`, credenciales ni datos personales.

| Carpeta | Contenido |
|---|---|
| `aplicacion/anfeca_aplicacion.tar.gz` | Árbol listo para servir: código, `vendor/` de producción y `public/build` (Vite, Vue y PDF.js; manifiesto portable sin fuentes remotas) |
| `aplicacion/HUELLAS_APLICACION.txt` | SHA-256 de cada archivo de la aplicación, sin contar `vendor/` |
| `actualizacion/8095/` | Actualización de `/var/www/ANFECA_PRUEBAS`. Parte de H-020.1 (`f44eca0`), con las preimágenes reales de 8095 (SMTP local y `manifest.json` `7c2c20ec…`) |
| `actualizacion/8090/` | Actualización de `/var/www/ANFECA_8090` desde `923ad5d`: `aplicar_parche.sh` y `revertir_parche.sh` |
| `instalacion_nueva/` | Diagnóstico, instalación nueva, verificación, reversión y plantillas de Apache y PHP-FPM, parametrizables |
| `referencia/` | `anfeca_modelo_38_tablas_vigente.sql` (solo estructura, de 8095) y su SHA-256. Firma `38\|190\|38\|38\|38\|98` |
| `docs/` | Manual de usuario (DOCX, PDF y matriz), manual técnico, matriz de observaciones, resultados, dictamen, seguridad pendiente y evidencias |

## 1. Verificar la integridad (antes de cualquier modalidad)

**Bash (Linux):**
```bash
sha256sum -c SHA256SUMS_ANFECA_FINAL.txt
tar -xzf ANFECA_SISTEMA_FINAL.tar.gz && cd ANFECA_SISTEMA_FINAL && sha256sum -c --quiet SHA256SUMS && echo "Paquete íntegro"
```

**PowerShell (Windows):** compare el resultado con la huella de `SHA256SUMS_ANFECA_FINAL.txt`.
```powershell
(Get-FileHash .\ANFECA_SISTEMA_FINAL.tar.gz -Algorithm SHA256).Hash.ToLower()
```

Use los nombres de archivo exactos: sin «- copia», sin «(1)» y sin extensiones duplicadas.

## 2. Actualización de 8095 (`/var/www/ANFECA_PRUEBAS`, PHP 8.5.12, PostgreSQL 18.6)

Se usa el actualizador ya aprobado (`actualizar_anfeca_pruebas.py`):
- no crea directorios;
- verifica la preimagen de cada archivo, `composer.lock` y `vendor/`;
- respalda y sella antes de escribir;
- sustituye de forma atómica, conserva dueño, grupo y SELinux, y activa `manifest.json` al final.

Archivos que **conserva**: `.env`, `APP_KEY`, `EnlaceRecuperacion.php` y `config/mail.php` (idénticos a la versión integrada), y la **excepción local de `Convocatorias.php`**, que no se toca. `AppServiceProvider.php` se actualiza desde su versión real de 8095: conserva el transporte `anfeca-smtp` y agrega el registro *scoped* de convocatorias.

Pasos:

1. **Confirme el manifiesto instalado.** Debe ser `7c2c20ec9e0283636d2e6db93f59ab2387668bfacfa576259a8b518ecd08bf67`. Si es otro, **no continúe**: regenere la transferencia en la estación con `python3 -B estacion/preparar_anfeca_pruebas.py estacion institucional sha256:<huella real> <salida>`.
   ```bash
   sha256sum /var/www/ANFECA_PRUEBAS/public/build/manifest.json
   ```
2. **Copie la transferencia.** Copie a `/root/ANFECA` (0700, ya existente) el contenido de `actualizacion/8095/transferencia/`, junto con `actualizacion/8095/verificar_compatibilidad_8095.php` y `actualizacion/8095/verificar_recursos.py`.
3. **Compruebe la compatibilidad (solo lectura).** El primer comando debe terminar en «RESULTADO: compatible» (38 tablas, organismo, privilegios y caché); el segundo, en «verificados».
   ```bash
   sudo -u apache /usr/bin/php /root/ANFECA/verificar_compatibilidad_8095.php /var/www/ANFECA_PRUEBAS
   sudo -u apache /usr/bin/php /root/ANFECA/verificar_catalogo_y_rol.php /var/www/ANFECA_PRUEBAS
   ```
   Si `apache` no puede leer `/root/ANFECA`, ejecute los dos verificadores desde una copia legible: `install -m 0644 /root/ANFECA/verificar_*.php /tmp/` y luego `sudo -u apache /usr/bin/php /tmp/verificar_….php /var/www/ANFECA_PRUEBAS`.
4. **Simule y aplique.** La huella va en `actualizacion/8095/huellas_transferencia.txt`, línea «SHA-256 del manifiesto».
   ```bash
   H=<huella>
   sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py simular --origen /root/ANFECA --respaldos /root/ANFECA --sha256 $H
   sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py aplicar --origen /root/ANFECA --respaldos /root/ANFECA --sha256 $H
   cd /var/www/ANFECA_PRUEBAS && sudo -u apache /usr/bin/php artisan view:clear && sudo systemctl reload php-fpm-anfeca-pruebas
   ```
5. **Verifique después de aplicar.**
   ```bash
   python3 -B /root/ANFECA/verificar_recursos.py /var/www/ANFECA_PRUEBAS/public http://127.0.0.1:8095
   curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8095/login
   sudo -u apache /usr/bin/php /root/ANFECA/verificar_catalogo_y_rol.php /var/www/ANFECA_PRUEBAS
   ```
6. **Revertir, si hace falta.** Use el nombre del respaldo y su SHA-256, que imprime «aplicar».
   ```bash
   sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py revertir --respaldos /root/ANFECA --archivo ANFECA_PRUEBAS-<fecha>.tar.gz --sha256 <huella del respaldo>
   cd /var/www/ANFECA_PRUEBAS && sudo -u apache /usr/bin/php artisan view:clear && sudo systemctl reload php-fpm-anfeca-pruebas
   ```

**Excepción temporal de convocatoria.** Su límite es el 30/11/2026 a las 09:00, hora de Ciudad de México. Al vencer, el administrador la retira restaurando la versión de producción: `actualizacion/8090/referencia/app/Services/Anfeca/Convocatorias.php`, idéntica a la del commit final, que calcula la fecha con `now()`. Hágalo con respaldo previo del archivo local, luego `artisan view:clear` y recarga de PHP-FPM. El paquete no lo hace automáticamente.

## 3. Actualización de 8090 (`/var/www/ANFECA_8090`, PHP 8.4.27)

```bash
cd actualizacion/8090
sudo bash aplicar_parche.sh              # simulación: huellas, sintaxis con el PHP del servidor, catálogo y privilegios
sudo bash aplicar_parche.sh --ejecutar   # respaldo, aplicación, permisos 0644/0755, SELinux, cachés, PHP-FPM y verificación
```

Conserva la fecha simulada local de `Convocatorias.php` y la corrección local de `HistoricoCertificados.php`. Ante cualquier falla de verificación revierte solo. Para revertir a mano:
```bash
sudo RESPALDO="$(cat /var/backups/anfeca8090/ultimo_parche_h013_h019.txt)" bash "$(cat /var/backups/anfeca8090/ultimo_parche_h013_h019.txt)/revertir_parche.sh" --ejecutar
```

Variables opcionales: `APP`, `USUARIO_WEB` (apache), `PHP_BIN`, `FPM_SERVICIO` (php-fpm-anfeca8090), `PUERTO_WEB` (8090) y `RESPALDOS`.

## 4. Instalación nueva de producción (aplicación)

La **base de datos** la crea y carga el administrador con el modelo de 38 tablas y el paquete de datos institucional, que se maneja por separado. Una vez lista:

1. **Extraiga la aplicación.**
   ```bash
   sudo mkdir -p /var/www/ANFECA && sudo tar -xzf aplicacion/anfeca_aplicacion.tar.gz -C /var/www/ANFECA
   ```
2. **Configure el entorno.** Cree `/var/www/ANFECA/.env` a partir de `instalacion_nueva/env.instalacion.ejemplo`, con:
   - `APP_URL` (https), `DB_*` (rol operativo, no propietario) y `MAIL_*` (`MAIL_MAILER=anfeca-smtp` solo con TLS confirmado);
   - `SESSION_SECURE_COOKIE=true`.
3. **Genere la llave y las cachés.** `key:generate` solo se ejecuta en una instalación nueva.
   ```bash
   cd /var/www/ANFECA && sudo -u apache /usr/bin/php artisan key:generate --force
   sudo -u apache /usr/bin/php artisan config:cache && sudo -u apache /usr/bin/php artisan view:cache
   ```
4. **Asigne permisos.** Código 0644 y directorios 0755, dueño `root:apache`. Escritura solo en `storage/` y `bootstrap/cache`, sin 777. Después, contexto SELinux:
   ```bash
   sudo restorecon -R /var/www/ANFECA
   ```
5. **Configure los servicios.** Apache y PHP-FPM exclusivos con `instalacion_nueva/plantillas/` (`vhost.conf`, `php-fpm.conf`, `php-fpm.service`, `anfeca.ini` con `upload_max_filesize = 20M`).
6. **Verifique.**
   ```bash
   sudo -u apache /usr/bin/php artisan anfeca:verificar-esquema --referencia=fisica   # 38/38, sin diferencias
   sudo -u apache /usr/bin/php instalacion_nueva/verificar_catalogo_y_rol.php /var/www/ANFECA
   python3 -B instalacion_nueva/verificar_recursos.py /var/www/ANFECA/public https://<dominio>
   ```

`instalacion_nueva/03_instalar_nuevo.sh` sigue disponible para un ambiente donde el administrador decida instalar base y aplicación juntas. Exige la referencia de datos exportada (`02_exportar_referencia.sh`) y la firma `38|190|38|38|38|98`. No se ejecuta como parte de una actualización.

## 5. Privilegios mínimos del rol operativo (ningún GRANT se ejecuta automáticamente)

**SQL**, referencia para el administrador:
```sql
-- Lectura de catálogos, escritura solo en tablas del trámite (ver instalacion_nueva/03_instalar_nuevo.sh, paso 3)
GRANT INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion) ON public.estudio_profesional TO <rol>;
GRANT USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq TO <rol>;
-- H-023: SELECT en organismo_accede_certificacion y UPDATE en persona (incluye pers_id_organismo_accede_certificacion)
```
