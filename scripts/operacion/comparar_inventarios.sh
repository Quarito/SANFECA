#!/bin/bash
# Compara dos inventarios: informa archivos FALTANTES, MODIFICADOS y NUEVOS. Código 0 solo si no faltan ni cambian archivos.
# Uso: comparar_inventarios.sh <antes> <despues>
set -u; A="${1:?antes}"; B="${2:?despues}"
f() { grep -v '^#' "$1" | awk '{h=$1; $1=""; sub(/^ +/,""); print $0 "\t" h}' | sort; }
f "$A" > /tmp/inv_a.$$; f "$B" > /tmp/inv_b.$$
FALTAN=$(comm -23 <(cut -f1 /tmp/inv_a.$$) <(cut -f1 /tmp/inv_b.$$)); NUEVOS=$(comm -13 <(cut -f1 /tmp/inv_a.$$) <(cut -f1 /tmp/inv_b.$$))
CAMBIAN=$(join -t $'\t' /tmp/inv_a.$$ /tmp/inv_b.$$ | awk -F'\t' '$2!=$3{print $1}')
echo "faltantes: $(echo -n "$FALTAN" | grep -c .)  modificados: $(echo -n "$CAMBIAN" | grep -c .)  nuevos: $(echo -n "$NUEVOS" | grep -c .)"
[ -n "$FALTAN" ] && echo "FALTANTES:" && echo "$FALTAN" | sed 's/^/  /'; [ -n "$CAMBIAN" ] && echo "MODIFICADOS:" && echo "$CAMBIAN" | sed 's/^/  /'; [ -n "$NUEVOS" ] && echo "NUEVOS:" && echo "$NUEVOS" | sed 's/^/  /'
rm -f /tmp/inv_a.$$ /tmp/inv_b.$$
[ -z "$FALTAN" ] && [ -z "$CAMBIAN" ]
