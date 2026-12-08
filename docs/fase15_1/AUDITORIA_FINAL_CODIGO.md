# Fase 15.1 · Auditoría final del código (candidato QA 1.0.8-rc1)

Validación de **laboratorio/estática**; sin acceso al servidor 8097.

## 1. Integridad de la rama
- Rama `integracion/anfeca-h20-1.0.8`; referencia recibida `6bca698`; remoto y local idénticos (`git rev-parse`), árbol de trabajo limpio, `git fsck` sin errores.
- Commits posteriores de esta fase: solo empaquetado, scripts de operación, regla PDF nativo y documentación (ver informe de entrega).

## 2. Conciliación con el TAR institucional auténtico 1.0.7
TAR `certificacion_anfeca-1.0.7.tar.gz` SHA-256 `89a4ef26f066a9d5fc3382456232c3b9be9fa94dd29ba776010dc3538e3888fc` (364 archivos; verificado con `sha256sum -c`).
- `composer.json`, `composer.lock` y `package.json` **idénticos** al 1.0.7 (no se actualizaron dependencias).
- Código de ejecución: **311 archivos idénticos**, **36 distintos**, **2 solo en el TAR** (`public/js/coordinacion-nombre-propio.js`, `coordinacion-validaciones.js`; heredados sin referencias, ya portados a Vue; no se reincorporan) y **7 archivos nuevos de ejecución** (`EstadoSolicitud`, `EtapasSolicitud`, `RepositorioEtapas`, `RepositorioEtapasArchivo`, `EvaluacionNumerica`, `EvaluacionesTabla.vue`, comandos `anfeca:etapas` y `anfeca:auditar-catalogos`).
- **Diferencias justificadas** (listado completo en `docs/h20/CONCILIACION_TAR_1_0_7.md`): Fase 14 (menú, Evaluaciones, estados en bandejas, visor y edición en borrador, seguimiento JSON, H-06 CSS) y H-20 (estados 7/8/9, etapas con bandera apagada, integridad electrónica, `AlmacenPrivado` con `fsync` verificado).
- **Pendientes:** las diferencias no se han cotejado contra el árbol real del 8097 (solo contra el TAR 1.0.7 y 11 fuentes recuperadas).

## 3. H-06 solo modifica estilos de Coordinación
Commit `d7be570`: únicamente `public/css/coordinacion.css` (cargado solo por `coordinacion/layout.blade.php`) y el sufijo de versión del enlace en ese layout. Ninguna vista, CSS ni script de Solicitantes cambió. Verificado: `grep` de `css/coordinacion.css` en vistas → solo el layout de Coordinación.

## 4. Generador PDF nativo intacto
`GeneradorAcuse.php`, `PublicacionAcuse.php`, `PdfNativo.php`, `PdfValido.php`, `VersionesAcuse.php` y `AcuseRecepcionController.php` son **idénticos (SHA-256)** al TAR 1.0.7 y no tienen commits en la rama desde la base institucional. No se retiró Dompdf. Regla permanente: ADR-002.

## 5. OBS-01 a OBS-04
Siguen **pendientes de cotejo institucional** (`docs/h20/VERIFICACION_OBS01_OBS04.md`). No se reconstruyó ningún archivo final del 8097 (Vue OBS04, manifiesto final, `app.js` final).

## 6. Solicitantes protegido
Los cambios que alcanzan código de Solicitantes son **mínimos y verificados por regresión**:
| Archivo | Cambio | Efecto con la bandera apagada |
|---|---|---|
| `Tramites::crear/registrarEvento` y `Catalogo::estadoSolicitud` | BO→7 y EN→8 en **nuevas** escrituras (siempre activo, por instrucción H-20) | Requiere que el catálogo contenga 7/8/9 (el 8097 los tiene); históricos BO=5/EN=3 se leen por sigla |
| `Aceptacion/DatoRefrendo/DocumentoProbatorio/FormacionAcademica/RegistroCompletado` controllers | 1 línea de guarda `exigirSinInconsistencias` tras `bloquear` | Sin archivo de evidencia no hace nada |
| `AlmacenPrivado` | `fsync` verificado + `fsync` de directorio | Puede lanzar si el sistema de archivos no soporta `fsync` (consumidores existentes: procedencia, incidencias, transferencias) |
| `config/anfeca_8088.php` | `estados_generales`, `etapas_json` (apagada) | — |
Regresión de laboratorio (PHP 8.3.6, PG 16.15): C5, AUD, R04, F14, Evaluaciones, H-20, cédula (63/63/67) y navegador de solicitantes 15/15, con la bandera apagada y activa — 0 fallas. **Validación institucional: pendiente.**
