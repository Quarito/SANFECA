-- =====================================================================================================================
-- ANFECA 8090 · ESCENARIOS FICTICIOS DE HISTORICO_CERTIFICADO PARA PROBAR REFRENDOS (NO se ejecuta automáticamente).
-- La copia selectiva de 8090 tiene historico_certificado vacío. Este script agrega SOLO antecedentes ficticios (CURP con
-- prefijo FIC, nombres «Ficticio/Ficticia», folios 71xx) con la estructura real de la tabla; no toca catálogos ni
-- estructura. Se detiene fuera de certificacion_anfeca_8090 o si algún folio ya existe con otra CURP.
--
-- Escenarios (registre en el navegador una cuenta con la CURP indicada, autorice sus datos y vaya a Certificación):
--   E1 Refrendo normal ........... CURP FICR850101HDFRFR01 · ANFECA folio 7101 · Administración · 2018 y refrendo 1 en 2022
--   E2 Refrendo por artículo 14 .. CURP FICA850202MDFRFA02 · ANFECA folio 7102 · Contaduría Pública · 2019
--                                  (en «Datos de refrendo» responder Sí y probar los incisos 13.1, 14.1, 14.2 y 14.3)
--   E3 Dos certificados distintos  CURP FICD850303HDFRFD03 · ANFECA 7103 Administración 2019 y CACECA 7104 Negocios
--                                  Internacionales 2020 (cada refrendo se tramita por separado)
--   E4 Certificado vigente ....... CURP FICV850404MDFRFV04 · ANFECA folio 7105 · Informática Administrativa · 2025
--                                  (debe rechazarse: «El certificado todavía está vigente…»)
--   E5 Refrendo duplicado ........ con la cuenta de E1, después de iniciar su refrendo, capturar otra vez el folio 7101
--                                  (debe rechazarse: «Ya existe una solicitud de refrendo de este certificado…»)
-- Uso (AlmaLinux):
--   sudo -u postgres /usr/pgsql-18/bin/psql -X -h /run/anfeca-pg8088 -p 5488 -d certificacion_anfeca_8090 \
--        -v confirmar=si -f historico_ficticio_8090.sql
-- Retiro: historico_ficticio_8090_retirar.sql (solo si ninguna solicitud usa esos folios).
-- =====================================================================================================================
\set ON_ERROR_STOP on
SELECT current_database() = 'certificacion_anfeca_8090' AND :'confirmar' = 'si' AS procede \gset
\if :procede
\else
\echo 'DETENIDO: solo en certificacion_anfeca_8090 y con -v confirmar=si.'
\quit
\endif
BEGIN;
SET LOCAL ROLE anfeca_8090_propietario;
CREATE TEMP TABLE escenarios (anio varchar(4), numero varchar(4), tipo varchar(15), folio varchar(7), curp varchar(18),
    area varchar(120), nombre varchar(250), apaterno varchar(250), amaterno varchar(250)) ON COMMIT DROP;
INSERT INTO escenarios VALUES
    ('2018', '0', 'ANFECA', '7101', 'FICR850101HDFRFR01', 'Administración', 'Refrendo', 'Normal', 'Ficticio'),
    ('2022', '1', 'ANFECA', '7101', 'FICR850101HDFRFR01', 'Administración', 'Refrendo', 'Normal', 'Ficticio'),
    ('2019', '0', 'ANFECA', '7102', 'FICA850202MDFRFA02', 'Contaduría Pública', 'Artículo', 'Catorce', 'Ficticia'),
    ('2019', '0', 'ANFECA', '7103', 'FICD850303HDFRFD03', 'Administración', 'Dos', 'Certificados', 'Ficticio'),
    ('2020', '0', 'CACECA', '7104', 'FICD850303HDFRFD03', 'Negocios Internacionales', 'Dos', 'Certificados', 'Ficticio'),
    ('2025', '0', 'ANFECA', '7105', 'FICV850404MDFRFV04', 'Informática Administrativa', 'Certificado', 'Vigente', 'Ficticia');
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM historico_certificado h JOIN escenarios e ON e.folio = h.hice_folio_certificado
               WHERE upper(trim(h.hice_curp)) <> e.curp) THEN
        RAISE EXCEPTION 'DETENIDO: un folio 71xx ya existe con otra CURP; no se mezclan datos.';
    END IF;
END $$;
INSERT INTO historico_certificado (hice_anio_certificacion, hice_numero_certificacion, hice_tipo, hice_folio_certificado,
    hice_curp, hice_area_certificacion, hice_nombre, hice_apaterno, hice_amaterno)
SELECT e.* FROM escenarios e
 WHERE NOT EXISTS (SELECT 1 FROM historico_certificado h WHERE h.hice_folio_certificado = e.folio
                   AND h.hice_numero_certificacion = e.numero AND h.hice_tipo = e.tipo);
SELECT hice_folio_certificado AS folio, hice_tipo AS certificacion, hice_numero_certificacion AS numero,
       hice_anio_certificacion AS anio, hice_curp AS curp, hice_area_certificacion AS area
  FROM historico_certificado WHERE hice_folio_certificado IN ('7101','7102','7103','7104','7105') ORDER BY 1, 3;
COMMIT;
