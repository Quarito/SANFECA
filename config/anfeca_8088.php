<?php

/*
|--------------------------------------------------------------------------
| ANFECA sobre las 36 tablas oficiales (PowerDesigner)
|--------------------------------------------------------------------------
|
| Diccionario de datos de los catálogos que la aplicación necesita dentro del modelo oficial.
| Solo son VALORES (filas de catálogo): ninguna entrada crea tablas, columnas ni esquemas.
| Las decisiones de mapeo están en docs/anfeca/INTEGRACION_36_TABLAS_8088.md.
|
*/

return [

    // Dos referencias estructurales, claramente diferenciadas (anfeca:verificar-esquema):
    //  · sql_oficial: MODELO OFICIAL AUTORIZADO de 36 tablas (export PowerDesigner + corrección autorizada C-01).
    //    Referencia por omisión. Es la única que acredita autorización.
    //  · esquema_referencia: MODELO FÍSICO RESTAURADO desde la base real de 8088 (pg_dump, 37 tablas). Acredita
    //    compatibilidad técnica, NO autorización de sus ampliaciones (anfeca:verificar-esquema --referencia=fisica).
    'sql_oficial' => database_path('sql/oficial/anfeca_modelo_36_tablas_vigente.sql'),
    'esquema_referencia' => database_path('modelo_actual_8088/esquema.sql'),

    // Inventario de las 17 diferencias del modelo físico de 8088 frente al modelo oficial autorizado
    // (docs/anfeca/AMPLIACIONES_MODELO.md y COMPARACION_36_37_TABLAS.md). Solo CLASIFICA la salida del verificador:
    // ninguna entrada autoriza una ampliación ni cambia el código de salida.
    'diferencias_documentadas' => array_map(fn ($d) => ['diferencia' => $d[0], 'id' => $d[1], 'estado' => $d[2]], [
        ['Tabla adicional: certificacion', 'A-01', 'ampliación física pendiente de autorización'],
        ['convocatoria: columna adicional conv_anio', 'A-03', 'ampliación física pendiente de autorización'],
        ['convocatoria: columna adicional conv_id_certificacion', 'A-02', 'ampliación física pendiente de autorización'],
        ['estudio_profesional: columna adicional espr_id_area_certificacion', 'A-04', 'dependencia operativa del modelo físico; pendiente de resolución estructural'],
        ['evaluacion: columna adicional eval_folio_evaluacion', 'A-07', 'ampliación física pendiente de confirmar'],
        ['historico_certificado: columna adicional hice_nombre', 'A-06', 'ampliación física pendiente de confirmar'],
        ['historico_certificado: columna adicional hice_apaterno', 'A-06', 'ampliación física pendiente de confirmar'],
        ['historico_certificado: columna adicional hice_amaterno', 'A-06', 'ampliación física pendiente de confirmar'],
        ['institucion: columna adicional inst_campus', 'A-05', 'ampliación física pendiente de autorización'],
        ['institucion: columna adicional inst_sede', 'A-05', 'ampliación física pendiente de autorización'],
        ['institucion.inst_numero_afiliacion: nulos permitidos, esperado not null', 'T-01', 'diferencia técnica de restricción pendiente de decisión'],
        ['institucion.inst_facultad: nulos permitidos, esperado not null', 'T-01', 'diferencia técnica de restricción pendiente de decisión'],
        ['institucion.inst_zona: nulos permitidos, esperado not null', 'T-01', 'diferencia técnica de restricción pendiente de decisión'],
        ['solicitud_documento: columna adicional sodo_url', 'A-08', 'ampliación física pendiente de confirmar'],
        ['tipo_convocatoria.tico_tipo_convocatoria: longitud 150, esperada 50', 'T-02', 'diferencia técnica de longitud pendiente de decisión'],
        ['FK adicional: fk_convocatoria_certificacion', 'A-02', 'llave física pendiente de autorización'],
        ['FK adicional: fk_estudio_area_certificacion', 'A-04', 'llave física; dependencia operativa pendiente de resolución estructural'],
    ]),

    // Disco y carpeta de los expedientes. Ruta de cada archivo: {carpeta}/{SOLI_ID}/{SOCU_ID}.{ext}
    'disco' => env('ANFECA_DISCO_EXPEDIENTES', 'local'),
    'carpeta' => 'anfeca/expedientes',

    // USUARIO.USUA_ESTATUS (VARCHAR 20)
    'estatus_usuario' => [
        'ACTIVO' => 'ACTIVO',                       // cuenta registrada, datos sin autorizar
        'AUTORIZADO' => 'DATOS_AUTORIZADOS',        // datos personales autorizados (bloqueados)
        'INACTIVO' => 'INACTIVO',
    ],

    // TIPO_COMUNICACION: clave interna => TICO_TIPO_COMUNICACION (VARCHAR 50). Solo medios de contacto.
    // La información geográfica proviene exclusivamente de ENTIDAD_FEDERATIVA, ALCALDIA_MUNICIPIO y COLONIA (SEPOMEX).
    // TEL_PARTICULAR usa la descripción vigente en el catálogo de 8088 («Teléfono de casa»); la etiqueta del formulario
    // sigue siendo «Teléfono particular». Una base que ya lo registró como «Teléfono particular» se reconoce como
    // equivalente: se lee y se escribe sobre el tipo existente y nunca se crea un segundo tipo.
    'tipos_comunicacion' => [
        'CORREO' => 'Correo electrónico',
        'TEL_PARTICULAR' => 'Teléfono de casa',
        'TEL_CELULAR' => 'Teléfono celular',
    ],
    'tipos_comunicacion_equivalentes' => [
        'TEL_PARTICULAR' => ['Teléfono particular'],
    ],

    // C_ESTADO_SOLICITUD (VARCHAR 50) y siglas de ESTADO_SOLICITUD.ESSO_SIGLAS (VARCHAR 2)
    'estados_solicitud' => [
        'BO' => 'Borrador',
        'RF' => 'Datos de refrendo registrados',
        'FA' => 'Formación académica autorizada',
        'DP' => 'Documentos probatorios registrados',
        'CA' => 'Compromiso de entrega aceptado',
        'EN' => 'Enviada',
    ],

    // DOCUMENTO.DOCU_DESCRIPCION (VARCHAR 150): campo de la aplicación => descripción
    // DOCUMENTO: campo de la pantalla => descripción REAL del catálogo (se compara sin distinguir acentos, mayúsculas ni
    // signos). Solo los documentos que la persona CARGA en Documentos probatorios. Catálogo real de 8090:
    //   1 Constancia de antigüedad · 2 Carta solicitud de refrendo por Art. 14 · 3 Constancia de refrendo por Art. 14 ·
    //   4 Documento probatorio por Art. 14 · 5 Comprobante de pago · 6 Fotografías físicas · 7 Comprobante de pago original
    // - Título y cédula NO son tipos de DOCUMENTO: se guardan en PERSONA_ESTUDIO_PROFESIONAL (pees_url_titulo/_cedula).
    // - 6 y 7 son la entrega física del compromiso (no se cargan en el sistema).
    // - 4 «Documento probatorio por Art. 14» no tiene campo en la pantalla aprobada (solo dos documentos del artículo).
    // - El «Link» de evidencias no tiene tipo en el catálogo: la pantalla solo lo pide si el catálogo lo tuviera.
    'documentos' => [
        'constancia_antiguedad_archivo' => 'Constancia de antigüedad',
        'comprobante_pago_archivo' => 'Comprobante de pago',
        'solicitud_articulo_14_archivo' => 'Carta solicitud de refrendo por Art. 14',
        'constancia_articulo_14_archivo' => 'Constancia de refrendo por Art. 14',
    ],

    // ESTADO_DOCUMENTO real: 1 Entregado · 2 Rechazado · 3 Validado. La carga de la persona registra «Entregado».
    // Rechazado y Validado pertenecen a la revisión documental (no activada). La sustitución de un documento NO es un
    // estado: cada carga es una fila nueva de SOLICITUD_DOCUMENTO y la vigente es la más reciente de su tipo.
    'estados_documento' => [
        'ENTREGADO' => 'Entregado',
        'RECHAZADO' => 'Rechazado',
        'VALIDADO' => 'Validado',
    ],

    'niveles_profesionales' => ['Licenciatura', 'Especialidad', 'Maestría', 'Doctorado'],

    // ESTUDIO_PROFESIONAL.ESPR_ESTADO (VARCHAR 3): [origen del nombre][categoría del título]
    //   origen: G = categoría general sin título específico, C = catálogo ANUIES, M = captura manual, O = «Otro» (texto libre)
    //   categoría: A Administración, C Contaduría, I Informática, N Negocios Internacionales, O Otro
    'categorias_titulo' => [
        'A' => 'Administración',
        'C' => 'Contaduría',
        'I' => 'Informática',
        'N' => 'Negocios Internacionales',
        'O' => 'Otro',
    ],

    // Nombres internos de las áreas (reglas, equivalencias y pantallas). La base es la referencia: cada nombre se
    // resuelve a la fila existente de AREA_CERTIFICACION por su descripción exacta o por una equivalente (sin
    // distinguir acentos, mayúsculas ni signos). Nunca se crea un área duplicada.
    'areas_certificacion' => [
        'Contaduría Pública',
        'Administración',
        'Informática Administrativa',
        'Negocios Internacionales',
        'Disciplinas vinculadas al ámbito económico-administrativo',
    ],
    'areas_certificacion_equivalentes' => [
        'Disciplinas vinculadas al ámbito económico-administrativo' => [
            'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo',
            'Otras disciplinas vinculadas al ámbito económico-administrativo',
        ],
    ],

    // Solo para sembrar BASES DE PRUEBA vacías (anfeca:catalogos). La aplicación NO valida contra esta lista: lee
    // tipo_personal_academico de PostgreSQL y guarda el id real. Son las cuatro descripciones reales de 8090.
    'tipos_personal_academico' => [
        'Profesoras y profesores de Tiempo Completo (mínimo 40 horas)',
        'Profesoras y profesores de Medio Tiempo (20 horas)',
        'Profesoras y profesores de Asignatura de Educación Superior (PAES) 20 horas',
        'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas',
    ],

    // ARTICULO_SUBINDICE (subíndice VARCHAR 10 => descripción VARCHAR 100)
    'articulos_subindice' => [
        '13.1' => 'Artículo 13, inciso 13.1',
        '14' => 'Artículo 14',
        '14.1' => 'Artículo 14, inciso 14.1',
        '14.2' => 'Artículo 14, inciso 14.2',
        '14.3' => 'Artículo 14, inciso 14.3',
    ],

    // TIPO_CONVOCATORIA: siglas (certificación elegida en pantalla) => descripción (VARCHAR 50)
    'certificaciones' => [
        'ANFECA' => 'Certificación académica ANFECA',
        'CACSLA' => 'Certificación académica CACSLA',
        'CACECA' => 'Certificación académica CACECA',
    ],

    // ROL / PRIVILEGIO / ROL_PRIVILEGIO
    'roles' => [
        'solicitante' => ['solicitar_certificacion'],
        'coordinador_nacional' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_nacional'],
        'coordinador_zona_1' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_1'],
        'coordinador_zona_2' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_2'],
        'coordinador_zona_3' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_3'],
        'coordinador_zona_4' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_4'],
        'coordinador_zona_5' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_5'],
        'coordinador_zona_6' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_6'],
        'coordinador_zona_7' => ['consultar_solicitudes', 'consultar_expedientes', 'revisar_documentos', 'alcance_zona_7'],
    ],

    'privilegios' => [
        'solicitar_certificacion' => 'Registrar y enviar solicitudes de certificación propias',
        'consultar_solicitudes' => 'Consultar la bandeja de solicitudes dentro de su alcance',
        'consultar_expedientes' => 'Consultar expedientes y documentos dentro de su alcance',
        'revisar_documentos' => 'Registrar la revisión documental dentro de su alcance',
        'alcance_nacional' => 'Alcance de coordinación nacional (todas las zonas)',
        'alcance_zona_1' => 'Alcance de coordinación regional: Zona 1',
        'alcance_zona_2' => 'Alcance de coordinación regional: Zona 2',
        'alcance_zona_3' => 'Alcance de coordinación regional: Zona 3',
        'alcance_zona_4' => 'Alcance de coordinación regional: Zona 4',
        'alcance_zona_5' => 'Alcance de coordinación regional: Zona 5',
        'alcance_zona_6' => 'Alcance de coordinación regional: Zona 6',
        'alcance_zona_7' => 'Alcance de coordinación regional: Zona 7',
    ],

    // Periodicidad del refrendo (años) y número máximo de refrendos del histórico.
    'periodicidad_refrendo' => 3,
    'refrendos_maximos' => 7,
];
