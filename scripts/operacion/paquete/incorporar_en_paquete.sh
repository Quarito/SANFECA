#!/bin/bash
# ANFECA · Fase 18 · Incorpora FUERA DE LÍNEA y fuera de Git la llave pública institucional y la autorización firmada en un TAR ya construido, sin tocar la aplicación operativa.
# Uso: incorporar_en_paquete.sh <certificacion_anfeca-X.Y.Z.tar.gz> --llave=<llave_publica.pem> [--autorizacion=<autorizacion.json>] [--recuperacion=<recuperacion.json>]... [--requiere-recuperacion] --salida=<tar_resultante.tar.gz>
# Efecto: reemplaza config/anfeca_institucional.php, regenera VERSION_CANDIDATO.json declarando el ajuste (la correspondencia exacta con el commit pasa a «false») y reempaqueta con los
# mismos permisos (750/640; public 755/644) y UID/GID 0. NUNCA acepta la llave privada. Imprime solo huellas (SHA-256), no el contenido.
set -euo pipefail
TAR="${1:?Indique el TAR de origen}"; shift
LLAVE=""; AUT=""; SALIDA=""; INSTALADO=""; POLITICA=""; RECUPERACIONES=(); REQUIERE_RECUPERACION=0; SOLO_LLAVE=0
for a in "$@"; do case "$a" in --llave=*) LLAVE="${a#--llave=}";; --autorizacion=*) AUT="${a#--autorizacion=}";; --politica=*) POLITICA="${a#--politica=}";; --salida=*) SALIDA="${a#--salida=}";; --recuperacion=*) RECUPERACIONES+=("${a#--recuperacion=}");; --requiere-recuperacion) REQUIERE_RECUPERACION=1;; --solo-llave) SOLO_LLAVE=1;; --instalado=*) INSTALADO="${a#--instalado=}";; *) exit 2;; esac; done
# ANFECA 1.1.1 · --recuperacion=<doc.json> (repetible): autorizaciones individuales de recuperación de cuentas administrativas EXISTENTES (Escenario C), firmadas fuera de línea.
# --solo-llave (Plan D RC4): sin autorizaciones nuevas; conserva la llave pública histórica. No hay emisores que designar: el superusuario nacional tiene la facultad por rol.
# --requiere-recuperacion: RECHAZA la liberación si no se entrega al menos una autorización de recuperación (el paquete de recuperación no se libera sin autorización institucional).
if [ "$REQUIERE_RECUPERACION" = 1 ] && [ "${#RECUPERACIONES[@]}" -eq 0 ]; then
    echo "RECHAZADO: se solicitó un paquete de recuperación y falta la autorización institucional (--recuperacion=<doc.json>). No se genera el TAR." >&2; exit 4
fi
for r in "${RECUPERACIONES[@]}"; do [ -f "$r" ] || { echo "No existe la autorización de recuperación: $r" >&2; exit 2; }; done
[ -f "$TAR" ] && [ -f "$LLAVE" ] && [ -n "$SALIDA" ] && { [ -f "$AUT" ] || [ "${#RECUPERACIONES[@]}" -gt 0 ] || [ "$SOLO_LLAVE" = 1 ]; } || { sed -n 2,6p "$0" >&2; exit 2; }
[ -e "$SALIDA" ] && { echo "La salida ya existe: $SALIDA" >&2; exit 2; }
RAIZ="$(cd "$(dirname "$0")/../../.." && pwd)"
umask 077
W="$(mktemp -d)"
TEMP_SALIDA=""
trap 'rm -rf "$W"; if [ -n "$TEMP_SALIDA" ]; then rm -f -- "$TEMP_SALIDA"; fi' EXIT
CATALOGO=database/referencia_institucional/catalogos_referencia.json
SHA_CATALOGO=4547de8f1aad6a56fa1bbd3c311981f1c0ed8bc671cd1710e534f3c6ac79b405
AJUSTE_CATALOGO=()
python3 - "$TAR" <<'PYTAR'
import pathlib, re, sys, tarfile
vistos = set()
with tarfile.open(sys.argv[1], "r:gz") as tar:
    for miembro in tar:
        ruta = pathlib.PurePosixPath(miembro.name)
        if (ruta.is_absolute() or ".." in ruta.parts or ruta in vistos or
            not (miembro.isreg() or miembro.isdir()) or
            ruta.parts[:1] in [("storage",), ("vendor",), ("node_modules",), (".git",), ("scripts",), ("tests",)] or
            any(re.match(r"^\.env(?:\.|$)", parte) or parte.lower().endswith((".sql", ".dump", ".pem", ".log")) for parte in ruta.parts)):
            raise SystemExit("El TAR de origen contiene una entrada no permitida")
        vistos.add(ruta)
PYTAR
tar -xzpf "$TAR" -C "$W"
if [ -n "$INSTALADO" ]; then
    INSTALADO=$(realpath "$INSTALADO")
    test "$INSTALADO" = /var/www/ANFECA_8097
    test -f "$W/$CATALOGO"
    origen_catalogo=$(realpath -e "$INSTALADO/$CATALOGO")
    case "$origen_catalogo" in "$INSTALADO/"*) ;; *) exit 2;; esac
    cp -- "$origen_catalogo" "$W/$CATALOGO"
    if ! printf '%s  %s\n' "$SHA_CATALOGO" "$W/$CATALOGO" | sha256sum -c --status; then
        printf 'La referencia institucional consolidada del 8097 no coincide con su SHA-256 autorizado.\n' >&2
        exit 3
    fi
    AJUSTE_CATALOGO+=("--ajuste=Referencia consolidada de catálogos preservada desde 8097: $SHA_CATALOGO")
    while IFS= read -r -d '' archivo; do
        rel=${archivo#"$W/"}
        case "$rel" in config/anfeca_institucional.php|VERSION_CANDIDATO.json) continue;; esac
        origen=$(realpath -e "$INSTALADO/$rel")
        case "$origen" in "$INSTALADO/"*) ;; *) exit 2;; esac
        if ! cmp -s "$origen" "$archivo"; then
            printf 'El 8097 difiere del candidato: %s\n' "$rel" >&2
            exit 3
        fi
        cp "$origen" "$archivo"
    done < <(find "$W" -type f -print0)
fi
MODO=()
if [ -n "$INSTALADO" ]; then MODO+=(--produccion); fi
if [ -n "$POLITICA" ]; then
    test -n "$INSTALADO" && test -f "$POLITICA" || exit 2
    cmp -s "$RAIZ/app/Services/Admin/PoliticaAltaAdmin.php" "$W/app/Services/Admin/PoliticaAltaAdmin.php" || exit 3
    MODO+=("--politica=$POLITICA")
    AJUSTE_CATALOGO+=("--ajuste=Política firmada de alta administrativa y material público verificados e incorporados fuera de Git")
fi
AJUSTE_REC=(); [ "${#RECUPERACIONES[@]}" -gt 0 ] && AJUSTE_REC+=("--ajuste=Autorizaciones individuales de recuperación de cuentas administrativas (${#RECUPERACIONES[@]}) verificadas e incorporadas fuera de Git")
# Plan D: el mecanismo de invitaciones desde el navegador debe viajar efectivamente en el TAR (código + rutas + recursos Vite) y NO debe depender de mandatos ni firmas externas.
if [ "$SOLO_LLAVE" = 1 ]; then
    for f in app/Services/Admin/InvitacionesAdmin.php app/Services/Admin/FacultadEmision.php app/Http/Controllers/Admin/InvitacionAdminController.php app/Http/Controllers/Admin/EmisoresAdminController.php resources/views/admin/invitacion.blade.php resources/views/coordinacion/altas.blade.php resources/views/admin/emisores.blade.php; do
        [ -f "$W/$f" ] || { echo "RECHAZADO: el TAR de origen no contiene el mecanismo de invitaciones ($f)." >&2; exit 3; }
    done
    [ ! -e "$W/app/Services/Admin/MandatoAdmin.php" ] || { echo "RECHAZADO: el TAR contiene el mecanismo de mandatos firmados (retirado en Plan D)." >&2; exit 3; }
    grep -q "invitacion-administrativa" "$W/routes/web.php" && grep -q "altas-administrativas" "$W/routes/web.php" || { echo "RECHAZADO: faltan las rutas de invitaciones en el TAR de origen." >&2; exit 3; }
    grep -rlq "Altas administrativas" "$W/public/build/assets" 2>/dev/null || { echo "RECHAZADO: los recursos Vite de Altas administrativas no están en el TAR de origen." >&2; exit 3; }
fi
REC_ARGS=(); for r in "${RECUPERACIONES[@]}"; do REC_ARGS+=("--recuperacion=$r"); done
if [ -n "$AUT" ]; then AUT_ARGS=(--autorizacion="$AUT"); else AUT_ARGS=(--sin-autorizacion); fi
# El mecanismo de recuperación debe viajar efectivamente en el TAR de origen (código + ruta + recursos Vite) ANTES de incorporar nada.
if [ "${#RECUPERACIONES[@]}" -gt 0 ]; then
    for f in app/Services/Admin/RecuperacionCuentaAdmin.php app/Services/Admin/AutorizacionRecuperacionCuenta.php app/Http/Controllers/Admin/RecuperacionCuentaAdminController.php resources/views/admin/recuperacion-cuenta.blade.php; do
        [ -f "$W/$f" ] || { echo "RECHAZADO: el TAR de origen no contiene el mecanismo de recuperación ($f)." >&2; exit 3; }
    done
    grep -q "activacion-admin/recuperar-cuenta" "$W/routes/web.php" || { echo "RECHAZADO: la ruta de recuperación no está en el TAR de origen." >&2; exit 3; }
    grep -rlq "recuperacion" "$W/public/build/assets" 2>/dev/null || { echo "RECHAZADO: los recursos Vite del flujo de recuperación no están en el TAR de origen." >&2; exit 3; }
fi
php "$RAIZ/scripts/operacion/paquete/incorporar_autorizacion.php" "${MODO[@]}" --llave="$LLAVE" "${AUT_ARGS[@]}" "${REC_ARGS[@]}" $( [ "$SOLO_LLAVE" = 1 ] && echo --solo-llave ) --destino="$W"
read -r NUM COM RAMA ESQ < <(php -r '$m=json_decode(file_get_contents($argv[1]),true); echo ($m["version"]??"")," ",($m["commit"]??"")," ",($m["rama"]??"-")," ",($m["referencia_esquema"]["sha256"]??"-"),"\n";' "$W/VERSION_CANDIDATO.json")
EXTRA=(); [ "$ESQ" != "-" ] && EXTRA+=("--esquema-sha256=$ESQ"); [ "$RAMA" != "-" ] && EXTRA+=("--rama=$RAMA")
php "$RAIZ/scripts/operacion/paquete/generar_version.php" "$W" --numero="$NUM" --commit="$COM" --origen=directorio "${EXTRA[@]}" "${AJUSTE_CATALOGO[@]}" --ajuste="Autorización/llave pública institucional incorporadas en config/anfeca_institucional.php (fuera de Git)" "${AJUSTE_REC[@]}"
bash "$RAIZ/scripts/operacion/paquete/normalizar_codigo.sh" "$W"
TEMP_SALIDA=$(mktemp -- "${SALIDA}.tmp.XXXXXX")
( cd "$W" && find . -mindepth 1 -printf '%P\0' | sort -z | tar --null --no-recursion --owner=0 --group=0 --numeric-owner -T - -cf - ) | gzip -9 -n > "$TEMP_SALIDA"
# Publicar solo después de completar el TAR y sin reemplazar una entrega existente.
ln -- "$TEMP_SALIDA" "$SALIDA"
sha256sum "$SALIDA"
