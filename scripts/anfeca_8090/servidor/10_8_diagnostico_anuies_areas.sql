-- Diagnóstico de solo lectura de los estudios profesionales del modelo de 37 tablas.
\set ON_ERROR_STOP on
BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;

SELECT current_database() AS base, current_setting('port') AS puerto;

WITH niveles(orden, clave) AS (
    VALUES (1, 'licenciatura'), (2, 'especialidad'), (3, 'maestria'), (4, 'doctorado')
), programas AS (
    SELECT translate(lower(btrim(n.nipr_nivel_profesional)), 'áéíóú', 'aeiou') AS nivel,
           e.espr_estado, btrim(e.espr_nombre) <> '' AS tiene_nombre,
           e.espr_id_area_certificacion AS area
    FROM public.estudio_profesional e
    JOIN public.nivel_profesional n ON n.nipr_id_nivel_profesional = e.espr_id_nivel_profesional
)
SELECT n.clave AS nivel,
       count(*) FILTER (WHERE p.espr_estado = 'ACT' AND p.tiene_nombre) AS activos_disponibles,
       count(*) FILTER (WHERE p.espr_estado = 'ACT' AND NOT p.tiene_nombre) AS activos_sin_nombre,
       count(*) FILTER (WHERE p.espr_estado = 'ACT' AND p.area IS NULL) AS activos_sin_area,
       CASE WHEN count(*) FILTER (WHERE p.espr_estado = 'ACT' AND p.tiene_nombre) = 0
            THEN 'FALTAN ESTUDIOS ACTIVOS' ELSE 'DISPONIBLE' END AS estado
FROM niveles n LEFT JOIN programas p ON p.nivel = n.clave
GROUP BY n.orden, n.clave
ORDER BY n.orden;

SELECT a.area_id_area_certificacion AS id_area, a.area_descripcion,
       n.nipr_nivel_profesional AS nivel, count(*) AS activos
FROM public.estudio_profesional e
JOIN public.nivel_profesional n ON n.nipr_id_nivel_profesional = e.espr_id_nivel_profesional
LEFT JOIN public.area_certificacion a ON a.area_id_area_certificacion = e.espr_id_area_certificacion
WHERE e.espr_estado = 'ACT'
GROUP BY 1, 2, 3
ORDER BY 1 NULLS LAST, 3;

SELECT count(*) AS grupos_con_titulo_repetido
FROM (
    SELECT 1 FROM public.estudio_profesional
    WHERE espr_estado = 'ACT'
    GROUP BY lower(btrim(espr_nombre)), espr_id_nivel_profesional, espr_id_area_certificacion
    HAVING count(*) > 1
) AS repetidos;

ROLLBACK;
