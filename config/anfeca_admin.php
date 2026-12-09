<?php

/*
| F17-02 · Módulo técnico independiente (perfil `admin`). El menú se define aquí; el acceso lo concede únicamente el rol de la cuenta
| y los privilegios de ROL_PRIVILEGIO (nunca correos escritos en el código).
*/
return [
    // Perfil de intervención EXCEPCIONAL (el sistema es autogestionable): solo cuatro secciones, sin dashboard propio.
    'menu' => [
        ['clave' => 'usuarios', 'etiqueta' => 'Usuarios', 'ruta' => 'admin.usuarios', 'icono' => '♙'],
        ['clave' => 'seguimiento', 'etiqueta' => 'Seguimiento', 'ruta' => 'admin.seguimiento', 'icono' => '◔'],
        ['clave' => 'diagnostico', 'etiqueta' => 'Diagnóstico', 'ruta' => 'admin.diagnostico', 'icono' => '✚'],
        ['clave' => 'auditoria', 'etiqueta' => 'Auditoría', 'ruta' => 'admin.auditoria', 'icono' => '☰'],
    ],

    // Inicialización del primer Admin técnico desde el navegador. NO hay variables de .env: la autorización inicial viene FIRMADA en el paquete
    // (directorio `autorizacion_admin/`, producido por la institución al empaquetar). Ver docs/fase17/INICIALIZACION_ADMIN_C01.md.
    'inicializacion' => [
        // ANFECA_AUTORIZACION_ADMIN_DIR es OPCIONAL y solo para el laboratorio (pruebas con una llave ficticia); en el despliegue no se define.
        'directorio' => env('ANFECA_AUTORIZACION_ADMIN_DIR', base_path('autorizacion_admin')),
        'minutos_enlace' => 30,
        'marca_ventana' => 'admin_inicializacion/ventana.json',
        'marca_enlace' => 'admin_inicializacion/enlace.json',
        'marca_cierre' => 'admin_inicializacion/cierre.json',
    ],
];
