-- ANFECA · H-20 · FIXTURE DE LABORATORIO (no forma parte del paquete): el catálogo institucional C_ESTADO_SOLICITUD contiene los
-- IDs 1-9 (7 «En borrador», 8 «Enviado», 9 «Completado»). La aplicación NO los crea; el laboratorio los reproduce en su copia.
INSERT INTO public.c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud)
SELECT v.id, v.d FROM (VALUES (7,'En borrador'),(8,'Enviado'),(9,'Completado')) AS v(id,d)
WHERE NOT EXISTS (SELECT 1 FROM public.c_estado_solicitud c WHERE c.ceso_id_c_estado_solicitud = v.id);
SELECT setval(pg_get_serial_sequence('public.c_estado_solicitud','ceso_id_c_estado_solicitud'), GREATEST((SELECT max(ceso_id_c_estado_solicitud) FROM public.c_estado_solicitud), 9));
