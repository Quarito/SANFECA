# H-20 · Instalación, activación, reversión y respaldo coordinado (1.0.8 candidato — NO PRODUCCIÓN)

Sin migraciones, ALTER, GRANT ni inserciones de catálogo. No se despliega automáticamente en 8097 ni en producción.

## 0. REQUISITO BLOQUEANTE — despliegue institucional
Producción despliega con `/usr/local/bin/despliega-app certificacion`. Ese script **no existe en el 8097 y no se pudo inspeccionar**. Antes de liberar o activar `ANFECA_ETAPAS_JSON` hay que **demostrar** en el procedimiento institucional que una actualización y un rollback conservan íntegramente: `storage/app/private/anfeca` (acuses, procedencia, auditoría, transferencias y **etapas/\*.json**), los documentos de expedientes, `.env` y la configuración. Hasta entonces la persistencia JSON permanece **apagada** y no se afirma que producción esté garantizada.
Prueba mínima propuesta (solo en una réplica): crear una evidencia, ejecutar despliegue + rollback con el script institucional y comparar `sha256sum` de `etapas/` antes/después.

## 1. Instalación (con etapas JSON apagadas, comportamiento 1.0.7 + estados generales 7/8/9)
1. Respaldo coordinado (sección 4). 2. Desplegar el paquete conservando `.env` y `storage/`. 3. `php artisan config:clear && view:clear && route:clear`.
4. **Precondición de catálogo:** C_ESTADO_SOLICITUD debe contener 7 «En borrador», 8 «Enviado» y 9 «Completado» (el 8097 los tiene). La aplicación no los crea y falla con un mensaje claro si faltan.
5. Verificar con `php artisan anfeca:auditar-catalogos` (solo lectura).

## 2. Activación de las etapas JSON (decisión posterior a la aceptación)
`ANFECA_ETAPAS_JSON=true` en `.env` + `php artisan config:clear`. Se desactiva sola si PostgreSQL no ofrece `pg_xact_status`. Verificar: `php artisan anfeca:etapas recuperar --simular`. Programar (opcional) `anfeca:etapas recuperar` cada pocos minutos para confirmar pendientes cuyo proceso murió.

## 3. Reversión
- **Solo apagar etapas JSON:** poner `ANFECA_ETAPAS_JSON=false`. Las autorizaciones nuevas que solo existen en JSON dejarían de verse. Antes de apagar o de volver a la 1.0.7: `php artisan anfeca:etapas exportar-eventos` (simulación) y luego `--aplicar`, que inserta en ESTADO_SOLICITUD (IDs 1-6, como la 1.0.7) las etapas solo-JSON con su fecha y hora originales (solo inserta lo que falta; no modifica ni borra).
- **Volver a la 1.0.7:** exportar eventos (arriba) y restaurar el directorio y `.env`. Los eventos BO/EN/CO con IDs 7/8/9 son compatibles con la 1.0.7 (lee por sigla). No hay cambios estructurales.

## 4. Respaldo coordinado (obligatorio)
La evidencia JSON y PostgreSQL deben respaldarse **del mismo instante**: detener escrituras (modo mantenimiento), `pg_dump` de la base y copia del almacén privado y de los documentos, anotar SHA-256, reanudar. Restauración: restaurar ambos del mismo respaldo y ejecutar **`php artisan anfeca:etapas tras-restauracion`** (marca toda evidencia pendiente como ambigua: el testigo de commit ya no es fiable) y `anfeca:etapas recuperar`.
Una restauración **no coordinada** (base más antigua que el almacén, o al revés) queda detectada solo en parte: la evidencia de solicitudes inexistentes se reporta como huérfana y las pendientes de otra base como ambiguas, pero una autorización **confirmada** cuyo estado relacional se perdió en la restauración no puede distinguirse (FA y CA no cambian datos relacionales). Por eso el respaldo coordinado es requisito.

## 5. Qué NO debe ir a Git ni al TAR
`.env`, `storage/` (incluidos `etapas/*.json`, acuses y documentos), SQL de referencia, volcados y datos personales. El paquete solo contiene código y recursos compilados.
