# Procedimientos del candidato QA 1.0.8-rc1 (NO PRODUCCIÓN) — instalación controlada, respaldo y reversión

**Estado:** procedimientos **propuestos y probados solo en simulación de laboratorio** (`pruebas_h20_operacion.sh`, 22/22). **No** se ha comprobado que `/usr/local/bin/despliega-app certificacion` los respete. **No ejecutar** sobre el 8097 ni producción sin autorización expresa de la responsable.

## A. Instalación controlada (en un ambiente QA aislado, nunca sobre 8097/producción)
Precondiciones: respaldo coordinado hecho (B); catálogo con `c_estado_solicitud` 7/8/9 (`anfeca:auditar-catalogos`); `ANFECA_ETAPAS_JSON` ausente o `false`.
1. Verificar el paquete: `sha256sum -c certificacion_anfeca-1.0.8-rc1-qa.tar.gz.sha256`.
2. Verificar contenido: `python3 scripts/operacion/paquete/verificar_y_comparar.py <paquete> <TAR_1.0.7> <informes>` → 0 violaciones.
3. Inventario previo: `bash scripts/operacion/inventario_persistente.sh /ruta/segura/antes.sha256` y `snapshot_instalacion.sh`.
4. Extraer en un directorio **nuevo** de versión (el paquete no incluye `vendor`, `storage`, `.env`): conservar `.env` y enlazar/compartir `storage/` y el almacén privado; instalar `vendor` con el procedimiento institucional offline (`composer.lock` idéntico al 1.0.7: no hay cambios de dependencias).
5. `php artisan config:clear && php artisan view:clear && php artisan route:clear` (no `route:cache` hasta validar).
6. Validación posterior: `bash scripts/operacion/validar_posterior.sh /ruta/segura/antes.sha256` y `comparar_snapshots.sh` (persistente y catálogos idénticos).
7. Pruebas de aceptación QA (matriz). El cambio de enlace/servicio hacia la nueva versión lo realiza **solo** el procedimiento institucional autorizado.
8. **No** activar `ANFECA_ETAPAS_JSON` en esta fase.

## B. Respaldo coordinado
`bash scripts/operacion/respaldo_coordinado.sh <directorio_nuevo> [--incluir-env] [--mantenimiento]`: `pg_dump -Fc` + almacén privado + documentos + acuses (ruta fija si aplica) + inventario SHA-256 + `RESPALDO.sha256`; se niega a escribir sobre un destino existente. Verificar con `sha256sum -c`. Guardar copia fuera del servidor. Probar la restauración en destino nuevo (`restaurar_coordinado.sh … --confirmo-restaurar`) antes de depender del respaldo.

## C. Reversión
Caso 1 — **la actualización no cambió datos** (solo código): restaurar el directorio de versión anterior (conservando `.env` y `storage/`); ejecutar `validar_posterior.sh antes.sha256`.
Caso 2 — **se usó `ANFECA_ETAPAS_JSON=true`** (no en esta fase): antes de volver a la 1.0.7 ejecutar `php artisan anfeca:etapas exportar-eventos` (simulación) y luego `--aplicar` para escribir como eventos históricos las etapas solo-JSON con su fecha original (idempotente; solo inserta lo que falta).
Caso 3 — **se perdió o corrompió información persistente**: detener, no reconstruir; restaurar desde el respaldo coordinado en destino nuevo (`restaurar_coordinado.sh`), verificar con `comparar_inventarios.sh` y ejecutar `anfeca:etapas tras-restauracion`, `recuperar` y `diagnosticar`; el intercambio hacia producción es manual y autorizado.
Los eventos BO/EN/CO con IDs 7/8/9 son legibles por la 1.0.7 (lee por sigla); no hay cambios estructurales que revertir.

## D. Qué NO hace ningún script
No modifican `despliega-app`, no actúan sobre producción, no sobrescriben bases ni almacenes existentes, no insertan catálogos, no usan DDL.
