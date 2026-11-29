# Parche 8095 · H-020.1 (sobre H-020/H-021 instalado, 11552b7)

La pantalla Certificación vuelve al diseño original. En una solicitud enviada, la selección guardada en PostgreSQL aparece marcada y bloqueada (`fieldset disabled`), igual que en Formación Académica. Siguiente solo navega. Se elimina la ficha resumen de H-020 y se conserva la protección del servidor: cambiar la selección responde 409 y en un refrendo solo se consulta el certificado ya vinculado. H-021 no cambia.

**Archivos (2):** `app/Http/Controllers/SeleccionCertificacionController.php` y `resources/views/registro/certificacion.blade.php`.
**Preimagen de manifest.json:** `7c2c20ec9e0283636d2e6db93f59ab2387668bfacfa576259a8b518ecd08bf67`. Vite no cambia.
**No se toca:** SMTP, `.env`, `Convocatorias.php`, PostgreSQL, `vendor/` ni otras pantallas. La vista `certificacion-consulta.blade.php` de H-020 deja de usarse y queda sin efecto en el servidor; el parche no borra archivos.

```bash
sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py simular --origen /root/ANFECA --respaldos /root/ANFECA --sha256 HUELLA_MANIFIESTO
sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py aplicar --origen /root/ANFECA --respaldos /root/ANFECA --sha256 HUELLA_MANIFIESTO
cd /var/www/ANFECA_PRUEBAS && sudo -u apache /usr/bin/php artisan view:clear && sudo systemctl reload php-fpm-anfeca-pruebas
# Reversión:
sudo python3 -B /root/ANFECA/actualizar_anfeca_pruebas.py revertir --respaldos /root/ANFECA --archivo ANFECA_PRUEBAS-<fecha>.tar.gz --sha256 <huella del respaldo>
```

Pruebas en laboratorio: `prueba_h020.py` 11/11. La captura real en Chromium a 1366×768 (100 %) muestra cinco controles, todos deshabilitados, sin desbordamiento y con el pie al fondo.
