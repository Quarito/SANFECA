#!/bin/bash
# Construye el candidato QA a partir de la LISTA_PERMITIDA y de un commit de Git. NO despliega ni modifica el repositorio ni servidores.
# Uso: construir_paquete_qa.sh <directorio_salida> [commit=HEAD] [--compilar]
#   --compilar  ejecuta `npx vite build` (requiere Node/npm del entorno de compilación) y restaura las fuentes tipográficas locales
#               declaradas en el entorno (ANFECA_FUENTES_BASE: directorio con assets/fonts-*, *.woff2 y fonts-manifest.json); sin --compilar se usa public/build existente.
set -euo pipefail
RAIZ="$(cd "$(dirname "$0")/../../.." && pwd)"; cd "$RAIZ"
SALIDA="${1:?Indique el directorio de salida (se crea; no se sobrescribe)}"; COMMIT="${2:-HEAD}"; COMPILAR="${3:-}"
[ -e "$SALIDA" ] && { echo "El directorio de salida ya existe: $SALIDA" >&2; exit 2; }
SHA=$(git rev-parse "$COMMIT^{commit}")
[ "$(git rev-parse HEAD)" = "$SHA" ] || { echo "HEAD debe coincidir con el commit que se empaqueta." >&2; exit 2; }
RAMA=$(git rev-parse --abbrev-ref HEAD); FECHA=$(git show -s --format=%cI "$SHA"); EPOCH=$(git show -s --format=%ct "$SHA")
[ -z "$(git status --porcelain --untracked-files=no)" ] || { echo "El árbol de trabajo tiene cambios sin confirmar: no se empaqueta algo distinto del commit." >&2; exit 2; }
VERSION_QA="${ANFECA_VERSION_CANDIDATO:-1.1.0}"; NOMBRE="certificacion_anfeca-$VERSION_QA"; mkdir -p "$SALIDA"; STAGE="$(mktemp -d)"
INC=(); EXC=()
while IFS= read -r l; do case "$l" in "+ "*) INC+=("${l#+ }");; "- "*) EXC+=(":(exclude,glob)${l#- }");; esac; done < <(grep -E '^[+-] ' scripts/operacion/paquete/LISTA_PERMITIDA.txt)
git archive --format=tar "$SHA" -- "${INC[@]}" "${EXC[@]}" | tar -x -C "$STAGE"
if [ "$COMPILAR" = "--compilar" ]; then
  ANFECA_SIN_FUENTES_REMOTAS=1 npx vite build >/dev/null
  if [ -n "${ANFECA_FUENTES_BASE:-}" ]; then cp "$ANFECA_FUENTES_BASE"/assets/fonts-*.css "$ANFECA_FUENTES_BASE"/assets/*.woff* public/build/assets/ && cp "$ANFECA_FUENTES_BASE/fonts-manifest.json" public/build/; fi
fi
[ -f public/build/manifest.json ] || { echo "No existe public/build/manifest.json (compile con Vite)" >&2; exit 3; }
# Solo los recursos REFERENCIADOS por el manifiesto (+ fuentes locales y fonts-manifest): no se arrastran compilados antiguos.
python3 - "$STAGE" <<'PY'
import json,sys,os,shutil,glob
st=sys.argv[1]; b='public/build'; m=json.load(open(f'{b}/manifest.json')); usados=set()
for v in m.values():
    usados.add(v['file']); usados.update(v.get('css',[])); usados.update(v.get('assets',[]))
for g in ('assets/fonts-*.css','assets/*.woff','assets/*.woff2'): usados.update(os.path.relpath(x,b) for x in glob.glob(f'{b}/{g}'))
os.makedirs(f'{st}/{b}/assets',exist_ok=True)
for f in sorted(usados):
    if not os.path.isfile(f'{b}/{f}'): sys.exit(f'Falta el recurso del manifiesto: {f}')
    shutil.copy2(f'{b}/{f}',f'{st}/{b}/{f}')
for f in ('manifest.json','fonts-manifest.json'):
    if os.path.isfile(f'{b}/{f}'): shutil.copy2(f'{b}/{f}',f'{st}/{b}/{f}')
print('recursos Vite empaquetados:',len(usados))
PY
# Manifiesto de versión v2 (huella de cada archivo de código incl. public/build). El árbol salió DIRECTAMENTE de `git archive` del commit → origen git-archive; las
# modificaciones institucionales posteriores al empaquetado se declaran en el servidor con `anfeca:version --declarar-ajustes`. Se puede pasar ANFECA_AJUSTES="a;b" si el
# empaquetado aplica algún ajuste manual al árbol (entonces corresponde_exactamente_al_commit = false).
# Fase 18 · INC-01: autorización inicial y llave PÚBLICA institucional incorporadas (fuera de Git) en config/anfeca_institucional.php del árbol de staging. Se pasan como rutas
# (ANFECA_LLAVE_PUBLICA, ANFECA_AUTORIZACION); la privada NUNCA se acepta. Sin ellas el paquete viaja con valores vacíos (la institución los incorpora con incorporar_en_paquete.sh).
if [ -n "${ANFECA_LLAVE_PUBLICA:-}" ]; then
  if [ -n "${ANFECA_AUTORIZACION:-}" ]; then php scripts/operacion/paquete/incorporar_autorizacion.php --llave="$ANFECA_LLAVE_PUBLICA" --autorizacion="$ANFECA_AUTORIZACION" --destino="$STAGE" >&2
  else php scripts/operacion/paquete/incorporar_autorizacion.php --llave="$ANFECA_LLAVE_PUBLICA" --sin-autorizacion --destino="$STAGE" >&2; fi
  ANFECA_AJUSTES="${ANFECA_AJUSTES:-};Autorización/llave pública institucional incorporadas en config/anfeca_institucional.php (fuera de Git)"
fi
ESQUEMA_SHA=$(git show "$SHA:database/sql/oficial/anfeca_modelo_38_tablas_vigente.sql" | sha256sum | cut -d' ' -f1)
AJ=(); IFS=';' read -ra _AJ <<< "${ANFECA_AJUSTES:-}"; for x in "${_AJ[@]:-}"; do [ -n "$x" ] && AJ+=("--ajuste=$x"); done
ORIGEN=git-archive; [ ${#AJ[@]} -gt 0 ] && ORIGEN=directorio
SOURCE_DATE_EPOCH="$EPOCH" php scripts/operacion/paquete/generar_version.php "$STAGE" --numero="$VERSION_QA" --commit="$SHA" --origen="$ORIGEN" --rama="$RAMA" --esquema-sha256="$ESQUEMA_SHA" "${AJ[@]:-}"
# Permisos del TAR (Fase 18): código 750/640 (artisan 750); public 755/644; UID/GID 0. Los directorios viajan como entradas del TAR para que el modo no dependa del umask.
find "$STAGE" -type d -exec chmod 750 {} +; find "$STAGE" -type f -exec chmod 640 {} +; chmod 750 "$STAGE/artisan"
find "$STAGE/public" -type d -exec chmod 755 {} +; find "$STAGE/public" -type f -exec chmod 644 {} +
( cd "$STAGE" && find . -mindepth 1 -printf '%P\0' | sort -z | tar --null --no-recursion --owner=0 --group=0 --numeric-owner --mtime="@$EPOCH" -T - -cf - ) | gzip -9 -n > "$SALIDA/$NOMBRE.tar.gz"
( cd "$SALIDA" && sha256sum "$NOMBRE.tar.gz" > "$NOMBRE.tar.gz.sha256" )
tar -tzf "$SALIDA/$NOMBRE.tar.gz" | sed 's|^\./||' | grep -v '/$' | sort > "$SALIDA/INVENTARIO_ARCHIVOS.txt"
echo "Paquete: $SALIDA/$NOMBRE.tar.gz"; cat "$SALIDA/$NOMBRE.tar.gz.sha256"; echo "Archivos: $(wc -l < "$SALIDA/INVENTARIO_ARCHIVOS.txt")"; echo "$STAGE" > "$SALIDA/.stage_temporal"
