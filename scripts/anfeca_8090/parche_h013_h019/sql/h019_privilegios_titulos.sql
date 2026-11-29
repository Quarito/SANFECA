-- =====================================================================================================================
-- ANFECA · H-019 · Privilegios MÍNIMOS del rol operativo para el alta controlada de títulos (public.estudio_profesional).
--
--  - Recibe el rol operativo DEL AMBIENTE (el que usa Laravel en su .env; verificar_catalogo_y_rol.php lo imprime).
--    No hay rol obligatorio: anfeca_8090 es solo el de 8090.
--  - SIMULA por omisión (transacción revertida). Con  -v confirmar=1  confirma los GRANT.
--  - Concede exactamente:
--      INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion) ON public.estudio_profesional
--      USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq
--    Nunca GRANT ALL, UPDATE, DELETE ni TRUNCATE; no cambia estructuras ni crea tablas.
--  - Se DETIENE si el rol no existe, es superusuario o propietario de la tabla, o si ya tiene escritura general (INSERT de
--    tabla, UPDATE, DELETE o TRUNCATE) sobre estudio_profesional: eso debe revisarse por separado, no se revoca aquí.
--
-- Uso (diagnóstico/simulación):  sudo -u postgres psql -X -d <base> -v rol=<rol_operativo> -f h019_privilegios_titulos.sql
-- Uso (aplicación):              sudo -u postgres psql -X -d <base> -v rol=<rol_operativo> -v confirmar=1 -f h019_privilegios_titulos.sql
-- =====================================================================================================================
\set ON_ERROR_STOP on
\if :{?rol}
\else
\echo 'Indique el rol operativo del ambiente: -v rol=<rol>'
\quit
\endif
\if :{?confirmar}
\else
\set confirmar 0
\endif
SELECT (:'confirmar' = '1') AS confirmar \gset h019_

BEGIN;
SELECT set_config('anfeca.h019_rol', :'rol', true);
DO $h019$
DECLARE
    rol text := current_setting('anfeca.h019_rol');
    r record;
BEGIN
    SELECT rolsuper, rolcanlogin INTO r FROM pg_roles WHERE rolname = rol;
    IF NOT FOUND THEN RAISE EXCEPTION 'H-019 DETENIDO: no existe el rol «%».', rol; END IF;
    IF r.rolsuper THEN RAISE EXCEPTION 'H-019 DETENIDO: «%» es superusuario; el rol operativo no debe serlo.', rol; END IF;
    IF pg_has_role(rol, (SELECT relowner FROM pg_class WHERE oid = 'public.estudio_profesional'::regclass), 'USAGE') THEN
        RAISE EXCEPTION 'H-019 DETENIDO: «%» es (o hereda) el propietario de estudio_profesional.', rol;
    END IF;
    IF has_table_privilege(rol, 'public.estudio_profesional', 'INSERT,DELETE,TRUNCATE')
       OR has_any_column_privilege(rol, 'public.estudio_profesional', 'UPDATE') THEN
        RAISE EXCEPTION 'H-019 DETENIDO: «%» ya tiene escritura general sobre estudio_profesional; revísela antes de continuar.', rol;
    END IF;
    IF NOT has_table_privilege(rol, 'public.estudio_profesional', 'SELECT') THEN
        RAISE EXCEPTION 'H-019 DETENIDO: «%» no puede consultar estudio_profesional (falta SELECT de la instalación).', rol;
    END IF;
    IF NOT has_table_privilege(rol, 'public.persona_estudio_profesional', 'INSERT') THEN
        RAISE EXCEPTION 'H-019 DETENIDO: «%» no puede vincular títulos (falta INSERT en persona_estudio_profesional de la instalación).', rol;
    END IF;
    RAISE NOTICE 'H-019 rol operativo: % (login %).', rol, r.rolcanlogin;
END
$h019$;

\echo '== Antes'
SELECT c AS columna, has_column_privilege(:'rol', 'public.estudio_profesional', c, 'INSERT') AS insert_permitido
  FROM unnest(ARRAY['espr_id_nivel_profesional', 'espr_nombre', 'espr_estado', 'espr_id_area_certificacion']) AS c
UNION ALL
SELECT 'secuencia (USAGE)', has_sequence_privilege(:'rol', 'public.estudio_profesional_espr_id_estudio_profesional_seq', 'USAGE');

GRANT INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion)
   ON public.estudio_profesional TO :"rol";
GRANT USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq TO :"rol";

\echo '== Después (dentro de la transacción)'
SELECT c AS columna, has_column_privilege(:'rol', 'public.estudio_profesional', c, 'INSERT') AS insert_permitido
  FROM unnest(ARRAY['espr_id_nivel_profesional', 'espr_nombre', 'espr_estado', 'espr_id_area_certificacion']) AS c
UNION ALL
SELECT 'secuencia (USAGE)', has_sequence_privilege(:'rol', 'public.estudio_profesional_espr_id_estudio_profesional_seq', 'USAGE')
UNION ALL
SELECT 'SIN escritura general (INSERT de tabla, UPDATE, DELETE, TRUNCATE)',
       NOT (has_table_privilege(:'rol', 'public.estudio_profesional', 'INSERT,DELETE,TRUNCATE')
            OR has_any_column_privilege(:'rol', 'public.estudio_profesional', 'UPDATE'));
\if :h019_confirmar
COMMIT;
\echo 'H-019: privilegios CONFIRMADOS.'
\else
ROLLBACK;
\echo 'H-019: SIMULACIÓN. No se cambió nada. Repita con -v confirmar=1.'
\endif
