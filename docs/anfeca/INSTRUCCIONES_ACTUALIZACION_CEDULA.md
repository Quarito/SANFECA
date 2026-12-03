# Instrucciones de actualización y reversión · cédula profesional

Alcance: **5 archivos de aplicación + `public/build/`**. No hay migraciones, SQL, `.env`, cambios de PostgreSQL ni de dependencias. Variables: `APP=` raíz de la aplicación instalada, `PKG=` carpeta donde se extrajo el paquete. **No ejecutar** `migrate:fresh`, `db:wipe`, seeders, reinicio de PostgreSQL ni borrado de `storage/`.

## 1. Verificar el paquete
```bash
sha256sum -c certificacion_anfeca-1.0.4.1.tar.gz.sha256
mkdir -p PKG && tar -xzf certificacion_anfeca-1.0.4.1.tar.gz -C PKG && cd PKG/certificacion_anfeca-1.0.4.1
sha256sum -c SHA256SUMS_INTERNO.txt
```
## 2. Identificar la instalación y comprobar la base (OBLIGATORIO)
```bash
cd APP && sha256sum -c PKG/certificacion_anfeca-1.0.4.1/HUELLAS_BASE_77bd071.sha256
```
Las 5 líneas deben decir `OK`. Si alguna dice `FAILED`, **detenerse**: la instalación no coincide con la base (77bd071) y no se asume equivalencia; enviar el resultado para revisar las diferencias.
## 3. Respaldo previo (código, no datos)
```bash
RESP=$(dirname APP)/respaldos_cedula/$(date +%Y%m%d_%H%M%S) && mkdir -p $RESP
cd APP && tar -czf $RESP/codigo_previo.tar.gz --files-from=PKG/certificacion_anfeca-1.0.4.1/MANIFIESTO_ARCHIVOS_MODIFICADOS.txt public/build
cp -p .env $RESP/env.copia   # se conserva; el paquete no contiene .env
```
Respaldar la base de datos con el procedimiento institucional habitual (no lo modifica este paquete).
## 4. Aplicar (solo los archivos listados; conserva permisos y propietario)
```bash
cd PKG/certificacion_anfeca-1.0.4.1/aplicacion
cp -p --parents $(cat ../MANIFIESTO_ARCHIVOS_MODIFICADOS.txt) APP/        # solo los 5 archivos, con sus rutas relativas
mv APP/public/build APP/public/build.previo_$(date +%Y%m%d_%H%M%S)        # se conserva el build anterior (también respaldado en el paso 3)
cp -a public/build APP/public/build
```
No se requiere `rsync`. Después, sobre `APP`, ajustar propietario/contexto SELinux como en actualizaciones anteriores, **sin** tocar `.env`, `storage/` ni `vendor/`.
## 5. Cachés (solo las de vistas/configuración, sin borrar datos)
```bash
cd APP && php artisan view:clear && php artisan config:clear
```
Si la instalación usa cachés de configuración/rutas, regenerarlas con el procedimiento vigente.
## 6. Comprobaciones posteriores
```bash
cd APP && sha256sum -c PKG/certificacion_anfeca-1.0.4.1/HUELLAS_NUEVAS.sha256
php -l app/Services/Anfeca/FormacionPdm.php && php -l app/Http/Controllers/FormacionAcademicaController.php && php -l app/Services/Formacion/RequisitosFormacion.php
python3 -c "import json;m=json.load(open('public/build/manifest.json'));import os;print([v['file'] for v in m.values() if not os.path.exists('public/build/'+v['file'])] or 'recursos OK')"
```
Con una cuenta de prueba (no real): abrir *Formación académica*, comprobar los campos «Número de cédula profesional *» en cada zona, guardar, recargar y verificar que el valor persiste; con una formación ya autorizada comprobar que se muestra en modo consulta o «No registrado».
## 7. Reversión
```bash
cd APP && tar -xzf $RESP/codigo_previo.tar.gz     # restaura los 5 archivos y public/build previos (si hace falta, volver a mover `public/build.previo_*` a `public/build`)
php artisan view:clear
```
La reversión no afecta datos: los números ya guardados en `persona_estudio_profesional.pees_cedula` permanecen en PostgreSQL y el código anterior los ignora.
