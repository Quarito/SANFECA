<?php

/*
|--------------------------------------------------------------------------
| ANFECA · Catálogos académicos
|--------------------------------------------------------------------------
| Catálogo de posgrados (Especialidad, Maestría, Doctorado) para «Último grado de estudios».
| - El JSON se GENERA fuera del repositorio (scripts/anfeca/catalogos/clasificar_posgrados.py) y se
|   instala en una ubicación privada de ejecución legible por PHP (nunca en public/, nunca el Excel).
| - La bandera está DESACTIVADA por omisión. Con la bandera activa, el formulario nuevo solo se usa si
|   además el archivo es íntegro y la migración aditiva está aplicada; si no, se registra el error y se
|   conserva el formulario anterior con un aviso visible (nunca un catálogo vacío silencioso).
*/

return [
    // Fuente ÚNICA de programas académicos: public.estudio_profesional (sin JSON ni catálogos externos ANUIES).
    // Valor real de ESPR_ESTADO de los programas vigentes del catálogo.
    'estado_activo' => env('ANFECA_ESTUDIOS_ESTADO_ACTIVO', 'ACT'),

    // Área de certificación (descripción real, resuelta por Catalogo::areaInterna) → categoría de título de la pantalla.
    'categoria_por_area' => [
        'Contaduría Pública' => 'Contaduría',
        'Administración' => 'Administración',
        'Informática Administrativa' => 'Informática',
        'Negocios Internacionales' => 'Negocios Internacionales',
        'Disciplinas vinculadas al ámbito económico-administrativo' => 'Otro',
    ],

    'posgrados' => [
        'activo' => (bool) env('ANFECA_CATALOGO_POSGRADOS', true),
        // Límites del endpoint y de la captura manual.
        'maximo_resultados' => 400,
        'titulo_manual_maximo' => 200,   // cabe también en titulo_ultimo_grado_otro (varchar 200)
        'titulo_manual_minimo' => 5,
    ],

    /*
     * Catálogo PRELIMINAR de licenciaturas (Anuario ANUIES 2000-2001 a 2025-2026) para «Nombre del Título» de la
     * Formación Académica de Origen. Desactivado por omisión; requiere la migración propuesta 2026_11_28_000000.
     * La clasificación es administrativa (no es equivalencia normativa ni criterio de elegibilidad).
     */
    'licenciaturas' => [
        'activo' => (bool) env('ANFECA_CATALOGO_LICENCIATURAS', true),
        'maximo_resultados' => 60,
        'busqueda_minima' => 3,
        'titulo_manual_maximo' => 200,
        'titulo_manual_minimo' => 5,
    ],

    /*
     * Casilla «Cuento con estudios de posgrado concluidos» (escenarios: solo licenciatura / licenciatura con posgrado).
     * Bandera independiente del catálogo de licenciaturas. Requiere la columna cuenta_con_posgrado.
     */
    'declaracion_posgrado' => [
        'activo' => (bool) env('ANFECA_DECLARACION_POSGRADO', false),
        // Áreas de certificación que EXIGEN posgrado (no admiten el escenario «solo licenciatura»). Fundamento:
        // Reglamento para la Certificación Académica vigente, arts. 1 y 13 («Disciplinas vinculadas … con estudios de
        // posgrado»); Instrumentos de evaluación 2026, factor 1.1 («es requisito contar con algún posgrado en áreas
        // afines»). La convocatoria 2026 (base I.4) pide el posgrado «en caso de poseerlo» para las demás áreas.
        'areas_que_exigen_posgrado' => ['Disciplinas vinculadas al ámbito económico-administrativo'],
    ],
];
