# Validación institucional 8097 — comandos exactos (SOLO LECTURA salvo el respaldo, que escribe un directorio nuevo)

**Responsable de ejecución:** la responsable del desarrollo, en el servidor del ambiente 8097. **No se despliega nada, no se reinicia ningún servicio y no se toca el puerto 8097.** Reemplace `/var/www/ANFECA_8097` si la ruta difiere. Ejecute como el mismo usuario con el que opera la aplicación (o con `sudo -u apache`) para observar los permisos reales. Guarde las salidas **fuera** de la instalación y del repositorio (pueden contener rutas y conteos).

## 0. Preparación (copiar scripts de solo lectura; no forman parte del paquete)
```bash
# Desde un equipo con el repositorio/paquete de documentación: copiar scripts/operacion/ a un directorio temporal del servidor, p. ej.
mkdir -p /root/anfeca_qa && scp -r scripts/operacion root@servidor:/root/anfeca_qa/
export APP_DIR=/var/www/ANFECA_8097
export SALIDAS=/root/anfeca_qa/salidas_$(date +%Y%m%d_%H%M); mkdir -p "$SALIDAS"
```
Nota: los scripts leen `APP_DIR` y ejecutan `php artisan`; el comando `anfeca:etapas`/`anfeca:auditar-catalogos` **solo existe en el candidato 1.0.8**. En la instalación actual (1.0.7) esos comandos no existen: use la sección 1 y copie la salida; para las secciones que requieren artisan 1.0.8 ejecute los scripts sobre una **copia del candidato extraída aparte** apuntando a la base y al `.env` de solo lectura (ver 6).

## 1. Identificar la versión actualmente instalada
```bash
cd "$APP_DIR"
cat VERSION_CANDIDATO.json 2>/dev/null || echo "sin manifiesto (anterior a 1.0.8-rc1)"
sha256sum composer.json composer.lock package.json artisan routes/web.php config/anfeca_8088.php app/Services/Anfeca/Tramites.php \
  app/Services/Anfeca/GeneradorAcuse.php app/Services/Anfeca/PublicacionAcuse.php app/Services/Anfeca/PdfNativo.php | tee "$SALIDAS/huellas_instalado.txt"
php artisan --version
ls -ld "$APP_DIR" && stat -c '%y %n' "$APP_DIR"/{composer.lock,public/build/manifest.json,routes/web.php}
```
Compare `composer.lock` con el TAR 1.0.7 (`89a4ef26…888fc` es el TAR; el lock debe ser idéntico al `composer.lock` del TAR).

## 2. PHP CLI y PHP-FPM
```bash
php -v; php -m | sort | tr '\n' ' '; echo
php -r 'echo PHP_VERSION," ",PHP_SAPI,"\n"; echo function_exists("fsync")?"fsync ok":"SIN fsync","\n";'
systemctl status php-fpm-anfeca-8097 --no-pager | head -12
ps -eo user,pid,args | grep "[p]hp-fpm" | head
# versión del PHP-FPM del pool (ajuste el binario real):
/usr/sbin/php-fpm -v 2>/dev/null || ls /opt/remi/*/root/usr/sbin/php-fpm
# directivas del pool 8097 (solo lectura):
grep -R "anfeca-8097\|\[anfeca" /etc/php-fpm.d /etc/opt/remi 2>/dev/null | head
```
Registre PHP CLI y PHP-FPM por separado: pueden diferir (CLI 8.5.12 en el servidor frente a 8.3.37 objetivo del paquete).

## 3. PostgreSQL y base utilizada
```bash
psql --version
grep -E '^(DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME)=' "$APP_DIR/.env"          # NO imprima DB_PASSWORD
PGPASSWORD=... psql -h 127.0.0.1 -p 5432 -U anfeca_pruebas_app -d certificacion_anfeca_8097 -Atc "select version(); select current_database(); select count(*) from information_schema.tables where table_schema='public';"
PGPASSWORD=... psql -h 127.0.0.1 -p 5432 -U anfeca_pruebas_app -d certificacion_anfeca_8097 -Atc "select ceso_id_c_estado_solicitud, ceso_estado_solicitud from c_estado_solicitud order by 1;"
# testigo de commit (candidato 1.0.8):
cd "$APP_DIR" && php scripts/operacion/sonda_pg.php   # requiere el candidato; PostgreSQL >= 13
```
(La contraseña va en el entorno de la sesión o en `~/.pgpass`; no la copie a las salidas.)

## 4. Comparar OBS-01 a OBS-04
```bash
cd "$APP_DIR"
for f in $(awk '{print $2}' HUELLAS_CANDIDATO_PARA_COTEJO.txt); do [ -f "$f" ] && sha256sum "$f" || echo "AUSENTE  $f"; done | sort -k2 > "$SALIDAS/huellas_servidor.txt"
sort -k2 HUELLAS_CANDIDATO_PARA_COTEJO.txt > "$SALIDAS/huellas_candidato.txt"      # archivo incluido en el paquete de documentación
diff "$SALIDAS/huellas_candidato.txt" "$SALIDAS/huellas_servidor.txt" > "$SALIDAS/diferencias_obs.diff"; wc -l "$SALIDAS/diferencias_obs.diff"
# contenido de las diferencias relevantes (no sustituya archivos del servidor):
diff -u <(tar -xzOf certificacion_anfeca-1.0.8-rc1-qa.tar.gz resources/js/components/coordinacion/EvaluacionesTabla.vue) resources/js/components/coordinacion/EvaluacionesTabla.vue | head -200
```
OBS-01 (`SeguimientoRegistros.vue`, `coordinacion.css`), OBS-02 (`app.js`), OBS-04 (`EvaluacionesTabla.vue`): anote por archivo «igual / distinto / solo en servidor». Los archivos **solo en el servidor** son la evidencia auténtica pendiente de portar.

## 5. Comparar el manifiesto Vite y `app.js`
```bash
cd "$APP_DIR"
sha256sum public/build/manifest.json resources/js/app.js
python3 -c "import json;m=json.load(open('public/build/manifest.json'));print(json.dumps(m,indent=1))" > "$SALIDAS/manifest_servidor.json"
bash /root/anfeca_qa/operacion/verificar_recursos_vite.sh http://127.0.0.1:8097     # 200 por recurso; no cambia propietarios
ls -lZ public/build public/build/assets
grep -n "EvaluacionesTabla" resources/js/app.js
```
Compare con `docs/fase15_1/entrega` (`HUELLAS_CANDIDATO_PARA_COTEJO.txt`, inventario del paquete). Los compilados no tienen por qué coincidir (distinto build); lo relevante es que cada recurso del manifiesto exista y responda 200.

## 6. Auditar catálogos sin modificarlos
```bash
cd /ruta/a/copia_del_candidato_1.0.8     # copia aparte; usar el .env del 8097 en SOLO LECTURA (copiado a esta carpeta) o las variables DB_*
php artisan anfeca:auditar-catalogos --json > "$SALIDAS/catalogos_8097.json"
php artisan anfeca:auditar-catalogos | tee "$SALIDAS/catalogos_8097.txt" | head -80
```
El comando solo hace `SELECT` (no inserta, no actualiza, no hace DDL).

## 7. Identificar rutas persistentes
```bash
cd /ruta/a/copia_del_candidato_1.0.8
php artisan anfeca:etapas ubicaciones
APP_DIR="$APP_DIR" bash /root/anfeca_qa/operacion/diagnostico_institucional.sh > "$SALIDAS/diagnostico_8097.txt" 2>&1   # secciones 1-9 (solo lectura)
```

## 8. Permisos y SELinux
```bash
getenforce; sestatus | head
ls -ldZ "$APP_DIR"/storage "$APP_DIR"/storage/app/private "$APP_DIR"/public/build "$APP_DIR"/bootstrap/cache
ls -lZ "$APP_DIR"/storage/app/private/anfeca | head -30
find "$APP_DIR"/storage/app/private -maxdepth 3 \( -perm -o+r -o -perm -o+w \) -printf '%m %u:%g %p\n' | head -30   # archivos abiertos a «otros»
ps -o user= -C php-fpm | sort -u          # usuario real del pool (debe poder escribir en storage)
```

## 9. Respaldo coordinado (escribe SOLO un directorio nuevo; no detiene servicios salvo con --mantenimiento, que NO se recomienda en este ambiente sin autorización)
```bash
cd /ruta/a/copia_del_candidato_1.0.8
APP_DIR="$APP_DIR" bash scripts/operacion/respaldo_coordinado.sh /respaldos/anfeca_8097_$(date +%Y%m%d_%H%M) --incluir-env   # --incluir-env solo si el destino es seguro (copia el .env con 0600)
```
Verifique: `sha256sum -c RESPALDO.sha256` en el directorio del respaldo; `ls -l` (base.dump, almacen_privado.tar.gz, documentos.tar.gz, acuses.tar.gz si aplica, inventario.sha256).
**Prueba de restauración (en destino nuevo, nunca sobre 8097):** `bash scripts/operacion/restaurar_coordinado.sh <respaldo> <base_nueva_de_prueba> <directorio_nuevo> --confirmo-restaurar`.

## 10. Comparación antes y después de una eventual actualización AUTORIZADA
```bash
APP_DIR="$APP_DIR" bash scripts/operacion/snapshot_instalacion.sh /respaldos/snap_antes_$(date +%Y%m%d_%H%M)
# … actualización autorizada con el procedimiento institucional (NO se ejecuta en esta fase) …
APP_DIR="$APP_DIR" bash scripts/operacion/snapshot_instalacion.sh /respaldos/snap_despues_$(date +%Y%m%d_%H%M)
bash scripts/operacion/comparar_snapshots.sh /respaldos/snap_antes_… /respaldos/snap_despues_…   # lo persistente y los catálogos deben quedar idénticos
APP_DIR="$APP_DIR" bash scripts/operacion/validar_posterior.sh /respaldos/snap_antes_…/persistente.sha256
```

## Qué reportar
Salidas de cada sección (sin contraseñas), diferencias de la sección 4, y el resultado de `comparar_snapshots.sh`. Sin esas evidencias **no** puede declararse la validación institucional.
