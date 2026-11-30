#!/bin/bash
# =====================================================================================================================
# ANFECA · APLICA la actualización consolidada de ANFECA sobre una instalación del commit 923ad5d (por omisión
# /var/www/ANFECA_8090). Se ejecuta desde el directorio extraído del parche.
#
#  Sin --ejecutar SIMULA: integridad del parche, verificación previa, inventario y huellas de origen y destino, sintaxis
#  PHP con el PHP del servidor, catálogo y privilegios (solo lectura). No escribe nada.
#  Con --ejecutar: respaldo verificable → archivos de ejecución → recursos Vite → manifest.json (al final, atómico) →
#  permisos (archivos 0644, directorios 0755, dueño del destino) → SELinux (restorecon de las rutas tocadas) →
#  cachés de vistas → recarga de PHP-FPM → verificación HTTP, recursos Vite y catálogo. Si algo falla, revierte solo.
#
#  NO toca .env, APP_KEY, vendor/, storage/, PostgreSQL (estructura, datos, catálogos, privilegios), documentos,
#  solicitudes ni histórico. No ejecuta migraciones, seeders, npm, Composer ni anfeca:catalogos. No usa chmod 777.
#  NO lleva app/Services/Anfeca/Convocatorias.php (la fecha simulada de 8090 se conserva y no se traslada) ni
#  app/Services/Anfeca/HistoricoCertificados.php (corrección local de HICE_TIPO): solo informa su estado.
#  Cada archivo debe coincidir con 923ad5d o con la versión del parche; cualquier otra diferencia detiene sin cambiar nada.
#
# Uso:  sudo bash aplicar_parche.sh                    (simulación)
#       sudo bash aplicar_parche.sh --ejecutar
# Variables: APP (/var/www/ANFECA_8090) USUARIO_WEB (apache) PHP_BIN (/usr/bin/php) FPM_SERVICIO (php-fpm-anfeca8090,
#            «ninguno» para omitir) PUERTO_WEB (8090) RESPALDOS (/var/backups/anfeca8090) EXIGIR_BD (0: catálogo y
#            privilegios se informan; 1: también detienen)
# =====================================================================================================================
set -euo pipefail
MODO="${1:-simular}"
APP="${APP:-/var/www/ANFECA_8090}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICIO="${FPM_SERVICIO:-php-fpm-anfeca8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"; URL="${URL:-http://127.0.0.1:$PUERTO_WEB}"
RESPALDOS="${RESPALDOS:-/var/backups/anfeca8090}"; EXIGIR_BD="${EXIGIR_BD:-0}"
D="$(cd "$(dirname "$0")" && pwd)"; FECHA=$(date +%Y%m%d_%H%M%S)
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
paso() { printf '\n==> %s\n' "$*"; }
huella() { sha256sum "$1" | cut -d' ' -f1; }
como_web() { (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" "$@"); }
CONVOCATORIAS=app/Services/Anfeca/Convocatorias.php
HISTORICO=app/Services/Anfeca/HistoricoCertificados.php

[ "$MODO" = simular ] || [ "$MODO" = --ejecutar ] || alto "Uso: sudo bash aplicar_parche.sh [--ejecutar]"
[ "$(id -u)" = 0 ] || alto "Ejecute con sudo (también la simulación: lee archivos de la aplicación como $USUARIO_WEB)."
[ "$APP" = /var/www/ANFECA_8090 ] || [ -n "${ANFECA_LABORATORIO:-}" ] || alto "Este parche se prepara para /var/www/ANFECA_8090 (otra ruta: APP=... ANFECA_LABORATORIO=1, bajo su responsabilidad)."
[ -f "$APP/artisan" ] && [ -f "$APP/.env" ] && [ -d "$APP/vendor" ] && [ -f "$APP/public/build/manifest.json" ] || alto "$APP no es una instalación ANFECA completa."
for programa in sha256sum tar curl python3 sudo; do command -v "$programa" > /dev/null || alto "Falta $programa."; done
[ -x "$PHP_BIN" ] || command -v "$PHP_BIN" > /dev/null || alto "No existe PHP_BIN=$PHP_BIN."

# El usuario web puede no tener acceso al directorio del parche: el verificador se usa desde una copia temporal legible.
VERIFICADOR=$(mktemp "${TMPDIR:-/tmp}/anfeca_verificar_catalogo_y_rol.XXXXXX.php"); trap 'rm -f "$VERIFICADOR"' EXIT

paso "1. Integridad del parche"
(cd "$D" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del parche no coinciden."
install -m 0644 "$D/scripts/verificar_catalogo_y_rol.php" "$VERIFICADOR"
sed 's/^/   /' "$D/manifiesto.txt"
echo "   PHP del servidor: $(sudo -u "$USUARIO_WEB" "$PHP_BIN" -r 'echo PHP_VERSION;')"

paso "2. Verificación previa: huellas de origen (923ad5d) y de destino (parche) frente a la instalación"
conflictos=0; aplicados=0
while IFS=$'\t' read -r ruta anterior nueva; do
    destino="$APP/$ruta"
    if [ ! -e "$destino" ]; then
        if [ "$anterior" = - ]; then echo "   nuevo        $ruta"; else echo "   FALTA        $ruta"; conflictos=1; fi
        continue
    fi
    actual=$(huella "$destino")
    if [ "$actual" = "$nueva" ]; then echo "   ya aplicado  $ruta"; aplicados=$((aplicados + 1))
    elif [ "$actual" = "$anterior" ]; then echo "   cambia       $ruta"
    else echo "   CONFLICTO    $ruta (actual $actual; se esperaba $anterior o $nueva)"; conflictos=1
    fi
done < "$D/archivos.tsv"
for ruta in "$CONVOCATORIAS" "$HISTORICO"; do
    if [ ! -f "$APP/$ruta" ]; then echo "   AVISO        $ruta no existe"; continue; fi
    if [ "$(huella "$APP/$ruta")" = "$(huella "$D/referencia/$ruta")" ]; then estado="igual al repositorio"
    else estado="MODIFICACIÓN LOCAL conservada (el parche no la toca ni la traslada)"; fi
    echo "   no se toca   $ruta: $estado"
done
grep -q "now(self::ZONA)->toDateString()" "$APP/$CONVOCATORIAS" 2> /dev/null ||
    echo "   ATENCIÓN     $CONVOCATORIAS no calcula la fecha con now(): probable fecha SIMULADA de pruebas. Retírela antes de cualquier uso real (ver referencia/)."
[ "$conflictos" = 0 ] || alto "Hay archivos distintos de 923ad5d y del parche. No se cambió nada; envíe esta salida."

echo "   recursos Vite:"
nuevos_build=0
while read -r sha ruta; do
    [ "$ruta" = manifest.json ] && continue
    if [ -e "$APP/public/build/$ruta" ]; then
        [ "$(huella "$APP/public/build/$ruta")" = "$sha" ] || { echo "   CONFLICTO    public/build/$ruta (mismo nombre, contenido distinto)"; conflictos=1; }
    else nuevos_build=$((nuevos_build + 1)); fi
done < "$D/build.sha256"
[ "$conflictos" = 0 ] || alto "Conflicto en public/build. No se cambió nada."
echo "     $nuevos_build archivos nuevos; los existentes se conservan; manifest.json se activa al final"

echo "   sintaxis PHP con el PHP del servidor:"
while IFS=$'\t' read -r ruta _ _; do
    case "$ruta" in *.blade.php) continue;; *.php) sudo -u "$USUARIO_WEB" "$PHP_BIN" -l "$D/archivos/$ruta" > /dev/null || alto "Error de sintaxis en $ruta.";; esac
done < "$D/archivos.tsv"
"$PHP_BIN" -l "$D/scripts/verificar_catalogo_y_rol.php" > /dev/null || alto "Error de sintaxis en el verificador."
echo "     correcta"

paso "3. Catálogo de personal (H-015) y privilegios del rol operativo (H-019), solo lectura"
if como_web "$VERIFICADOR" "$APP"; then bd_ok=1; else bd_ok=0; fi
if [ "$bd_ok" = 0 ]; then
    echo "   ATENCIÓN: corrija con los procedimientos controlados del parche (sql/h015_*.sql y sql/h019_privilegios_titulos.sql; ver LEEME.txt)."
    [ "$EXIGIR_BD" = 1 ] && alto "EXIGIR_BD=1 y la verificación de base no pasó. No se cambió nada."
fi
total=$(wc -l < "$D/archivos.tsv")
if [ "$aplicados" = "$total" ] && [ "$nuevos_build" = 0 ] && [ "$(huella "$APP/public/build/manifest.json")" = "$(sed -n 's/^sha256_vite_manifest=//p' "$D/manifiesto.txt")" ]; then
    echo; echo "El parche ya está aplicado."; exit 0
fi
[ "$MODO" = --ejecutar ] || { echo; echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; exit 0; }

paso "4. Respaldo verificable"
install -d -m 0700 "$RESPALDOS"
R=$(mktemp -d "$RESPALDOS/parche_h013_h019_${FECHA}.XXXXXXXX")
cut -f1 "$D/archivos.tsv" | while read -r ruta; do [ -e "$APP/$ruta" ] && echo "$ruta"; done > "$R/existentes.txt"
cut -f1 "$D/archivos.tsv" | while read -r ruta; do [ -e "$APP/$ruta" ] || echo "$ruta"; done > "$R/creados.txt"
(cd "$APP" && xargs -r -d '\n' sha256sum < "$R/existentes.txt") > "$R/huellas_anteriores.txt"
(cd "$APP" && stat -c '%a %U %G %n' $(cat "$R/existentes.txt") public/build/manifest.json) > "$R/permisos_anteriores.txt"
tar -C "$APP" -czf "$R/archivos_anteriores.tar.gz" --files-from "$R/existentes.txt"
tar -C "$APP" -dzf "$R/archivos_anteriores.tar.gz"
cp -a "$APP/public/build/manifest.json" "$R/manifest_anterior.json"
while read -r sha ruta; do [ "$ruta" = manifest.json ] || [ -e "$APP/public/build/$ruta" ] || echo "public/build/$ruta"; done < "$D/build.sha256" > "$R/build_creados.txt"
[ -f "$APP/bootstrap/cache/config.php" ] && echo si > "$R/config_en_cache.txt" || echo no > "$R/config_en_cache.txt"
cp "$D/manifiesto.txt" "$D/archivos.tsv" "$D/revertir_parche.sh" "$R/"
(cd "$R" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
(cd "$R" && sha256sum --strict --check --quiet SHA256SUMS) || alto "No se verificó el respaldo."
echo "$R" > "$RESPALDOS/ultimo_parche_h013_h019.txt"; echo "   $R"

revertir() {
    echo "Comprobación fallida: se restaura el respaldo."
    if RESPALDO="$R" APP="$APP" USUARIO_WEB="$USUARIO_WEB" PHP_BIN="$PHP_BIN" FPM_SERVICIO="$FPM_SERVICIO" PUERTO_WEB="$PUERTO_WEB" \
        bash "$R/revertir_parche.sh" --ejecutar; then
        alto "Parche revertido."
    fi
    alto "La reversión no completó todas sus verificaciones. Revise el respaldo $R."
}

paso "5. Archivos de ejecución (cada uno con nombre temporal y renombrado atómico)"
while IFS=$'\t' read -r ruta anterior nueva; do
    destino="$APP/$ruta"; install -d -m 0755 "$(dirname "$destino")"
    referencia="$destino"; [ -e "$referencia" ] || referencia="$(dirname "$destino")"
    cp --no-preserve=all "$D/archivos/$ruta" "$destino.parche_tmp" && chmod 0644 "$destino.parche_tmp" \
        && chown --reference="$referencia" "$destino.parche_tmp" && mv -f "$destino.parche_tmp" "$destino" || revertir
    [ "$(huella "$destino")" = "$nueva" ] || { echo "Huella distinta tras copiar: $ruta"; revertir; }
    echo "   $ruta"
done < "$D/archivos.tsv"

paso "6. Recursos Vite: primero los recursos, después manifest.json"
while read -r sha ruta; do
    [ "$ruta" = manifest.json ] && continue
    destino="$APP/public/build/$ruta"
    [ -e "$destino" ] && continue
    install -d -m 0755 "$(dirname "$destino")" && install -m 0644 "$D/build/$ruta" "$destino.parche_tmp" \
        && chown --reference="$APP/public/build" "$destino.parche_tmp" && mv -f "$destino.parche_tmp" "$destino" || revertir
    [ "$(huella "$destino")" = "$sha" ] || { echo "Huella distinta: public/build/$ruta"; revertir; }
done < "$D/build.sha256"
install -m 0644 "$D/build/manifest.json" "$APP/public/build/manifest.json.parche_tmp" \
    && chown --reference="$APP/public/build" "$APP/public/build/manifest.json.parche_tmp" \
    && mv -f "$APP/public/build/manifest.json.parche_tmp" "$APP/public/build/manifest.json" || revertir
[ "$(huella "$APP/public/build/manifest.json")" = "$(sed -n 's/^sha256_vite_manifest=//p' "$D/manifiesto.txt")" ] || revertir
# Permisos de lectura pública solo en public/build (archivos 0644, directorios 0755). No se amplían permisos privados.
find "$APP/public/build" -type d ! -perm 0755 -exec chmod 0755 {} + || revertir
find "$APP/public/build" -type f ! -perm 0644 -exec chmod 0644 {} + || revertir
if command -v restorecon > /dev/null; then
    restorecon -R "$APP/public/build" "$APP/public/css" "$APP/app" "$APP/resources" || revertir
    echo "   SELinux: contextos restaurados en public/build, public/css, app y resources"
fi
(cd "$APP" && sha256sum $(cut -f1 "$D/archivos.tsv") public/build/manifest.json) > "$R/huellas_destino.txt"

paso "7. Cachés de Laravel (vistas; configuración solo si ya estaba en caché) y PHP-FPM"
if [ "$(cat "$R/config_en_cache.txt")" = si ]; then como_web artisan config:cache -q || revertir; fi
como_web artisan view:clear -q || revertir
if [ "$FPM_SERVICIO" != ninguno ]; then systemctl reload "$FPM_SERVICIO" || revertir; sleep 1; fi

paso "8. Verificación (solo lectura)"
ok=1
c=$(curl -sS --max-time 15 -o "$R/login.html" -w '%{http_code}' "$URL/login") || revertir; echo "   /login → $c"; [ "$c" = 200 ] || ok=0
grep -q 'boton-registrarse' "$R/login.html" || ok=0; rm -f "$R/login.html"
c=$(curl -sS --max-time 15 -o "$R/registro.html" -w '%{http_code}' "$URL/registro/datos-personales") || revertir; echo "   /registro/datos-personales → $c"; [ "$c" = 200 ] || ok=0
for recurso in $(grep -o '/build/assets/[^"]*' "$R/registro.html" | sort -u); do
    linea=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code} %{content_type}' "$URL$recurso") || revertir
    echo "   $recurso → $linea"; [[ "$linea" = "200 "* ]] || ok=0
done; rm -f "$R/registro.html"
c=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' "$URL/registro/certificacion") || revertir; echo "   /registro/certificacion sin sesión → $c (302)"; [ "$c" = 302 ] || ok=0
c=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' "$URL/.env") || revertir; echo "   /.env → $c"; [ "$c" = 403 ] || [ "$c" = 404 ] || ok=0
python3 -B "$D/scripts/verificar_recursos.py" "$APP/public" "$URL" > "$R/recursos_vite.txt" 2>&1 && echo "   recursos Vite por HTTP: $(wc -l < "$R/recursos_vite.txt") verificados (HTTP 200, Content-Type y SHA-256)" \
    || { echo "   recursos Vite por HTTP: FALLA"; tail -3 "$R/recursos_vite.txt"; ok=0; }
sudo -u "$USUARIO_WEB" test -r "$APP/public/build/manifest.json" || { echo "   $USUARIO_WEB no puede leer manifest.json"; ok=0; }
if (cd "$APP" && como_web artisan anfeca:verificar-esquema --referencia=fisica > /dev/null 2>&1); then echo "   esquema físico: sin diferencias"; else echo "   esquema físico: con diferencias"; ok=0; fi
[ "$ok" = 1 ] || revertir
(cd "$APP" && sha256sum --strict --check --quiet "$R/huellas_destino.txt") || revertir
if como_web "$VERIFICADOR" "$APP" > "$R/catalogo_y_rol.txt" 2>&1; then echo "   catálogo y privilegios: verificados"
else echo "   ATENCIÓN catálogo y privilegios:"; sed 's/^/     /' "$R/catalogo_y_rol.txt"; echo "     Aplique los procedimientos SQL del parche (LEEME.txt). El código ya quedó instalado."; fi
como_web -r '
    require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $s = app(App\Services\Anfeca\Convocatorias::class);
    echo "   fecha institucional del servidor (America/Mexico_City): ".$s->hoy().PHP_EOL;
    foreach ($s->todas() as $c) { echo "   convocatoria {$c->id} «{$c->nombre}»: {$c->situacion} · registro {$c->inicio} a {$c->fin}".PHP_EOL; }' || true
echo; echo "Actualización ANFECA aplicada. Respaldo: $R"
echo "Reversión: sudo RESPALDO=$R bash $R/revertir_parche.sh --ejecutar"
