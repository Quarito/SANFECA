BEGIN;
SET LOCAL lock_timeout = '15s';
\ir identidad.sql
LOCK TABLE public.historico_certificado IN EXCLUSIVE MODE;
\ir paquete.sql
DO $$ BEGIN
    IF EXISTS (
        SELECT to_jsonb(h) FROM public.historico_certificado h EXCEPT SELECT to_jsonb(a) FROM autorizado a
    ) THEN
        RAISE EXCEPTION 'El destino contiene filas ajenas o modificadas. No se reemplazaron registros';
    END IF;
    IF EXISTS (SELECT FROM pg_trigger WHERE tgrelid='public.historico_certificado'::regclass
               AND NOT tgisinternal AND tgenabled <> 'D') THEN
        RAISE EXCEPTION 'Disparadores activos sin revisar en el histórico del destino';
    END IF;
END $$;
\copy (SELECT hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno FROM public.historico_certificado ORDER BY hice_id_historico_certificado,hice_folio_certificado COLLATE "C") TO 'antes.csv' WITH (FORMAT csv, HEADER true, ENCODING 'UTF8')
\copy (SELECT count(*) AS filas,(SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq) AS siguiente FROM public.historico_certificado) TO 'antes-meta.csv' WITH (FORMAT csv, HEADER true)
\copy (SELECT greatest((SELECT siguiente FROM meta),(SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq)) AS siguiente) TO 'aplicado.csv' WITH (FORMAT csv, HEADER true)
\set respaldo_ok `cp -- antes.csv antes-meta.csv aplicado.csv paquete.sha256 "$OBS016_RESPALDO" && (cd -- "$OBS016_RESPALDO" && sha256sum antes.csv antes-meta.csv aplicado.csv paquete.sha256 > SHA256SUMS && sha256sum --strict --check --status SHA256SUMS) && echo true || echo false`
\if :respaldo_ok
\else
DO $$ BEGIN RAISE EXCEPTION 'Respaldo previo no verificable'; END $$;
\endif
INSERT INTO public.historico_certificado (
    hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,
    hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno
)
SELECT hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,
       hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno
FROM autorizado
ON CONFLICT (hice_id_historico_certificado,hice_folio_certificado) DO NOTHING;
-- RESTART cambia el próximo valor y, a diferencia de setval, se revierte con la transacción.
SELECT format('ALTER SEQUENCE public.historico_certificado_hice_id_historico_certificado_seq RESTART WITH %s', siguiente)
FROM meta
WHERE siguiente > (SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq)
\gexec
\ir correspondencia.sql
COMMIT;
