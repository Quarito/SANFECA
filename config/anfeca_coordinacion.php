<?php

/*
|--------------------------------------------------------------------------
| ANFECA · Módulo de Coordinación
|--------------------------------------------------------------------------
| Menú lateral. Las opciones con 'ruta' => null están PENDIENTES: se muestran
| deshabilitadas y no ejecutan ninguna operación.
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
    // Coordinadores de zona. «Evaluaciones» conserva su pantalla pendiente (reglas por definir); el resto de opciones sin
    // ruta se mantiene al final.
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
        ['clave' => 'expedientes', 'etiqueta' => 'Expedientes', 'ruta' => null, 'icono' => '▤', 'fase' => '6.3',
            'nota' => 'Consulta básica disponible desde Solicitudes'],
        ['clave' => 'nuevo-registro', 'etiqueta' => 'Nuevo registro', 'ruta' => null, 'icono' => '+', 'fase' => '6.5'],
        ['clave' => 'actas', 'etiqueta' => 'Actas', 'ruta' => null, 'icono' => '§', 'fase' => '6.7'],
        ['clave' => 'certificados', 'etiqueta' => 'Certificados', 'ruta' => null, 'icono' => '✓', 'fase' => '6.7'],
        ['clave' => 'reportes', 'etiqueta' => 'Reportes', 'ruta' => null, 'icono' => '▦', 'fase' => '6.6'],
        ['clave' => 'historial', 'etiqueta' => 'Historial', 'ruta' => null, 'icono' => '↺', 'fase' => '6.8'],
        ['clave' => 'configuracion', 'etiqueta' => 'Configuración', 'ruta' => null, 'icono' => '⚙', 'fase' => '—'],
    ],

];
