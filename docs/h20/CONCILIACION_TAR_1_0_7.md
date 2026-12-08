# Conciliación del TAR institucional 1.0.7 con GitHub (rama `integracion/anfeca-h20-1.0.8`)

**Insumo:** `certificacion_anfeca-1.0.7.tar.gz`, SHA-256 `89a4ef26f066a9d5fc3382456232c3b9be9fa94dd29ba776010dc3538e3888fc`, 364 archivos regulares, verificado con `sha256sum -c` (publicado en `referencia/anfeca-8097-20261207`, commit `21295c0`).
**Método:** comparación SHA-256 archivo por archivo contra el árbol de la rama (excluye `public/build`, que se regenera). **Validación de laboratorio** (no se accedió al servidor 8097).

## Resultado
- **312 archivos idénticos** al TAR (incluye la integración urgente de la liga de evidencias: `DocumentoProbatorioController` fusionado, `RequisitosArticulo`, `DocumentosProbatorios.vue`, `documentos-probatorios.blade.php`, etc.).
- **35 archivos distintos**: cambios de Fase 14 y de H-20/Fase 15 sobre la base del TAR (listados abajo). Ninguno revierte una corrección institucional: los 10 archivos de la liga se fusionaron por tres vías y los conflictos se resolvieron a favor de lo ya aprobado (menú, visor sin descarga, `EvaluacionesTabla`).
- **2 archivos solo en el TAR**: `public/js/coordinacion-nombre-propio.js` y `public/js/coordinacion-validaciones.js` (herencia del 8097, ya portados a Vue y sin referencias). **No se reincorporan**; si la institución los requiere, están exactos en `docs/conciliacion-vue/recuperados-8097/`.
- **No recuperado:** el árbol Fase 15 completo del servidor, el Vue final OBS04 y el manifiesto final (ver `VERIFICACION_OBS01_OBS04.md`).

## Archivos distintos del TAR (35)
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
- `resources/js/components/coordinacion/ExpedienteFichaSolicitud.vue`
- `resources/views/coordinacion/evaluaciones.blade.php`
- `resources/views/coordinacion/expediente.blade.php`
- `resources/views/coordinacion/partials/documento.blade.php`
- `resources/views/coordinacion/partials/menu.blade.php`
- `routes/web.php`

## Origen de las diferencias
- **Fase 14:** menú (config/anfeca_coordinacion, menu.blade, coordinacion.css), Evaluaciones (controlador, blade, css, EvaluacionesTabla), estados en bandejas/indicadores, seguimiento JSON, visor en borrador, edición en borrador, rutas.
- **H-20/Fase 15:** estados 7/8/9 (Catalogo, Tramites, config, CargarCatalogos), etapas JSON (Tramites, ConsultaSolicitudes, AppServiceProvider, controladores de formación, documentos, compromiso, refrendo y envío), integridad electrónica (DocumentosAplicables, RecepcionDocumental), almacenamiento (AlmacenPrivado).
