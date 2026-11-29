-- Exclusivamente para una base desechable. Son descripciones de prueba del contrato OBS-033.
INSERT INTO public.tipo_personal_academico (tipa_id_tipo_personal_academico, tipa_descripcion, tipa_estado)
VALUES
  (1, 'Profesoras y profesores de Tiempo Completo (40 horas)', true),
  (2, 'Profesoras y profesores de Medio Tiempo (20 horas)', true),
  (3, 'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas', true);
SELECT setval(pg_get_serial_sequence('public.tipo_personal_academico', 'tipa_id_tipo_personal_academico'), 3);
