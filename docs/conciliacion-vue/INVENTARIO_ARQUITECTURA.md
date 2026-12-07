# Inventario de arquitectura — antes y después (Blade / Vue)

Base «antes»: rama `integracion/anfeca-cierre-coordinacion` @ 8d4433b. «Después»: rama `integracion/anfeca-conciliacion-vue`.

| Métrica | Antes | Después |
|---|---|---|
| Plantillas Blade | 50 | 43 |
| Blade con `<script>` de comportamiento incrustado | 10 | 4 |
| Blade con `<style>` incrustado | 11 | 1 |
| Componentes Vue (archivos .vue en resources/js/components) | 21 | 35 |
| Componentes Vue de Coordinación (components/coordinacion) | 1 | 13 |
| Componentes compartidos (components/compartidos) | 0 | 2 |
| Módulos JS imperativos que movían nodos del DOM (panelEdicion.js, buscadorEstudios.js) | 2 | 0 |
| Utilidades/composables nuevos | — | `utilidades/validacionesCaptura.js`, `composables/useCampoValidado.js`, `composables/useEnvioAdministrativo.js`, `coordinacion/montaje.js` |

## Scripts incrustados que permanecen (excepciones inventariadas)

| Plantilla | Motivo |
|---|---|
| `resources/views/coordinacion/evaluaciones.blade.php` | Pantalla preliminar de Evaluaciones recuperada del 8097 (reglas pendientes de definición institucional). |
| `resources/views/partials/control-sesion.blade.php` | Control de sesión transversal (seguridad; configuración JSON + temporizador). Se mantiene para no alterar la seguridad en producción. |
| `resources/views/preview/compromiso.blade.php` | Ruta de vista previa (simulación), no productiva. |
| `resources/views/registro/acuse-recepcion.blade.php` | Plantilla del PDF del acuse (estilos para el generador; no interactiva). |
| `resources/views/registro/completado.blade.php` | Solicitantes (producción 1.0.5): cierre automático de sesión tras el acuse; no se reescribe (PROD-SOL-001). |
| `resources/views/registro/formacion-academica.blade.php` | Solicitantes (producción 1.0.5): aviso de cambios pendientes; no se reescribe (PROD-SOL-001). |

## Estilos incrustados movidos a CSS externo

Se movieron a `public/css/vistas/*.css` (sin cambiar el orden de la cascada): coordinacion_evaluaciones.css, partials_control-sesion.css, registro_formacion-academica-1.css, registro_formacion-academica-2.css, registro_formacion-academica-3.css, registro_formacion-academica-4.css, registro_formacion-academica-5.css, registro_formacion-academica-6.css, registro_formacion-academica-7.css, registro_refrendo.css, solicitante_mis-datos-1.css, solicitante_mis-datos-2.css, solicitante_mis-datos-3.css, welcome.css.

## Blade migrados a puntos de montaje Vue (Coordinación)

- `certificados`, `coordinadores`, `antecedentes-pendientes`, `expediente` (fichas del solicitante, de la solicitud y de la formación), `partials/recepcion-fisica`, `partials/historial-acuse`, `partials/documento` (sustitución académica), `partials/barra-usuario` (campana) y `auth/nueva-password`.
- Retirados: `edicion-personal`, `editor-compacto`, `edicion-certificacion`, `edicion-formacion`, `cambio-modalidad`, `correccion-antecedente`, `correccion-estudio`.

## Criterio

La interacción de Coordinación ya no depende de Blade ni de mover nodos del DOM: Blade entrega `data-vue` + `data-props` (JSON escapado), Vue renderiza y valida (retroalimentación), y Laravel conserva reglas, validaciones definitivas, autorización y transacciones. No se usa `v-html`.
