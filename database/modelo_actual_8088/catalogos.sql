--
-- PostgreSQL database dump
--

\restrict EmV3RlYOYydMwA3QezqlarhrtlnLkE41xy5EAkZ4z4rHr9VsMkuFE80ev0TMWv5

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Data for Name: area_certificacion; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.area_certificacion (area_id_area_certificacion, area_descripcion) VALUES (1, 'Contaduría Pública');
INSERT INTO public.area_certificacion (area_id_area_certificacion, area_descripcion) VALUES (2, 'Administración');
INSERT INTO public.area_certificacion (area_id_area_certificacion, area_descripcion) VALUES (3, 'Informática Administrativa');
INSERT INTO public.area_certificacion (area_id_area_certificacion, area_descripcion) VALUES (4, 'Negocios Internacionales');
INSERT INTO public.area_certificacion (area_id_area_certificacion, area_descripcion) VALUES (5, 'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo');


--
-- Data for Name: c_estado_solicitud; Type: TABLE DATA; Schema: public; Owner: -
--

INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (1, 'Datos de refrendo registrados');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (2, 'Formación académica autorizada');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (3, 'Enviada');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (4, 'Documentos probatorios registrados');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (5, 'Borrador');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (6, 'Compromiso de entrega aceptado');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (7, 'En borrador');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (8, 'Enviado');
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) VALUES (9, 'Completado');


--
-- Name: area_certificacion_area_id_area_certificacion_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.area_certificacion_area_id_area_certificacion_seq', 5, true);


--
-- Name: c_estado_solicitud_ceso_id_c_estado_solicitud_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.c_estado_solicitud_ceso_id_c_estado_solicitud_seq', 9, true);


--
-- PostgreSQL database dump complete
--

\unrestrict EmV3RlYOYydMwA3QezqlarhrtlnLkE41xy5EAkZ4z4rHr9VsMkuFE80ev0TMWv5

