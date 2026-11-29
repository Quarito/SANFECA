-- Fallar con nombres, instancia, forma o clave que no correspondan.
SELECT set_config('obs016.base', :'base', true), set_config('obs016.puerto', :'puerto', true);
SET LOCAL search_path = pg_catalog, pg_temp;
DO $$
DECLARE
    tabla regclass := 'public.historico_certificado'::regclass;
    columnas text[];
BEGIN
    IF current_database() <> current_setting('obs016.base')
        OR current_setting('port')::int <> current_setting('obs016.puerto')::int
        OR (inet_server_addr() IS NOT NULL AND inet_server_addr() <> '127.0.0.1'::inet) THEN
        RAISE EXCEPTION 'Identidad de PostgreSQL inesperada';
    END IF;
    SELECT array_agg(attname || ':' || format_type(atttypid, atttypmod) ||
        CASE WHEN attnotnull THEN ':N' ELSE '' END ORDER BY attname)
    INTO columnas FROM pg_attribute WHERE attrelid=tabla AND attnum>0 AND NOT attisdropped;
    IF columnas IS DISTINCT FROM ARRAY[
        'hice_amaterno:character varying(250)', 'hice_anio_certificacion:character varying(4)',
        'hice_apaterno:character varying(250)', 'hice_area_certificacion:character varying(120)',
        'hice_curp:character varying(18)', 'hice_folio_certificado:character varying(7):N',
        'hice_id_historico_certificado:integer:N', 'hice_nombre:character varying(250)',
        'hice_numero_certificacion:character varying(4)', 'hice_tipo:character varying(15)'
    ] OR NOT EXISTS (
        SELECT FROM pg_constraint WHERE conrelid=tabla AND contype='p' AND convalidated
        AND pg_get_constraintdef(oid)='PRIMARY KEY (hice_id_historico_certificado, hice_folio_certificado)'
    ) OR pg_get_serial_sequence('public.historico_certificado','hice_id_historico_certificado')
        IS DISTINCT FROM 'public.historico_certificado_hice_id_historico_certificado_seq'
    OR NOT EXISTS (
        SELECT FROM pg_sequence WHERE seqrelid='public.historico_certificado_hice_id_historico_certificado_seq'::regclass
            AND seqtypid='integer'::regtype AND seqincrement=1 AND seqcache=1 AND NOT seqcycle
    ) THEN
        RAISE EXCEPTION 'Esquema, clave compuesta o secuencia incompatibles';
    END IF;
END $$;
