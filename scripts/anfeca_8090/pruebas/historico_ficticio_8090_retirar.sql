-- ANFECA 8090 · Retira los antecedentes FICTICIOS 7101–7105 de historico_certificado, solo si ninguna solicitud los usa.
-- Uso: sudo -u postgres /usr/pgsql-18/bin/psql -X -h /run/anfeca-pg8088 -p 5488 -d certificacion_anfeca_8090 -v confirmar=si -f historico_ficticio_8090_retirar.sql
\set ON_ERROR_STOP on
SELECT current_database() = 'certificacion_anfeca_8090' AND :'confirmar' = 'si' AS procede \gset
\if :procede
\else
\echo 'DETENIDO: solo en certificacion_anfeca_8090 y con -v confirmar=si.'
\quit
\endif
BEGIN;
SET LOCAL ROLE anfeca_8090_propietario;
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM solicitud WHERE soli_numero_certificado IN ('7101','7102','7103','7104','7105')) THEN
        RAISE EXCEPTION 'DETENIDO: hay solicitudes de prueba que usan estos folios; se conservan.';
    END IF;
END $$;
DELETE FROM historico_certificado
 WHERE hice_folio_certificado IN ('7101','7102','7103','7104','7105') AND hice_curp LIKE 'FIC%';
COMMIT;
