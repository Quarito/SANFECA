# Comparación visual y funcional con 8086 (ANFECA_ENSAYO), pantalla por pantalla

## Referencia y método

- **Frontend de 8086 en Git**: release `0d3ad60` (artefacto aprobado `anfeca8086_0d3ad60.tar.gz`; conmutación `2563e93`),
  que incluye el frontend de `ensayo/principal` y de `desarrollo/modulo-coordinacion`.
- **Código realmente desplegado**: se confirma en el servidor con `scripts/anfeca_8090/servidor/10_9_comparar_frontend_8086.sh`
  (solo lectura). El script compara la huella Git de cada archivo de interfaz de `/var/www/ANFECA_ENSAYO` y del release
  activo de `/var/www/ANFECA_8086` contra el commit de 8090, y captura las pantallas **públicas** de ambos ambientes a
  tres anchos. No inicia sesión en 8086 ni crea datos.
- **Rama de 8090**: la interfaz de 8086 **se conserva** (no se sustituyó por pantallas genéricas). Solo cambia lo que exige
  la persistencia directa en PostgreSQL o lo que se instruyó.

Archivos de interfaz frente a `0d3ad60`, en la simulación local del script: **65 idénticos, 19 distintos, 6 solo en 8090,
0 solo en 8086**. La recuperación de contraseña agrega `nueva-password.blade.php`. Son idénticos todos los archivos de:
- `public/css` y `resources/css` (estilos, tonos, indicadores verdes);
- imágenes;
- vistas y componentes de coordinación;
- acuse PDF;
- guía.

## Solicitantes

| Pantalla | Archivos | Frente a 8086 | Motivo | Verificación en navegador (lab) |
|---|---|---|---|---|
| Login | `auth/login.blade.php` | Encabezado «SISTEMA DE»; misma imagen institucional (`ANFECA.jpg.jpeg`, `0d3ad60`) | Instrucción | 3 anchos, sin desborde |
| Registro | `registro/datos-personales.blade.php`, `DatosPersonales.vue`, `composables/codigoPostal.js` | Igual + consulta SEPOMEX de la Fase 9 (CP → entidad, municipio y colonias) | Domicilio validado contra el catálogo | 12/12 CP + 3 anchos |
| Recuperación de contraseña | `auth/recuperar-password`, `recuperacion-enviada`, `nueva-password` | Misma presentación. El enlace lleva el token en el fragmento; la pantalla lo valida antes de mostrar el formulario | Seguridad sin broker | R1–R10 + 3 anchos |
| Panel principal | `panel.blade.php`, `sidebar-certificacion` | Igual. Menú e indicadores leen `persona`/`solicitud` | Persistencia directa | 3 anchos |
| Datos personales / Mis datos | `solicitante/mis-datos.blade.php`, `ActualizarDatos.vue` | Igual. Al modificar se pide revalidar el CP. Se muestran calle, números y entidad | El CP, la colonia y el municipio no se persisten | 3 anchos |
| Domicilio SEPOMEX | ídem | Interfaz de la Fase 9 recuperada | — | Flujo completo **pendiente** (domicilio incompleto) |
| Autorización | `mis-datos.blade.php` | Igual | — | 3 anchos |
| Certificación, primera vez | `registro/certificacion.blade.php` | Igual (encabezado) | — | 3 anchos |
| Refrendo | `registro/refrendo.blade.php` | Igual (encabezado) | — | 3 anchos |
| Formación académica | `registro/formacion-academica.blade.php`, `FormacionAcademica.vue` | **Origen y último grado: misma distribución.** La institución pasa a `InstitucionProcedencia.vue` | Consulta por número de afiliación; ficha dinámica compacta en azul, etiqueta y valor en una línea, solo campos con valor | 3 anchos |
| Instituciones | `InstitucionProcedencia.vue` (nuevo) | Sustituye la lista desplegable precargada por la búsqueda por afiliación | Catálogo real completo | 3 anchos |
| Licenciaturas y posgrados | `FormacionAcademica.vue` | Igual. Fuente: `estudio_profesional` | Sin JSON | 11/11 catálogos |
| Documentación académica y probatoria | `registro/documentos-probatorios.blade.php` | Igual (encabezado) | — | 3 anchos |
| Aceptación y compromiso | `registro/aceptacion-compromiso.blade.php` | Igual (encabezado) | — | 3 anchos |
| Finalización | `registro/completado.blade.php` | Igual (encabezado); folio y mensaje | — | 3 anchos + folio |
| Acuse PDF | `registro/acuse-recepcion.blade.php` | **Idéntico** a 8086 (marcas «X» de documentos recibidos, «No aplica», folio, datos y certificación) | — | PDF válido |
| Control de inactividad | `partials/control-sesion.blade.php`, `sesion/*` | Nuevo (Fase 9): aviso, cuenta regresiva y cierre | Instrucción | 13/13 + 22/22 |

## Coordinación (vistas y componentes idénticos a 8086)

| Elemento | Archivos | Verificación en navegador (lab) |
|---|---|---|
| Dashboard de seis tarjetas | `coordinacion/inicio.blade.php`, `CoordinacionInicio.vue` | 6 tarjetas, 3 anchos |
| Cuatro paneles de distribución (zona, institución, certificación, tipo de trámite) | ídem | 4 paneles |
| Bandeja: numeración de filas, filtros, orden | `solicitudes.blade.php`, `BandejaSolicitudes.vue` | Consecutivo 1..n, ≥2 filtros |
| Detalle, ficha del solicitante, formación (fichas de igual altura, compactas), documentación, visor PDF/JPG/PNG | `expediente.blade.php`, `partials/documento.blade.php` | 3 anchos |
| Seguimiento de registros, borradores, etapas y avances | `seguimiento*.blade.php` | 3 anchos |
| Coordinación nacional y regional; restricción por zona | `AlcanceZona` (servidor) | Fuera de zona: no listada y 404 |

## Elementos generales

Son idénticos a 8086:
- identidad institucional, barra superior, menú lateral y pie de página;
- indicadores verdes;
- CSS y diseño responsivo.

El encabezado dice «SISTEMA DE» en todas las vistas activas. Vue, Blade y JavaScript se conservan; solo cambian los
puntos de la tabla anterior.

## Pendiente

- Ejecutar `10_9_comparar_frontend_8086.sh` en el servidor para confirmar que el código real de
  `/var/www/ANFECA_ENSAYO` y del release activo coincide con `0d3ad60`. Si aparecen archivos `DISTINTO` o `SOLO_8086`
  ajenos a esta tabla (cambios hechos directamente en el servidor), se incorporan a la rama antes de liberar.
- La validación de las pantallas autenticadas contra 8086 la hace una persona desde el navegador
  (`GUIA_PRUEBAS_NAVEGADOR_8090.md`), porque no se inicia sesión en 8086 desde scripts.
- «X innecesaria» del acuse: no se identificó. El acuse es idéntico al de 8086 y su «X» marca los documentos recibidos.
  Queda como **ajuste visual pendiente de validación desde navegador** (no bloquea).
