# Actualización a certificacion_anfeca-1.0.6-rc2 y reversión

**Para validación independiente antes de tocar 8097. Este procedimiento no se ejecutó en 8097 ni en producción.** Sin migraciones, SQL, seeders, cambios de PostgreSQL, `npm install` ni descargas. `APP` = raíz instalada (candidato 1.0.6 de 8097), `PKG` = carpeta extraída.

## 1. Verificar el paquete
```bash
sha256sum -c certificacion_anfeca-1.0.6-rc2.tar.gz.sha256
mkdir -p PKG && tar -xzf certificacion_anfeca-1.0.6-rc2.tar.gz -C PKG
cd PKG/certificacion_anfeca-1.0.6-rc2 && sha256sum -c SHA256SUMS_INTERNO.txt | grep -v ': OK$'   # sin salida = íntegro
```
## 2. Comprobar que la instalación coincide con la base R04 (OBLIGATORIO)
```bash
cd APP && sha256sum -c PKG/certificacion_anfeca-1.0.6-rc2/HUELLAS_BASE_ARCHIVOS_AFECTADOS.sha256
```
Las líneas deben decir `OK` (archivos que rc2 modifica o retira, con su contenido de la base). Si alguna falla, **detenerse**: la instalación difiere de la base y no se asumen equivalencias. Opcional, completo: `sha256sum -c PKG/.../documentacion/HUELLAS_BASE_106.sha256` (232 archivos; fallarán solo los modificados por rc2).
## 3. Respaldo del código (no de datos)
```bash
RESP=$(dirname APP)/respaldos_rc2/$(date +%Y%m%d_%H%M%S) && mkdir -p $RESP
cd APP && tar -czf $RESP/codigo_previo.tar.gz --files-from=<(cut -c67- PKG/certificacion_anfeca-1.0.6-rc2/HUELLAS_BASE_ARCHIVOS_AFECTADOS.sha256) public/build
cp -p .env $RESP/env.copia     # el paquete no contiene .env; NO se modifica
```
Respaldar PostgreSQL con el procedimiento institucional (rc2 no lo modifica).
## 4. Aplicar
```bash
cd PKG/certificacion_anfeca-1.0.6-rc2/aplicacion
cp -p --parents $(cat ../MANIFIESTO_ARCHIVOS_NUEVOS_Y_MODIFICADOS.txt) APP/
( cd APP && rm -f $(cat PKG/certificacion_anfeca-1.0.6-rc2/MANIFIESTO_ARCHIVOS_RETIRADOS.txt) )   # solo respaldos *.antes_* y copias sin referencias
mv APP/public/build APP/public/build.previo_$(date +%Y%m%d_%H%M%S) && cp -a public/build APP/public/build
```
Conservar propietario/permisos/SELinux como en actualizaciones previas; **no** tocar `.env`, `storage/` ni `vendor/`. Dependencias PHP: mecanismo institucional vigente (`composer.lock` sin cambios).
## 5. Cachés
```bash
cd APP && php artisan view:clear && php artisan config:clear
```
## 6. Comprobaciones
```bash
cd APP && sha256sum -c PKG/certificacion_anfeca-1.0.6-rc2/documentacion/HUELLAS_RC2_ARCHIVOS_AFECTADOS.sha256
for f in $(grep '\.php$' PKG/certificacion_anfeca-1.0.6-rc2/MANIFIESTO_ARCHIVOS_NUEVOS_Y_MODIFICADOS.txt); do php -l $f | grep -v '^No syntax'; done
python3 -c "import json,os;m=json.load(open('public/build/manifest.json'));print([v['file'] for v in m.values() if not os.path.exists('public/build/'+v['file'])] or 'recursos OK')"
```
Con cuentas de prueba: expediente de una solicitud enviada (lápiz de cada ficha, clave de institución, buscador de títulos, ventanas centradas), alta de coordinador por clave, Formación académica del solicitante (cédulas en una fila) y descarga del acuse.
## 7. Reversión
```bash
cd APP && tar -xzf $RESP/codigo_previo.tar.gz          # restaura archivos modificados/retirados y public/build previos
rm -rf public/build && mv public/build.previo_* public/build   # si se movió el build previo
php artisan view:clear
```
La reversión no afecta datos: rc2 no escribe estructuras ni migra información; las correcciones ya hechas por los administradores permanecen en PostgreSQL y las versiones de acuse generadas permanecen en su almacenamiento.
