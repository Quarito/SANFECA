# Instalación, actualización y reversión (CANDIDATO DE PRUEBAS)

Requisitos: PHP 8.3.x con extensiones de Laravel y pgsql, PostgreSQL con el modelo vigente, servidor web apuntando a `public/`. El paquete incluye `vendor/` (sin dev) y `public/build`; **no requiere Node**.
No ejecuta `ALTER`, `GRANT` ni migraciones (`migrate` está bloqueado por la aplicación).

1. Respaldar aplicación, `.env` y base de datos. 2. Descomprimir en un directorio nuevo; copiar `.env` y `storage/` del instalado. 3. `php artisan config:clear && view:clear && route:clear`. 4. Verificar: `php artisan route:list`, recursos de `public/build` y, si se entrega aparte el SQL de referencia del modelo (excluido de este paquete), `php artisan anfeca:verificar-esquema` (solo lectura). 5. Mantener las banderas apagadas; activarlas por separado tras validar. 6. Asegurar respaldo de `storage/app/private/anfeca` si se activan transferencias o incidencias.
Reversión: restaurar el directorio anterior y `.env`; no hay cambios estructurales que revertir. Si se transfirieron antecedentes, conservar `storage/app/private/anfeca` junto con los registros de `certificado`/`refrendo_certificado`.
