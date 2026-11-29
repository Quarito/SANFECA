-- =====================================================================================================================
-- ANFECA · H-015 · Diagnóstico de SOLO LECTURA del catálogo public.tipo_personal_academico.
-- Muestra el catálogo vigente frente a la referencia autorizada (1, 2 y 3) y cuántas filas de CADA tabla que lo
-- referencia (llaves foráneas descubiertas en pg_constraint) usan cada identificador. No modifica nada.
-- Uso:  sudo -u postgres psql -X -d <base del ambiente> -f h015_diagnostico_personal.sql
-- =====================================================================================================================
\set ON_ERROR_STOP on
BEGIN TRANSACTION READ ONLY;
\echo '== Catálogo vigente frente a la referencia autorizada'
SELECT t.tipa_id_tipo_personal_academico AS id, t.tipa_estado AS activo, t.tipa_descripcion AS descripcion_actual,
       r.descripcion AS descripcion_autorizada,
       CASE WHEN r.id IS NULL THEN 'FUERA DE ALCANCE (no se ofrece a solicitudes nuevas)'
            WHEN rtrim(btrim(t.tipa_descripcion), '.') = r.descripcion AND t.tipa_estado THEN 'correcto'
            ELSE 'DIFIERE' END AS situacion
  FROM public.tipo_personal_academico t
  FULL JOIN (VALUES
    (1, 'Profesoras y profesores de Tiempo Completo (40 horas)'),
    (2, 'Profesoras y profesores de Medio Tiempo (20 horas)'),
    (3, 'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas')
  ) AS r(id, descripcion) ON r.id = t.tipa_id_tipo_personal_academico
 ORDER BY coalesce(t.tipa_id_tipo_personal_academico, r.id);

\echo '== Etiquetas anteriores aún presentes («mínimo», «PAES 20 horas»)'
SELECT tipa_id_tipo_personal_academico AS id, tipa_estado AS activo, tipa_descripcion
  FROM public.tipo_personal_academico
 WHERE tipa_descripcion ~* '(m[ií]nimo|paes\)?\s*(de\s*)?20\s*horas)';

\echo '== Referencias por identificador en todas las tablas que apuntan al catálogo'
SELECT format('SELECT %L AS tabla, %L AS columna, %I AS id_personal, count(*) AS filas FROM %I.%I WHERE %I IS NOT NULL GROUP BY %I ORDER BY %I;',
              c.conrelid::regclass, a.attname, a.attname, n.nspname, cl.relname, a.attname, a.attname, a.attname)
  FROM pg_constraint c
  JOIN pg_class cl ON cl.oid = c.conrelid
  JOIN pg_namespace n ON n.oid = cl.relnamespace
  JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
 WHERE c.contype = 'f' AND c.confrelid = 'public.tipo_personal_academico'::regclass
\gexec

\echo '== Convocatorias (la asociación de personal por convocatoria está en config/anfeca_8088.php: 1→{1,2}, 2→{1,2}, 3→{3})'
SELECT conv_id_convocatoria AS id, conv_nombre, conv_fecha_inicio_registro AS inicio, conv_fecha_fin_registro AS cierre
  FROM public.convocatoria ORDER BY 1;
ROLLBACK;
