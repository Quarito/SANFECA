-- =====================================================================================================================
-- ANFECA 8090 · OBS-023. Diagnóstico de SOLO LECTURA del artículo 13/14 (no modifica nada; transacción READ ONLY).
-- Muestra el catálogo ARTICULO_SUBINDICE, los documentos del artículo y los refrendos marcados por artículo sin
-- inciso reconocible (solo identificadores y banderas; ningún dato personal).
-- Uso: psql -h /run/anfeca-pg8088 -p 5488 -d certificacion_anfeca_8090 -f diagnostico_articulo_subindice.sql
-- =====================================================================================================================
\set ON_ERROR_STOP on
BEGIN TRANSACTION READ ONLY;
\echo '== ARTICULO_SUBINDICE (grafía institucional)'
SELECT arce_id_articulo, '«' || arce_subindice || '»' AS subindice, arce_descripcion FROM articulo_subindice ORDER BY 1;
\echo '== DOCUMENTO del artículo 13/14'
SELECT docu_id_documento, docu_descripcion, docu_estatus FROM documento WHERE docu_descripcion ILIKE '%art%14%' ORDER BY 1;
\echo '== Refrendos marcados por artículo 13/14: inciso guardado'
SELECT s.soli_id_solicitud, s.soli_art13, s.soli_art14, s.soli_id_articulo, a.arce_subindice,
       (SELECT count(*) FROM solicitud_documento d WHERE d.socu_id_solicitud = s.soli_id_solicitud) AS documentos,
       EXISTS (SELECT 1 FROM estado_solicitud e WHERE e.esso_id_solicitud = s.soli_id_solicitud AND e.esso_siglas = 'EN') AS enviada
  FROM solicitud s LEFT JOIN articulo_subindice a ON a.arce_id_articulo = s.soli_id_articulo
 WHERE s.soli_art13 OR s.soli_art14 OR s.soli_id_articulo IS NOT NULL ORDER BY 1;
\echo '== HICE_TIPO del histórico (naturaleza del evento, OBS-017)'
SELECT hice_tipo, count(*) FROM historico_certificado GROUP BY 1 ORDER BY 1;
\echo '== Áreas del histórico (OBS-018) y su número de eventos'
SELECT hice_area_certificacion, count(*) FROM historico_certificado GROUP BY 1 ORDER BY 2 DESC;
ROLLBACK;
