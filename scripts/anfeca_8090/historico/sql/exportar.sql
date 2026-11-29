BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
\ir identidad.sql
LOCK TABLE public.historico_certificado IN ACCESS SHARE MODE;
DO $$ BEGIN
    IF NOT EXISTS (SELECT FROM public.historico_certificado) THEN
        RAISE EXCEPTION 'El histórico autorizado está vacío';
    END IF;
END $$;
\copy (SELECT hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno FROM public.historico_certificado ORDER BY hice_id_historico_certificado,hice_folio_certificado COLLATE "C") TO 'historico.csv' WITH (FORMAT csv, HEADER true, ENCODING 'UTF8')
\copy (SELECT count(*) AS filas, greatest(coalesce(max(hice_id_historico_certificado)::bigint+1,1), (SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq)) AS siguiente FROM public.historico_certificado) TO 'metadatos.csv' WITH (FORMAT csv, HEADER true)
COMMIT;
