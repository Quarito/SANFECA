# Instalación, actualización y reversión · 1.0.6 (CANDIDATO DE PRUEBAS — NO PRODUCCIÓN)

Actualiza desde la **1.0.5 instalada**. Incluye `vendor/` (sin dev) y `public/build`: no requiere Node ni descarga de dependencias. Sin ALTER/GRANT/migraciones automáticas.

1. Respaldar aplicación, `.env`, PostgreSQL y `storage/` (incluido `storage/app/private/anfeca`, que contiene los acuses 1.0.5).
2. Descomprimir en un directorio nuevo; copiar `.env` y `storage/` del instalado. No sobrescribir `storage/app/private/anfeca/acuses` ni los PDF de expedientes.
3. Banderas (opcional en `.env`): `ANFECA_TRANSFERENCIA_AUTOMATICA_ANTECEDENTES` (por omisión **true**), `ANFECA_CONSULTA_OPERATIVA_REFRENDO` (false), `ANFECA_CONFIRMACION_ANTECEDENTES` (false).
4. `php artisan config:clear && php artisan view:clear && php artisan route:clear`.
5. Verificar: `php artisan route:list`, recursos de `public/build` y los acuses originales de dos solicitudes enviadas (deben descargarse idénticos).
6. Reintentos técnicos (opcional): `php artisan anfeca:reintentar-transferencias --simular`.

**Reversión:** restaurar el directorio anterior y `.env`. No hay cambios estructurales. Las filas transferidas a `certificado`/`refrendo_certificado` y los archivos de `storage/app/private/anfeca` son aditivos e idempotentes: conservarlos junto con el respaldo de PostgreSQL.
