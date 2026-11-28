-- =====================================================================================================================
-- ANFECA 8088 · Diagnóstico CONSOLIDADO de solo lectura: conteo por tabla, catálogos con y sin datos, activos/inactivos,
-- duplicados potenciales, dependencias y PERMISOS reales del rol conectado (para la propuesta de mínimo privilegio).
-- Transacción READ ONLY terminada en ROLLBACK; no muestra datos personales (solo conteos y catálogos).
-- Uso (VS Code SSH):
--   PGOPTIONS='-c default_transaction_read_only=on' /usr/pgsql-18/bin/psql -X -h 127.0.0.1 -p 5488 -U anfeca_8088 \
--     -d certificacion_anfeca -v ON_ERROR_STOP=0 -f diagnostico_catalogos_permisos.sql 2>&1 | tee ~/diagnostico_catalogos_$(date +%Y%m%d_%H%M).txt
-- ON_ERROR_STOP=0: si el rol no puede leer una tabla (p. ej. certificacion), el error queda registrado y continúa.
-- =====================================================================================================================
\pset footer off
\pset null '(nulo)'
BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;

\echo '== 0. Conexión'
SELECT current_database() AS base, current_setting('port') AS puerto, current_user AS rol, version() AS version;

\echo '== 1. PERMISOS del rol conectado por tabla (S=SELECT I=INSERT U=UPDATE D=DELETE) y propietario'
SELECT c.relname AS tabla, pg_get_userbyid(c.relowner) AS propietario,
       concat_ws('', CASE WHEN has_table_privilege(c.oid, 'SELECT') THEN 'S' END, CASE WHEN has_table_privilege(c.oid, 'INSERT') THEN 'I' END,
                 CASE WHEN has_table_privilege(c.oid, 'UPDATE') THEN 'U' END, CASE WHEN has_table_privilege(c.oid, 'DELETE') THEN 'D' END) AS permisos
  FROM pg_class c WHERE c.relnamespace = 'public'::regnamespace AND c.relkind = 'r' ORDER BY 1;
SELECT c.relname AS secuencia, has_sequence_privilege(c.oid, 'USAGE') AS usage, has_sequence_privilege(c.oid, 'SELECT') AS lectura,
       has_sequence_privilege(c.oid, 'UPDATE') AS actualizacion
  FROM pg_class c WHERE c.relnamespace = 'public'::regnamespace AND c.relkind = 'S' ORDER BY 1;
SELECT has_schema_privilege('public', 'USAGE') AS usage_public, has_schema_privilege('public', 'CREATE') AS create_public,
       has_database_privilege(current_database(), 'TEMP') AS temp, has_database_privilege(current_database(), 'CREATE') AS create_db,
       (SELECT rolsuper FROM pg_roles WHERE rolname = current_user) AS superusuario;

\echo '== 2. Conteo exacto por tabla (las que el rol no pueda leer aparecerán como error y se omiten)'
SELECT 'acta' AS tabla, count(*) FROM public.acta UNION ALL SELECT 'alcaldia_municipio', count(*) FROM public.alcaldia_municipio
UNION ALL SELECT 'area_certificacion', count(*) FROM public.area_certificacion UNION ALL SELECT 'articulo_subindice', count(*) FROM public.articulo_subindice
UNION ALL SELECT 'c_estado_solicitud', count(*) FROM public.c_estado_solicitud UNION ALL SELECT 'certificado', count(*) FROM public.certificado
UNION ALL SELECT 'colonia', count(*) FROM public.colonia UNION ALL SELECT 'comunicacion', count(*) FROM public.comunicacion
UNION ALL SELECT 'convocatoria', count(*) FROM public.convocatoria UNION ALL SELECT 'dictamen', count(*) FROM public.dictamen
UNION ALL SELECT 'documento', count(*) FROM public.documento UNION ALL SELECT 'domicilio', count(*) FROM public.domicilio
UNION ALL SELECT 'entidad_federativa', count(*) FROM public.entidad_federativa UNION ALL SELECT 'estado_documento', count(*) FROM public.estado_documento
UNION ALL SELECT 'estado_solicitud', count(*) FROM public.estado_solicitud UNION ALL SELECT 'estado_solicitud_documento', count(*) FROM public.estado_solicitud_documento
UNION ALL SELECT 'estudio_profesional', count(*) FROM public.estudio_profesional UNION ALL SELECT 'evaluacion', count(*) FROM public.evaluacion
UNION ALL SELECT 'historico_certificado', count(*) FROM public.historico_certificado UNION ALL SELECT 'institucion', count(*) FROM public.institucion
UNION ALL SELECT 'nivel_profesional', count(*) FROM public.nivel_profesional UNION ALL SELECT 'pago', count(*) FROM public.pago
UNION ALL SELECT 'persona', count(*) FROM public.persona UNION ALL SELECT 'persona_estudio_profesional', count(*) FROM public.persona_estudio_profesional
UNION ALL SELECT 'privilegio', count(*) FROM public.privilegio UNION ALL SELECT 'refrendo_certificado', count(*) FROM public.refrendo_certificado
UNION ALL SELECT 'rol', count(*) FROM public.rol UNION ALL SELECT 'rol_privilegio', count(*) FROM public.rol_privilegio
UNION ALL SELECT 'sede', count(*) FROM public.sede UNION ALL SELECT 'solicitud', count(*) FROM public.solicitud
UNION ALL SELECT 'solicitud_documento', count(*) FROM public.solicitud_documento UNION ALL SELECT 'tipo_comunicacion', count(*) FROM public.tipo_comunicacion
UNION ALL SELECT 'tipo_convocatoria', count(*) FROM public.tipo_convocatoria UNION ALL SELECT 'tipo_dictamen', count(*) FROM public.tipo_dictamen
UNION ALL SELECT 'tipo_personal_academico', count(*) FROM public.tipo_personal_academico UNION ALL SELECT 'usuario', count(*) FROM public.usuario
ORDER BY 1;
\echo '   certificacion (por separado: puede no tener SELECT para el rol de la aplicación)'
SELECT count(*) AS certificacion FROM public.certificacion;
SELECT certi_id_certificacion, certi_nombre FROM public.certificacion ORDER BY 1;

\echo '== 3. Catálogos: contenido (solo tablas de catálogo, sin datos personales)'
SELECT tico_id_tipo_convocatoria, tico_siglas, tico_tipo_convocatoria, tico_estado FROM public.tipo_convocatoria ORDER BY 1;
SELECT conv_id_convocatoria, conv_id_tipo_convocatoria, conv_id_certificacion, conv_anio, conv_nombre, conv_monto_recuperacion,
       conv_fecha_inicio_registro, conv_fecha_fin_registro FROM public.convocatoria ORDER BY 1;
SELECT * FROM public.tipo_personal_academico ORDER BY 1;
SELECT * FROM public.articulo_subindice ORDER BY 1;
SELECT docu_id_documento, docu_descripcion, docu_estatus FROM public.documento ORDER BY 1;
SELECT * FROM public.estado_documento ORDER BY 1;
SELECT * FROM public.tipo_comunicacion ORDER BY 1;
SELECT * FROM public.tipo_dictamen ORDER BY 1;
SELECT * FROM public.nivel_profesional ORDER BY 1;
SELECT rol_id_rol, rol_nombre FROM public.rol ORDER BY 1;
SELECT priv_id_privilegio, priv_nombre FROM public.privilegio ORDER BY 1;
SELECT rp.* FROM public.rol_privilegio rp ORDER BY 1, 2;
SELECT inst_zona AS zona, count(*) AS instituciones, count(*) FILTER (WHERE inst_numero_afiliacion IS NULL) AS sin_afiliacion,
       count(*) FILTER (WHERE inst_campus IS NOT NULL) AS con_campus, count(*) FILTER (WHERE inst_sede IS NOT NULL) AS con_sede,
       count(*) FILTER (WHERE inst_coord_regional_cert_academica IS NOT NULL) AS con_coord_regional FROM public.institucion GROUP BY 1 ORDER BY 1;
SELECT (SELECT count(*) FROM public.entidad_federativa) AS entidades, (SELECT count(*) FROM public.alcaldia_municipio) AS municipios,
       (SELECT count(*) FROM public.colonia) AS colonias, (SELECT count(DISTINCT colo_codigo_postal) FROM public.colonia) AS codigos_postales;

\echo '== 4. ESTUDIO_PROFESIONAL: total, por nivel, estado y área (matriz nivel–área)'
SELECT e.espr_estado AS estado, count(*) AS programas FROM public.estudio_profesional e GROUP BY 1 ORDER BY 1;
SELECT coalesce(a.area_descripcion, 'Sin área') AS area, a.area_id_area_certificacion AS id_area,
       count(*) FILTER (WHERE n.nipr_nivel_profesional ILIKE 'licenciatura%') AS licenciaturas,
       count(*) FILTER (WHERE n.nipr_nivel_profesional ILIKE 'especialidad%') AS especialidades,
       count(*) FILTER (WHERE n.nipr_nivel_profesional ILIKE 'maestr%') AS maestrias,
       count(*) FILTER (WHERE n.nipr_nivel_profesional ILIKE 'doctor%') AS doctorados, count(*) AS total
  FROM public.estudio_profesional e JOIN public.nivel_profesional n ON n.nipr_id_nivel_profesional = e.espr_id_nivel_profesional
  LEFT JOIN public.area_certificacion a ON a.area_id_area_certificacion = e.espr_id_area_certificacion
 GROUP BY 1, 2 ORDER BY 2 NULLS LAST;
SELECT count(*) AS programas_duplicados_por_nombre_nivel FROM (SELECT 1 FROM public.estudio_profesional
  GROUP BY lower(btrim(espr_nombre)), espr_id_nivel_profesional HAVING count(*) > 1) x;

\echo '== 5. Duplicados potenciales en catálogos (normalizados: sin acentos, mayúsculas ni espacios)'
SELECT 'area_certificacion' AS catalogo, count(*) - count(DISTINCT lower(translate(btrim(area_descripcion), 'ÁÉÍÓÚáéíóú', 'AEIOUaeiou'))) AS duplicados FROM public.area_certificacion
UNION ALL SELECT 'c_estado_solicitud', count(*) - count(DISTINCT lower(btrim(ceso_estado_solicitud))) FROM public.c_estado_solicitud
UNION ALL SELECT 'documento', count(*) - count(DISTINCT lower(btrim(docu_descripcion))) FROM public.documento
UNION ALL SELECT 'tipo_comunicacion', count(*) - count(DISTINCT lower(btrim(tico_tipo_comunicacion))) FROM public.tipo_comunicacion
UNION ALL SELECT 'tipo_personal_academico', count(*) - count(DISTINCT lower(btrim(tipa_descripcion))) FROM public.tipo_personal_academico
UNION ALL SELECT 'nivel_profesional', count(*) - count(DISTINCT lower(btrim(nipr_nivel_profesional))) FROM public.nivel_profesional
UNION ALL SELECT 'rol', count(*) - count(DISTINCT lower(btrim(rol_nombre))) FROM public.rol;

\echo '== 6. Uso de c_estado_solicitud por las solicitudes (Borrador/En borrador, Enviada/Enviado, Completado)'
SELECT c.ceso_id_c_estado_solicitud AS id, c.ceso_estado_solicitud AS estado, count(e.*) AS eventos,
       string_agg(DISTINCT e.esso_siglas, ', ') AS siglas_usadas
  FROM public.c_estado_solicitud c LEFT JOIN public.estado_solicitud e ON e.esso_id_c_estado_solicitud = c.ceso_id_c_estado_solicitud
 GROUP BY 1, 2 ORDER BY 1;

ROLLBACK;
\echo 'Diagnóstico terminado: solo lectura; nada se modificó.'
