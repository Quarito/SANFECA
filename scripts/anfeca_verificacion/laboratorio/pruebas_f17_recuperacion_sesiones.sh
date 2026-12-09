#!/bin/bash
# F17-05 · Recorrido HTTP REAL (curl, cookies y CSRF) de la recuperación: invalidación de sesiones abiertas y ciclo completo. Laboratorio, datos ficticios.
BASE="${BASE:-http://127.0.0.1:8099}"; cd "$(dirname "$0")/../../.." || exit 1
ok() { printf "%-5s | %-9s | %s\n" "$1" "$2" "$3"; }
php scripts/anfeca_verificacion/laboratorio/prep_f17_recuperacion_sesiones.php crear >/dev/null
entrar() { J=$1; tok=$(curl -s -c $J -b $J "$BASE/login" | grep -o 'name="_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -c $J -b $J --data-urlencode "_token=$tok" --data-urlencode "email=f17rs.sol@lab.invalid" --data-urlencode "password=$2" "$BASE/login"; }
A=$(mktemp); B=$(mktemp); C=$(mktemp)
ra=$(entrar $A 'ClaveVieja#2026ab'); rb=$(entrar $B 'ClaveVieja#2026ab')
pa=$(curl -s -o /dev/null -w "%{http_code}" -b $A "$BASE/mis-datos"); pb=$(curl -s -o /dev/null -w "%{http_code}" -b $B "$BASE/mis-datos")
[ "$pa" = "200" ] && [ "$pb" = "200" ] && ok OK F17RS-01 "Dos sesiones abiertas de la misma cuenta acceden a «Mis datos» ($pa/$pb)" || ok FALLA F17RS-01 "sesiones abiertas: $pa/$pb ($ra | $rb)"
T=$(php scripts/anfeca_verificacion/laboratorio/prep_f17_recuperacion_sesiones.php token)
tok=$(curl -s -c $C -b $C "$BASE/restablecer" | grep -o 'data-csrf="[^"]*"' | head -1 | sed 's/.*data-csrf="//;s/"//')
cod=$(curl -s -o /tmp/f17rs.html -w "%{http_code} %{redirect_url}" -c $C -b $C --data-urlencode "_token=$tok" --data-urlencode "token=$T" --data-urlencode "email=f17rs.sol@lab.invalid" --data-urlencode "password=NuevaClave#2026ab" --data-urlencode "password_confirmation=NuevaClave#2026ab" "$BASE/restablecer")
case "$cod" in 302*login*) ok OK F17RS-02 "Restablecimiento con el enlace (HTTP real, CSRF): redirige al acceso ($cod)";; *) ok FALLA F17RS-02 "restablecer: $cod";; esac
pa2=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b $A "$BASE/mis-datos"); pb2=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b $B "$BASE/mis-datos")
case "$pa2$pb2" in *login*login*) ok OK F17RS-03 "Las DOS sesiones anteriores quedan invalidadas tras restablecer ($pa2 | $pb2)";; *) ok FALLA F17RS-03 "sesiones tras restablecer: $pa2 | $pb2";; esac
rn=$(entrar $C 'NuevaClave#2026ab'); case "$rn" in 302*registro*|302*mis-datos*|302*panel*|302*certificacion*) ok OK F17RS-04 "Inicio de sesión con la contraseña nueva ($rn)";; *) ok FALLA F17RS-04 "login nuevo: $rn";; esac
ro=$(entrar $(mktemp) 'ClaveVieja#2026ab'); case "$ro" in 302*/login*) ok OK F17RS-05 "La contraseña anterior ya no ingresa ($ro)";; *) ok FALLA F17RS-05 "login viejo: $ro";; esac
D=$(mktemp)
tok2=$(curl -s -c $D -b $D "$BASE/restablecer" | grep -o 'data-csrf="[^"]*"' | head -1 | sed 's/.*data-csrf="//;s/"//')
cod2=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -c $D -b $D --data-urlencode "_token=$tok2" --data-urlencode "token=$T" --data-urlencode "email=f17rs.sol@lab.invalid" --data-urlencode "password=OtraMas#2026abcd" --data-urlencode "password_confirmation=OtraMas#2026abcd" "$BASE/restablecer")
case "$cod2" in 302*recuperar*) ok OK F17RS-06 "El enlace ya usado no sirve de nuevo ($cod2)";; *) ok FALLA F17RS-06 "reuso: $cod2";; esac
php scripts/anfeca_verificacion/laboratorio/prep_f17_recuperacion_sesiones.php limpiar >/dev/null
