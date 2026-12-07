# Matriz de diferencias — 280 archivos del 8097 vs rama de Claude

Referencia: `referencia/anfeca-8097-20261207` (SHA-256 del TAR 511430b9…825ee6, 280 archivos verificados). Comparación contra `integracion/anfeca-cierre-coordinacion` @ 8d4433b.

Resumen: idénticos 237 · diferentes 36 (incluye solo-espacios) · ausentes en Claude 7 · nuevos exclusivos de Claude: ver `NUEVOS_EXCLUSIVOS_CLAUDE.txt`.

| Archivo | Clasificación | Disposición |
|---|---|---|
| `app/Http/Controllers/Coordinacion/CertificadosController.php` | DIFERENTE | ADOPTADO 8097 (index con folio canónico/operativo y cálculo; corregir con folio_operativo) |
| `app/Http/Controllers/Coordinacion/CoordinadoresController.php` | DIFERENTE | FUSIONADO: normalización NombrePropio del 8097 + liga por hash rotado y nueva_liga de Claude |
| `app/Http/Controllers/Coordinacion/EvaluacionesController.php` | AUSENTE_EN_CLAUDE | RECUPERADO (pantalla preliminar, sin reglas nuevas) |
| `app/Http/Controllers/Coordinacion/ExpedienteController.php` | DIFERENTE | ADOPTADO 8097 (recepción física: confirmarRecepcion y datos) |
| `app/Http/Controllers/Coordinacion/IndicadoresController.php` | DIFERENTE | CLAUDE conservado (seis indicadores con/sin folio) |
| `app/Http/Controllers/DatoRefrendoController.php` | DIFERENTE | FUSIÓN en bloque de correcciones (AUD-04/05) |
| `app/Http/Controllers/FormacionAcademicaController.php` | DIFERENTE | CLAUDE conservado (consulta de enviada sin datos de refrendo) |
| `app/Http/Controllers/RegistroCompletadoController.php` | DIFERENTE | FUSIÓN en bloque de correcciones (AUD-01/02) |
| `app/Http/Controllers/SeleccionCertificacionController.php` | DIFERENTE | FUSIÓN en bloque de correcciones (AUD-01/11) |
| `app/Notifications/EnlaceActivacionCoordinador.php` | DIFERENTE | FUSIÓN en bloque de correcciones (liga 24 h) |
| `app/Providers/AppServiceProvider.php` | DIFERENTE | CLAUDE conservado (binding del repositorio de incidencias) |
| `app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php` | DIFERENTE | FUSIÓN en bloque de correcciones (liga 24 h) |
| `app/Services/Anfeca/ConsultaAntecedentesVigentes.php` | DIFERENTE | Solo espacios |
| `app/Services/Anfeca/ConsultaRefrendo.php` | DIFERENTE | FUSIÓN en bloque de correcciones (AUD-03/04) |
| `app/Services/Anfeca/PersistenciaAntecedentes.php` | DIFERENTE | CLAUDE conservado y ampliado (la referencia conserva restricción de entorno de pruebas) |
| `app/Services/Anfeca/ProcedenciaCertificados.php` | DIFERENTE | CLAUDE conservado (almacén privado, pendiente/confirmada; la referencia usa storage_path y base fija) |
| `app/Services/Coordinacion/AdministracionCoordinador.php` | DIFERENTE | CLAUDE conservado (sin contraseña visible) |
| `app/Services/Coordinacion/CorreccionCertificados.php` | DIFERENTE | CLAUDE conservado (almacén privado y recuperación de pendientes) |
| `app/Services/Coordinacion/RecepcionDocumental.php` | DIFERENTE | FUSIONADO: filtrarCompletas y CO estricta (ID 9) del 8097 + estado de cuenta alineado |
| `app/Services/Coordinacion/RegistroCoordinador.php` | DIFERENTE | CLAUDE conservado (liga de activación) |
| `app/Services/Coordinacion/SeguimientoCertificaciones.php` | DIFERENTE | ADOPTADO 8097 (pendientes de entrega física) |
| `config/anfeca_8088.php` | DIFERENTE | CLAUDE conservado (banderas apagadas, almacén privado, CO) |
| `config/anfeca_coordinacion.php` | DIFERENTE | ADOPTADO 8097 en el menú (Evaluaciones con ruta); orden de Claude conservado |
| `public/build/manifest.json` | DIFERENTE | REGENERADO desde fuentes integradas |
| `public/css/coordinacion.css` | DIFERENTE | FUSIÓN Vue (estilos a CSS compartido) |
| `public/js/coordinacion-nombre-propio.js` | AUSENTE_EN_CLAUDE | RECUPERADO exacto en docs/conciliacion-vue/recuperados-8097; reglas portadas a utilidades/nombrePropio.js |
| `public/js/coordinacion-validaciones.js` | AUSENTE_EN_CLAUDE | RECUPERADO exacto; reglas portadas a utilidades/validacionesCaptura.js y composable useCampoValidado |
| `resources/js/components/DatosRefrendo.vue` | DIFERENTE | ADOPTADO 8097 (leyenda dinámica, AUD-09) |
| `resources/js/components/SeleccionCertificacion.vue` | DIFERENTE | FUSIÓN: 8097 + notificación a Coordinación de Claude |
| `resources/views/coordinacion/certificados.blade.php` | DIFERENTE | MIGRADO a Vue |
| `resources/views/coordinacion/coordinadores.blade.php` | DIFERENTE | MIGRADO a Vue |
| `resources/views/coordinacion/evaluaciones.blade.php` | AUSENTE_EN_CLAUDE | RECUPERADO (pantalla preliminar; excepción inventariada) |
| `resources/views/coordinacion/expediente.blade.php` | DIFERENTE | MIGRADO a Vue |
| `resources/views/coordinacion/layout.blade.php` | DIFERENTE | CLAUDE conservado (sin script global: validaciones en Vue) |
| `resources/views/coordinacion/partials/barra-usuario.blade.php` | DIFERENTE | MIGRADO a Vue (campana) |
| `resources/views/coordinacion/partials/correccion-estudio.blade.php` | DIFERENTE | MIGRADO a Vue |
| `resources/views/coordinacion/partials/edicion-certificado.blade.php` | AUSENTE_EN_CLAUDE | MIGRADO a Vue (no se conservan scripts que muevan nodos) |
| `resources/views/coordinacion/partials/edicion-en-campo.blade.php` | AUSENTE_EN_CLAUDE | MIGRADO a Vue (no se conservan scripts que muevan nodos) |
| `resources/views/coordinacion/partials/edicion-formacion.blade.php` | DIFERENTE | MIGRADO a Vue |
| `resources/views/coordinacion/partials/formacion-en-campo.blade.php` | AUSENTE_EN_CLAUDE | MIGRADO a Vue (no se conservan scripts que muevan nodos) |
| `resources/views/coordinacion/partials/recepcion-fisica.blade.php` | DIFERENTE | MIGRADO a Vue |
| `resources/views/coordinacion/seguimiento.blade.php` | DIFERENTE | CLAUDE conservado (enlace a bandeja) |
| `routes/web.php` | DIFERENTE | FUSIONADO: rutas del 8097 (evaluaciones, recepcion, corregir) + rutas de Claude (incidencias, bandeja) |

Los 237 archivos idénticos están en `MATRIZ_280_ARCHIVOS.tsv` (columna 2 = IDENTICO) y no requieren acción.
