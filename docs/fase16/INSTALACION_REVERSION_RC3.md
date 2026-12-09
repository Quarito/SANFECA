# Instalación y reversión de RC3 (candidato QA — NO PRODUCCIÓN)

Sin migraciones, ALTER, GRANT ni inserciones de catálogo. No se despliega automáticamente. Aplican `docs/arquitectura/REGLAS_DESPLIEGUE.md`, `docs/h20/INSTALACION_REVERSION_RESPALDO.md` y `docs/fase15_1/PROCEDIMIENTOS_INSTALACION_RESPALDO_REVERSION.md`.

## Antes de instalar
1. Respaldo coordinado de archivos **y metadatos** (propietario, grupo, modo, SELinux), `.env`, almacén privado y PostgreSQL.
2. Registrar el inventario previo (`scripts/operacion/snapshot_instalacion.sh`) para poder listar **archivos residuales** al revertir.
3. Verificar el SHA-256 del paquete.

## Instalación (sin `cp -a`)
1. Extraer en un directorio temporal nuevo con `tar --no-same-owner --no-same-permissions`.
2. Copiar al árbol activo con `cp` (sin `-a`) o `install -m`, conservando `.env` y `storage/`; después fijar propietario/grupo del servicio web y modos **755 (directorios) / 644 (archivos)** en `public/` y `public/build/`; no heredar 700/600 del laboratorio.
3. `restorecon -Rv public/` si hay SELinux.
4. Artisan con ruta absoluta y usuario autorizado: `php /ruta/artisan config:clear && route:clear && view:clear`.
5. Validar recursos: `bash scripts/operacion/verificar_recursos_vite.sh http://127.0.0.1:8097` (todos 200) **antes** de dar por publicado el manifiesto; login y una pantalla de Coordinación = HTTP 200.
6. `ANFECA_ETAPAS_JSON=false` y `ANFECA_DICTAMENES_DEMO=false` (valores por omisión).

## Activación controlada de Dictámenes (demostración)
Solo en el ambiente institucional y con autorización: `ANFECA_DICTAMENES_DEMO=true` en `.env`, `config:clear`, y verificar que el menú muestre una sola opción «Dictámenes» después de «Evaluaciones» y que los seis PDF respondan 200. No habilita emisión oficial ni persistencia. Para desactivar: `false` + `config:clear`.

## Reversión
1. Restaurar archivos y metadatos desde el respaldo (RC2 o la versión previa).
2. **Retirar los archivos residuales de RC3** que no existían antes: `app/Http/Controllers/Coordinacion/DictamenesDemoController.php`, `app/Services/Anfeca/{GeneradorDictamen,MetricasDictamen,MuestrasDictamen,PlantillasDictamen}.php`, `config/anfeca_dictamenes.php`, `routes/dictamenes-demo.php`, `resources/dictamenes/`, `resources/js/components/coordinacion/DictamenesDemo.vue`, `resources/views/coordinacion/dictamenes-demo.blade.php` y los recursos compilados de `public/build/assets` ajenos al manifiesto restaurado.
3. `config:clear && route:clear && view:clear`; verificar HTTP 200 de login, Coordinación y recursos de `public/build`.
