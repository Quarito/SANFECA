<?php

/*
| F17-02 · Módulo técnico independiente (rol admin con autorización técnica firmada; Fase 17.2). El menú se define aquí; el acceso lo
| concede únicamente el rol institucional `admin` (ID 4), el privilegio institucional `admin_tecnico` y la autorización firmada vigente de la cuenta (nunca correos en el código ni privilegios).
*/
return [
    'alta_independiente_qa' => env('ANFECA_ALTA_INDEPENDIENTE_QA', false),
    'llave_alta_independiente_qa_b64' => env('ANFECA_LLAVE_ALTA_INDEPENDIENTE_QA_B64'),
    // Perfil de intervención EXCEPCIONAL (el sistema es autogestionable): solo cuatro secciones, sin dashboard propio.
    'menu' => [
        ['clave' => 'usuarios', 'etiqueta' => 'Usuarios', 'ruta' => 'admin.usuarios', 'icono' => '♙'],
        ['clave' => 'seguimiento', 'etiqueta' => 'Seguimiento', 'ruta' => 'admin.seguimiento', 'icono' => '◔'],
        ['clave' => 'diagnostico', 'etiqueta' => 'Diagnóstico', 'ruta' => 'admin.diagnostico', 'icono' => '✚'],
        ['clave' => 'auditoria', 'etiqueta' => 'Auditoría', 'ruta' => 'admin.auditoria', 'icono' => '☰'],
    ],

    // Inicialización del primer Admin técnico desde el navegador. NO hay variables de .env: la autorización inicial viene FIRMADA en el paquete
    // (directorio `autorizacion_admin/`, producido por la institución al empaquetar). Ver docs/fase17/INICIALIZACION_ADMIN_C01.md.
    // Llave PÚBLICA institucional (ancla de confianza de las autorizaciones técnicas). Vive en el árbol de código, no junto a los datos de autorización. La institución la
    // aporta al empaquetar; sin ella nadie es administrador técnico (denegación por defecto). La privada nunca sale de la institución.
    'llave_publica' => base_path('config/institucional/llave_publica_admin.pem'),
    // SOLO local/testing: llave de laboratorio. Se ignora en cualquier otro ambiente.
    'llave_publica_laboratorio' => env('ANFECA_LLAVE_PUBLICA_LAB'),

    'inicializacion' => [
        // ANFECA_AUTORIZACION_ADMIN_DIR es OPCIONAL y solo para el laboratorio (pruebas con una llave ficticia); en el despliegue no se define.
        'directorio' => env('ANFECA_AUTORIZACION_ADMIN_DIR', base_path('autorizacion_admin')),
        'minutos_enlace' => 30,
        'marca_ventana' => 'admin_inicializacion/ventana.json',
        'marca_enlace' => 'admin_inicializacion/enlace.json',
        'marca_cierre' => 'admin_inicializacion/cierre.json',
        'marca_recuperaciones' => 'admin_inicializacion/recuperaciones.json',
        'marca_eventos' => 'admin_inicializacion/eventos.json',
        'marca_ventanas_previas' => 'admin_inicializacion/ventanas_previas.json',
    ],
];
