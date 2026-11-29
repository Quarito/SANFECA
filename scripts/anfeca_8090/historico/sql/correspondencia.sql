DO $$ BEGIN
    IF EXISTS (
        SELECT to_jsonb(h) FROM public.historico_certificado h EXCEPT SELECT to_jsonb(a) FROM autorizado a
    ) OR EXISTS (
        SELECT to_jsonb(a) FROM autorizado a EXCEPT SELECT to_jsonb(h) FROM public.historico_certificado h
    ) OR (
        SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq
    ) < (SELECT siguiente FROM meta) THEN
        RAISE EXCEPTION 'Filas o posición de secuencia distintas del histórico autorizado';
    END IF;
END $$;
SELECT count(*) AS registros, count(DISTINCT hice_folio_certificado) AS folios,
       count(*) FILTER (WHERE hice_curp IS NULL) AS curp_nulas
FROM public.historico_certificado;
