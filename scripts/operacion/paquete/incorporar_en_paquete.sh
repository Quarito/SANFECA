#!/bin/bash
# ANFECA · Fase 18 · Incorpora FUERA DE LÍNEA y fuera de Git la llave pública institucional y la autorización firmada en un TAR ya construido, sin tocar la aplicación operativa.
# Uso: incorporar_en_paquete.sh <certificacion_anfeca-X.Y.Z.tar.gz> --llave=<llave_publica.pem> --autorizacion=<autorizacion.json> --salida=<tar_resultante.tar.gz>
# Efecto: reemplaza config/anfeca_institucional.php, regenera VERSION_CANDIDATO.json declarando el ajuste (la correspondencia exacta con el commit pasa a «false») y reempaqueta con los
# mismos permisos (750/640; public 755/644) y UID/GID 0. NUNCA acepta la llave privada. Imprime solo huellas (SHA-256), no el contenido.
set -eu
TAR="${1:?Indique el TAR de origen}"; shift
LLAVE=""; AUT=""; SALIDA=""
for a in "$@"; do case "$a" in --llave=*) LLAVE="${a#--llave=}";; --autorizacion=*) AUT="${a#--autorizacion=}";; --salida=*) SALIDA="${a#--salida=}";; esac; done
[ -f "$TAR" ] && [ -f "$LLAVE" ] && [ -f "$AUT" ] && [ -n "$SALIDA" ] || { sed -n 2,6p "$0" >&2; exit 2; }
[ -e "$SALIDA" ] && { echo "La salida ya existe: $SALIDA" >&2; exit 2; }
RAIZ="$(cd "$(dirname "$0")/../../.." && pwd)"
W="$(mktemp -d)"; trap 'rm -rf "$W"' EXIT
tar -xzpf "$TAR" -C "$W"
php "$RAIZ/scripts/operacion/paquete/incorporar_autorizacion.php" --llave="$LLAVE" --autorizacion="$AUT" --destino="$W"
read -r NUM COM RAMA ESQ < <(php -r '$m=json_decode(file_get_contents($argv[1]),true); echo ($m["version"]??"")," ",($m["commit"]??"")," ",($m["rama"]??"-")," ",($m["referencia_esquema"]["sha256"]??"-"),"\n";' "$W/VERSION_CANDIDATO.json")
EXTRA=(); [ "$ESQ" != "-" ] && EXTRA+=("--esquema-sha256=$ESQ"); [ "$RAMA" != "-" ] && EXTRA+=("--rama=$RAMA")
php "$RAIZ/scripts/operacion/paquete/generar_version.php" "$W" --numero="$NUM" --commit="$COM" --origen=directorio "${EXTRA[@]}" --ajuste="Autorización/llave pública institucional incorporadas en config/anfeca_institucional.php (fuera de Git)"
chmod 640 "$W/config/anfeca_institucional.php" "$W/VERSION_CANDIDATO.json"
( cd "$W" && find . -mindepth 1 -printf '%P\0' | sort -z | tar --null --no-recursion --owner=0 --group=0 --numeric-owner -T - -cf - ) | gzip -9 -n > "$SALIDA"
sha256sum "$SALIDA"
