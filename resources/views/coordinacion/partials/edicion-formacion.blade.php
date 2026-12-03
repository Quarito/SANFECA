@php
    $editorId = 'admin006';
    $editorSeccion = 'formacion_academica';

    $editorRuta = route(
        'coordinacion.solicitudes.formacion.actualizar',
        $solicitudId
    );

    $editorToken = $edicionFormacion['token'];

    $editorCampos = [];

    // Los títulos se corrigen con el buscador de estudios del panel de corrección (sin selectores masivos duplicados).

    foreach ($edicionFormacion['cedulas'] ?? [] as $campo => $numero) {
        $editorCampos[$campo] = [
            'etiqueta' => $campo === 'cedula_origen_numero'
                ? 'Cédula profesional de origen'
                : 'Cédula profesional del último grado',
            'actual' => $numero,
            'tipo' => 'texto',
        ];
    }

    // La institución se corrige con la clave de afiliación (componente InstitucionProcedencia), sin selector masivo.
@endphp

@include('coordinacion.partials.editor-compacto')
@include('coordinacion.partials.correccion-estudio')
