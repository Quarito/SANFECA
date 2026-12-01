# ANFECA · Expediente y visor (EXP-02, 03, 04, 05) · SOLO PRUEBAS EN 8097

Base de código: rama `desarrollo/coord-expediente-visor-v1.0.5`, origen `9884ef6c1c87ae5bcc499b51eb9dfd247a2a0a5b` (COORD-013 a COORD-018). **Dependencia:** CO013_CO018 debe estar aplicado (el script lo comprueba y se detiene si no).
Contiene 5 archivos de código, el `public/build` compilado (incluye la interfaz de CO013_CO018), diffs, huellas, matrices, evidencias y scripts. No incluye `.env`, SQL, vendor, node_modules ni datos. **No escribe en PostgreSQL, no ejecuta migraciones ni seeders y no reinicia servicios.**

## 1. Aplicar (132.247.218.60, solo /var/www/ANFECA_8097)
```bash
sha256sum -c SHA256SUMS_ANFECA_COORDINACION_EXPEDIENTE_VISOR.txt
tar -xzf ANFECA_COORDINACION_EXPEDIENTE_VISOR.tar.gz && cd ANFECA_COORDINACION_EXPEDIENTE_VISOR
bash aplicar_expediente_visor.sh --verificar /var/www/ANFECA_8097
bash aplicar_expediente_visor.sh --simular   /var/www/ANFECA_8097
bash aplicar_expediente_visor.sh --aplicar   /var/www/ANFECA_8097
```
Si las rutas o vistas están en caché: `php artisan route:clear && php artisan view:clear` (no ejecuta migraciones). Recargar solo el pool de 8097.

## 2. Validar y revertir
```bash
ANFECA_URL=http://127.0.0.1:8097 bash aplicar_expediente_visor.sh --validar /var/www/ANFECA_8097
bash aplicar_expediente_visor.sh --revertir /var/www/ANFECA_8097
```

## 3. Integridad estructural (solo SELECT; antes y después)
```bash
bash verificacion/integridad_estructural.sh --huella ANTES.txt   127.0.0.1 5432 certificacion_anfeca_8097 <usuario>
# … aplicar / probar …
bash verificacion/integridad_estructural.sh --huella DESPUES.txt 127.0.0.1 5432 certificacion_anfeca_8097 <usuario>
bash verificacion/integridad_estructural.sh --comparar ANTES.txt DESPUES.txt     # debe decir CERO DIFERENCIAS
```
La contraseña se toma de `PGPASSFILE`/`PGPASSWORD`, nunca de un argumento. La base de laboratorio con 38 tablas arroja: 38 tablas, 190 columnas, 76 restricciones (38 PK + 38 FK), 98 índices, 38 secuencias, 0 vistas, 0 funciones, 0 disparadores. 

## 4. Pruebas autenticadas en 8097 (con cuentas de prueba institucionales)
Superusuario: abrir un expediente enviado (acuse, teléfonos, domicilio, «Comprobante de pago (digital)»); descargar acuse; «Ver» un PDF y cerrar con Esc; en un borrador no debe haber acuse ni «Ver». Coordinador `coordinador`: debe recibir 403. Solicitante: 403 en `/coordinacion/*`. `laboratorio/pruebas_expediente_visor.php` reproduce estos casos contra un laboratorio con datos ficticios (no usar en 8097).

## 5. Cambios
EXP-02 acuse en el expediente (ruta `coordinacion/solicitudes/{id}/acuse`, mismo Policy, reutiliza `AcuseRecepcionController` sin modificarlo) · EXP-03 teléfonos y domicilio (campos sin valor no se muestran; primera vez: «No aplica» en certificado histórico y art. 13/14) · EXP-04 leyendas técnicas retiradas del expediente, dashboard y menú · EXP-05 «Comprobante de pago (digital)». Decisiones pendientes: `docs/INFORME_DECISIONES_PENDIENTES.md`.
