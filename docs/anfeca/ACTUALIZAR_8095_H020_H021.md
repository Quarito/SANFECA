# Parche incremental 8095 · H-020 y H-021 (615af32 → 11552b7)

Instalación: `/var/www/ANFECA_PRUEBAS` con 615af32, instalado mediante e7ef421. Transferencia y respaldo: `/root/ANFECA`, que ya existe con permisos 0700.
Preimagen de `public/build/manifest.json`: `7c2c20ec9e0283636d2e6db93f59ab2387668bfacfa576259a8b518ecd08bf67`, el compilado instalado por e7ef421. Este parche no cambia Vue ni JavaScript, así que el compilado de Vite queda igual y el manifiesto no se sustituye.

## Archivos (12)

- **Modificados:** `app/Http/Controllers/SeleccionCertificacionController.php`, `public/css/anfeca-avisos.css` y ocho vistas de etapa (certificación, refrendo, datos personales, mis datos, formación, documentos, compromiso, completado).
- **Nuevos:** `resources/views/registro/certificacion-consulta.blade.php` y `public/css/anfeca-estructura.css`.
- **No se tocan:** `app/Notifications/EnlaceRecuperacion.php`, `app/Providers/AppServiceProvider.php`, `config/mail.php`, `.env` y `app/Services/Anfeca/Convocatorias.php` (la excepción temporal local se conserva). Tampoco se tocan la base de datos, `vendor/` ni los servicios. No se ejecuta SQL ni GRANT y no se crean directorios.

## Comandos (en 8095)

```bash
sha256sum /var/www/ANFECA_PRUEBAS/public/build/manifest.json
```
Debe dar `7c2c20ec…bf67`. Si da otra huella, NO continúe; envíe la huella.

Copie a `/root/ANFECA` el contenido de `transferencia/` del TAR (archivos `.bin`, `MANIFIESTO-PRUEBAS.json`, `actualizar_anfeca_pruebas.py` y `verificar_catalogo_y_rol.php`).

```bash
sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py simular --origen /root/ANFECA --respaldos /root/ANFECA --sha256 HUELLA_MANIFIESTO
sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py aplicar --origen /root/ANFECA --respaldos /root/ANFECA --sha256 HUELLA_MANIFIESTO
cd /var/www/ANFECA_PRUEBAS && sudo -u apache /usr/bin/php artisan view:clear && sudo systemctl reload php-fpm-anfeca-pruebas
sudo -u apache /usr/bin/php /root/ANFECA/verificar_catalogo_y_rol.php /var/www/ANFECA_PRUEBAS
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8095/login
```

`HUELLA_MANIFIESTO` está en `huellas_transferencia.txt`, en la línea «SHA-256 del manifiesto». El verificador se ejecuta como `apache`; si esa cuenta no puede leer `/root/ANFECA`, ejecútelo desde una copia legible, como en la instalación anterior. No ejecuta GRANT y solo informa el estado de H-019.

## Reversión (respaldo incremental de los archivos afectados)

```bash
sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py revertir --respaldos /root/ANFECA --archivo ANFECA_PRUEBAS-<fecha>.tar.gz --sha256 <huella del respaldo>
cd /var/www/ANFECA_PRUEBAS && sudo -u apache /usr/bin/php artisan view:clear && sudo systemctl reload php-fpm-anfeca-pruebas
```
