#!/bin/bash
# ANFECA · Fase 18.1 · Comparación estructural de PostgreSQL (laboratorio): plantilla de referencia vs base tras las pruebas. Uso: comparar_esquema.sh <base_referencia> <base_actual>
# Resultado esperado: «ESQUEMA IDÉNTICO» y 38 tablas / 190 atributos / 38 FK / 98 índices / 38 secuencias.
set -u; REF=${1:?}; ACT=${2:?}; export PGPASSWORD=$(grep ^DB_PASSWORD "${LAB:-/tmp/claude-0/labc5}/.env" | cut -d= -f2); H="-h 127.0.0.1 -p 54329 -U postgres"
volc() { pg_dump $H -s --no-owner --no-privileges -d "$1" 2>/dev/null | grep -v '^--\|^$\|^SET \|set_config\|restrict'; }
diff <(volc "$REF") <(volc "$ACT") >/dev/null && echo "ESQUEMA IDÉNTICO" || { echo "ESQUEMA DIFERENTE"; diff <(volc "$REF") <(volc "$ACT") | head -20; }
psql $H -d "$ACT" -Atc "select (select count(*) from information_schema.tables where table_schema='public' and table_type='BASE TABLE')||' tablas / '||(select count(*) from information_schema.columns where table_schema='public')||' atributos / '||(select count(*) from information_schema.table_constraints where table_schema='public' and constraint_type='FOREIGN KEY')||' FK / '||(select count(*) from pg_indexes where schemaname='public')||' índices / '||(select count(*) from information_schema.sequences where sequence_schema='public')||' secuencias'"
