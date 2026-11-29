BEGIN;
SET LOCAL lock_timeout = '15s';
\ir identidad.sql
LOCK TABLE public.historico_certificado IN EXCLUSIVE MODE;
\ir paquete.sql
\ir correspondencia.sql
CREATE TEMP TABLE anterior (LIKE public.historico_certificado INCLUDING INDEXES) ON COMMIT DROP;
CREATE TEMP TABLE anterior_meta (LIKE meta) ON COMMIT DROP;
CREATE TEMP TABLE aplicado (siguiente bigint NOT NULL) ON COMMIT DROP;
\copy pg_temp.anterior (hice_id_historico_certificado,hice_anio_certificacion,hice_numero_certificacion,hice_tipo,hice_folio_certificado,hice_curp,hice_area_certificacion,hice_nombre,hice_apaterno,hice_amaterno) FROM 'antes.csv' WITH (FORMAT csv, HEADER MATCH, ENCODING 'UTF8')
\copy pg_temp.anterior_meta FROM 'antes-meta.csv' WITH (FORMAT csv, HEADER MATCH)
\copy pg_temp.aplicado FROM 'aplicado.csv' WITH (FORMAT csv, HEADER MATCH)
DO $$ BEGIN
    IF (SELECT count(*) FROM anterior_meta) <> 1 OR (SELECT count(*) FROM aplicado) <> 1
        OR EXISTS (SELECT FROM anterior_meta WHERE filas <> (SELECT count(*) FROM anterior)
                   OR siguiente NOT BETWEEN 1 AND 2147483647)
        OR EXISTS (SELECT to_jsonb(a) FROM anterior a EXCEPT SELECT to_jsonb(h) FROM autorizado h)
        OR (SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq)
            <> (SELECT siguiente FROM aplicado) THEN
        RAISE EXCEPTION 'Respaldo incompatible o secuencia utilizada desde la carga';
    END IF;
    IF EXISTS (SELECT FROM pg_trigger WHERE tgrelid='public.historico_certificado'::regclass
               AND NOT tgisinternal AND tgenabled <> 'D')
       OR EXISTS (SELECT FROM pg_constraint WHERE confrelid='public.historico_certificado'::regclass AND contype='f') THEN
        RAISE EXCEPTION 'Reversión detenida por dependencias activas';
    END IF;
END $$;
DELETE FROM public.historico_certificado h WHERE NOT EXISTS (
    SELECT FROM anterior a WHERE (a.hice_id_historico_certificado,a.hice_folio_certificado) =
        (h.hice_id_historico_certificado,h.hice_folio_certificado)
);
SELECT format('ALTER SEQUENCE public.historico_certificado_hice_id_historico_certificado_seq RESTART WITH %s', siguiente)
FROM anterior_meta
WHERE siguiente <> (SELECT last_value + is_called::int FROM public.historico_certificado_hice_id_historico_certificado_seq)
\gexec
DO $$ BEGIN
    IF EXISTS (SELECT to_jsonb(h) FROM public.historico_certificado h EXCEPT SELECT to_jsonb(a) FROM anterior a)
       OR EXISTS (SELECT to_jsonb(a) FROM anterior a EXCEPT SELECT to_jsonb(h) FROM public.historico_certificado h) THEN
        RAISE EXCEPTION 'El histórico después de revertir difiere del respaldo';
    END IF;
END $$;
COMMIT;
