#!/bin/bash
# =====================================================================================================================
# ANFECA 8090 · 10.9 · COMPARACIÓN DEL FRONTEND REAL DE 8086 CON LA RAMA DE 8090 (SOLO LECTURA).
#  1) Huella Git de cada archivo de interfaz (Blade, Vue, JS, CSS, imágenes, rutas) en el código REAL desplegado de 8086
#     (/var/www/ANFECA_ENSAYO y, si existe, el release activo de /var/www/ANFECA_8086) frente al commit de 8090.
#  2) Capturas de las pantallas PÚBLICAS (sin iniciar sesión: no se crean datos) de 8086 y 8090 a 1366, 768 y 390 px.
# No modifica archivos, configuración, bases ni servicios. No lee .env ni expedientes.
# Uso: bash 10_9_comparar_frontend_8086.sh     (opcional: REPO=… COMMIT=… ORIGENES="dir1 dir2" URL_8086=… URL_8090=…)
# =====================================================================================================================
set -uo pipefail
REPO="${REPO:-/home/servidorweb/anfeca_8088_codigo}"
COMMIT="${COMMIT:-origin/integracion/anfeca-definitivo-8090}"
URL_8086="${URL_8086:-http://127.0.0.1:8086}"
URL_8090="${URL_8090:-http://127.0.0.1:8090}"
SALIDA="${SALIDA:-$HOME/fase10_9_frontend_$(date +%Y%m%d_%H%M)}"
mkdir -p "$SALIDA/capturas"
paso() { printf '\n==> %s\n' "$*"; }

if [ -z "${ORIGENES:-}" ]; then
    ORIGENES="/var/www/ANFECA_ENSAYO"
    ACTIVO=$(readlink -f /var/www/ANFECA_8086/current 2>/dev/null || ls -dt /var/www/ANFECA_8086/releases/* 2>/dev/null | head -1)
    [ -n "$ACTIVO" ] && ORIGENES="$ORIGENES $ACTIVO"
fi
[ "${SIN_FETCH:-}" = si ] || git -C "$REPO" fetch -q origin 2>/dev/null
C=$(git -C "$REPO" rev-parse --short "$COMMIT") || { echo "DETENIDO: no se encontró $COMMIT en $REPO"; exit 1; }
echo "Commit de 8090: $C · orígenes 8086: $ORIGENES" | tee "$SALIDA/resumen.txt"

paso "1. Huellas de los archivos de interfaz"
RUTAS='^(resources/(views|js|css)/|public/(css|js|images)/|routes/web\.php$)'
git -C "$REPO" ls-tree -r "$C" | awk '{print $3" "$4}' | grep -E " ${RUTAS:1}" | grep -vE '\.(antes_|bak|respaldo)' > "$SALIDA/rama.txt"
for O in $ORIGENES; do
    [ -d "$O" ] || { echo "No existe $O"; continue; }
    N=$(basename "$O"); : > "$SALIDA/comparacion_$N.txt"
    (cd "$O" && find resources/views resources/js resources/css public/css public/js public/images routes/web.php -type f 2>/dev/null \
        | grep -vE '\.(antes_|bak|respaldo)' | sort) > "$SALIDA/archivos_$N.txt"
    while read -r h f; do
        if [ -f "$O/$f" ] && [ ! -r "$O/$f" ]; then echo "SIN_ACCESO $f (repita con sudo -E)"
        elif [ -f "$O/$f" ]; then
            [ "$(git hash-object --no-filters "$O/$f")" = "$h" ] && echo "IGUAL      $f" || echo "DISTINTO   $f"
        else echo "SOLO_8090  $f"; fi
    done < "$SALIDA/rama.txt" >> "$SALIDA/comparacion_$N.txt"
    comm -13 <(awk '{print $2}' "$SALIDA/rama.txt" | sort) "$SALIDA/archivos_$N.txt" | sed 's/^/SOLO_8086  /' >> "$SALIDA/comparacion_$N.txt"
    echo "$N: $(grep -c '^IGUAL' "$SALIDA/comparacion_$N.txt") iguales · $(grep -c '^DISTINTO' "$SALIDA/comparacion_$N.txt") distintos ·" \
         "$(grep -c '^SOLO_8090' "$SALIDA/comparacion_$N.txt") solo en 8090 · $(grep -c '^SOLO_8086' "$SALIDA/comparacion_$N.txt") solo en 8086" | tee -a "$SALIDA/resumen.txt"
    grep -E '^(DISTINTO|SOLO_8086)' "$SALIDA/comparacion_$N.txt" | head -60
    # Diferencias textuales de los archivos distintos (sin secretos: solo interfaz)
    grep '^DISTINTO' "$SALIDA/comparacion_$N.txt" | awk '{print $2}' | while read -r f; do
        git -C "$REPO" show "$C:$f" 2>/dev/null | diff -u --label "8086/$f" --label "8090/$f" "$O/$f" - ; done > "$SALIDA/diferencias_$N.diff"
done

paso "2. Capturas de pantallas públicas (GET sin sesión; no se envían formularios)"
NODE_PATH="${NODE_PATH:-$HOME/anfeca_herramientas/node_modules}" node -e "require('playwright')" 2>/dev/null || {
    echo "Sin Playwright en NODE_PATH: se omiten las capturas (ver OPERACION_8088_FASE9.md §B)."; exit 0; }
NODE_PATH="${NODE_PATH:-$HOME/anfeca_herramientas/node_modules}" SALIDA="$SALIDA" U1="$URL_8086" U2="$URL_8090" node - <<'JS'
const { chromium } = require('playwright');
const rutas = ['/login', '/registro/datos-personales', '/recuperar', '/recuperacion-enviada', '/sesion-finalizada'];
(async () => {
    const b = await chromium.launch();
    for (const [n, u] of [['8086', process.env.U1], ['8090', process.env.U2]]) {
        for (const [w, h] of [[1366, 768], [768, 1024], [390, 844]]) {
            const p = await b.newPage({ viewport: { width: w, height: h } });
            for (const r of rutas) {
                const resp = await p.goto(u + r, { waitUntil: 'networkidle' }).catch(() => null);
                const desborde = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth).catch(() => null);
                await p.screenshot({ path: `${process.env.SALIDA}/capturas/${n}${r.replace(/\//g, '_')}_${w}.png`, fullPage: true }).catch(() => {});
                console.log(`${n} ${w}px ${r} HTTP ${resp ? resp.status() : 'sin respuesta'} desborde ${desborde}px`);
            }
            await p.close();
        }
    }
    await b.close();
})();
JS
tar -czf "$SALIDA.tgz" -C "$(dirname "$SALIDA")" "$(basename "$SALIDA")" && echo "Enviar: $SALIDA.tgz"
