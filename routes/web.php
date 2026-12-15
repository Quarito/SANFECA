<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DatosSolicitanteController;
use App\Http\Controllers\SeleccionCertificacionController;
use App\Http\Controllers\FormacionAcademicaController;
use App\Http\Controllers\DocumentoProbatorioController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\RegistroCompletadoController;
use App\Http\Controllers\Auth\RecuperacionPasswordController;

/*
|--------------------------------------------------------------------------
| RUTA PRINCIPAL
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (!auth()->check()) {
        return redirect()->route('login');
    }

    // Perfiles administrativos: módulo de coordinación.
    if (auth()->user()->esCoordinador()) {
        return redirect()->route('coordinacion.inicio');
    }

    $tramites = app(\App\Services\Anfeca\Tramites::class);
    $persona = (int) auth()->user()->usua_id_persona;

    if ($tramites->borrador($persona)) {
        return redirect()->route('mis-datos.edit');
    }

    if ($tramites->ultimaEnviada($persona)) {
        return redirect()->route('registro.completado');
    }

    return redirect()->route('mis-datos.edit');
});

/*
|--------------------------------------------------------------------------
| AUTENTICACIÓN
|--------------------------------------------------------------------------
| Estas rutas son únicamente para usuarios sin sesión iniciada.
*/

Route::middleware('guest')->group(function () {

    // Mostrar pantalla de inicio de sesión
    Route::get('/login', [
        LoginController::class,
        'show'
    ])->name('login');

    // Procesar inicio de sesión
    Route::post('/login', [
        LoginController::class,
        'login'
    ])
    ->middleware('throttle:login')
    ->name('login.submit');

});

/*
|--------------------------------------------------------------------------
| CERRAR SESIÓN
|--------------------------------------------------------------------------
*/

Route::post('/logout', [
    LoginController::class,
    'logout'
])
->middleware('auth')
->name('logout');

/*
|--------------------------------------------------------------------------
| PANEL PRINCIPAL
|--------------------------------------------------------------------------
*/

Route::get('/panel', [
    PanelController::class,
    'index'
])
->middleware(['auth', 'solo.solicitantes'])
->name('panel');

/*
|--------------------------------------------------------------------------
| AUTORIZACIÓN Y ACTUALIZACIÓN DE DATOS
|--------------------------------------------------------------------------
| Exclusivo para usuarios autenticados.
*/

Route::middleware(['auth', 'solo.solicitantes'])->group(function () {

    Route::get('/mis-datos', [
        DatosSolicitanteController::class,
        'edit'
    ])->name('mis-datos.edit');

    Route::put('/mis-datos', [
        DatosSolicitanteController::class,
        'update'
    ])->name('mis-datos.update');

});

// Autorizar datos personales del solicitante
Route::post('/mis-datos/autorizar', [DatosSolicitanteController::class, 'autorizar'])
    ->middleware(['auth', 'solo.solicitantes'])
    ->name('mis-datos.autorizar');

/*
|--------------------------------------------------------------------------
| REGISTRO INICIAL
|--------------------------------------------------------------------------
*/

// P4: la vista registro.create no existe; se conserva el nombre de la ruta.
Route::redirect('/registro', '/registro/datos-personales')
    ->name('registro.create');

/*
|--------------------------------------------------------------------------
| DATOS PERSONALES
|--------------------------------------------------------------------------
| Se conserva el flujo de alta inicial.
*/

Route::get('/registro/datos-personales', [
    DatosSolicitanteController::class,
    'create'
])->middleware('solo.solicitantes')->name('registro.datos');

Route::post('/registro/datos-personales', [
    DatosSolicitanteController::class,
    'store'
])->middleware('solo.solicitantes')->name('registro.datos.guardar');

/*
|--------------------------------------------------------------------------
| RECUPERACIÓN DE CONTRASEÑA Y GUÍA
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {

    // Pantalla 1: CURP y correo electrónico
    Route::get(
        '/recuperar',
        [RecuperacionPasswordController::class, 'mostrarSolicitud']
    )->name('password.request');

    // Procesar solicitud de recuperación
    Route::post(
        '/recuperar',
        [RecuperacionPasswordController::class, 'enviarEnlace']
    )
    ->middleware('throttle:recuperacion')
    ->name('password.email');

    // Pantalla 2: Confirmación de solicitud
    Route::get(
        '/recuperacion-enviada',
        function () {
            return view('auth.recuperacion-enviada');
        }
    )->name('password.sent');

    // Pantalla 3: Establecer nueva contraseña. El enlace lleva el token en el FRAGMENTO (#t=…&e=…), que el navegador
    // nunca envía al servidor: no queda en los registros de Apache ni de Laravel ni en cabeceras Referer.
    Route::get(
        '/restablecer',
        [RecuperacionPasswordController::class, 'mostrarNuevaPassword']
    )->name('password.reset');

    // Comprobación del enlace (POST, sin registrar el token) antes de mostrar el formulario
    Route::post(
        '/restablecer/validar',
        [RecuperacionPasswordController::class, 'validarEnlace']
    )
    ->middleware('throttle:restablecer')
    ->name('password.validar');

    // Guardar nueva contraseña
    Route::post(
        '/restablecer',
        [RecuperacionPasswordController::class, 'guardarNuevaPassword']
    )
    ->middleware('throttle:restablecer')
    ->name('password.update');

});

/*
|--------------------------------------------------------------------------
| CONTROL DE SESIÓN (inactividad y expiración)
|--------------------------------------------------------------------------
| Sin middleware auth: atienden sesiones autenticadas y de visitantes. La
| expiración la aplica el middleware ControlInactividad (grupo web).
*/

Route::get('/sesion/estado', [\App\Http\Controllers\SesionController::class, 'estado'])
    ->middleware('throttle:30,1')->name('sesion.estado');
Route::post('/sesion/continuar', [\App\Http\Controllers\SesionController::class, 'continuar'])
    ->middleware('throttle:30,1')->name('sesion.continuar');
Route::get('/sesion-finalizada', [\App\Http\Controllers\SesionController::class, 'finalizada'])
    ->name('sesion.finalizada');

/*
|--------------------------------------------------------------------------
| CATÁLOGO NACIONAL DE CÓDIGOS POSTALES (SEPOMEX)
|--------------------------------------------------------------------------
| Consulta de solo lectura para el registro inicial (visitantes) y la
| modificación del domicilio (solicitantes autenticados).
*/

Route::get('/catalogos/codigo-postal/{codigoPostal}', \App\Http\Controllers\Catalogos\CodigoPostalController::class)
    ->where('codigoPostal', '[0-9]{5}')->middleware('throttle:60,1')->name('catalogos.codigo-postal');

Route::get('/guia', function () {
    return response()->file(public_path('manuales/Manual_ANFECA_2027_Final_Version.pdf'));
})->name('guia');

/*
|--------------------------------------------------------------------------
| REGISTRO DE USUARIOS AUTENTICADOS
|--------------------------------------------------------------------------
| Todas las siguientes pantallas requieren sesión iniciada.
*/

Route::middleware(['auth', 'solo.solicitantes'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | PANTALLA 3 - SELECCIÓN DE CERTIFICACIÓN
    |--------------------------------------------------------------------------
    */

    Route::get('/registro/certificacion', [
        SeleccionCertificacionController::class,
        'create'
    ])
	->middleware('datos.autorizados')
	->name('registro.certificacion');

    Route::post('/registro/certificacion', [
        SeleccionCertificacionController::class,
        'store'
    ])
	->middleware('datos.autorizados')
	->name('registro.certificacion.guardar');
	
	Route::middleware('datos.autorizados')->group(function () {
/*
|--------------------------------------------------------------------------
| CONSULTA DE CERTIFICADO ANTERIOR
|--------------------------------------------------------------------------
*/

Route::post('/registro/certificacion/consultar', [
    SeleccionCertificacionController::class,
    'consultarCertificadoAnterior'
])
->middleware('datos.autorizados')
->name('registro.certificacion.consultar');

Route::post('/registro/certificacion/antecedentes/incidencia', [
    SeleccionCertificacionController::class,
    'reportarIncidencia'
])->middleware('throttle:6,1')
->name('registro.certificacion.incidencia');

    /*
    |--------------------------------------------------------------------------
    | PANTALLA 4 - DATOS DE REFRENDO
    |--------------------------------------------------------------------------
    */

    Route::get('/registro/refrendo', [
        \App\Http\Controllers\DatoRefrendoController::class,
        'create'
    ])->name('registro.refrendo');

    Route::post('/registro/refrendo', [
        \App\Http\Controllers\DatoRefrendoController::class,
        'store'
    ])->middleware(\App\Http\Middleware\ConvocatoriaOperativa::class)->name('registro.refrendo.guardar');


    /*
    |--------------------------------------------------------------------------
    | PANTALLA 5 - FORMACIÓN ACADÉMICA
    |--------------------------------------------------------------------------
    */

    // Catálogo de posgrados del último grado (bandera ANFECA_CATALOGO_POSGRADOS; 404 si no está activo).
    Route::get('/registro/catalogos/posgrados', [\App\Http\Controllers\Catalogos\CatalogoPosgradosController::class, 'titulos'])
        ->middleware('throttle:60,1')->name('registro.catalogos.posgrados');
    // Catálogo de licenciaturas (bandera ANFECA_CATALOGO_LICENCIATURAS; 404 si no está activo).
    Route::get('/registro/catalogos/licenciaturas', [\App\Http\Controllers\Catalogos\CatalogoLicenciaturasController::class, 'buscar'])
        ->middleware('throttle:120,1')->name('registro.catalogos.licenciaturas');

    Route::get('/registro/formacion-academica', [
        FormacionAcademicaController::class,
        'create'
    ])->name('registro.formacion');

    Route::get('/registro/formacion-academica/institucion', [FormacionAcademicaController::class, 'buscarInstitucion'])
        ->middleware('throttle:60,1')->name('registro.formacion.institucion');

    Route::post('/registro/formacion-academica', [
        FormacionAcademicaController::class,
        'store'
    ])->middleware(\App\Http\Middleware\ConvocatoriaOperativa::class)->name('registro.formacion.guardar');

    Route::post('/registro/formacion-academica/autorizar', [
        FormacionAcademicaController::class,
        'autorizar'
    ])->middleware(\App\Http\Middleware\ConvocatoriaOperativa::class)->name('registro.formacion.autorizar');



    /*
    |--------------------------------------------------------------------------
    | PANTALLA 5 - DOCUMENTOS PROBATORIOS
    |--------------------------------------------------------------------------
    */

    // Mostrar documentos básicos, probatorios y Link
    Route::get('/registro/documentos-probatorios', [
        DocumentoProbatorioController::class,
        'create'
    ])->name('registro.documentos');

    // Guardar Constancia, Comprobante de Pago y Link
    Route::post('/registro/documentos-probatorios', [
        DocumentoProbatorioController::class,
        'store'
    ])->middleware(\App\Http\Middleware\ConvocatoriaOperativa::class)->name('registro.documentos.guardar');

    // Regularizacion de liga de evidencias en refrendos enviados.
    // Conserva auth, solo.solicitantes y datos.autorizados
    // del grupo de rutas de registro.
    Route::post(
        '/registro/documentos-probatorios/complementar-liga',
        [DocumentoProbatorioController::class, 'complementarLiga']
    )->middleware('throttle:10,1')
     ->name('registro.documentos.complementar-liga');

    // Formato oficial de refrendo por artículo 14 (Word, solo trámites elegibles)
    Route::get('/registro/documentos-probatorios/formato-articulo-14', [
        DocumentoProbatorioController::class,
        'formatoArticulo14'
    ])->name('registro.documentos.formato-articulo-14');

    // Descargar documentos del usuario autenticado
    Route::get('/registro/documentos-probatorios/ver/{campo}', [
        DocumentoProbatorioController::class,
        'ver'
    ])->name('registro.documentos.ver');


    /*
    |--------------------------------------------------------------------------
    | REGISTRO COMPLETADO
    |--------------------------------------------------------------------------
    */

    // ACEPTACION Y COMPROMISO
    Route::get(
        '/registro/compromiso',
        [\App\Http\Controllers\AceptacionCompromisoController::class, 'index']
    )->name('registro.compromiso');

    Route::post(
        '/registro/compromiso/guardar',
        [\App\Http\Controllers\AceptacionCompromisoController::class, 'guardar']
    )->middleware(\App\Http\Middleware\ConvocatoriaOperativa::class)->name('registro.compromiso.guardar');

    Route::get(
    '/registro/completado',
    [RegistroCompletadoController::class, 'index']
     )->name('registro.completado');

    Route::post('/registro/completado/confirmar', [RegistroCompletadoController::class, 'confirmar'])->name('registro.completado.confirmar');

    // Descarga del acuse de una solicitud enviada.
    Route::get(
        '/registro/acuse/{solicitudId}',
        [\App\Http\Controllers\AcuseRecepcionController::class, 'descargar']
    )->whereNumber('solicitudId')->name('registro.acuse.descargar');
});

}); // Fin de rutas protegidas por autorización de datos
/*
|--------------------------------------------------------------------------
| MÓDULO DE COORDINACIÓN DE CERTIFICACIÓN ACADÉMICA
|--------------------------------------------------------------------------
| Solo cuentas con users.rol de coordinación (middleware 'coordinacion').
| El alcance por zona se resuelve SIEMPRE en el servidor (AlcanceZona).
*/

Route::middleware(['auth', 'coordinacion'])
    ->prefix('coordinacion')
    ->name('coordinacion.')
    ->group(function () {
        Route::get('/altas-administrativas', [\App\Http\Controllers\Admin\InvitacionAdminController::class, 'panel'])->name('altas');
        Route::get('/altas-administrativas/datos', [\App\Http\Controllers\Admin\InvitacionAdminController::class, 'datos'])->name('altas.datos');
        Route::post('/altas-administrativas', [\App\Http\Controllers\Admin\InvitacionAdminController::class, 'gestionar'])
            ->middleware('throttle:invitacion-operador')->name('altas.gestionar');
        Route::get('/', [\App\Http\Controllers\Coordinacion\InicioController::class, 'index'])
            ->name('inicio');
        // Consulta de institución por clave de afiliación (misma lógica del solicitante; solo lectura).
        Route::get('/api/instituciones/afiliacion', \App\Http\Controllers\Coordinacion\InstitucionAfiliacionController::class)
            ->middleware('throttle:60,1')->name('api.institucion');
        Route::get('/api/indicadores', [\App\Http\Controllers\Coordinacion\IndicadoresController::class, 'index'])
            ->name('api.indicadores');
        Route::get('/solicitudes', [\App\Http\Controllers\Coordinacion\SolicitudesController::class, 'index'])
            ->name('solicitudes');

        // REF-13.2: visor nacional de certificados.
        Route::get('/coordinadores', [\App\Http\Controllers\Coordinacion\CoordinadoresController::class, 'index'])->name('coordinadores');
    Route::post('/coordinadores', [\App\Http\Controllers\Coordinacion\CoordinadoresController::class, 'registrar'])->name('coordinadores.registrar');
        Route::post(
            '/solicitudes/{solicitud}/certificado-anterior',
            [\App\Http\Controllers\Coordinacion\CorreccionModalidadController::class, 'antecedente']
        )->whereNumber('solicitud')
         ->name('solicitudes.antecedente.corregir');

        Route::post(
            '/solicitudes/{solicitud}/modalidad',
            [\App\Http\Controllers\Coordinacion\CorreccionModalidadController::class, 'modalidad']
        )->whereNumber('solicitud')
         ->name('solicitudes.modalidad.corregir');


        Route::post('/coordinadores/{coordinador}/administrar',
            [\App\Http\Controllers\Coordinacion\CoordinadoresController::class, 'administrar'])
            ->whereNumber('coordinador')
            ->name('coordinadores.administrar');


        // Evaluaciones (H-07..H-15): expedientes completos, captura NUMÉRICA y resultado automático (mínimo 2 000).
        Route::get('/evaluaciones', [\App\Http\Controllers\Coordinacion\EvaluacionesController::class, 'index'])
            ->name('evaluaciones');
        Route::post('/evaluaciones/{solicitud}', [\App\Http\Controllers\Coordinacion\EvaluacionesController::class, 'registrar'])
            ->whereNumber('solicitud')->middleware('throttle:30,1')->name('evaluaciones.registrar');

        // Reportes (Fase 18 · Bloque B): solo lectura; el alcance por zona se aplica siempre en el servidor.
        Route::get('/reportes', [\App\Http\Controllers\Coordinacion\ReportesController::class, 'index'])->name('reportes');
        Route::get('/api/reportes/{tipo}', [\App\Http\Controllers\Coordinacion\ReportesController::class, 'api'])
            ->where('tipo', 'registros|solicitudes|evaluaciones')->middleware('throttle:120,1,reportes_api')->name('api.reportes');
        Route::get('/reportes/{tipo}/exportar', [\App\Http\Controllers\Coordinacion\ReportesController::class, 'exportar'])
            ->where('tipo', 'registros|solicitudes|evaluaciones')->middleware('throttle:10,1,reportes_exportar')->name('reportes.exportar');

        // Evidencia Excel de la evaluación (Fase 18): carga/validación temporal, cancelación y descarga autorizada.
        Route::post('/evaluaciones/{solicitud}/evidencia', [\App\Http\Controllers\Coordinacion\EvaluacionesController::class, 'cargarEvidencia'])
            ->whereNumber('solicitud')->middleware('throttle:20,1,evidencia_cargar')->name('evaluaciones.evidencia.cargar');
        Route::delete('/evaluaciones/{solicitud}/evidencia', [\App\Http\Controllers\Coordinacion\EvaluacionesController::class, 'cancelarEvidencia'])
            ->whereNumber('solicitud')->middleware('throttle:30,1,evidencia_cancelar')->name('evaluaciones.evidencia.cancelar');
        Route::post('/evaluaciones/{solicitud}/evidencia/reconciliar', [\App\Http\Controllers\Coordinacion\EvaluacionesController::class, 'reconciliarEvidencia'])
            ->whereNumber('solicitud')->middleware('throttle:20,1,evidencia_reconciliar')->name('evaluaciones.evidencia.reconciliar');
        Route::get('/evaluaciones/{solicitud}/evidencia', [\App\Http\Controllers\Coordinacion\EvaluacionesController::class, 'descargarEvidencia'])
            ->whereNumber('solicitud')->name('evaluaciones.evidencia');

        Route::get('/certificados', [\App\Http\Controllers\Coordinacion\CertificadosController::class, 'index'])
            ->name('certificados');
        Route::post('/certificados/{certificado}/corregir', [\App\Http\Controllers\Coordinacion\CertificadosController::class, 'corregir'])
            ->whereNumber('certificado')->middleware('throttle:10,1')->name('certificados.corregir');
        Route::get('/api/solicitudes', [\App\Http\Controllers\Coordinacion\SolicitudesController::class, 'api'])
            ->name('api.solicitudes');

        // Prototipo visual aislado de revisión documental (fase 6.3.0): 404 salvo ANFECA_COORDINACION_PROTOTIPOS=true.
        Route::get('/prototipos/revision-documental', [\App\Http\Controllers\Coordinacion\PrototipoRevisionController::class, 'index'])
            ->name('prototipos.revision-documental');

        // Seguimiento de registros y borradores (bloque D): SOLO LECTURA; sin rutas de escritura.
        Route::get('/seguimiento', [\App\Http\Controllers\Coordinacion\SeguimientoController::class, 'index'])->name('seguimiento');
        Route::get('/api/seguimiento', [\App\Http\Controllers\Coordinacion\SeguimientoController::class, 'api'])->name('api.seguimiento');
        // Bandeja interna de antecedentes pendientes (solo superusuario; sin correo).
        Route::get('/seguimiento/antecedentes-pendientes', [\App\Http\Controllers\Coordinacion\AntecedentesPendientesController::class, 'index'])
            ->name('antecedentes');
        Route::post('/seguimiento/antecedentes-pendientes/{incidencia}/atender', [\App\Http\Controllers\Coordinacion\AntecedentesPendientesController::class, 'atender'])
            ->where('incidencia', '[a-f0-9]{32}')->middleware('throttle:30,1')->name('antecedentes.atender');
        Route::post('/seguimiento/antecedentes-pendientes/{incidencia}/resolver', [\App\Http\Controllers\Coordinacion\AntecedentesPendientesController::class, 'resolver'])
            ->where('incidencia', '[a-f0-9]{32}')->middleware('throttle:30,1')->name('antecedentes.resolver');
        Route::get('/seguimiento/{usuario}/json', [\App\Http\Controllers\Coordinacion\SeguimientoController::class, 'json'])
            ->whereNumber('usuario')->name('seguimiento.json');
        Route::get('/seguimiento/{usuario}', [\App\Http\Controllers\Coordinacion\SeguimientoController::class, 'show'])
            ->whereNumber('usuario')->name('seguimiento.ver');

        // Consulta básica del expediente y documentos (Policy + alcance por zona; 404 fuera de alcance).
        Route::get('/solicitudes/{solicitud}', [\App\Http\Controllers\Coordinacion\ExpedienteController::class, 'show'])
            ->whereNumber('solicitud')->name('solicitudes.ver');
        Route::get('/solicitudes/{solicitud}/documentos/{campo}', [\App\Http\Controllers\Coordinacion\ExpedienteController::class, 'documento'])
            ->whereNumber('solicitud')->where('campo', '[a-z0-9_]+')->name('solicitudes.documento');

        // Recepción documental física (documentos 6 y 7; estado Completado). Idempotente y transaccional.
        Route::post('/solicitudes/{solicitud}/recepcion', [\App\Http\Controllers\Coordinacion\ExpedienteController::class, 'confirmarRecepcion'])
            ->whereNumber('solicitud')->middleware('throttle:15,1')->name('solicitudes.recepcion');

        // Acuse de recepción de una solicitud ENVIADA (EXP-02): mismo Policy y alcance que los documentos; reutiliza el generador existente.
        Route::get('/solicitudes/{solicitud}/acuse', [\App\Http\Controllers\Coordinacion\ExpedienteController::class, 'acuse'])
            ->whereNumber('solicitud')->name('solicitudes.acuse');

        // ACUSE-007: historial reservado al superusuario.
        Route::get(
            '/solicitudes/{solicitud}/acuse/historial',
            [\App\Http\Controllers\Coordinacion\ExpedienteController::class, 'historialAcuse']
        )->whereNumber('solicitud')
         ->name('solicitudes.acuse.historial');

        Route::get(
            '/solicitudes/{solicitud}/acuse/version/{version}',
            [\App\Http\Controllers\Coordinacion\ExpedienteController::class, 'versionAcuse']
        )->whereNumber('solicitud')
         ->where('version', 'legado|[1-9][0-9]{0,5}')
         ->name('solicitudes.acuse.version');


        // Revisión documental (fase 6.3.1): 404 salvo ANFECA_COORDINACION_REVISION=true.
        // Solo GET y POST (inserción): no existen rutas de actualización ni eliminación del historial.
        Route::get('/solicitudes/{solicitud}/revision', [\App\Http\Controllers\Coordinacion\RevisionDocumentalController::class, 'resumen'])
            ->whereNumber('solicitud')->name('solicitudes.revision');
        Route::get('/solicitudes/{solicitud}/documentos/{campo}/revisiones', [\App\Http\Controllers\Coordinacion\RevisionDocumentalController::class, 'historial'])
            ->whereNumber('solicitud')->where('campo', '[a-z0-9_]+')->name('solicitudes.revisiones');
        Route::post('/solicitudes/{solicitud}/documentos/{campo}/revisiones', [\App\Http\Controllers\Coordinacion\RevisionDocumentalController::class, 'registrar'])
            ->whereNumber('solicitud')->where('campo', '[a-z0-9_]+')->middleware('throttle:30,1')->name('solicitudes.revisiones.registrar');

        // ADMIN-006.2: correccion de formacion academica.
        Route::post('/solicitudes/{solicitud}/formacion',
            [\App\Http\Controllers\Coordinacion\EdicionFormacionController::class, 'actualizar'])
            ->whereNumber('solicitud')
            ->middleware('throttle:15,1')
            ->name('solicitudes.formacion.actualizar');

        // ADMIN-005.2: correccion de datos de solicitud.
        Route::post('/solicitudes/{solicitud}/certificacion',
            [\App\Http\Controllers\Coordinacion\EdicionCertificacionController::class, 'actualizar'])
            ->whereNumber('solicitud')
            ->middleware('throttle:15,1')
            ->name('solicitudes.certificacion.actualizar');

        // ADMIN-004.2: correccion de datos personales.
        Route::post('/solicitudes/{solicitud}/datos-personales',
            [\App\Http\Controllers\Coordinacion\EdicionPersonalController::class, 'actualizar'])
            ->whereNumber('solicitud')
            ->middleware('throttle:15,1')
            ->name('solicitudes.personal.actualizar');

        // ADMIN-002.4: sustitucion documental del superusuario.
        Route::post('/solicitudes/{solicitud}/documentos/{campo}/sustituir', [\App\Http\Controllers\Coordinacion\EdicionDocumentoController::class, 'actualizar'])
            ->whereNumber('solicitud')
            ->where('campo', '[a-z0-9_]+')
            ->middleware('throttle:15,1')
            ->name('solicitudes.documentos.sustituir');
    });

/*
|--------------------------------------------------------------------------
| Vistas previas ANFECA - SOLO DESARROLLO
|--------------------------------------------------------------------------
*/

// Vistas previas: solo en APP_ENV=local; nunca en producción.
if (app()->environment('local')) {

    Route::prefix('preview')
        ->name('preview.')
        ->group(function () {

            Route::get('/registro', function () {
                return view('registro.datos-personales', [
                    'datos' => null,
                ]);
            })->name('datos');



            Route::get('/certificacion', function () {
                return view('registro.certificacion', [
                    'seleccion' => null,
                ]);
            })->name('certificacion');

            Route::get('/formacion-academica', function () {
                return view('registro.formacion-academica', [
                    'formacion' => null,
                    'solicitud' => null,
                    'formacionBloqueada' => false,
                    'areaCertificacion' => '',
                    'titulosPermitidos' => [],
                ]);
            })->name('formacion');

            Route::get('/documentos', function () {

                $academicos = [
                    'titulo_origen_archivo' => [
                        'nombre' => 'Título de Licenciatura',
                        'disponible' => false,
                        'url' => null,
                    ],
                    'cedula_origen_archivo' => [
                        'nombre' => 'Cédula de Licenciatura',
                        'disponible' => false,
                        'url' => null,
                    ],
                    'titulo_ultimo_grado_archivo' => [
                        'nombre' => 'Título de último grado',
                        'disponible' => false,
                        'url' => null,
                    ],
                    'cedula_ultimo_grado_archivo' => [
                        'nombre' => 'Cédula de último grado',
                        'disponible' => false,
                        'url' => null,
                    ],
                ];

                $nuevos = [
                    'constancia_antiguedad_archivo' => [
                        'nombre' => 'Constancia de Antigüedad',
                        'disponible' => false,
                        'url' => null,
                    ],
                    'comprobante_pago_archivo' => [
                        'nombre' => 'Comprobante de Pago',
                        'disponible' => false,
                        'url' => null,
                    ],
                ];

                return view('registro.documentos-probatorios', [
                    'academicos' => $academicos,
                    'nuevos' => $nuevos,
                    'link' => '',
                ]);

            })->name('documentos');

            Route::get('/refrendo', function () {
                return view('registro.refrendo', [
                    'datosRefrendo' => (object) [
                        'numero_refrendo_asignado' => null,
                        'aplica_articulo_14' => null,
                        'inciso_articulo_14' => null,
                    ],
                    'datosAutomaticos' => [
                        'refrendo_actual' => 1,
                    ],
                ]);
            })->name('refrendo');

            Route::get('/compromiso', function () {
                return view('preview.compromiso', [
                    'aceptado' => false,
                    'aceptadoEn' => null,
                    'soloConsulta' => false,
                ]);
            })->name('compromiso');

            Route::get('/completado', function () {
                // Datos ficticios exclusivos de la vista previa.
                $solicitud = (object) [
                    'certificacion' => 'ANFECA',
                    'tipo_tramite' => 'primera_vez',
                ];

                return view('registro.completado', [
                    'solicitud' => $solicitud,
                    'enviada' => false,
                    'registroCompleto' => false,
                    'requisitos' => [
                        'datos_personales' => true,
                        'certificacion' => true,
                        'refrendo' => true,
                        'formacion_academica' => false,
                        'documentos_probatorios' => false,
                    ],
                ]);
            })->name('completado');
        });
}

// Dictámenes (prototipo con datos ficticios; solo accesible con ANFECA_DICTAMENES_DEMO=true).
require __DIR__.'/dictamenes-demo.php';

// C01 · Activación inicial del perfil técnico (pública, sin privilegios por sí misma; ver InicializacionAdmin). Solo invitados.
Route::middleware('guest')->prefix('activacion-admin')->name('admin.activacion')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'inicio'])->name('');
    Route::get('/diagnostico', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'diagnostico'])->name('.diagnostico');
    Route::post('/diagnostico', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'conciliar'])->middleware('throttle:5,1')->name('.conciliar');
    Route::post('/solicitar', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'solicitar'])->middleware('throttle:recuperacion')->name('.solicitar');
    Route::get('/solicitud-recibida', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'enviada'])->name('.enviada');
    Route::get('/completar', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'completar'])->name('.completar');
    Route::post('/validar', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'validar'])->middleware('throttle:restablecer')->name('.validar');
    Route::post('/completar', [\App\Http\Controllers\Admin\ActivacionAdminController::class, 'guardar'])->middleware('throttle:restablecer')->name('.guardar');
});

// ANFECA 1.1.1 · Recuperación web de una cuenta administrativa existente (autorización individual firmada e incorporada en el TAR).
Route::middleware('guest')->prefix('activacion-admin/recuperar-cuenta')->name('admin.recuperar-cuenta')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\RecuperacionCuentaAdminController::class, 'inicio'])->name('');
    Route::post('/solicitar', [\App\Http\Controllers\Admin\RecuperacionCuentaAdminController::class, 'solicitar'])->middleware('throttle:recuperacion')->name('.solicitar');
    Route::get('/completar', [\App\Http\Controllers\Admin\RecuperacionCuentaAdminController::class, 'completar'])->name('.completar');
    Route::post('/validar', [\App\Http\Controllers\Admin\RecuperacionCuentaAdminController::class, 'validar'])->middleware('throttle:restablecer')->name('.validar');
    Route::post('/completar', [\App\Http\Controllers\Admin\RecuperacionCuentaAdminController::class, 'guardar'])->middleware('throttle:restablecer')->name('.guardar');
});

// ANFECA 1.1.1 · Plan D · pantalla pública del destinatario de una invitación administrativa (cubetas de intentos propias; no comparten el límite de las demás pantallas).
Route::middleware('guest')->group(function () {
    Route::get('/invitacion-administrativa', [\App\Http\Controllers\Admin\InvitacionAdminController::class, 'formulario'])->name('invitacion.admin');
    Route::post('/invitacion-administrativa/estado', [\App\Http\Controllers\Admin\InvitacionAdminController::class, 'estado'])->middleware('throttle:invitacion-estado')->name('invitacion.admin.estado');
    Route::post('/invitacion-administrativa', [\App\Http\Controllers\Admin\InvitacionAdminController::class, 'completar'])->middleware('throttle:invitacion-completar');
});

Route::middleware(['guest', 'throttle:5,1'])->group(function () {
    Route::get('/activacion-admin/alta-qa', [\App\Http\Controllers\Admin\AltaIndependienteQaController::class, 'inicio'])->name('admin.alta-qa');
    Route::post('/activacion-admin/alta-qa', [\App\Http\Controllers\Admin\AltaIndependienteQaController::class, 'enviar'])->name('admin.alta-qa.enviar');
    Route::get('/activacion-admin/alta-institucional', [\App\Http\Controllers\Admin\AltaIndependienteQaController::class, 'inicio'])->name('admin.alta-institucional');
    Route::post('/activacion-admin/alta-institucional', [\App\Http\Controllers\Admin\AltaIndependienteQaController::class, 'enviar'])->name('admin.alta-institucional.enviar');
});

// F17-02 · Módulo técnico independiente (rol admin con autorización técnica firmada): rutas propias, autorización en el backend y reautenticación en operaciones sensibles.
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\PanelAdminController::class, 'inicio'])->name('inicio');
    Route::get('/usuarios', [\App\Http\Controllers\Admin\PanelAdminController::class, 'usuarios'])->name('usuarios');
    Route::get('/usuarios/datos', [\App\Http\Controllers\Admin\PanelAdminController::class, 'usuariosDatos'])->name('usuarios.datos');
    Route::get('/usuarios/{id}/detalle', [\App\Http\Controllers\Admin\PanelAdminController::class, 'usuarioDetalle'])->whereNumber('id')->name('usuarios.detalle');
    Route::get('/seguimiento', [\App\Http\Controllers\Admin\PanelAdminController::class, 'seguimiento'])->name('seguimiento');
    Route::get('/diagnostico', [\App\Http\Controllers\Admin\PanelAdminController::class, 'diagnostico'])->name('diagnostico');
    Route::get('/auditoria', [\App\Http\Controllers\Admin\PanelAdminController::class, 'auditoria'])->name('auditoria');
    Route::get('/emisores', [\App\Http\Controllers\Admin\EmisoresAdminController::class, 'pagina'])->name('emisores');
    Route::get('/emisores/datos', [\App\Http\Controllers\Admin\EmisoresAdminController::class, 'datos'])->name('emisores.datos');
    Route::post('/reautenticar', [\App\Http\Controllers\Admin\PanelAdminController::class, 'reautenticar'])->middleware('throttle:reautenticacion')->name('reautenticar');
    Route::middleware(['admin.reauth', 'throttle:30,1'])->group(function () {
        Route::post('/emisores/{id}/{op}', [\App\Http\Controllers\Admin\EmisoresAdminController::class, 'cambiar'])->whereNumber('id')->middleware('throttle:emisores')->name('emisores.cambiar');
        Route::post('/usuarios', [\App\Http\Controllers\Admin\UsuariosAdminController::class, 'alta'])->name('usuarios.alta');
        Route::post('/usuarios/{id}/{op}', [\App\Http\Controllers\Admin\UsuariosAdminController::class, 'operacion'])->whereNumber('id')->name('usuarios.operacion');
    });
});
