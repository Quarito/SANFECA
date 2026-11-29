-- =====================================================================================================================
-- SOLO BASES DE PRUEBA: deja los catálogos de la base de prueba IGUALES a los reales de certificacion_anfeca_8090 para
-- que las pruebas no oculten incompatibilidades (lección del error «tipo de personal académico válido»):
--   documento (7), estado_documento (3), tipo_personal_academico (4, activos) y SEDE VACÍA (0 filas, como en 8090).
-- Solo agrega las filas que falten (por descripción exacta) y vacía SEDE. Nunca en 8088, 8090 ni producción.
-- =====================================================================================================================
\set ON_ERROR_STOP on
SELECT current_database() !~ '^(certificacion_anfeca|bd_)' AND current_database() !~ '_8090$' AS es_prueba \gset
\if :es_prueba
\else
\echo 'DETENIDO: solo en bases de prueba.'
\quit
\endif
INSERT INTO documento (docu_descripcion, docu_estatus)
SELECT v.d, 'ACT' FROM (VALUES ('Constancia de antigüedad'), ('Carta solicitud de refrendo por Art. 14'),
    ('Constancia de refrendo por Art. 14'), ('Documento probatorio por Art. 14'), ('Comprobante de pago'),
    ('Fotografías físicas'), ('Comprobante de pago original')) v(d)
 WHERE NOT EXISTS (SELECT 1 FROM documento x WHERE x.docu_descripcion = v.d);
INSERT INTO estado_documento (esdo_estado_documento, esdo_estado)
SELECT v.d, 'ACT' FROM (VALUES ('Entregado'), ('Rechazado'), ('Validado')) v(d)
 WHERE NOT EXISTS (SELECT 1 FROM estado_documento x WHERE x.esdo_estado_documento = v.d);
INSERT INTO tipo_personal_academico (tipa_descripcion, tipa_estado)
SELECT v.d, true FROM (VALUES ('Profesoras y profesores de Tiempo Completo (mínimo 40 horas)'),
    ('Profesoras y profesores de Medio Tiempo (20 horas)'),
    ('Profesoras y profesores de Asignatura de Educación Superior (PAES) 20 horas'),
    ('Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas')) v(d)
 WHERE NOT EXISTS (SELECT 1 FROM tipo_personal_academico x WHERE x.tipa_descripcion = v.d);
DELETE FROM sede;   -- 8090 no tiene sedes: la ficha usa los campos de la propia institución
SELECT (SELECT count(*) FROM documento) AS documentos, (SELECT count(*) FROM estado_documento) AS estados_documento,
       (SELECT count(*) FROM tipo_personal_academico WHERE tipa_estado) AS tipos_personal_activos,
       (SELECT count(*) FROM area_certificacion) AS areas, (SELECT count(*) FROM sede) AS sedes;
