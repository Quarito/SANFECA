CREATE TEMP TABLE autorizado (LIKE public.historico_certificado INCLUDING INDEXES) ON COMMIT DROP;
CREATE TEMP TABLE meta (filas bigint NOT NULL, siguiente bigint NOT NULL) ON COMMIT DROP;
\copy pg_temp.autorizado (hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno) FROM 'historico.csv' WITH (FORMAT csv, HEADER MATCH, ENCODING 'UTF8')
\copy pg_temp.meta FROM 'metadatos.csv' WITH (FORMAT csv, HEADER MATCH)
DO $$ BEGIN
    IF (SELECT count(*) FROM meta) <> 1 OR EXISTS (
        SELECT FROM meta WHERE filas <= 0 OR filas <> (SELECT count(*) FROM autorizado)
        OR siguiente NOT BETWEEN (SELECT greatest(1,max(hice_id_historico_certificado)::bigint+1) FROM autorizado) AND 2147483647
    ) THEN RAISE EXCEPTION 'Conteo o secuencia del paquete incoherentes'; END IF;
END $$;
