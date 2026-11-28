-- =====================================================================================================================
-- SOLO BASES DE PRUEBA: programas académicos SINTÉTICOS (nombres «Ficticia/Ficticio») en ESTUDIO_PROFESIONAL, con nivel y
-- área resueltos por descripción (sin identificadores fijos). Nunca en 8088, 8090 ni producción.
-- =====================================================================================================================
\set ON_ERROR_STOP on
SELECT current_database() !~ '^(certificacion_anfeca|bd_)' AND current_database() !~ '_8090$' AS es_prueba \gset
\if :es_prueba
\else
\echo 'DETENIDO: solo en bases de prueba.'
\quit
\endif
INSERT INTO estudio_profesional (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion)
SELECT n.nipr_id_nivel_profesional, v.nombre, 'ACT', a.area_id_area_certificacion
  FROM (VALUES
    ('Licenciatura', 'Licenciatura Ficticia en Contaduría Pública', 'Contaduría Pública'),
    ('Licenciatura', 'Licenciatura Ficticia en Administración', 'Administración'),
    ('Licenciatura', 'Licenciatura Ficticia en Administración Pública', 'Administración'),
    ('Licenciatura', 'Ingeniería Ficticia en Computación', 'Informática Administrativa'),
    ('Licenciatura', 'Licenciatura Ficticia en Negocios Internacionales', 'Negocios Internacionales'),
    ('Licenciatura', 'Licenciatura Ficticia en Economía Aplicada', 'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo'),
    ('Licenciatura', 'Licenciatura Ficticia sin Área Asignada', NULL),
    ('Especialidad', 'Especialidad Ficticia en Gestión Organizacional', 'Administración'),
    ('Maestría', 'Maestría Ficticia en Dirección de Empresas', 'Administración'),
    ('Maestría', 'Maestría Ficticia en Auditoría y Tributación', 'Contaduría Pública'),
    ('Maestría', 'Maestría Ficticia sin Área Asignada', NULL),
    ('Doctorado', 'Doctorado Ficticio en Administración Estratégica', 'Administración')
  ) AS v(nivel, nombre, area)
  JOIN nivel_profesional n ON n.nipr_nivel_profesional = v.nivel
  LEFT JOIN area_certificacion a ON lower(a.area_descripcion) = lower(v.area)
 WHERE NOT EXISTS (SELECT 1 FROM estudio_profesional e WHERE e.espr_nombre = v.nombre AND e.espr_id_nivel_profesional = n.nipr_id_nivel_profesional);
