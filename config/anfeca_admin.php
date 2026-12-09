<?php

/*
| F17-02 · Módulo técnico independiente (perfil `admin`). El menú se define aquí; el acceso lo concede únicamente el rol de la cuenta
| y los privilegios de ROL_PRIVILEGIO (nunca correos escritos en el código).
*/
return [
    'menu' => [
        ['clave' => 'inicio', 'etiqueta' => 'Inicio', 'ruta' => 'admin.inicio', 'icono' => '⌂'],
        ['clave' => 'usuarios', 'etiqueta' => 'Usuarios', 'ruta' => 'admin.usuarios', 'icono' => '♙'],
        ['clave' => 'seguimiento', 'etiqueta' => 'Seguimiento', 'ruta' => 'admin.seguimiento', 'icono' => '◔'],
        ['clave' => 'diagnostico', 'etiqueta' => 'Diagnóstico', 'ruta' => 'admin.diagnostico', 'icono' => '✚'],
        ['clave' => 'sistema', 'etiqueta' => 'Estado del sistema', 'ruta' => 'admin.sistema', 'icono' => '⚙'],
        ['clave' => 'incidencias', 'etiqueta' => 'Incidencias', 'ruta' => 'admin.incidencias', 'icono' => '⚠'],
    ],
];
