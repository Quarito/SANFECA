-- =====================================================================================================================
-- ANFECA · H-015 · Corrección CONTROLADA del catálogo public.tipo_personal_academico de un ambiente con valores anteriores.
--
--  - SIMULA por omisión: todo ocurre dentro de una transacción que se REVIERTE. Solo con  -v confirmar=1  se confirma.
--  - Lo ejecuta el administrador de PostgreSQL (el rol operativo de Laravel solo tiene SELECT sobre el catálogo).
--  - Nunca renumera identificadores ni modifica solicitudes, histórico, convocatorias ni otras tablas.
--  - Antes de cambiar nada revisa TODAS las llaves foráneas que apuntan al catálogo (pg_constraint) y se DETIENE si:
--      a) falta alguno de los identificadores 1, 2 o 3;
--      b) una descripción autorizada aparece con OTRO identificador (indicaría que hace falta renumerar: decisión
--         institucional, no automática);
--      c) se pidió eliminar (-v eliminar_sin_referencias=1) y el registro tiene referencias.
--  - Corrige el texto de 1, 2 y 3 y los activa. Los identificadores fuera de 1–3 (p. ej. 4) se DESACTIVAN (tipa_estado =
--    false): la aplicación ya no los ofrece; las solicitudes existentes que los usan conservan su referencia y su texto.
--    Solo con -v eliminar_sin_referencias=1 se eliminan los que no tienen ninguna referencia.
--  - Informa cuántas filas referencian cada identificador cuyo texto cambia, para que la institución confirme que el
--    cambio de texto conserva el significado (p. ej. «mínimo 40 horas» → «40 horas»).
--
-- Uso (simulación):   sudo -u postgres psql -X -d <base> -f h015_corregir_personal.sql
-- Uso (aplicación):   sudo -u postgres psql -X -d <base> -v confirmar=1 -f h015_corregir_personal.sql
-- Respaldo previo recomendado:  sudo -u postgres pg_dump -d <base> -t public.tipo_personal_academico --data-only -Fc -f h015_antes.dump
-- =====================================================================================================================
\set ON_ERROR_STOP on
\if :{?confirmar}
\else
\set confirmar 0
\endif
\if :{?eliminar_sin_referencias}
\else
\set eliminar_sin_referencias 0
\endif
SELECT (:'confirmar' = '1') AS confirmar, (:'eliminar_sin_referencias' = '1') AS eliminar \gset h015_

BEGIN;
SET LOCAL lock_timeout = '10s';
LOCK TABLE public.tipo_personal_academico IN SHARE ROW EXCLUSIVE MODE;
SELECT set_config('anfeca.h015_eliminar', :'h015_eliminar', true);

DO $h015$
DECLARE
    autorizados CONSTANT text[] := ARRAY[
        'Profesoras y profesores de Tiempo Completo (40 horas)',
        'Profesoras y profesores de Medio Tiempo (20 horas)',
        'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas'];
    fk record; fila record; refs bigint; total bigint; eliminar boolean := current_setting('anfeca.h015_eliminar')::boolean;
BEGIN
    FOR i IN 1..3 LOOP
        IF NOT EXISTS (SELECT 1 FROM public.tipo_personal_academico WHERE tipa_id_tipo_personal_academico = i) THEN
            RAISE EXCEPTION 'H-015 DETENIDO: no existe el identificador %. Se requiere decisión institucional (no se insertan ni renumeran registros).', i;
        END IF;
    END LOOP;
    FOR fila IN SELECT tipa_id_tipo_personal_academico AS id, tipa_descripcion AS d FROM public.tipo_personal_academico
                 WHERE tipa_id_tipo_personal_academico NOT IN (1, 2, 3) LOOP
        IF rtrim(btrim(fila.d), '.') = ANY (autorizados) THEN
            RAISE EXCEPTION 'H-015 DETENIDO: la descripción autorizada «%» está en el identificador %. Haría falta renumerar: decisión institucional.', fila.d, fila.id;
        END IF;
    END LOOP;

    FOR fila IN SELECT tipa_id_tipo_personal_academico AS id, tipa_descripcion AS d, tipa_estado AS e FROM public.tipo_personal_academico ORDER BY 1 LOOP
        total := 0;
        FOR fk IN SELECT c.conrelid::regclass AS tabla, a.attname AS columna FROM pg_constraint c
                    JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
                   WHERE c.contype = 'f' AND c.confrelid = 'public.tipo_personal_academico'::regclass LOOP
            EXECUTE format('SELECT count(*) FROM %s WHERE %I = $1', fk.tabla, fk.columna) INTO refs USING fila.id;
            total := total + refs;
            IF refs > 0 THEN
                RAISE NOTICE 'H-015 referencia: id % usado por % fila(s) en %.%', fila.id, refs, fk.tabla, fk.columna;
            END IF;
        END LOOP;
        IF fila.id BETWEEN 1 AND 3 THEN
            IF rtrim(btrim(fila.d), '.') IS DISTINCT FROM autorizados[fila.id] OR NOT fila.e THEN
                RAISE NOTICE 'H-015 corrige id %: «%» (activo %) → «%» (activo). Filas que lo referencian: % (conservan su identificador).',
                    fila.id, fila.d, fila.e, autorizados[fila.id], total;
                UPDATE public.tipo_personal_academico SET tipa_descripcion = autorizados[fila.id], tipa_estado = true
                 WHERE tipa_id_tipo_personal_academico = fila.id;
            END IF;
        ELSIF eliminar THEN
            IF total > 0 THEN
                RAISE EXCEPTION 'H-015 DETENIDO: el id % («%») tiene % referencia(s); no se elimina. Repita sin eliminar_sin_referencias para solo desactivarlo.', fila.id, fila.d, total;
            END IF;
            RAISE NOTICE 'H-015 elimina id % («%»): sin referencias.', fila.id, fila.d;
            DELETE FROM public.tipo_personal_academico WHERE tipa_id_tipo_personal_academico = fila.id;
        ELSIF fila.e THEN
            RAISE NOTICE 'H-015 desactiva id % («%»). Referencias conservadas: %.', fila.id, fila.d, total;
            UPDATE public.tipo_personal_academico SET tipa_estado = false WHERE tipa_id_tipo_personal_academico = fila.id;
        END IF;
    END LOOP;
END
$h015$;

\echo '== Catálogo resultante'
SELECT tipa_id_tipo_personal_academico AS id, tipa_estado AS activo, tipa_descripcion FROM public.tipo_personal_academico ORDER BY 1;
\if :h015_confirmar
COMMIT;
\echo 'H-015: corrección CONFIRMADA.'
\else
ROLLBACK;
\echo 'H-015: SIMULACIÓN. No se cambió nada. Revise los avisos y repita con -v confirmar=1.'
\endif
