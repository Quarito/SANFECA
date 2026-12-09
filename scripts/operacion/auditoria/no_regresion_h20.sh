#!/bin/bash
# ANFECA · Fase 17.2 · Evidencia de NO REGRESIÓN de H-20 (solo lectura): compara los componentes protegidos contra un commit de referencia (por omisión f88fa54).
# Uso: no_regresion_h20.sh [commit_base]   → código 0 si TODOS los componentes protegidos son idénticos; 1 si alguno difiere.
cd "$(git rev-parse --show-toplevel)" || exit 2
BASE=${1:-f88fa54}; git rev-parse --verify -q "$BASE^{commit}" >/dev/null || { echo "Commit base inexistente: $BASE"; exit 2; }
PROTEGIDOS="app/Services/Anfeca/EtapasSolicitud.php app/Services/Anfeca/EstadoSolicitud.php app/Services/Anfeca/AlmacenPrivado.php app/Services/Anfeca/RepositorioEtapas.php app/Services/Anfeca/RepositorioEtapasArchivo.php"
rc=0
echo "Referencia: $BASE ($(git rev-parse --short "$BASE"))   Candidato: $(git rev-parse --short HEAD)"
for f in $PROTEGIDOS; do
  a=$(git show "$BASE:$f" 2>/dev/null | sha256sum | cut -c1-16); b=$(sha256sum "$f" 2>/dev/null | cut -c1-16)
  if [ "$a" = "$b" ] && [ -n "$b" ]; then echo "IDÉNTICO  $f  sha256=$b"; else echo "DIFIERE   $f  base=$a actual=$b"; rc=1; fi
done
# Bloques de configuración protegidos (H-20): se comparan como TEXTO fuente (estados_generales, estados_solicitud, etapas_json)
bloque() { python3 - "$1" <<'PY'
import re, sys, hashlib
t = open(sys.argv[1], encoding='utf-8').read()
out = []
for k in ('estados_generales', 'estados_solicitud', 'etapas_json'):
    m = re.search(r"\n    '%s' => \[.*?\n    \],\n" % k, t, re.S)
    out.append(m.group(0) if m else 'AUSENTE:' + k)
print(hashlib.sha256('\n'.join(out).encode()).hexdigest()[:16], 'AUSENTE' in ''.join(out))
PY
}
git show "$BASE:config/anfeca_8088.php" > /tmp/_cfg_base_$$.php 2>/dev/null
a=$(bloque /tmp/_cfg_base_$$.php); b=$(bloque config/anfeca_8088.php); rm -f /tmp/_cfg_base_$$.php
if [ "$a" = "$b" ] && [[ "$b" != *True ]]; then echo "IDÉNTICO  config/anfeca_8088.php [estados_generales, estados_solicitud, etapas_json]  sha256=${b%% *}"; else echo "DIFIERE   config/anfeca_8088.php bloques H-20 base=[$a] actual=[$b]"; rc=1; fi
# Ningún archivo nuevo que escriba etapas JSON o H-20 fuera de los servicios protegidos
n=$(git diff --name-only "$BASE" HEAD -- app | grep -c -i -E "Etapas|EstadoSolicitud|RepositorioEtapas"); echo "Archivos de app modificados con nombre H-20: $n"; [ "$n" = 0 ] || rc=1
[ $rc = 0 ] && echo "RESULTADO: H-20 INTACTO frente a $BASE" || echo "RESULTADO: H-20 DIFIERE frente a $BASE"
exit $rc
