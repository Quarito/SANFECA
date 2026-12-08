#!/bin/bash
# Respaldo COORDINADO: PostgreSQL (pg_dump -Fc) + almacén privado + documentos + inventario SHA-256, del mismo instante lógico.
# Uso: respaldo_coordinado.sh <directorio_nuevo> [--mantenimiento] [--incluir-env]
#   --incluir-env    copia también el .env (credenciales) al respaldo con permisos 0600: protéjalo como un secreto; nunca lo suba a Git.
#   --mantenimiento  ejecuta `php artisan down` durante la copia y `php artisan up` al terminar (recomendado).
# No elimina ni modifica datos existentes; se niega a escribir en un directorio que ya exista.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"
DEST="${1:?Indique el directorio de respaldo (nuevo)}"; MANT=""; ENV_=""; for a in "${@:2}"; do case "$a" in --mantenimiento) MANT="$a";; --incluir-env) ENV_="$a";; esac; done
[ -e "$DEST" ] && { echo "El destino ya existe; no se sobrescribe: $DEST" >&2; exit 2; }
BD=$(env_valor DB_DATABASE); U=$(ubicaciones); AP=$(echo "$U" | json_campo almacen_privado); DOC=$(echo "$U" | json_campo documentos); ACU=$(echo "$U" | json_campo acuses)
[ -n "$BD" ] && [ -n "$AP" ] || { echo "No se pudo determinar base o almacén" >&2; exit 2; }
mkdir -p "$DEST" && chmod 700 "$DEST" || exit 2
[ "$MANT" = "--mantenimiento" ] && php artisan down >/dev/null 2>&1 && echo "Aplicación en mantenimiento"
trap '[ "$MANT" = "--mantenimiento" ] && php artisan up >/dev/null 2>&1' EXIT
INSTANTE=$(date -u +%Y%m%dT%H%M%SZ)
pg_dump $(pg_args) -Fc "$BD" -f "$DEST/base.dump" || { echo "pg_dump falló" >&2; exit 3; }
tar -C "$AP" -czf "$DEST/almacen_privado.tar.gz" . || { echo "copia del almacén falló" >&2; exit 3; }
[ -n "$DOC" ] && [ -d "$DOC" ] && [ "$(readlink -f "$DOC")" != "$(readlink -f "$AP")" ] && tar -C "$DOC" -czf "$DEST/documentos.tar.gz" .
# Acuses (ruta fija): se respaldan aparte solo si NO están contenidos en el almacén privado ni en los documentos.
if [ -n "$ACU" ] && [ -d "$ACU" ]; then ra=$(readlink -f "$ACU"); dentro=0; for o in "$AP" "$DOC"; do [ -n "$o" ] && [ -d "$o" ] && case "$ra/" in "$(readlink -f "$o")"/*) dentro=1;; esac; done
  [ $dentro -eq 0 ] && tar -C "$ACU" -czf "$DEST/acuses.tar.gz" . ; fi
[ "$ENV_" = "--incluir-env" ] && [ -f .env ] && { cp .env "$DEST/env.copia" && chmod 600 "$DEST/env.copia"; }
"$DIR_SCRIPT/inventario_persistente.sh" "$DEST/inventario.sha256" >/dev/null
printf 'instante=%s\nbase=%s\nalmacen=%s\ndocumentos=%s\n' "$INSTANTE" "$BD" "$AP" "${DOC:-}" > "$DEST/META.txt"
( cd "$DEST" && sha256sum base.dump almacen_privado.tar.gz inventario.sha256 META.txt $( [ -f documentos.tar.gz ] && echo documentos.tar.gz ) $( [ -f acuses.tar.gz ] && echo acuses.tar.gz ) $( [ -f env.copia ] && echo env.copia ) > RESPALDO.sha256 )
chmod 600 "$DEST"/*; echo "Respaldo coordinado completo en $DEST ($INSTANTE)"; cat "$DEST/RESPALDO.sha256"
