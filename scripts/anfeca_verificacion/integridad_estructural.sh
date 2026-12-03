#!/bin/bash
# ANFECA · Integridad estructural de PostgreSQL (SOLO LECTURA: únicamente consultas SELECT al catálogo).
# Genera una huella canónica de la estructura (tablas, columnas, tipos, nulabilidad, valores predeterminados,
# restricciones PK/FK/CHECK/UNIQUE, índices, secuencias, vistas, funciones y disparadores) y la compara entre dos momentos.
#   Antes:   bash integridad_estructural.sh --huella  ANTES.txt   <host> <puerto> <base> <usuario>
#   Después: bash integridad_estructural.sh --huella  DESPUES.txt <host> <puerto> <base> <usuario>
#   Comparar: bash integridad_estructural.sh --comparar ANTES.txt DESPUES.txt     (código de salida 0 = cero diferencias)
# La contraseña, si se requiere, se toma de PGPASSFILE/PGPASSWORD del entorno (nunca como argumento).
set -euo pipefail
LC_ALL=C; export LC_ALL
q() { psql -X -At -F '|' -h "$H" -p "$PT" -U "$U" -d "$DB" -v ON_ERROR_STOP=1 -c "$1"; }
case "${1:-}" in
 --huella)
  OUT="${2:?salida}"; H="${3:?host}"; PT="${4:?puerto}"; DB="${5:?base}"; U="${6:?usuario}"
  q "select 'TABLA|'||c.relname||'|'||c.relkind::text from pg_class c join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and c.relkind in ('r','p','v','m','S','f')" > "$OUT.tmp"
  q "select 'COLUMNA|'||c.relname||'|'||a.attname||'|'||format_type(a.atttypid,a.atttypmod)||'|notnull='||a.attnotnull||'|default='||coalesce(pg_get_expr(d.adbin,d.adrelid),'')||'|generado='||a.attgenerated::text||'|identidad='||a.attidentity::text from pg_attribute a join pg_class c on c.oid=a.attrelid join pg_namespace n on n.oid=c.relnamespace left join pg_attrdef d on d.adrelid=a.attrelid and d.adnum=a.attnum where n.nspname='public' and c.relkind in ('r','p','v','m','f') and a.attnum>0 and not a.attisdropped" >> "$OUT.tmp"
  q "select 'RESTRICCION|'||c.relname||'|'||k.conname||'|'||k.contype::text||'|'||pg_get_constraintdef(k.oid)||'|validada='||k.convalidated from pg_constraint k join pg_class c on c.oid=k.conrelid join pg_namespace n on n.oid=c.relnamespace where n.nspname='public'" >> "$OUT.tmp"
  q "select 'INDICE|'||tablename||'|'||indexname||'|'||indexdef from pg_indexes where schemaname='public'" >> "$OUT.tmp"
  q "select 'SECUENCIA|'||sequencename||'|'||data_type||'|inicio='||start_value||'|min='||min_value||'|max='||max_value||'|incremento='||increment_by||'|ciclo='||cycle||'|cache='||cache_size from pg_sequences where schemaname='public'" >> "$OUT.tmp"
  q "select 'SECUENCIA_DUENA|'||s.relname||'|'||t.relname||'.'||a.attname from pg_depend d join pg_class s on s.oid=d.objid and s.relkind='S' join pg_class t on t.oid=d.refobjid join pg_attribute a on a.attrelid=t.oid and a.attnum=d.refobjsubid join pg_namespace n on n.oid=s.relnamespace where n.nspname='public' and d.deptype in ('a','i')" >> "$OUT.tmp"
  q "select 'VISTA|'||viewname||'|'||definition from pg_views where schemaname='public'" >> "$OUT.tmp"
  q "select 'FUNCION|'||p.proname||'|'||pg_get_functiondef(p.oid) from pg_proc p join pg_namespace n on n.oid=p.pronamespace where n.nspname='public' and not exists (select 1 from pg_depend d where d.objid=p.oid and d.deptype='e')" | tr '\n' ' ' | sed 's/FUNCION|/\nFUNCION|/g' | grep . >> "$OUT.tmp" || true
  q "select 'DISPARADOR|'||c.relname||'|'||t.tgname||'|'||pg_get_triggerdef(t.oid) from pg_trigger t join pg_class c on c.oid=t.tgrelid join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and not t.tgisinternal" >> "$OUT.tmp"
  sort "$OUT.tmp" > "$OUT"; rm -f "$OUT.tmp"
  { echo "# elementos=$(wc -l < "$OUT")"; for t in TABLA COLUMNA RESTRICCION INDICE SECUENCIA SECUENCIA_DUENA VISTA FUNCION DISPARADOR; do echo "# $t=$(grep -c "^$t|" "$OUT" || true)"; done; } >&2
  sha256sum "$OUT";;
 --comparar)
  A="${2:?antes}"; B="${3:?despues}"
  if diff -u "$A" "$B"; then echo "CERO DIFERENCIAS ESTRUCTURALES ($(wc -l < "$A") elementos comparados)"; else echo "HAY DIFERENCIAS ESTRUCTURALES" >&2; exit 1; fi;;
 *) echo "Uso: $0 --huella SALIDA host puerto base usuario | --comparar ANTES DESPUES" >&2; exit 2;;
esac
