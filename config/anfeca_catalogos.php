<?php

// Formación académica consultada en el modelo PostgreSQL vigente.
return [
    // Área de certificación (descripción real, resuelta por Catalogo::areaInterna) → categoría de título de la pantalla.
    'categoria_por_area' => [
        'Contaduría Pública' => 'Contaduría',
        'Administración' => 'Administración',
        'Informática Administrativa' => 'Informática',
        'Negocios Internacionales' => 'Negocios Internacionales',
        'Disciplinas vinculadas al ámbito económico-administrativo' => 'Otro',
    ],

    'posgrados' => ['maximo_resultados' => 400],

    'licenciaturas' => [
        'maximo_resultados' => 60,
        'busqueda_minima' => 3,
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
