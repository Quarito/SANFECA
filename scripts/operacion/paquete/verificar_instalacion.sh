#!/bin/bash
# Verificación de solo lectura sobre el release ya instalado, desde el servidor.
set -euo pipefail
app=$(realpath "${1:?Raíz instalada}")
url=${2:?URL institucional habilitada}
usuario=${3:-apache}
php=${4:-php}
url=${url%/}
cd "$app"
runuser -u "$usuario" -- "$php" artisan --version
tmp=$(mktemp)
trap 'rm -f "$tmp"' EXIT
runuser -u "$usuario" -- "$php" -r '
$m = json_decode(file_get_contents("public/build/manifest.json"), true, 512, JSON_THROW_ON_ERROR);
$r = ["public/build/manifest.json"];
foreach ($m as $v) {
    foreach ([$v["file"], ...($v["css"] ?? []), ...($v["assets"] ?? [])] as $f) $r[] = "public/build/".$f;
}
foreach (array_unique($r) as $f) {
    if (!is_readable($f) || !is_file($f) || (fileperms($f) & 0777) !== 0644) exit(2);
    if ($f !== $r[0]) echo $f, PHP_EOL;
}
foreach (["artisan", "bootstrap/app.php", "config/anfeca_institucional.php", "routes/web.php"] as $f) {
    if (!is_readable($f) || (fileperms($f) & 0777) !== 0640) exit(3);
}
' > "$tmp"
test -s "$tmp"
for d in app bootstrap config routes; do test "$(stat -c %a "$d")" = 750; done
for d in public public/build public/build/assets; do test "$(stat -c %a "$d")" = 755; done
while IFS= read -r archivo; do
    ruta=${archivo#public/}
    tipo=$(curl -fsS --max-time 20 -o /dev/null -w '%{http_code} %{content_type}' "$url/$ruta")
    case "$archivo:$tipo" in
        *.css:200\ text/css*|*.js:200\ application/javascript*|*.js:200\ text/javascript*|*.mjs:200\ application/javascript*|*.mjs:200\ text/javascript*|*.woff2:200\ font/woff2*|*.woff:200\ font/woff*) ;;
        *) printf 'Respuesta inesperada: %s %s\n' "$ruta" "$tipo" >&2; exit 1 ;;
    esac
    printf '%s %s\n' "$tipo" "$ruta"
done < "$tmp"
test "$(curl -fsS --max-time 20 -o /dev/null -w '%{http_code}' "$url/login")" = 200
