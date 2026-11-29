#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · APLICA el parche incremental OBS-025 a OBS-028 sobre /var/www/ANFECA_8090 (desde el directorio del parche).
#
#  - Sin --ejecutar SIMULA: comprueba huellas y muestra qué cambiaría. No escribe nada.
#  - Solo copia archivos de ejecución y agrega el compilado de Vite (conserva los compilados anteriores).
#  - NO toca .env, APP_KEY, vendor/, PostgreSQL (estructura, catálogos, histórico, SEPOMEX, solicitudes, usuarios ni
#    documentos), permisos de roles, otros ambientes ni la red. No ejecuta migraciones, seeders ni anfeca:catalogos.
#  - Cada archivo debe coincidir con su predecesor (entrega 3480c68: OBS-001 a OBS-024 ya aplicados en 8090) o con la
#    versión del parche. Cualquier otra diferencia detiene sin cambiar nada.
#  - OBS-027: al final informa la situación de cada convocatoria (vigente, futura, vencida…) según PostgreSQL y la
#    fecha del servidor. Si ninguna está vigente, el parche queda aplicado pero NO se podrán iniciar trámites nuevos
#    hasta que la convocatoria institucional esté en periodo de registro (comportamiento solicitado).
#  - Respaldo previo en /var/backups/anfeca8090/parche_obs_025_028_<fecha> con SHA-256; si una comprobación falla,
#    se revierte solo.
# Uso: sudo bash aplicar_parche.sh [--ejecutar]
# =====================================================================================================================
set -euo pipefail
MODO="${1:-simular}"
APP="${APP:-/var/www/ANFECA_8090}"; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
FPM_SERVICIO="${FPM_SERVICIO:-php-fpm-anfeca8090}"; PUERTO_WEB="${PUERTO_WEB:-8090}"
RESPALDOS="${RESPALDOS:-/var/backups/anfeca8090}"
D="$(cd "$(dirname "$0")" && pwd)"; FECHA=$(date +%Y%m%d_%H%M%S)
alto() { printf '\nDETENIDO: %s\n' "$*" >&2; exit 1; }
paso() { printf '\n==> %s\n' "$*"; }
huella() { sha256sum "$1" | cut -d' ' -f1; }
HISTORICO=app/Services/Anfeca/HistoricoCertificados.php
[ "$MODO" = simular ] || [ "$MODO" = --ejecutar ] || alto "Uso: sudo bash aplicar_parche.sh [--ejecutar]"
[ "$MODO" = simular ] || [ "$(id -u)" = 0 ] || alto "Ejecute con sudo."
[ "$APP" = /var/www/ANFECA_8090 ] || [ -n "${ANFECA_LABORATORIO:-}" ] || alto "Este parche solo se aplica a /var/www/ANFECA_8090."
[ -f "$APP/artisan" ] && [ -f "$APP/.env" ] || alto "$APP no es la instalación de 8090."

# Corrección local OBS-017 de HistoricoCertificados.php hecha en el servidor (no está en Git): se reconoce por contenido.
correccion_local_historico() {
    local compacto; compacto=$(tr -d ' \t\r\n' < "$APP/$HISTORICO")
    [ "$(grep -oF "whereIn('hice_tipo',\$certificacion==='ANFECA'?['Certificación','Refrendo']:[])" <<< "$compacto" | wc -l)" -ge 3 ] \
        && grep -qF "'certificacion'=>'ANFECA'" <<< "$compacto" && ! grep -qF "where('hice_tipo',\$certificacion)" <<< "$compacto"
}

paso "1. Integridad del parche"
(cd "$D" && sha256sum --strict --check --quiet SHA256SUMS) || alto "Las huellas del parche no coinciden."
sed 's/^/   /' "$D/manifiesto.txt"

paso "2. Huellas de los archivos actuales de 8090"
if [ -f "$D/base.tsv" ]; then
    while IFS=$'\t' read -r ruta esperada; do
        [ -f "$APP/$ruta" ] && [ "$(huella "$APP/$ruta")" = "$esperada" ] ||
            alto "Falta confirmar OBS-032 en $ruta."
    done < "$D/base.tsv"
fi
conflictos=0; aplicados=0; LOCAL=""
while IFS=$'\t' read -r ruta anterior nueva; do
    destino="$APP/$ruta"
    if [ ! -e "$destino" ]; then
        if [ "$anterior" = - ]; then echo "   nuevo        $ruta"; else echo "   FALTA        $ruta"; conflictos=1; fi
        continue
    fi
    actual=$(huella "$destino")
    if [ "$actual" = "$nueva" ]; then echo "   ya aplicado  $ruta"; aplicados=$((aplicados + 1))
    elif [ "$actual" = "$anterior" ]; then echo "   cambia       $ruta"
    elif [ "$ruta" = "$HISTORICO" ] && correccion_local_historico; then echo "   cambia       $ruta (corrección local OBS-017 reconocida; se respalda)"; LOCAL=$actual
    else echo "   CONFLICTO    $ruta (huella $actual)"; conflictos=1
    fi
done < "$D/archivos.tsv"
[ "$conflictos" = 0 ] || alto "Hay archivos distintos de la base del parche. No se cambió nada; envíe esta salida."
total=$(wc -l < "$D/archivos.tsv")
[ "$aplicados" = "$total" ] && { echo "El parche ya está aplicado."; exit 0; }
[ -d "$APP/public/build" ] || alto "No existe $APP/public/build."
echo "   compilado Vite: $(find "$D/build/assets" -type f | wc -l) archivos nuevos o conservados; manifest.json se sustituye"
[ "$MODO" = --ejecutar ] || { echo; echo "SIMULACIÓN: no se cambió nada. Repita con --ejecutar."; exit 0; }

paso "3. Respaldo verificable"
install -d -m 700 "$RESPALDOS"
R=$(mktemp -d "$RESPALDOS/parche_obs_025_033_${FECHA}.XXXXXXXX")
cut -f1 "$D/archivos.tsv" | while read -r ruta; do [ -e "$APP/$ruta" ] && echo "$ruta"; done > "$R/existentes.txt"
cut -f1 "$D/archivos.tsv" | while read -r ruta; do [ -e "$APP/$ruta" ] || echo "$ruta"; done > "$R/creados.txt"
(cd "$APP" && xargs -r -d '\n' sha256sum < "$R/existentes.txt") > "$R/huellas_anteriores.txt"
tar -C "$APP" -czf "$R/archivos_anteriores.tar.gz" --files-from "$R/existentes.txt"
tar -C "$APP" -dzf "$R/archivos_anteriores.tar.gz"
cp -a "$APP/public/build/manifest.json" "$R/manifest_anterior.json"
(cd "$D/build" && find assets -type f) | while read -r a; do [ -e "$APP/public/build/$a" ] || echo "public/build/$a"; done > "$R/build_creados.txt"
[ -f "$APP/bootstrap/cache/config.php" ] && echo si > "$R/config_en_cache.txt" || echo no > "$R/config_en_cache.txt"
[ -n "$LOCAL" ] && echo "$LOCAL" > "$R/historico_correccion_local.sha256"
cp "$D/manifiesto.txt" "$D/archivos.tsv" "$D/revertir_parche.sh" "$R/"
(cd "$R" && find . -type f ! -name SHA256SUMS -printf '%P\n' | LC_ALL=C sort | xargs -d '\n' sha256sum > SHA256SUMS)
(cd "$R" && sha256sum --strict --check --quiet SHA256SUMS) || alto "No se verificó el respaldo."
echo "$R" > "$RESPALDOS/ultimo_parche_obs_025_033.txt"; echo "   $R"

revertir() {
    echo "Comprobación fallida: se intenta restaurar el respaldo."
    if RESPALDO="$R" APP="$APP" bash "$R/revertir_parche.sh" --ejecutar; then
        alto "Parche revertido."
    fi
    alto "La reversión no completó todas las verificaciones. Revise el respaldo $R."
}

paso "4. Archivos de ejecución y compilado Vite"
while IFS=$'\t' read -r ruta anterior nueva; do
    destino="$APP/$ruta"; install -d "$(dirname "$destino")"
    referencia="$destino"; [ -e "$referencia" ] || referencia="$(dirname "$destino")"
    cp --no-preserve=all "$D/archivos/$ruta" "$destino.parche_tmp" && chmod 0644 "$destino.parche_tmp" \
        && chown --reference="$referencia" "$destino.parche_tmp" && mv -f "$destino.parche_tmp" "$destino" || revertir
    [ "$(huella "$destino")" = "$nueva" ] || { echo "Huella distinta tras copiar: $ruta"; revertir; }
done < "$D/archivos.tsv"
(cd "$D/build" && find assets -type f) | while read -r a; do
    [ -e "$APP/public/build/$a" ] || { install -d "$(dirname "$APP/public/build/$a")" && cp --no-preserve=all "$D/build/$a" "$APP/public/build/$a"; }
done || revertir
cp --no-preserve=all "$D/build/manifest.json" "$APP/public/build/manifest.json.parche_tmp" && mv -f "$APP/public/build/manifest.json.parche_tmp" "$APP/public/build/manifest.json" || revertir
chown -R --reference="$APP/public" "$APP/public/build" || revertir
[ "$(huella "$APP/public/build/manifest.json")" = "$(sed -n 's/^sha256_vite_manifest=//p' "$D/manifiesto.txt")" ] || revertir
command -v restorecon > /dev/null && { restorecon -R "$APP/app" "$APP/config" "$APP/resources" "$APP/public" 2> /dev/null || true; }

paso "5. Cachés de Laravel (configuración y vistas) y PHP-FPM exclusivo de 8090"
if [ "$(cat "$R/config_en_cache.txt")" = si ]; then
    (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan config:cache -q) || revertir
fi
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan view:clear -q) || revertir
systemctl reload "$FPM_SERVICIO" || revertir
sleep 1

paso "6. Comprobaciones (solo lectura)"
ok=1
c=$(curl -sS --max-time 15 -o "$R/login.html" -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/login") || revertir; echo "   /login → $c"; [ "$c" = 200 ] || ok=0
grep -q 'boton-registrarse' "$R/login.html" && echo "   botón Registrarse presente (OBS-021)" || ok=0; rm -f "$R/login.html"
c=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/registro/certificacion") || revertir; echo "   /registro/certificacion sin sesión → $c (302)"; [ "$c" = 302 ] || ok=0
c=$(curl -sS --max-time 15 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PUERTO_WEB/.env") || revertir; echo "   /.env → $c"; [ "$c" = 403 ] || [ "$c" = 404 ] || ok=0
if (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" artisan anfeca:verificar-esquema --referencia=fisica > /dev/null); then r=0; else r=$?; fi
echo "   esquema físico (37 tablas) → código $r"; [ "$r" = 0 ] || ok=0
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" -r '
    require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    use App\Services\Anfeca\Catalogo; $f = 0;
    echo "   incisos del artículo 13/14 reconocidos en ARTICULO_SUBINDICE: ".(implode(", ", Catalogo::incisosDisponibles()) ?: "NINGUNO").PHP_EOL;
    foreach (array_keys(config("anfeca_8088.documentos")) as $c) { if ($c === "link" || str_contains($c, "origen") || str_contains($c, "ultimo")) continue;
        try { echo "   documento [".Catalogo::documento($c)."] ".config("anfeca_8088.documentos.$c").PHP_EOL; } catch (Throwable $e) { echo "   SIN documento: ".config("anfeca_8088.documentos.$c").PHP_EOL; $f = 1; } }
    try { echo "   estado inicial [".Catalogo::estadoDocumento("CARGADO")."] Entregado".PHP_EOL; } catch (Throwable $e) { echo "   SIN estado Entregado".PHP_EOL; $f = 1; }
    $h = Illuminate\Support\Facades\DB::table("historico_certificado")->selectRaw("hice_tipo, count(*) n")->groupBy("hice_tipo")->pluck("n", "hice_tipo");
    foreach ($h as $t => $n) echo "   histórico hice_tipo «{$t}»: {$n}".PHP_EOL;
    exit($f);') || ok=0
[ "$ok" = 1 ] || revertir
(cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" -r '
    require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $s = app(App\Services\Anfeca\Convocatorias::class);
    echo "   fecha institucional del servidor: ".$s->hoy().PHP_EOL;
    foreach ($s->todas() as $c) { echo "   convocatoria {$c->id} «{$c->nombre}»: {$c->situacion} · registro {$c->inicio} a {$c->fin} · certificación ".($c->certificacion ?? "sin determinar")
        .($c->discrepancia_siglas ? " (AVISO: tipo_convocatoria.tico_siglas = {$c->siglas})" : "").PHP_EOL; }
    $e = $s->estadoPantalla();
    echo $e["puede_iniciar"] ? "   OBS-027: se pueden iniciar trámites nuevos (".implode(", ", $e["certificaciones"]).")".PHP_EOL
        : "   AVISO OBS-027: NO hay convocatoria vigente; no se podrán iniciar trámites nuevos. ".$e["mensaje"].PHP_EOL;') || true
echo; echo "Parche consolidado aplicado. Respaldo y reversión: $R"
echo "Reversión: sudo RESPALDO=$R bash $R/revertir_parche.sh --ejecutar"
