-- =====================================================================================================================
-- ANFECA · OBS-027. Diagnóstico de SOLO LECTURA de convocatorias (transacción READ ONLY; no modifica nada).
-- Estructura real, registros, vigencia en la fecha institucional (America/Mexico_City), relación con solicitudes y
-- posibles inconsistencias. Sin datos personales.
-- Uso: sudo -u postgres psql -h /run/anfeca-pg8088 -p 5488 -d certificacion_anfeca_8090 -f diagnostico_convocatorias.sql
-- =====================================================================================================================
\set ON_ERROR_STOP on
BEGIN TRANSACTION READ ONLY;
\echo '== Fecha institucional'
SELECT (now() AT TIME ZONE 'America/Mexico_City')::date AS hoy_mexico, now() AS ahora_servidor;
\echo '== Estructura: convocatoria, tipo_convocatoria, certificacion'
SELECT table_name, column_name, data_type, character_maximum_length, is_nullable
  FROM information_schema.columns WHERE table_schema = 'public' AND table_name IN ('convocatoria', 'tipo_convocatoria', 'certificacion')
 ORDER BY table_name, ordinal_position;
\echo '== Llaves foráneas relacionadas'
SELECT conname, conrelid::regclass AS tabla, confrelid::regclass AS referencia, pg_get_constraintdef(oid) AS definicion
  FROM pg_constraint WHERE contype = 'f' AND (conrelid::regclass::text IN ('convocatoria', 'solicitud') OR confrelid::regclass::text = 'convocatoria');
\echo '== tipo_convocatoria y certificacion'
SELECT * FROM tipo_convocatoria ORDER BY 1;
SELECT * FROM certificacion ORDER BY 1;
\echo '== Convocatorias y situación de registro HOY'
SELECT c.conv_id_convocatoria AS id, c.conv_nombre, c.conv_anio, c.conv_id_tipo_convocatoria AS tipo, t.tico_siglas, t.tico_estado,
       c.conv_id_certificacion, ce.certi_nombre, c.conv_fecha_inicio_registro AS inicio, c.conv_fecha_fin_registro AS fin,
       c.conv_fecha_resultado, c.conv_fecha_entrega_certificados,
       CASE WHEN c.conv_fecha_inicio_registro > c.conv_fecha_fin_registro THEN 'INCONSISTENTE (inicio > fin)'
            WHEN upper(btrim(t.tico_estado)) <> 'ACT' THEN 'deshabilitada (tico_estado)'
            WHEN (now() AT TIME ZONE 'America/Mexico_City')::date < c.conv_fecha_inicio_registro THEN 'futura'
            WHEN (now() AT TIME ZONE 'America/Mexico_City')::date > c.conv_fecha_fin_registro THEN 'vencida'
            ELSE 'VIGENTE' END AS situacion
  FROM convocatoria c LEFT JOIN tipo_convocatoria t ON t.tico_id_tipo_convocatoria = c.conv_id_tipo_convocatoria
  LEFT JOIN certificacion ce ON ce.certi_id_certificacion = c.conv_id_certificacion ORDER BY 1;
\echo '== Convocatorias con periodos superpuestos del mismo tipo'
SELECT a.conv_id_convocatoria, b.conv_id_convocatoria FROM convocatoria a JOIN convocatoria b
    ON a.conv_id_convocatoria < b.conv_id_convocatoria AND a.conv_id_tipo_convocatoria = b.conv_id_tipo_convocatoria
   AND daterange(a.conv_fecha_inicio_registro, a.conv_fecha_fin_registro, '[]') && daterange(b.conv_fecha_inicio_registro, b.conv_fecha_fin_registro, '[]');
\echo '== Solicitudes por convocatoria, tipo de personal y modalidad (sin datos personales)'
SELECT s.soli_id_convocatoria, s.soli_id_tipo_personal_academico,
       CASE WHEN coalesce(btrim(s.soli_numero_certificado), '') = '' THEN 'primera vez' ELSE 'refrendo' END AS modalidad,
       count(*) AS solicitudes,
       count(*) FILTER (WHERE EXISTS (SELECT 1 FROM estado_solicitud e WHERE e.esso_id_solicitud = s.soli_id_solicitud AND e.esso_siglas = 'EN')) AS enviadas
  FROM solicitud s GROUP BY 1, 2, 3 ORDER BY 1, 2, 3;
\echo '== Solicitudes sin convocatoria'
SELECT count(*) AS sin_convocatoria FROM solicitud WHERE soli_id_convocatoria IS NULL;
ROLLBACK;
