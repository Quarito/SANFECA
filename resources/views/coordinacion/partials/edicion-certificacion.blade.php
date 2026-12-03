@php
    $editorId = 'admin005';
    $editorSeccion = 'certificacion';

    $editorRuta = route(
        'coordinacion.solicitudes.certificacion.actualizar',
        $solicitudId
    );

    $editorToken = $edicionCertificacion['token'];

    $editorCampos = [
        'organismo' => [
            'etiqueta' => 'Organismo de pertenencia',
            'actual' => $edicionCertificacion['organismo_actual'],
            'opciones' => collect(
                $edicionCertificacion['organismos']
            )->map(fn ($o) => (object) [
                'id' => $o->id,
                'etiqueta' => $o->siglas,
                'activo' => $o->activo,
            ]),
        ],

        'area' => [
            'etiqueta' => 'Área de conocimiento',
            'actual' => $edicionCertificacion['area_actual'],
            'opciones' => collect(
                $edicionCertificacion['areas']
            )->map(fn ($o) => (object) [
                'id' => $o->id,
                'etiqueta' => $o->descripcion,
                'activo' => true,
            ]),
        ],

        'tipo_personal' => [
            'etiqueta' => 'Tipo de personal académico',
            'actual' => $edicionCertificacion['tipo_actual'],
            'opciones' => collect(
                $edicionCertificacion['tipos']
            )->map(fn ($o) => (object) [
                'id' => $o->id,
                'etiqueta' => $o->descripcion,
                'activo' => true,
            ]),
        ],
    ];
@endphp

@include('coordinacion.partials.editor-compacto')
