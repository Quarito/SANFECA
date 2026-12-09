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

    // C01 · Inicialización del primer Admin técnico desde el navegador (opción D, sin accesos ocultos).
    // NADA de esto concede privilegios por sí solo: la identidad autorizada solo HABILITA enviar un enlace de un solo uso al buzón;
    // el privilegio lo da el rol `admin` de ROL/ROL_PRIVILEGIO tras demostrar la titularidad del correo. Valores de DESPLIEGUE (.env),
    // nunca en el código ni en el TAR.
    'inicializacion' => [
        // Identidad institucional previamente autorizada (correo institucional). Vacío = inicialización cerrada.
        'correo_autorizado' => env('ANFECA_ADMIN_INICIAL_CORREO'),
        // Autorización EXPRESA para que la activación registre las 5 filas de catálogo del perfil admin (rol, 2 privilegios,
        // 2 asignaciones). Apagada por omisión: sin ella, si el catálogo no existe la activación se niega (no se modifican catálogos).
        'registrar_catalogo' => (bool) env('ANFECA_ADMIN_INICIAL_CATALOGO', false),
        'minutos_enlace' => 30,
        'marca_cierre' => 'admin_inicializacion/cierre.json',
    ],
];
