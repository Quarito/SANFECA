# Instalación y reversión · 1.0.7 candidato (NO PRODUCCIÓN)
Sin migraciones, ALTER, GRANT ni inserciones de catálogo. No se despliega automáticamente.
1. Respaldar aplicación, `.env`, PostgreSQL y `storage/` (incluye `storage/app/private/anfeca`: acuses, evidencias, procedencia).
2. Descomprimir en un directorio nuevo; copiar `.env` y `storage/`. No sobrescribir acuses ni documentos privados.
3. `php artisan config:clear && php artisan view:clear && php artisan route:clear`.
4. Verificar: `php artisan route:list`; `php artisan anfeca:auditar-catalogos` (solo lectura) y guardar la salida; abrir Solicitudes, Evaluaciones y un acuse original.
5. Banderas existentes sin cambio (transferencia automática activa; consulta operativa y confirmación apagadas).
**Reversión:** restaurar el directorio y `.env` anteriores. Las evaluaciones registradas (tabla `evaluacion`) son datos de negocio: conservar con el respaldo; no hay cambios estructurales.
