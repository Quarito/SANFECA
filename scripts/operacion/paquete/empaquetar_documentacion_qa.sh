#!/bin/bash
# Empaqueta la DOCUMENTACIÓN y los scripts de operación (solo lectura / destino nuevo) del candidato QA en un TAR aparte del paquete de código.
# Uso: empaquetar_documentacion_qa.sh <directorio_salida> [commit=HEAD]. Excluye SQL, volcados, logs y .env (nunca se incluyen datos operativos).
set -eu
RAIZ="$(cd "$(dirname "$0")/../../.." && pwd)"; cd "$RAIZ"; SALIDA="${1:?directorio de salida (nuevo)}"; COMMIT="${2:-HEAD}"
[ -e "$SALIDA" ] && { echo "Ya existe: $SALIDA" >&2; exit 2; }; mkdir -p "$SALIDA"; STAGE="$(mktemp -d)"; VERSION_QA="${ANFECA_VERSION_CANDIDATO:-1.0.8-rc1-qa}"; SHA=$(git rev-parse "$COMMIT"); EPOCH=$(git show -s --format=%ct "$SHA")
git archive --format=tar "$SHA" -- docs/arquitectura docs/deuda_tecnica docs/fase15_1 docs/fase15_2 docs/fase16 docs/h20 docs/h06 scripts/operacion CLAUDE.md AGENTS.md ':(exclude,glob)**/*.sql' ':(exclude,glob)**/*.dump' ':(exclude,glob)**/*.log' ':(exclude,glob)**/.env*' | tar -x -C "$STAGE"
cp "$STAGE/docs/fase15_1/entrega/HUELLAS_CANDIDATO_PARA_COTEJO.txt" "$STAGE/" 2>/dev/null || true
printf 'Documentación y scripts de operación del candidato ANFECA %s (NO PRODUCCIÓN)\ncommit: %s\n' "$VERSION_QA" "$SHA" > "$STAGE/LEEME_DOCUMENTACION_QA.txt"
NOMBRE="certificacion_anfeca-$VERSION_QA-documentacion-operacion"
( cd "$STAGE" && find . -type f -printf '%P\0' | sort -z | tar --null --no-recursion --owner=0 --group=0 --numeric-owner --mtime="@$EPOCH" -T - -cf - ) | gzip -9 -n > "$SALIDA/$NOMBRE.tar.gz"
( cd "$SALIDA" && sha256sum "$NOMBRE.tar.gz" > "$NOMBRE.tar.gz.sha256" && cat "$NOMBRE.tar.gz.sha256" )
