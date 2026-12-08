# H-17 · Diagnóstico de depuración (solo diagnóstico: **no se eliminó ni refactorizó nada**)

Método: escaneos estáticos de la rama `integracion/anfeca-h20-1.0.8` (referencias cruzadas entre rutas, vistas, componentes Vue, CSS y servicios; conteos de tamaño y de reglas). Es evidencia de **laboratorio/estática**; cada candidato requiere confirmación antes de actuar. Ninguna acción se ejecutó.

## 1. Hallazgos por categoría
### 1.1 Código y archivos probablemente obsoletos (candidatos, a confirmar)
| Candidato | Evidencia | Riesgo de retirarlo | Recomendación |
|---|---|---|---|
| `resources/views/registro/acuse-recepcion.blade.php` (583 líneas) | Sin referencias en `app/`, `routes/` ni vistas; el acuse lo genera `GeneradorAcuse` (sin Dompdf ni vistas). Último cambio: H-023..H-027 | **Solicitantes en producción** (acuse): confirmar con prueba de acuse antes | Conservar hasta una prueba de regresión del acuse; retirar en una fase autorizada |
| Dependencia `barryvdh/laravel-dompdf` (`composer.json`) | Ningún `use`/llamada en `app/`; solo comentarios «no utiliza Dompdf» | Cambia `vendor` y `composer.lock` | Evaluar retirada con autorización; reduce paquete (~32 MB) |
| `resources/views/welcome.blade.php` | Sin referencias | Bajo | Retirar en limpieza posterior |
| CSS sin `<link>`: `anfeca-avisos-compactos.css`, `anfeca-datos-acciones-v1.css`, `datos-personales.css` | Sin referencia en vistas ni en `app/` (el `.js` homónimo sí existe) | Bajo/medio (puede cargarse dinámicamente) | Verificar en navegador; retirar tras confirmar |
| Vistas de previsualización (`preview/compromiso`, rutas `preview.*`) y `prototipos/revision-documental` | Solo con `APP_ENV=local` o `ANFECA_COORDINACION_PROTOTIPOS` (apagado) | Bajo (no se sirven en producción) | Mantener aisladas; documentado |
| `public/js/coordinacion-nombre-propio.js` y `coordinacion-validaciones.js` (solo en el TAR 1.0.7) | Portados a Vue (`validacionesCaptura.js`, `useCampoValidado`) y sin referencias | Bajo | No reincorporar a la rama; decidir si el TAR los conserva |
| **Scripts heredados `scripts/anfeca*` (~213 archivos)** | 192 de ellos viajaron en el candidato 1.0.7 de Fase 14; 36 contienen `DROP`/`DELETE`/`TRUNCATE`/`rm -rf` (incluye `*revertir*`, `*respaldo*`, importaciones) | **Alto para el paquete**: el TAR institucional 1.0.7 **no** incluye ninguno (0 archivos en `scripts/`) | **Corrección pendiente para el próximo paquete:** excluir `scripts/anfeca*` (salvo `scripts/operacion`, solo lectura/destino nuevo) |

### 1.2 Duplicación de lógica (misma regla en varios lugares)
| Regla | Dónde está repetida | Riesgo | Propuesta (no ejecutada) |
|---|---|---|---|
| **Estado general / completitud de la solicitud** | `EstadoSolicitud` (7/8/9), `ConsultaSolicitudes` (SQL `estado_admin`), `SeguimientoRegistros::evaluar` (clasificación y etapas), `RecepcionDocumental::estado/filtrarCompletas`, `SolicitudesController` (filtros) | Divergencia entre bandejas y evaluación (ya hubo que sincronizarlas en H-12/H-20) | Un único servicio de estado con una consulta SQL compartida |
| **Completitud documental/formación** | `RequisitosFormacion`, `DocumentosAplicables::integridadElectronica`, cierre en `SeguimientoRegistros::evaluar`, resumen `cargaDocumental` dentro de `ExpedienteController`, comprobaciones de `RegistroCompletadoController` | Criterios distintos para «completo» según la pantalla | Consolidar en `DocumentosAplicables`/`RequisitosFormacion` |
| **Autorización de coordinación** | Verificaciones `esNacional` + Gate repetidas en `EdicionAdministrativa`, `RevisionDocumental`, `CorreccionCertificados`, `RecepcionDocumental::autorizar`, controladores | Un cambio de política exige tocar ≥ 8 sitios | Policies/Gates con nombre por capacidad |
| **Evidencia JSON atómica** | `AlmacenPrivado` usado por 5 servicios con protocolos «pendiente→confirmado» distintos (etapas, procedencia, auditoría, transferencias, incidencias) | Recuperación heterogénea (ver DT-002) | Interfaz común de evidencia (DT-001/DT-002) |
| Utilidades de fecha/texto | `momento()` en `Tramites` y `EtapasSolicitud`; `limpiarTexto`/`canonico` en `IncidenciasAntecedentes` | Bajo | Helpers compartidos |

### 1.3 Responsabilidades mal distribuidas (Vue / Blade / Laravel)
| Hallazgo | Evidencia | Observación |
|---|---|---|
| **Armado de datos en Blade** | `coordinacion/expediente.blade.php` (281 líneas) construye en `@php` los arreglos de props de `ExpedienteFichaSolicitud/Formacion` (etiquetas, URLs, tokens, filas) | Debería ser un *view model* en Laravel; la política vigente limita Blade a estructura y montaje (excepciones justificadas por la migración Vue) |
| Controladores gruesos con presentación | `ExpedienteController` (~600 líneas: etiquetas, tokens, filtrado de documentos, resumen de carga); `EvaluacionesController` arma filas de presentación | Extraer a servicios/view models; no hay lógica de negocio nueva, pero mezcla de responsabilidades |
| Vistas largas con lógica | `certificados.blade.php` (360), `registro/formacion-academica` (430), `registro/completado` (332), `registro/certificacion` (219) | Solicitantes (producción): **no tocar** sin plan de regresión |
| Scripts inline remanentes | 4 `<script>` en vistas: `partials/control-sesion`, `registro/formacion-academica`, `registro/completado`, `preview/compromiso` | Justificados por Solicitantes en producción (PROD-SOL-001); migrar con autorización |
| Reglas de negocio en configuración | `config/anfeca_8088.php`: `convocatorias_reglas`, `documentos_articulo`, catálogos de nombres | Reglas que dependen de decisiones institucionales viven en un arreglo de configuración (ver H-16 A4/A6) |

### 1.4 Estilos y scripts redundantes
- **Capas de parches CSS:** 27 hojas en `public/css`; `anfeca-compacto-v4.css` acumula **241** `!important`, y conviven `anfeca-layout-compacto`, `-v3`, `compacto-v4`, `mis-datos-compacto-v6`, `tipografia-global`: reglas que se anulan entre sí por orden de carga. H-06 añadió un bloque pequeño en `coordinacion.css` para no tocar las hojas compartidas de Solicitantes (producción).
- **Estilos por vista** en `public/css/vistas/*` y hojas de componentes (`estilos.css`): aceptable, pero sin criterio único.
- **JS:** `public/js` contiene un solo archivo; el resto es Vue (35 componentes, todos con montaje o uso — no se encontraron componentes huérfanos).
- **Rutas de almacenamiento heterogéneas:** acuses con ruta fija (`storage_path`) frente a `ANFECA_ALMACEN_PRIVADO` (DT-002 #7/#8).

## 2. Lo que NO se encontró
Componentes Vue sin uso (35/35 referenciados); Password Broker, ANUIES o PDM activos (apagados/ausentes); rutas de prototipo expuestas fuera de `local`.

## 3. Priorización propuesta (no ejecutada; requiere autorización por riesgo a Solicitantes)
1. **Paquete:** excluir `scripts/anfeca*` del TAR (corrige un hallazgo propio del candidato 1.0.7 de Fase 14). — *Bajo riesgo, alta prioridad.*
2. Prueba de regresión del acuse y retirada de `acuse-recepcion.blade.php` y de la dependencia Dompdf.
3. Unificar el estado general y la completitud documental en un servicio.
4. Mover el armado de props de `expediente.blade.php` y `ExpedienteController` a view models.
5. Consolidar CSS compartido en una hoja por capa (con captura visual de Solicitantes antes/después).
