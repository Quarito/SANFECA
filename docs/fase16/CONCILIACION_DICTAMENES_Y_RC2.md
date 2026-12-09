# Fase 16 · Conciliación del módulo de Dictámenes y cierre de observaciones RC2

Evidencia: `ANFECA_CONSOLIDACION_DICTAMENES.tar.gz` (SHA-256 `888e7db9175bca42ea2773709c97e8167f046454da1977b7f052e85eeb12dea4`, verificado OK). 18/18 archivos coinciden con `SHA256SUMS` (`docs/fase16/EVIDENCIA_8097_SHA256SUMS.txt`). Recuperados del ambiente activo 8097.

## 1. Cierre de observaciones de RC2 (con `REFERENCIA_8097`)
| Observación | Cotejo | Resolución |
|---|---|---|
| Inferencia `estado_general` en `SeguimientoController::api` | El 8097 expone `'estado_general' => $r['estado_general']` y `'etapas' => $r['etapas']` | **Resuelta**: la línea inferida era equivalente; se alineó con el 8097 (y se añadió `etapas`). Se conserva el método `json()` de H-20, que el 8097 no tiene |
| Layout | Solo difiere la versión del CSS (`?v=15` del 8097 frente a `?v=16` de H-06) | Sin cambio; H-06 preservado |
| Menú y configuración de Coordinación | El 8097 conserva las opciones «Dictamen», «Actas» y «Reportes» sin ruta (deshabilitadas) y el parcial las muestra; nuestra rama aplica H-01 (solo opciones operativas, 6 opciones) | **Selectivo**: se añadió «Dictamen» en la posición institucional (tras Evaluaciones) **sin ruta**, por lo que permanece oculto (H-01) mientras `ANFECA_DICTAMENES_DEMO=false`; con la bandera activa el parcial lo convierte en «Dictámenes» con su ruta. «Actas» y «Reportes» no se reintroducen (fuera de alcance; H-01) |
| CSS de Evaluaciones (`coordinacion_evaluaciones.css`) | El 8097 es un subconjunto: nuestro archivo solo **añade** 12 líneas (`ev-num`, `ev-ayuda`, `ev-entrada`, `ev-error-campo`, `ev-puntos`, `ev-resultado`, `ev-aprobado`, `ev-no-aprobado`, `ev-pendiente`, `ev-acciones-modal`) y no omite ninguna del 8097 | Sin cambio (la rama es superconjunto) |
| `app.js` y `routes/web.php` | Solo difieren por lo ya conciliado (orden de `import`, `throttle`, ruta `seguimiento.json`) y por Dictámenes | Ver §2 |
| Origen de los parámetros de evaluación | `config/anfeca_coordinacion.php` del 8097 **no contiene** parámetros de evaluación | Mínimo **2 000** confirmado por la responsable del desarrollo; máximo **5 000** de la referencia documental ANFECA 2026, pendiente de verificar contra la convocatoria vigente (`CONVOCATORIA.CONV_PUNTUACION_MAX` no refleja esta escala). Se introdujeron en la Fase 14 (`a3c77a7`) bajo `anfeca_coordinacion.evaluacion.{minimo,maximo,modalidades_sin_puntuacion}`; `modalidades_sin_puntuacion` vacío (decisión institucional H-10 pendiente) |

## 2. Integración de Dictámenes (11 archivos, copiados sin modificar)
`DictamenesDemoController`, `GeneradorDictamen`, `MetricasDictamen`, `MuestrasDictamen`, `PlantillasDictamen`, `config/anfeca_dictamenes.php`, dos logotipos PNG, `DictamenesDemo.vue`, `dictamenes-demo.blade.php`, `routes/dictamenes-demo.php`.

Conciliación **selectiva** (no se sustituyeron archivos completos):
* `resources/js/app.js`: se añadió únicamente el bloque de montaje de `DictamenesDemo` (idéntico al del 8097).
* `routes/web.php`: se añadió únicamente `require __DIR__.'/dictamenes-demo.php';` al final.
* `config/anfeca_coordinacion.php` y `partials/menu.blade.php`: ver §1. **No** se crea una segunda opción de menú.

Propiedades verificadas: generación con PHP nativo (`PdfNativo`) sin dependencias nuevas; `ANFECA_DICTAMENES_DEMO=false` por omisión (pantalla y PDF responden 404); solo dos rutas GET con `auth` y `coordinacion`; botón «Emitir dictamen» deshabilitado; sin persistencia, sin folios, sin tablas.

## 3. Pruebas institucionales aportadas (no repetidas aquí como propias)
Laravel 13.42.0; PHP CLI 8.5.12; Node 24.22.1; npm 11.19.1; Vite 8.3.5; 12/12 controles del generador PDF; seis PDF generados y revisados; 13/13 recursos Vite por HTTP e integridad; dos rutas protegidas; `GeneradorAcuse`, `PublicacionAcuse` y `PdfNativo` intactos; login HTTP 200; PostgreSQL sin modificaciones.
Las pruebas de laboratorio propias se listan en `RESULTADOS_PRUEBAS.md`.
