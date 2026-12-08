<?php

/*
|--------------------------------------------------------------------------
| ANFECA · Módulo de Coordinación
|--------------------------------------------------------------------------
| Menú lateral (H-01): solo opciones con ruta operativa. Las opciones sin desarrollo se retiraron de la navegación
| (no se muestran deshabilitadas ni con etiqueta «Pendiente»); sus servicios y rutas, si existen, se conservan.
*/

return [

    // Prototipos visuales AISLADOS (sin consultas ni escrituras en la base).
    // Desactivados por omisión: solo se habilitan en entornos de demostración desechables.
    'prototipos' => (bool) env('ANFECA_COORDINACION_PROTOTIPOS', false),

    // Revisión documental funcional (fase 6.3.1). DESACTIVADA por omisión: requiere la tabla
    // revisiones_documentales (database/migrations/2026_11_26_000000_…; se aplica solo con --path).
    // Pendiente sobre ESTADO_SOLICITUD_DOCUMENTO (DEF-02): permanece desactivada en el modelo de 36 tablas.
    'revision_documental' => false,

    // Límite homologado de observaciones y motivo de cambio (Vue, Laravel, PostgreSQL y PDM futuro).
    'revision_texto_maximo' => 1000,
    'revision_texto_minimo' => 10,

    // Orden de la barra lateral: Inicio / Seguimiento de registros / Solicitudes / Evaluaciones / Certificados y refrendos /
    // Coordinadores de zona. La consulta de expedientes continúa desde Solicitudes.
    'menu' => [
        ['clave' => 'inicio', 'etiqueta' => 'Inicio', 'ruta' => 'coordinacion.inicio', 'icono' => '⌂'],
        ['clave' => 'seguimiento', 'etiqueta' => 'Seguimiento de registros', 'ruta' => 'coordinacion.seguimiento', 'icono' => '◔'],
        ['clave' => 'solicitudes', 'etiqueta' => 'Solicitudes', 'ruta' => 'coordinacion.solicitudes', 'icono' => '☰'],
        ['clave' => 'evaluaciones', 'etiqueta' => 'Evaluaciones', 'ruta' => 'coordinacion.evaluaciones', 'icono' => '✎'],
        [
            'etiqueta' => 'Certificados y refrendos',
            'ruta' => 'coordinacion.certificados',
            'icono' => '▤',
            'solo_nacional' => true,
        ],
        [
            'clave' => 'coordinadores',
            'etiqueta' => 'Coordinadores de zona',
            'ruta' => 'coordinacion.coordinadores',
            'icono' => '♙',
            'solo_nacional' => true,
        ],
    ],

];
