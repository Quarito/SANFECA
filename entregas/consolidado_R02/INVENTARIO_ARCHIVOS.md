# Inventario acumulativo (respecto del baseline 77bd071)

Eliminados: **ninguno**. Archivos sin cambios incluidos: **ninguno**. `vendor/`: ninguno (solo clases ya presentes en el baseline).

| Archivo | Tipo | Origen | Requerimiento | Justificación |
|---|---|---|---|---|
| `app/Services/Coordinacion/ConsultaSolicitudes.php` | M | R01 | COORD-014/015 | Proyecta área y tipo de personal |
| `app/Http/Controllers/Coordinacion/SolicitudesController.php` | M | R01 | COORD-014/015/018 | Catálogos, validación, filtros con alcance zonal |
| `resources/js/components/BandejaSolicitudes.vue` | M | R01 | COORD-013/016/017/018 | Bandeja: filtros, columnas, 13 px, columnas fijas |
| `resources/js/components/CoordinacionInicio.vue` | M | R01 | EXP-04 | Sin leyendas ni sección «Evaluación» provisional |
| `routes/web.php` | M | R01 | EXP-02 | Ruta del acuse en coordinación |
| `resources/views/coordinacion/partials/menu.blade.php` | M | R01 | EXP-04 | Tooltip sin texto de desarrollo |
| `app/Http/Controllers/Coordinacion/ExpedienteController.php` | M | R01+**R02** | EXP-02/03/05/13/14/15 | Acuse, contacto; R02: estado documental único, resumen de carga |
| `resources/views/coordinacion/expediente.blade.php` | M | R01+**R02** | EXP-03/04/12/13/15 | R02: sin «solo lectura»; carga documental y acuse como datos propios; aviso si enviada con faltantes |
| `app/Services/Coordinacion/DocumentosAplicables.php` | M | **R02** | EXP-13/14 | `estadoDocumental()` y `referenciaRegistrada()`; reutiliza `aplica()` (RequisitosFormacion + RequisitosArticulo) |
| `resources/views/coordinacion/partials/documento.blade.php` | M | **R02** | EXP-14 | Etiquetas «Pendiente de carga» / «No disponible» (mismas clases CSS) |
| `resources/views/coordinacion/seguimiento-detalle.blade.php` | M | **R02** | SEG-01/02 | Sin leyendas técnicas; captura, etapas y envío por separado |
| `app/Http/Controllers/Coordinacion/IndicadoresController.php` | M | **R02** | EXP-12 | Notas de «fase» fuera del payload |
| `public/build/**` (7 archivos) | compilado | R01 (idéntico) | todos | Vite 8.3.5 portable, `ANFECA_SIN_FUENTES_REMOTAS=1` |

SHA-256 individual: `SHA256_ARCHIVOS.txt`. Diferencial acumulativo: `DIFERENCIAL_ACUMULATIVO_vs_BASELINE_77bd071.diff`. R01→R02: `DIFERENCIAL_R01_a_R02.diff` (6 archivos). Archivo de config tocado: ninguno.

## Dependencias
Ninguna respecto de TAR anteriores. Base requerida: el código maestro 77bd071 (8097).
