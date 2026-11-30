-- =====================================================================================================================
-- ANFECA · Privilegios MÍNIMOS del rol operativo de Laravel sobre certificacion_anfeca (modelo de 38 tablas).
-- Lo ejecuta MANUALMENTE el administrador de PostgreSQL. La aplicación y el instalador NUNCA ejecutan GRANT.
-- El rol operativo NO es superusuario, NO es propietario de las tablas y NO es postgres.
-- Uso:  psql -X -d certificacion_anfeca -v rol=<rol_operativo> -f permisos_minimos_rol_operativo.sql
-- Simulación: agregue «-v simular=1» (la transacción se revierte).
-- =====================================================================================================================
\set ON_ERROR_STOP on
\if :{?rol}
\else
\echo 'Indique -v rol=<rol_operativo>'
\quit
\endif
\if :{?simular}
\else
\set simular 0
\endif
SELECT (:'simular' = '1') AS revertir \gset
BEGIN;
GRANT CONNECT ON DATABASE certificacion_anfeca TO :"rol";
GRANT USAGE ON SCHEMA public TO :"rol";
-- Lectura de todo el modelo (catálogos, histórico, convocatorias, SEPOMEX, organismos y trámite).
GRANT SELECT ON ALL TABLES IN SCHEMA public TO :"rol";
-- Escritura exclusiva de las tablas del trámite del solicitante.
GRANT INSERT ON public.persona, public.usuario, public.domicilio, public.comunicacion, public.solicitud, public.estado_solicitud,
  public.solicitud_documento, public.estado_solicitud_documento, public.pago, public.persona_estudio_profesional TO :"rol";
GRANT UPDATE ON public.persona, public.usuario, public.domicilio, public.comunicacion, public.solicitud, public.persona_estudio_profesional TO :"rol";
GRANT DELETE ON public.comunicacion, public.persona_estudio_profesional TO :"rol";
-- Alta controlada de títulos (H-019): solo cuatro columnas de estudio_profesional, sin UPDATE/DELETE.
GRANT INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion) ON public.estudio_profesional TO :"rol";
GRANT USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq TO :"rol";
-- Secuencias de las tablas con INSERT.
SELECT format('GRANT USAGE ON SEQUENCE %I.%I TO %I;', ns.nspname, seq.relname, :'rol') FROM pg_depend d
  JOIN pg_class seq ON seq.oid = d.objid AND seq.relkind = 'S' JOIN pg_namespace ns ON ns.oid = seq.relnamespace AND ns.nspname = 'public'
  JOIN pg_class t ON t.oid = d.refobjid AND t.relnamespace = 'public'::regnamespace
 WHERE d.classid = 'pg_class'::regclass AND d.refclassid = 'pg_class'::regclass AND d.deptype = 'a' AND has_table_privilege(:'rol', t.oid, 'INSERT')
\gexec
\if :revertir
ROLLBACK;
\echo 'SIMULACIÓN: no se otorgó ningún privilegio.'
\else
COMMIT;
\echo 'Privilegios mínimos otorgados.'
\endif
