# Compatibilidad del candidato QA 1.0.8-rc1 — real vs estática

**Real** = ejecutado aquí (laboratorio: PHP 8.3.6, PostgreSQL 16.15, Node 22.23.5/npm 10.9.9, Chromium). **Estática** = análisis sin ejecutar en la versión objetivo. **Institucional** = en el servidor 8097/producción: **ninguna realizada**.

| Objetivo | Tipo | Evidencia | Resultado | Límite |
|---|---|---|---|---|
| PHP 8.3.37 (objetivo) | **Estática** | `php scripts/operacion/compat_php_lock.php` (restricciones `php` de los 89 paquetes de producción; control negativo con 8.0.30/8.2.0/8.9.0 detecta incompatibilidades) | Todas las restricciones satisfechas | No se ejecutó la suite en 8.3.37 |
| PHP 8.3.6 (laboratorio) | **Real** | Regresión PHP completa y navegador (ver informe), `php -l` de todo `app/ routes/ config/ database/ bootstrap/ resources/views` | 0 errores de sintaxis; suites sin fallas | Es 8.3.6, no 8.3.37 |
| PHP 8.5.12 | **Estática** | Mismo análisis de `composer.lock` + escaneo de usos obsoletos (`escaneo_compatibilidad_php.php`: sin hallazgos reales; 1 falso positivo en un comentario) | Sin impedimentos estáticos | **No ejecutado**; pueden existir avisos de obsolescencia en tiempo de ejecución |
| PostgreSQL 18.6 | **Estática** | El testigo de commit usa `pg_current_xact_id`/`pg_xact_status` (PostgreSQL ≥ 13, `sonda_pg.php` lo verifica); `pg_dump -Fc`/`pg_restore` estándar | Compatible por diseño | **No ejecutado** en 18.6 |
| PostgreSQL 16.15 | **Real** | Suites con la base real (restauración con `pg_dump \| psql`, `kill -9`, concurrencia) | 0 fallas | — |
| Composer y dependencias | **Real/estática** | `composer validate` correcto; `composer check-platform-reqs --lock` (24 requisitos, todos `success` en 8.3.6); `composer.json`, `composer.lock` y `package.json` **idénticos al TAR 1.0.7** (SHA-256); sin actualizar dependencias | Sin cambios de dependencias | `vendor` no viaja en el paquete (convención 1.0.7) |
| Extensiones PHP | **Real** | `verificar_compatibilidad.sh` / `diagnostico_institucional.sh`: pdo_pgsql, mbstring, openssl, json, fileinfo, dom, xml, ctype, tokenizer, gd, `fsync` | Presentes en el laboratorio | Verificar en el PHP-FPM del servidor |
| Recursos Vue/Vite | **Real** | `npx vite build` (Node 22) y `verificar_recursos_vite.sh`: todos los archivos del manifiesto existen y son legibles; el paquete incluye solo los referenciados + fuentes locales | Correcto | **Node 22, no el 24.22.1 institucional**; HTTP 200 por recurso solo verificable en el servidor |
| Paquete extraído | **Real** | Descomprimido en un directorio limpio con `vendor` del laboratorio: 82 rutas, 9 comandos `anfeca:*`, `anfeca:etapas ubicaciones` | Arranca | `vendor` simulado con el del laboratorio |

## Impedimentos exactos
PHP 8.3.37 y 8.5.12, PostgreSQL 18.6 y Node 24.22.1 no están instalados en el laboratorio y no se instalan (restricción de no agregar servicios). Comandos reproducibles para el servidor: `bash scripts/operacion/verificar_compatibilidad.sh` y `bash scripts/operacion/diagnostico_institucional.sh` (ver `VALIDACION_INSTITUCIONAL_8097.md`).
