#!/bin/bash
# Verifica los recursos compilados (OBS-03): todo archivo del manifiesto existe, es legible y (opcional) responde HTTP 200.
# Uso: verificar_recursos_vite.sh [URL_BASE]   p. ej. http://127.0.0.1:8097   (solo lectura; no cambia propietarios ni contextos SELinux)
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"; BASE="${1:-}"; RC=0
M=public/build/manifest.json; [ -f "$M" ] || { echo "No existe $M"; exit 2; }
ARCH=$(python3 -c 'import json;m=json.load(open("public/build/manifest.json"));print("\n".join(sorted({v["file"] for v in m.values()} | {c for v in m.values() for c in v.get("css",[])})))')
N=0; for a in $ARCH; do N=$((N+1)); f="public/build/$a"
  [ -r "$f" ] || { echo "FALTA o ilegible: $f"; RC=1; continue; }
  echo "$(stat -c '%a %U:%G' "$f") $(sha256sum "$f" | cut -c1-16) $a"
  [ -n "$BASE" ] && { c=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/build/$a"); [ "$c" = "200" ] || { echo "HTTP $c en $BASE/build/$a"; RC=1; }; }
done
echo "Recursos del manifiesto: $N"; [ $RC -eq 0 ] && echo "RECURSOS CORRECTOS" || echo "RECURSOS CON PROBLEMAS" >&2; exit $RC
