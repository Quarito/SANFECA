# Actualización a certificacion_anfeca-1.0.6-rc3 y reversión

**Procedimiento para validación independiente. No se ejecutó en 8097 ni en producción.** Parte directamente del candidato 1.0.6 instalado en 8097 (no requiere RC2). Sin migraciones, SQL, seeders, cambios de PostgreSQL, `npm install` ni descargas. Mantener el puerto 8097. Ejecutar como el usuario administrador de la aplicación con `sudo` solo donde se indica.

Variables (ajustar a las rutas reales; **no usar comodines**):
```bash
APP=/ruta/exacta/de/la/aplicacion          # raíz instalada (tiene artisan y public/)
PKG=/ruta/exacta/donde/se/extrae           # carpeta de trabajo
TS=$(date +%Y%m%d_%H%M%S)
RESP=/ruta/exacta/de/respaldos/rc3_$TS     # fuera de APP; se conserva el valor de RESP para una reversión
PAQ="$PKG/certificacion_anfeca-1.0.6-rc3"
```
## 1. Verificar el paquete
```bash
sha256sum -c certificacion_anfeca-1.0.6-rc3.tar.gz.sha256
mkdir -p "$PKG" && tar -xzf certificacion_anfeca-1.0.6-rc3.tar.gz -C "$PKG"
cd "$PAQ" && sha256sum -c SHA256SUMS_INTERNO.txt | grep -v ': OK$'      # sin salida = íntegro
```
## 2. Verificar la línea base instalada (OBLIGATORIO)
```bash
cd "$APP" && sha256sum -c "$PAQ/HUELLAS_BASE_ARCHIVOS_AFECTADOS.sha256"
```
Todas las líneas deben decir `OK`. Si alguna falla, **detenerse** y reportar: la instalación no es la base 1.0.6 y no se asumen equivalencias. (Comprobación completa opcional: `documentacion/HUELLAS_BASE_106.sha256`; fallarán solo los archivos que rc3 modifica.)
## 3. Respaldos (código y base de datos)
```bash
mkdir -p "$RESP"
# 3.1 código: archivos que se modificarán o retirarán + build actual (rutas exactas, una por línea)
cd "$APP" && tar -czf "$RESP/codigo_previo.tar.gz" --files-from=<(cut -c67- "$PAQ/HUELLAS_BASE_ARCHIVOS_AFECTADOS.sha256") public/build
# 3.2 .env (solo copia; no se modifica)
cp -p "$APP/.env" "$RESP/env.copia" && chmod 600 "$RESP/env.copia"
# 3.3 lista de archivos NUEVOS que se agregarán (para retirarlos en una reversión)
cp "$PAQ/MANIFIESTO_ARCHIVOS_NUEVOS.txt" "$RESP/archivos_nuevos.txt"
# 3.4 base de datos con el procedimiento institucional, por ejemplo (ajustar host, puerto, base y usuario; sin contraseñas en la línea):
#     PGPASSFILE=/ruta/.pgpass pg_dump -h HOST -p PUERTO -U USUARIO -Fc -f "$RESP/bd_previa.dump" NOMBRE_BD
```
Confirmar que `codigo_previo.tar.gz` y `bd_previa.dump` existen y no están vacíos antes de continuar.
## 4. Aplicar
```bash
cd "$PAQ/aplicacion"
# 4.1 archivos nuevos y modificados, con su ruta relativa
cp --parents -p $(cat "$PAQ/MANIFIESTO_ARCHIVOS_NUEVOS.txt" "$PAQ/MANIFIESTO_ARCHIVOS_MODIFICADOS.txt") "$APP/"
# 4.2 archivos retirados (respaldos sin referencias; están en codigo_previo.tar.gz)
cd "$APP" && while read -r f; do rm -f -- "$f"; done < "$PAQ/MANIFIESTO_ARCHIVOS_RETIRADOS.txt"
# 4.3 recursos compilados: el build anterior se conserva con ruta exacta
mv "$APP/public/build" "$RESP/build_previo" && cp -a "$PAQ/aplicacion/public/build" "$APP/public/build"
```
**Permisos, propietario y SELinux** (solo sobre lo copiado; sin 777; archivos 644 y directorios 755):
```bash
while read -r f; do sudo chown --reference="$APP/artisan" "$APP/$f"; chmod 644 "$APP/$f"; done < <(cat "$PAQ/MANIFIESTO_ARCHIVOS_NUEVOS.txt" "$PAQ/MANIFIESTO_ARCHIVOS_MODIFICADOS.txt")
sudo chown -R --reference="$APP/artisan" "$APP/public/build" && find "$APP/public/build" -type d -exec chmod 755 {} + && find "$APP/public/build" -type f -exec chmod 644 {} +
sudo restorecon -R "$APP/public/build" "$APP/app" "$APP/resources" "$APP/routes" "$APP/bootstrap" 2>/dev/null || true
```
No tocar `.env`, `storage/`, `vendor/` ni la configuración de Apache/PHP-FPM. Dependencias PHP: mecanismo institucional vigente (`composer.lock` sin cambios).
## 5. Cachés (solo vistas y configuración)
```bash
cd "$APP" && php artisan view:clear && php artisan config:clear
```
## 6. Verificación posterior
```bash
cd "$APP" && sha256sum -c "$PAQ/documentacion/HUELLAS_RC3_ARCHIVOS_AFECTADOS.sha256"
for f in $(grep '\.php$' "$PAQ/MANIFIESTO_ARCHIVOS_NUEVOS.txt" "$PAQ/MANIFIESTO_ARCHIVOS_MODIFICADOS.txt" | cut -d: -f2); do php -l "$f" | grep -v '^No syntax'; done
python3 -c "import json,os;m=json.load(open('public/build/manifest.json'));print([v['file'] for v in m.values() if not os.path.exists('public/build/'+v['file'])] or 'recursos OK')"
sudo apachectl configtest && sudo systemctl is-active httpd php-fpm        # ajustar nombres de servicio; no se reinician aquí
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8097/login          # 200
M=$(python3 -c "import json;print(json.load(open('$APP/public/build/manifest.json'))['resources/js/app.js']['file'])"); curl -s -o /dev/null -w '%{http_code}\n' "http://127.0.0.1:8097/build/$M"   # 200
```
Con cuentas de prueba: expediente de una solicitud enviada (lápiz de cada ficha, clave de institución, buscador de títulos), ventanas centradas, alta de coordinador por clave, Formación académica del solicitante y descarga del acuse. Si Apache/PHP-FPM requieren recarga según la política institucional, hacerlo con el procedimiento vigente.
## 7. Reversión (rutas exactas, sin comodines)
```bash
cd "$APP"
# 7.1 retirar los archivos NUEVOS de rc3
while read -r f; do rm -f -- "$f"; done < "$RESP/archivos_nuevos.txt"
rmdir -- resources/js/components/coordinacion resources/js/coordinacion 2>/dev/null || true     # directorios nuevos que quedan vacíos
# 7.2 restaurar archivos modificados/retirados y el build de ese momento
tar -xzf "$RESP/codigo_previo.tar.gz" -C "$APP"
# 7.3 build previo exacto
mv "$APP/public/build" "$RESP/build_rc3" && mv "$RESP/build_previo" "$APP/public/build"
# 7.4 permisos y cachés
sudo restorecon -R "$APP/public/build" "$APP/app" "$APP/resources" "$APP/routes" "$APP/bootstrap" 2>/dev/null || true
php artisan view:clear && php artisan config:clear
sha256sum -c "$PAQ/HUELLAS_BASE_ARCHIVOS_AFECTADOS.sha256"      # debe volver a OK
```
rc3 no escribe estructuras ni migra datos: las correcciones administrativas y las versiones de acuse generadas permanecen. Restaurar `bd_previa.dump` solo por decisión institucional (pérdida de lo capturado posterior al respaldo).
