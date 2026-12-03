# Informe de arquitectura (R05 · rc3): anterior y resultante

## Alcance honesto
Se auditó el código y se refactorizó **lo que las 19 observaciones tocan**. No se hizo una reorganización masiva (el requerimiento y las reglas CAL-020/CAL-021 piden no cambiar reglas funcionales ni el módulo solicitante). Lo no abordado se lista como deuda técnica.

## Antes (línea base R04)
- Coordinación administrativa en Blade con **JavaScript y CSS incrustados** (22 bloques `<style>` y 15 `<script>` en vistas); `editor-compacto` (647 líneas de Blade con script de ~330 líneas que mueve nodos del DOM) y tres scripts casi idénticos de envío `fetch` (modalidad, certificado anterior, corrección de estudio) con `<dialog>` propios.
- Selectores masivos de instituciones (la lista completa se serializaba en la página y en dos ventanas de coordinadores) con filtro por zona en JavaScript.
- Dos mecanismos distintos de selección de título (selectores de la ficha y buscador en cascada de la ventana integral).
- `<dialog>` sin centrado (preflight de Tailwind).
- Comparaciones de identidad (`===`) entre objetos fecha en `EdicionFormacionController`.
- 409 administrativos que terminaban en la página genérica de error.

## Después (rc2)
| Tema | Resultado |
|---|---|
| JS compartido | `resources/js/coordinacion/panelEdicion.js` (envío AJAX único, mensajes en el panel, anti doble envío, restablecimiento del botón en cualquier fallo, exclusión entre operaciones de una misma sección) y `buscadorEstudios.js` (buscador accesible); reemplazan 3 scripts incrustados |
| Vue | `InstitucionProcedencia.vue` (ya usado por el solicitante) se reutiliza en expediente y coordinadores con tres props opcionales; comportamiento del solicitante sin cambios; montaje genérico `.vue-institucion-clave` en `app.js` |
| CSS | Una regla global `dialog[open]` en `resources/css/app.css`; estilos de paneles en `public/css/coordinacion.css`; se retiran los `<style>` incrustados de 3 parciales; versión de la hoja compacta actualizada para evitar caché |
| Blade | 3 `<style>` y 3 `<script>` menos (19 y 12 restantes); 3 parciales de diálogo convertidos en paneles de marcado puro |
| PHP | Servicio nuevo `ClaveInstitucion` (clave → id con una sola coincidencia) usado por formación y coordinadores; controlador de lectura `InstitucionAfiliacionController`; `EdicionFormacionController` gana `mismoValor()` y `mensajesCorreccionEstudio()` y pierde la consulta masiva de instituciones; `AccesoCoordinacion` fija el locale `es`; el manejador global de 409 vive en `bootstrap/app.php` |
| Rutas | +1 ruta de solo lectura dentro del grupo `coordinacion`; las demás rutas y las del solicitante intactas |
| Repositorio | −82 archivos de respaldo sin referencias |

## Duplicidades detectadas
**Eliminadas:** 3 scripts de envío AJAX; 2 selectores de institución + su payload; selector de título duplicado (ficha vs ventana); reglas de centrado por ventana; respaldos. **Conservadas porque son reglas institucionales distintas:** validaciones de modalidad/antecedente (`CorreccionModalidad`), identidad del solicitante, convocatoria y alcance por zona; el catálogo de licenciaturas del solicitante frente al de coordinación (mismo servicio, distinta autorización).

## Deuda técnica pendiente (no se tocó)
`EdicionFormacionController` (1 208 líneas) mezcla coordinación HTTP, reglas y persistencia: separar en servicios; `editor-compacto.blade.php` y `edicion-personal.blade.php` aún mueven nodos del DOM (candidatos a componente Vue); `coordinadores.blade.php` conserva script y estilos incrustados; `formacion-academica.blade.php` conserva 7 `<style>` y un script de protección de cambios (solicitante: CAL-020); transacciones anidadas y concurrencia de acuses sin pruebas de carga; consultas N+1 y código muerto sin análisis estático (no hay PHPStan/Larastan en el entorno).

## Acuses (sin cambios de código en rc2)
Generador PDF nativo conservado (sin Dompdf); verificado: versión nueva solo con cambio real (institución con acentos, ñ, `&` y comillas), sin versiones por operaciones rechazadas o sin cambios, historial y PDF anteriores conservados, folio y fecha de recepción originales, vigente = expediente actual, accesos ajenos 403/404. **No ejecutado:** concurrencia de publicación y recuperación tras fallo.

## Cambios de rc3 (acotados)
- **PROD-SOL-001:** `InstitucionProcedencia.vue` vuelve a ser idéntico a la base; la coordinación usa `components/coordinacion/AdscripcionInstitucional.vue`. Respecto de la base 1.0.6, los archivos del módulo solicitante que difieren son solo visuales: `FormacionAcademica.vue` (posición del número de cédula en la fila y CSS, OBS-106-018; sin cambios en `<script>`), `formacion-academica.blade.php` (parámetro de versión de una hoja CSS) y `public/css/anfeca-compacto-v4.css` (tres columnas, selector `#vue-formacion-academica`). `resources/css/app.css` añade una regla de `<dialog>` (sin diálogos en el solicitante) y `app.js` carga módulos de coordinación que no actúan sin sus elementos.
- **Mensajes:** `MensajesValidacion` (diccionario es de coordinación, registrado solo en rutas de coordinación), manejador de 500 recuperables, texto fijo para 5xx en `panelEdicion.js`, botón «Guardando…» con restablecimiento.
- **Edición académica:** buscador recupera nivel y área; candados de «solo consulta» retirados de lo corregible.
- **Limpieza:** 3 imports sin uso retirados (verificado por búsqueda de nombre en el archivo).
