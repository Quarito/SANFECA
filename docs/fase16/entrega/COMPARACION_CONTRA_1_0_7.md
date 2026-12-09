# Comparación del candidato QA contra el TAR institucional 1.0.7

Paquete: `certificacion_anfeca-1.0.8-rc3-qa.tar.gz` (381 archivos) · TAR 1.0.7: `certificacion_anfeca-1.0.7.tar.gz` (364 archivos). `public/build` se compara aparte (se regenera con Vite).

| Resultado | Archivos |
|---|---:|
| Idénticos | 309 |
| Distintos | 37 |
| Nuevos en el candidato | 20 |
| Solo en el 1.0.7 (no incluidos) | 3 |

## Distintos
- `.gitignore`
- `app/Console/Commands/CargarCatalogosAnfeca.php`
- `app/Http/Controllers/AceptacionCompromisoController.php`
- `app/Http/Controllers/Coordinacion/EvaluacionesController.php`
- `app/Http/Controllers/Coordinacion/ExpedienteController.php`
- `app/Http/Controllers/Coordinacion/IndicadoresController.php`
- `app/Http/Controllers/Coordinacion/SeguimientoController.php`
- `app/Http/Controllers/Coordinacion/SolicitudesController.php`
- `app/Http/Controllers/DatoRefrendoController.php`
- `app/Http/Controllers/DocumentoProbatorioController.php`
- `app/Http/Controllers/FormacionAcademicaController.php`
- `app/Http/Controllers/RegistroCompletadoController.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/Anfeca/AlmacenPrivado.php`
- `app/Services/Anfeca/Catalogo.php`
- `app/Services/Anfeca/Tramites.php`
- `app/Services/Coordinacion/ConsultaSolicitudes.php`
- `app/Services/Coordinacion/CorreccionModalidad.php`
- `app/Services/Coordinacion/DocumentosAplicables.php`
- `app/Services/Coordinacion/EdicionAdministrativa.php`
- `app/Services/Coordinacion/RecepcionDocumental.php`
- `app/Services/Coordinacion/SeguimientoRegistros.php`
- `config/anfeca_8088.php`
- `config/anfeca_coordinacion.php`
- `public/css/coordinacion.css`
- `public/css/vistas/coordinacion_evaluaciones.css`
- `resources/js/app.js`
- `resources/js/components/BandejaSolicitudes.vue`
- `resources/js/components/CoordinacionInicio.vue`
- `resources/js/components/SeguimientoRegistros.vue`
- `resources/js/components/coordinacion/ExpedienteFichaSolicitud.vue`
- `resources/views/coordinacion/evaluaciones.blade.php`
- `resources/views/coordinacion/expediente.blade.php`
- `resources/views/coordinacion/layout.blade.php`
- `resources/views/coordinacion/partials/documento.blade.php`
- `resources/views/coordinacion/partials/menu.blade.php`
- `routes/web.php`

## Nuevos en el candidato
- `VERSION_CANDIDATO.json`
- `app/Console/Commands/AuditarCatalogosAnfeca.php`
- `app/Console/Commands/EtapasAnfeca.php`
- `app/Http/Controllers/Coordinacion/DictamenesDemoController.php`
- `app/Services/Anfeca/EstadoSolicitud.php`
- `app/Services/Anfeca/EtapasSolicitud.php`
- `app/Services/Anfeca/GeneradorDictamen.php`
- `app/Services/Anfeca/MetricasDictamen.php`
- `app/Services/Anfeca/MuestrasDictamen.php`
- `app/Services/Anfeca/PlantillasDictamen.php`
- `app/Services/Anfeca/RepositorioEtapas.php`
- `app/Services/Anfeca/RepositorioEtapasArchivo.php`
- `app/Services/Coordinacion/EvaluacionNumerica.php`
- `config/anfeca_dictamenes.php`
- `resources/dictamenes/logo_anfeca.png`
- `resources/dictamenes/logo_certificacion.png`
- `resources/js/components/coordinacion/DictamenesDemo.vue`
- `resources/js/components/coordinacion/EvaluacionesTabla.vue`
- `resources/views/coordinacion/dictamenes-demo.blade.php`
- `routes/dictamenes-demo.php`

## Solo en el TAR 1.0.7 (no incluidos en el candidato)
- `app/Console/Commands/SembrarLaboratorioAnfeca.php`
- `public/js/coordinacion-nombre-propio.js`
- `public/js/coordinacion-validaciones.js`

## public/build
Candidato: 15 archivos; 1.0.7: 15 archivos (compilados distintos por construcción; verificar con `verificar_recursos_vite.sh`).
