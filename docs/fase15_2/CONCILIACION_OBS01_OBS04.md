# Fase 15.2 · Conciliación definitiva OBS-01..OBS-04

Evidencia auténtica recibida: `ANFECA_CONCILIACION_COMPLETA.tar.gz` (SHA-256 `d1cb864c7ac8a149e3f53227e0fc34bd7da2af5689cd0752c2a9cafd490e34b9`, verificado).
Contiene `8097/` (10 archivos de `/var/www/ANFECA_8097`), `CANDIDATO/` (10 archivos del candidato Fase 15 recuperado) y `EVIDENCIAS/`.

## 1. Validación independiente del adjunto

| Control | Resultado |
|---|---|
| SHA-256 del TAR contra el `.sha256` adjunto | OK |
| 20 archivos contra `EVIDENCIAS/SHA256SUMS` (recalculados aquí) | 20/20 OK |
| `8097/` frente a `CANDIDATO/` (hash por archivo) | 10/10 **idénticos** entre sí; `DIFERENCIAS.diff` vacío |
| Ruta correcta de OBS-01 | `resources/js/components/SeguimientoRegistros.vue` (**no** existe en `components/coordinacion/`: `LOCALIZACION_OBS01.txt` lo confirma «AUSENTE») |
| `seguimiento.blade.php`, `seguimiento-detalle.blade.php` | recuperados; **idénticos** a los de la rama (sin cambios) |

Que los dos orígenes coincidan **no** se tomó como prueba de que OBS-01..04 estén completas: cada archivo se cotejó contra la rama (= RC1) y se clasificó.

## 2. Cotejo archivo por archivo (autentico 8097 ↔ rama/RC1)

| Archivo | Frente a RC1 / rama | Clasificación | Decisión |
|---|---|---|---|
| `SeguimientoRegistros.vue` | difiere (+19/−3) | **OBS-01 auténtico**: etiqueta «Situación del registro», columna «Estado de solicitud» con insignia del estado general (En borrador/Enviado/Completado; «Sin solicitud» neutra) y estilo verde de *completado* | **Portado** (3 cambios exactos; el resto idéntico a la rama) |
| `app/Services/Coordinacion/SeguimientoRegistros.php` | difiere (+5/−31) | OBS-01 auténtico: campo `estado_general` por fila. Las 31 líneas «faltantes» son **H-20** (`CLAVES_JSON`, `json()`) que el 8097 no tiene | **Portado solo `estado_general`**; H-20 conservado |
| `EvaluacionesTabla.vue` | difiere (+314/−91) | **OBS-04 auténtico** (capa visual) mezclado con una versión **previa** de las reglas (sin máximo 5 000, sin resultado/fecha/hora recargados, sin `ev-error-campo`, sin Enter para confirmar) | **Portada solo la capa visual** (raíz `ev-homologada`, `coord-tabla`, columna de acciones con `coord-boton`, insignia `coord-insignia ev-resultado`, clase `ev-dictamen`); **reglas de evaluación conservadas** |
| `EvaluacionesController.php` | difiere (+131/−68) | 8097 = versión **preliminar** (sin `resultado`, `fecha`, `hora`, `parametros`, `registrada`); la rama es posterior (Fase 14, H-07..H-15) | **No se reemplaza** (sustituirlo eliminaría reglas); sin cambios funcionales de OBS que portar |
| `resources/js/app.js` | difiere (+1/−1) | OBS-02: **solo cambia el orden del `import`** de `EvaluacionesTabla`; el montaje es el mismo | **Sin cambio** (OBS-02 confirmado ya presente) |
| `routes/web.php` | difiere (+7/−5) | OBS-02: rutas GET/POST de evaluaciones idénticas en destino/nombre; la rama añade `throttle:30,1` (seguridad) y la ruta `seguimiento.json` (H-20) | **Sin cambio**; H-20 conservado |
| `public/css/coordinacion.css` | difiere (+30/−26) | El 8097 **no** tiene H-06 (`.coord-layout`, medidas de encabezado) ni H-02 (menú 290 px). Contiene reglas `.coord-menu-item.pendiente` / `.coord-etiqueta-pendiente` y menú 250 px (estado **anterior** a H-02) | **Sin cambio**; ver §4 (menú «pendiente») |
| `public/build/manifest.json` | difiere | Artefacto de compilación del 8097 (hashes de recursos propios) | **No reutilizable** (compilación incompatible con el código integrado); se **regeneró** la compilación (§3) |
| `seguimiento.blade.php`, `seguimiento-detalle.blade.php` | idénticos | Sin cambios | Sin acción |

### Clasificación solicitada

| Categoría | Elementos |
|---|---|
| Cambios auténticos del 8097 | OBS-01 (columna/etiqueta/insignia estado general en Vue y servicio); OBS-04 (capa visual de `EvaluacionesTabla`) |
| Ya presentes en RC1 | OBS-02 (registro de `EvaluacionesTabla` en `app.js`; rutas GET/POST); `seguimiento*.blade.php`; OBS-03 (script de verificación de recursos Vite) |
| Cambios H-20 (se conservan) | `CLAVES_JSON` y `json()` del servicio; ruta `seguimiento.json`; `estadoGeneral()`; etapas JSON |
| Cambios H-06 (se conservan) | `.coord-layout`, medidas del encabezado en `coordinacion.css` |
| Conflictos resueltos | Controlador/Vue de evaluaciones: el 8097 trae reglas **previas**; se prefirió la rama y se portó solo la capa visual |
| Funcionalidad pendiente de recuperar | Ver §4 |
| Dependencias adicionales | Ninguna nueva (se reutilizan `coord-boton`, `coord-insignia`, `coord-tabla` ya existentes en `coordinacion.css`) |

## 3. Vue/Vite

* Compilación regenerada con el código integrado (`ANFECA_SIN_FUENTES_REMOTAS=1 npx vite build` + restauración de fuentes locales).
* No se reutilizó ninguna compilación del 8097 (`app-DXZLNN0F.js` / `app-CTG7TeZV.css` corresponden a otro código fuente).
* Montaje: sin cambios (`data-vue` / `montarComponentes`); OBS-02 verificado por prueba de navegador.

## 4. Evidencia faltante (nombrada, sin reconstruir)

| Archivo del 8097 no incluido | Funcionalidad afectada | Impacto |
|---|---|---|
| `app/Http/Controllers/Coordinacion/SeguimientoController.php` | Proyección JSON de `estado_general` hacia el Vue (`api()` usa una lista cerrada de campos) | OBS-01 **no funcionaría** sin una línea que exponga `estado_general`. Se añadió **una sola línea** (`'estado_general' => $r['estado_general'] ?? null`), **inferida** del contrato entre el Vue y el servicio auténticos. **Debe cotejarse** con el controlador del 8097 en la validación institucional |
| `resources/views/coordinacion/layout.blade.php` (y parciales de menú) | Elementos de menú «pendiente» (`.coord-menu-item.pendiente`, `.coord-etiqueta-pendiente`) presentes en el CSS del 8097 | No son OBS-01..04 ni están en el alcance autorizado (Evaluadores/asignaciones suspendidos). **No se porta**; se documenta |
| `public/css/vistas/coordinacion_evaluaciones.css` del 8097 | Estilos globales de evaluaciones | No incluido; la rama conserva el suyo y la capa portada es autosuficiente (CSS con alcance del propio componente) |

Las tres carencias **no bloquean** OBS-01..04 salvo la primera, que se resolvió con una línea mínima y trazable; por eso se declara explícitamente como **inferencia pendiente de cotejo** y **no** como equivalencia probada.
