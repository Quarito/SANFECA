#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · 10.11 · ACTUALIZAR EL CÓDIGO DE 8090 A UN COMMIT DE LA RAMA (o volver al anterior).
# Solo cambia /var/www/ANFECA_8090 (código, vendor, build y cachés de Laravel) y recarga su PHP-FPM exclusivo.
# No toca la base (sin migraciones, seeders ni cargas), el .env, los expedientes ni otros ambientes.
# Antes de cambiar guarda el commit, vendor/ y public/build/ actuales; si una comprobación falla, vuelve solo.
# Uso:  sudo -E bash 10_11_actualizar_8090.sh               (simulación; muestra el commit nuevo y los archivos que cambian)
#       sudo -E bash 10_11_actualizar_8090.sh --ejecutar    (COMMIT=<sha> opcional; por omisión, la punta de la rama)
#       sudo -E bash 10_11_actualizar_8090.sh --volver      (regresa al commit guardado en la última actualización)
#       Sin GitHub: PAQUETE_8090=<paquete nuevo verificado> sudo -E bash 10_11_actualizar_8090.sh --ejecutar
# =====================================================================================================================
set -uo pipefail
MODO="${1:-simular}"
APP="${APP:-/var/www/ANFECA_8090}"; RAMA="${RAMA:-integracion/anfeca-definitivo-8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; FPM_SERVICIO="php-fpm-anfeca8090"
ESTADO=/var/backups/anfeca8090/actualizaciones; FECHA=$(date +%Y%m%d_%H%M%S)
PAQUETE_8090="${PAQUETE_8090:-}"   # sin GitHub: directorio de un paquete nuevo verificado (crear_paquete_8090.sh)
paso() { printf '\n==> %s\n' "$*"; }
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
[ -d "$APP/.git" ] || alto "$APP no es el ambiente 8090 instalado por 10.3."
[ "$MODO" = simular ] || [ "$(id -u)" = 0 ] || alto "Ejecute con sudo -E."
git config --global --add safe.directory "$APP" 2>/dev/null
ACTUAL=$(git -C "$APP" rev-parse HEAD); NUEVO=""

construir() {   # $1 commit
    git -C "$APP" checkout -q --detach "$1" &&
    if [ -n "$PAQUETE_8090" ] && [ "$1" = "$NUEVO" ]; then
        rm -rf "$APP/vendor" "$APP/public/build" && tar -xzf "$PAQUETE_8090/dependencias.tar.gz" -C "$APP" vendor public/build
    elif [ -f "$ESTADO/por_commit/$1.tgz" ]; then   # volver a un commit ya instalado: sus dependencias guardadas
        rm -rf "$APP/vendor" "$APP/public/build" && tar -xzf "$ESTADO/por_commit/$1.tgz" -C "$APP"
    else
        (cd "$APP" && "$PHP_BIN" "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction -q) &&
        (cd "$APP" && npm ci --silent && npm run build --silent && rm -rf node_modules)
    fi &&
    chown -R root:"$USUARIO_WEB" "$APP" && chmod -R g+rwX "$APP/storage" "$APP/bootstrap/cache" && restorecon -R "$APP" &&
    (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan optimize:clear -q && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q \
        && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan view:cache -q) &&
    systemctl reload "$FPM_SERVICIO"
}
comprobar() {
    local ok=0
    for r in /login /recuperar /registro/datos-personales; do
        c=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB$r"); echo "    $r → $c"; [ "$c" = 200 ] || ok=1
    done
    c=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/.env"); echo "    /.env → $c"; [ "$c" = 403 ] || [ "$c" = 404 ] || ok=1
    (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan anfeca:verificar-esquema --referencia=fisica > /dev/null); echo "    esquema físico → código $?"
    return $ok
}

if [ "$MODO" = --volver ]; then
    ANTERIOR=$(cat "$ESTADO/ultimo_anterior.txt" 2>/dev/null) || alto "No hay una actualización registrada."
    paso "Volver de $(git -C "$APP" log -1 --format='%h %s' HEAD) a $(git -C "$APP" log -1 --format='%h %s' "$ANTERIOR")"
    construir "$ANTERIOR" || alto "No se pudo reconstruir $ANTERIOR."
    comprobar && echo "8090 de vuelta en $(git -C "$APP" rev-parse --short HEAD)."; exit $?
fi

if [ -n "$PAQUETE_8090" ]; then
    (cd "$PAQUETE_8090" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del paquete no coinciden."
    [ "$(sed -n 's/^rama=//p' "$PAQUETE_8090/manifiesto.txt")" = "$RAMA" ] || alto "El paquete no es de la rama $RAMA."
    git -C "$APP" fetch -q "$PAQUETE_8090/repositorio.bundle" "$RAMA" || alto "No se pudo leer el bundle."
    COMMIT="${COMMIT:-$(sed -n 's/^commit=//p' "$PAQUETE_8090/manifiesto.txt")}"
else
    git -C "$APP" fetch -q origin "$RAMA" || alto "No se pudo leer la rama $RAMA."
fi
NUEVO=$(git -C "$APP" rev-parse "${COMMIT:-FETCH_HEAD}") || alto "Commit no encontrado."
git -C "$APP" merge-base --is-ancestor "$NUEVO" FETCH_HEAD || alto "$NUEVO no pertenece a la rama $RAMA."
paso "Actual $(git -C "$APP" log -1 --format='%h %s' "$ACTUAL") → nuevo $(git -C "$APP" log -1 --format='%h %s' "$NUEVO")"
git -C "$APP" diff --stat "$ACTUAL" "$NUEVO" | tail -15
git -C "$APP" diff --name-only "$ACTUAL" "$NUEVO" | grep -E '^database/(migrations|seeders)/' && echo "AVISO: cambian migraciones o seeders; NO se ejecutan."
[ "$MODO" = --ejecutar ] || { echo; echo "SIMULACIÓN: repita con --ejecutar."; exit 0; }

paso "Respaldo del estado actual"
install -d -m 700 "$ESTADO/$FECHA"
echo "$ACTUAL" > "$ESTADO/$FECHA/commit_anterior.txt"; echo "$ACTUAL" > "$ESTADO/ultimo_anterior.txt"
tar -czf "$ESTADO/$FECHA/build_vendor.tgz" -C "$APP" public/build vendor && echo "Guardado en $ESTADO/$FECHA"
install -d -m 700 "$ESTADO/por_commit" && cp "$ESTADO/$FECHA/build_vendor.tgz" "$ESTADO/por_commit/$ACTUAL.tgz"
paso "Construcción del commit nuevo"
if construir "$NUEVO" && comprobar; then
    echo "$NUEVO" > "$ESTADO/$FECHA/commit_nuevo.txt"; echo "8090 actualizado a $(git -C "$APP" rev-parse --short HEAD)."
else
    echo "Comprobación fallida: se vuelve a $ACTUAL."
    git -C "$APP" checkout -q --detach "$ACTUAL" && rm -rf "$APP/public/build" "$APP/vendor" && tar -xzf "$ESTADO/$FECHA/build_vendor.tgz" -C "$APP" \
        && (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan optimize:clear -q && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q) \
        && systemctl reload "$FPM_SERVICIO" && comprobar
    alto "Actualización revertida; 8090 sigue en $(git -C "$APP" rev-parse --short HEAD)."
fi
