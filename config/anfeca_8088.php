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

    // Referencia estructural PRINCIPAL: el modelo institucional vigente de 38 tablas (esquema_referencia; firma
    // 38|190|38|38|38|98). Es la referencia de auditoría de todas las entregas. Los modelos de 36 tablas (PowerDesigner
    // anterior, con C-01) y de 37 tablas (8088) se conservan SOLO como antecedente histórico (sql_oficial, fisica37).
    'sql_oficial' => database_path('sql/oficial/anfeca_modelo_36_tablas_vigente.sql'),
    // Modelo institucional VIGENTE de 38 tablas (estructura exportada con pg_dump de 8095; incluye
    // organismo_accede_certificacion y persona.pers_id_organismo_accede_certificacion). Firma 38|190|38|38|38|98.
    // Variantes de nulabilidad autorizadas frente al esquema de referencia: ninguna (modelo institucional estricto;
    // certificado.cert_id_evaluacion NOT NULL según la estructura institucional vigente).
    // AUD (verificador): NINGUNA variante de nulabilidad está autorizada institucionalmente. Que el entorno de pruebas 8097
    // permita NULL en certificado.cert_id_evaluacion es una DIFERENCIA DE MODELO sin autorización: el verificador la
    // reporta como diferencia. Mientras no exista evidencia institucional escrita, la lista permanece vacía.
    'nulabilidad_autorizada' => [],
    'esquema_referencia' => env('ANFECA_ESQUEMA_REFERENCIA', database_path('sql/oficial/anfeca_modelo_38_tablas_vigente.sql')),

    // Inventario HISTÓRICO de las diferencias entre el antecedente de 36 tablas y el modelo vigente de 38
    // (docs/anfeca/AMPLIACIONES_MODELO.md y COMPARACION_36_37_TABLAS.md). Solo CLASIFICA la salida de
    // `--referencia=oficial` (antecedente): cada elemento está incorporado al modelo institucional vigente, por lo que NO se
    // presenta como ampliación no autorizada. No cambia el código de salida.
    'diferencias_documentadas' => array_map(fn ($d) => ['diferencia' => $d[0], 'id' => $d[1], 'estado' => $d[2]], [
        ['Tabla adicional: certificacion', 'A-01', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['convocatoria: columna adicional conv_anio', 'A-03', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['convocatoria: columna adicional conv_id_certificacion', 'A-02', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['estudio_profesional: columna adicional espr_id_area_certificacion', 'A-04', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['evaluacion: columna adicional eval_folio_evaluacion', 'A-07', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['historico_certificado: columna adicional hice_nombre', 'A-06', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['historico_certificado: columna adicional hice_apaterno', 'A-06', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['historico_certificado: columna adicional hice_amaterno', 'A-06', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['institucion: columna adicional inst_campus', 'A-05', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['institucion: columna adicional inst_sede', 'A-05', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['institucion.inst_numero_afiliacion: nulos permitidos, esperado not null', 'T-01', 'definición del modelo institucional vigente de 38 tablas (difiere del antecedente de 36)'],
        ['institucion.inst_facultad: nulos permitidos, esperado not null', 'T-01', 'definición del modelo institucional vigente de 38 tablas (difiere del antecedente de 36)'],
        ['institucion.inst_zona: nulos permitidos, esperado not null', 'T-01', 'definición del modelo institucional vigente de 38 tablas (difiere del antecedente de 36)'],
        ['solicitud_documento: columna adicional sodo_url', 'A-08', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        // F17-04: dos diferencias que el verificador reportaba como «NO DOCUMENTADA» (modelo físico de 38 tablas frente al de 37).
        ['Tabla adicional: organismo_accede_certificacion', 'A-09', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['persona: columna adicional pers_id_organismo_accede_certificacion', 'A-10', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['FK adicional: fk_persona_organismo_accede_certificacion', 'A-10', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['tipo_convocatoria.tico_tipo_convocatoria: longitud 150, esperada 50', 'T-02', 'definición del modelo institucional vigente de 38 tablas (difiere del antecedente de 36)'],
        ['FK adicional: fk_convocatoria_certificacion', 'A-02', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
        ['FK adicional: fk_estudio_area_certificacion', 'A-04', 'incorporado al modelo institucional vigente de 38 tablas (no existía en el antecedente de 36)'],
    ]),

    // Disco y carpeta de los expedientes. Ruta de cada archivo: {carpeta}/{SOLI_ID}/{SOCU_ID}.{ext}
    'disco' => env('ANFECA_DISCO_EXPEDIENTES', 'local'),
    'carpeta' => 'anfeca/expedientes',

    // USUARIO.USUA_ESTATUS (VARCHAR 20)
    'estatus_usuario' => [
        // Fase 17: USUA_ESTATUS expresa solo si la cuenta está habilitada (ACTIVO / INACTIVO). DATOS_AUTORIZADOS es un valor
        // HISTÓRICO: se reconoce (la cuenta está habilitada y los datos autorizados) pero ya no es una etapa funcional nueva
        // cuando ANFECA_AUTORIZACION_JSON está activa; la autorización pasa a evidencia independiente (AutorizacionDatos).
        'ACTIVO' => 'ACTIVO',                       // cuenta habilitada
        'AUTORIZADO' => 'DATOS_AUTORIZADOS',        // HISTÓRICO: cuenta habilitada con datos personales autorizados (bloqueados)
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

    // H-20 · ESTADOS GENERALES de la solicitud (C_ESTADO_SOLICITUD IDs 7, 8 y 9 del catálogo institucional). La aplicación
    // NO los crea: si falta alguno o su descripción no coincide, la operación se detiene. Las siglas (VARCHAR 2) se
    // conservan en ESTADO_SOLICITUD.ESSO_SIGLAS por compatibilidad (BO, EN, CO).
    'estados_generales' => [
        'BO' => [7, 'En borrador'],
        'EN' => [8, 'Enviado'],
        'CO' => [9, 'Completado'],
    ],

    // Registros HISTÓRICOS (solo lectura/compatibilidad): BO=5 «Borrador», EN=3 «Enviada», RF=1, FA=2, DP=4, CA=6.
    // Las lecturas se hacen por SIGLA; estos textos solo se usan si la persistencia JSON de etapas está desactivada
    // (modo de compatibilidad / reversión) para registrar RF, FA, DP y CA como en la 1.0.7.
    'estados_solicitud' => [
        'RF' => 'Datos de refrendo registrados',
        'FA' => 'Formación académica autorizada',
        'DP' => 'Documentos probatorios registrados',
        'CA' => 'Compromiso de entrega aceptado',
    ],

    // H-20 · Etapas RF/FA/DP/CA como evidencia JSON privada (EtapasSolicitud) con testigo de commit de PostgreSQL.
    // Desactivada por omisión: se activa con ANFECA_ETAPAS_JSON=true tras la aceptación y la comprobación del despliegue
    // institucional (conservación del almacenamiento privado). Si el testigo no está disponible se desactiva sola.
    'etapas_json' => [
        'activa' => (bool) env('ANFECA_ETAPAS_JSON', false),
    ],

    // Fase 17 · Autorización de datos personales como evidencia JSON privada POR PERSONA (independiente de USUA_ESTATUS).
    // Desactivada por omisión (se conserva el comportamiento anterior: USUA_ESTATUS = DATOS_AUTORIZADOS). Se activa con
    // ANFECA_AUTORIZACION_JSON=true tras la aceptación institucional; si el testigo de commit no está disponible se desactiva sola.
    'autorizacion_datos_json' => [
        'activa' => (bool) env('ANFECA_AUTORIZACION_JSON', false),
    ],

    // DOCUMENTO.DOCU_DESCRIPCION (VARCHAR 150): campo de la aplicación => descripción
    'documentos' => [
        'titulo_origen_archivo' => 'Título de licenciatura (origen)',
        'cedula_origen_archivo' => 'Cédula de licenciatura (origen)',
        'titulo_ultimo_grado_archivo' => 'Título del último grado',
        'cedula_ultimo_grado_archivo' => 'Cédula del último grado',
        'constancia_antiguedad_archivo' => 'Constancia de antigüedad',
        'comprobante_pago_archivo' => 'Comprobante de pago',
        'solicitud_articulo_14_archivo' => 'Carta solicitud de refrendo por Art. 14',
        'constancia_articulo_14_archivo' => 'Constancia de refrendo por Art. 14',
        'probatorio_articulo_14_archivo' => 'Documento probatorio por Art. 14',
        'link' => 'Enlace de evidencias',
    ],

    // OBS-023. Documentos adicionales del refrendo por artículo 13 o 14, por inciso (claves de DOCUMENTO arriba).
    // Regla aprobada (ART-07, D07 y D18): en todos los supuestos se presenta la solicitud (formato oficial firmado
    // con el inciso marcado) y un documento probatorio. El probatorio se identifica con el documento del catálogo
    // que corresponde al supuesto:
    //   13.1 y 14.1: titulares en el cargo, constancia con aval de la Secretaría Académica (ART-01, ART-03);
    //   14, 14.2 y 14.3: nombramiento de emérito u honoris causa, PRODEP vigente o SNII vigente (ART-02, ART-04, ART-05).
    // Los documentos académicos siguen siendo obligatorios en todo refrendo. El Link aplica a primera vez y refrendo normal; no aplica al refrendo por articulo.
    'documentos_articulo' => [
        '13.1' => ['solicitud_articulo_14_archivo', 'constancia_articulo_14_archivo'],
        '14' => ['solicitud_articulo_14_archivo', 'probatorio_articulo_14_archivo'],
        '14.1' => ['solicitud_articulo_14_archivo', 'constancia_articulo_14_archivo'],
        '14.2' => ['solicitud_articulo_14_archivo', 'probatorio_articulo_14_archivo'],
        '14.3' => ['solicitud_articulo_14_archivo', 'probatorio_articulo_14_archivo'],
    ],

    // ESTADO_DOCUMENTO.ESDO_ESTADO_DOCUMENTO (VARCHAR 250)
    'estados_documento' => [
        'CARGADO' => 'Entregado',
        'SUSTITUIDO' => 'Sustituido por una versión posterior',
        'VALIDADO' => 'Validado',
        'CON_OBSERVACIONES' => 'Con observaciones de la coordinación',
        'NO_VALIDO' => 'Rechazado',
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
            // OBS-018: denominaciones del histórico (HICE_AREA_CERTIFICACION).
            'Otras Profesiones',
            'Otras Disciplinas',
        ],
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

    // OBS-027. Certificaciones con reglas funcionales implementadas. Una convocatoria vigente de otra certificación
    // (CACSLA, CACECA) no se habilita y se reporta en el diagnóstico.
    'certificaciones_soportadas' => ['ANFECA'],

    // OBS-027. Condiciones de aplicación que el modelo físico NO registra (no tiene columnas de modalidad ni de tipo de
    // personal por convocatoria). Clave: CONVOCATORIA.CONV_ID_CONVOCATORIA. Es la asociación aprobada para las tres
    // convocatorias ANFECA registradas en 8090, que antes estaba fija en el código (Catalogo::convocatoria, con el año
    // 2027 escrito). La vigencia (conv_fecha_inicio_registro / conv_fecha_fin_registro), la habilitación
    // (tipo_convocatoria.tico_estado) y la certificación registrada (conv_id_certificacion → certificacion) se leen
    // SIEMPRE de PostgreSQL. «certificacion» aquí solo se usa si la base no la registra; si la registra distinta, la
    // convocatoria se marca inconsistente. Una convocatoria nueva requiere su regla autorizada (decisión institucional).
    'convocatorias_reglas' => [
        1 => ['certificacion' => 'ANFECA', 'tramites' => ['inicial'], 'tipos_personal' => [1, 2]],
        2 => ['certificacion' => 'ANFECA', 'tramites' => ['refrendo'], 'tipos_personal' => [1, 2]],
        3 => ['certificacion' => 'ANFECA', 'tramites' => ['inicial'], 'tipos_personal' => [3]],
    ],

    // H-026 / AUD-003. Compromiso de entrega de documentación: fecha límite fija (26/02/2027) en TextoCompromiso.
    // vigente_desde (opcional; AAAA-MM-DD HH:MM, America/Mexico_City): aceptaciones previas conservan el texto anterior.
    'compromiso' => [
        'vigente_desde' => env('ANFECA_COMPROMISO_VIGENTE_DESDE'),
    ],

    // ROL / PRIVILEGIO / ROL_PRIVILEGIO
    'roles' => [
        'solicitante' => ['solicitar_certificacion'],
        'superusuario' => ['consultar_solicitudes', 'consultar_expedientes', 'alcance_nacional'],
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
    // Interruptores de funciones por validar (apagados por omisión; no alteran la estructura de PostgreSQL).
    //  · consulta_operativa_refrendo: antecedentes operativos (certificado/refrendo_certificado) con prioridad sobre el histórico.
    //  · confirmacion_antecedentes: confirmación Sí/No del solicitante sobre sus antecedentes (requiere incidencias y avisos internos).
    //  · transferencia_automatica_antecedentes: transferencia individual y TRANSPARENTE hacia certificado/refrendo_certificado tras
    //    autorizar el trámite de refrendo (independiente de las otras dos; se omite sola si la estructura no la admite).
    'transferencia_automatica_antecedentes' => (bool) env('ANFECA_TRANSFERENCIA_AUTOMATICA_ANTECEDENTES', true),
    'consulta_operativa_refrendo' => (bool) env('ANFECA_CONSULTA_OPERATIVA_REFRENDO', false),
    'confirmacion_antecedentes' => (bool) env('ANFECA_CONFIRMACION_ANTECEDENTES', false),

    // Almacenamiento privado auxiliar PROVISIONAL (fuera de public): evidencia de procedencia de antecedentes e
    // incidencias de confirmación. No es una segunda base de datos general; se sustituirá cuando la institución
    // autorice la estructura definitiva (ver docs/cierre-coordinacion/DECISIONES_PROVISIONALES.md).
    'almacen_privado' => env('ANFECA_ALMACEN_PRIVADO', storage_path('app/private/anfeca')),

];
