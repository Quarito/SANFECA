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
];
