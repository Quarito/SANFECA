# Inventario de ubicaciones persistentes que deben conservarse (actualización y reversión)

Complementa DT-001 y DT-002. **No se modificó ninguna ubicación.** Todas las rutas son relativas al directorio de la instalación (`APP_DIR`) salvo que `.env` las redefina; confirme las reales con `php artisan anfeca:etapas ubicaciones` (muestra `almacen_privado`, `documentos` y `acuses`).

| # | Dato | Ubicación por omisión | ¿Sigue `ANFECA_ALMACEN_PRIVADO`? | ¿Cubierto por `respaldo_coordinado.sh` / `inventario_persistente.sh`? | Cómo verificar conservación |
|---|---|---|---|---|---|
| 1 | Etapas RF/FA/DP/CA (bandera activa) | `storage/app/private/anfeca/etapas/s{N}.json` | **Sí** | Sí (almacén privado) | `inventario` antes/después idéntico; `php artisan anfeca:etapas diagnosticar` sin graves |
| 2 | Procedencia de antecedentes | `…/anfeca/procedencia/antecedentes.json` (archivo único) | Sí | Sí | ídem; `anfeca:conciliar-pendientes` (simulación) |
| 3 | Auditoría de certificados | `…/anfeca/auditoria-certificados/*.pendiente|.confirmado.json|.descartada.json` | Sí | Sí | ídem |
| 4 | Transferencias pendientes | `…/anfeca/transferencias-pendientes/u{U}-f{F}.json` | Sí | Sí | ídem; `anfeca:reintentar-transferencias --simular` |
| 5 | Incidencias | `…/anfeca/incidencias/{id}.json`, `…/bloqueos/*.lock` | Sí | Sí | ídem |
| 6 | Confirmaciones | `…/anfeca/confirmaciones/usuario-{U}-folio-{F}.json` | Sí | Sí | ídem |
| 7 | **Acuses originales y actualizados** | `storage/app/private/anfeca/acuses/solicitud_{N}/v{NNNNNN}/{acuse.pdf,metadatos.json}` y `acuses/acuse_anfeca_{N}.pdf` (legado 1.0.5) | **No: ruta fija** (`storage_path`) | **Sí**: `ubicaciones` informa `acuses`; el inventario y el respaldo la incluyen (si no está contenida en el almacén o en documentos, se respalda aparte como `acuses.tar.gz`) | Inventario antes/después; el acuse original de 2 solicitudes enviadas debe descargarse idéntico (SHA-256 del PDF) |
| 8 | `correccion_pendiente.json` | `…/acuses/solicitud_{N}/correccion_pendiente.json` | **No: ruta fija** | Sí (dentro de acuses) | ídem |
| 9 | Documentos privados de solicitantes | disco `config('anfeca_8088.disco')` → por omisión `storage/app/private/anfeca/expedientes/...` | No (disco de Laravel) | Sí (`documentos`) | ídem |
| 10 | Configuración institucional | `.env` (credenciales, `ANFECA_*`) y `config/` (versionado) | — | `.env` **solo con `--incluir-env`** (copia 0600; secreto); el código `config/` viaja en el paquete | `sha256sum .env` antes/después (el hash se guarda fuera del repositorio) |
| 11 | Base de datos PostgreSQL | servidor 127.0.0.1:5432 (`DB_DATABASE`) | — | `pg_dump -Fc` en el respaldo | conteos de `snapshot_instalacion.sh` no disminuyen |

## Cómo se incluyen los acuses (ruta fija) en los respaldos
1. `respaldo_coordinado.sh` consulta `anfeca:etapas ubicaciones`; compara la ruta real de `acuses` con las raíces `almacen_privado` y `documentos`; si **no** está contenida en ninguna, crea `acuses.tar.gz` (y lo incluye en `RESPALDO.sha256`).
2. Con la configuración por omisión, `acuses` queda dentro de `storage/app/private`, que es la raíz de `documentos`: queda cubierta por `documentos.tar.gz` y por el inventario (`# RAIZ acuses … (contenida en otra raíz ya inventariada)`).
3. **Limitación probada:** la lógica de «contenida» se verificó con la configuración por omisión del laboratorio; el caso «acuses fuera de las demás raíces» está implementado pero **no se probó con una instalación real**.

## Cómo verificar conservación tras una actualización
`bash scripts/operacion/inventario_persistente.sh antes.sha256` → actualizar → `bash scripts/operacion/validar_posterior.sh antes.sha256` (falla si falta o cambia cualquier archivo persistente) y `snapshot_instalacion.sh` + `comparar_snapshots.sh` (código, persistente, conteos y catálogos).

**No se afirma** que `/usr/local/bin/despliega-app certificacion` conserve estas rutas: **no está comprobado** (bloqueante institucional).
