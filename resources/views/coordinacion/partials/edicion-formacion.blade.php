@php
    $editorId = 'admin006';
    $editorSeccion = 'formacion_academica';

    $editorRuta = route(
        'coordinacion.solicitudes.formacion.actualizar',
        $solicitudId
    );

    $editorToken = $edicionFormacion['token'];

    $editorCampos = [];

    foreach ($edicionFormacion['titulos'] as $campo => $grupo) {

        $editorCampos[$campo] = [
            'etiqueta' => $campo === 'origen'
                ? 'Título de origen'
                : 'Título del último grado',

            'actual' => $grupo['actual'],

            'opciones' => collect($grupo['opciones'])
                ->map(fn ($o) => (object) [
                    'id' => $o->id,
                    'etiqueta' => $o->nombre.' ('.$o->id.')',
                    'activo' => true,
                ]),
        ];
    }

    foreach ($edicionFormacion['cedulas'] ?? [] as $campo => $numero) {
        $editorCampos[$campo] = [
            'etiqueta' => $campo === 'cedula_origen_numero'
                ? 'Cédula profesional de origen'
                : 'Cédula profesional del último grado',
            'actual' => $numero,
            'tipo' => 'texto',
        ];
    }

    $editorCampos['institucion'] = [
        'etiqueta' => 'Institución de afiliación',

        'actual' => $edicionFormacion['institucion_actual'],

        'opciones' => collect(
            $edicionFormacion['instituciones']
        )->map(fn ($o) => (object) [
            'id' => $o->id,
            'etiqueta' => collect([
                $o->afiliacion,
                $o->nombre,
                $o->facultad,
                $o->campus,
            ])->filter()->implode(' · '),
            'activo' => true,
        ]),
    ];
@endphp

@include('coordinacion.partials.editor-compacto')
@include('coordinacion.partials.correccion-estudio')
