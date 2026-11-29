#!/bin/bash
# =====================================================================================================================
# ANFECA · Empaqueta un entregable documental independiente (manual, seguridad o modelo de datos) con manifiesto y SHA-256.
# Uso: bash empaquetar.sh <NOMBRE> <dir_contenido> <destino> <commit_documentado> <descripción>
# Se detiene si detecta secretos, direcciones IP privadas, localhost o puertos de laboratorio en el contenido.
# =====================================================================================================================
set -euo pipefail
N="$1"; DIR="$2"; DESTINO="$3"; COMMIT="$4"; DESC="$5"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
cp -a "$DIR" "$T/$N"; P="$T/$N"
find "$P" -name '__pycache__' -prune -exec rm -rf {} +
grep -rIlE 'APP_KEY=base64:|DB_PASSWORD=|BEGIN (RSA|OPENSSH) PRIVATE|clave_desechable|clave_app_' "$P" && { echo "DETENIDO: secreto en $N" >&2; exit 1; }
if [ "${PERMITIR_RED_LAB:-0}" != 1 ]; then
    grep -rIlE '\b(127\.0\.0\.1|localhost|192\.168\.[0-9]+\.[0-9]+)\b|:(8098|8189|55499)\b' "$P" --include='*.md' --include='*.txt' --include='*.json' && { echo "DETENIDO: IP/localhost/puerto en $N" >&2; exit 1; }
fi
cat > "$P/manifiesto.txt" <<EOF
entregable=$N
descripcion=$DESC
commit_documentado=$COMMIT
generado=$(date -u +%Y-%m-%dT%H:%M:%SZ)
datos=ficticios de laboratorio; sin datos personales, credenciales, respaldos ni el histórico institucional
archivos=$(find "$P" -type f | wc -l)
EOF
(cd "$P" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
tar -C "$T" -czf "$DESTINO/$N.tar.gz" "$N"
(cd "$DESTINO" && sha256sum "$N.tar.gz" > "$N.tar.gz.sha256")
ls -l "$DESTINO/$N.tar.gz"; cat "$DESTINO/$N.tar.gz.sha256"
