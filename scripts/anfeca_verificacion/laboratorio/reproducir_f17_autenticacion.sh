#!/bin/bash
# ANFECA · F17-01 · Recorre por HTTP real (curl, cookies, CSRF) el acceso de cuentas de laboratorio y reporta qué ve el usuario.
# Requiere el servidor de laboratorio en $BASE (php artisan serve) con las cuentas de prep_f17_autenticacion.php.
BASE="${BASE:-http://127.0.0.1:8099}"; PASS='Secreta#2026'
for k in "${@:-normal_2y}"; do
  J=$(mktemp); correo="f17su.$k@lab.invalid"
  tok=$(curl -s -c $J -b $J "$BASE/login" | grep -o 'name="_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
  r=$(curl -s -o /tmp/f17_r1.html -w "%{http_code} %{redirect_url}" -c $J -b $J --data-urlencode "_token=$tok" --data-urlencode "email=$correo" --data-urlencode "password=$PASS" "$BASE/login")
  cod=${r%% *}; loc=${r#* }; fin="-"; msg=""
  if [ "$cod" = "302" ] && [ -n "$loc" ]; then
    r2=$(curl -s -L -o /tmp/f17_r2.html -w "%{http_code} %{url_effective}" -c $J -b $J "$loc"); fin="$r2"; cuerpo=/tmp/f17_r2.html
  else cuerpo=/tmp/f17_r1.html; fi
  msg=$(grep -o 'class="error"[^>]*>[^<]*' $cuerpo | head -1 | sed 's/class="error"[^>]*>//'); [ -z "$msg" ] && msg=$(grep -o '<title>[^<]*' $cuerpo | head -1 | sed 's/<title>//')
  printf "%-18s POST=%s -> %s | final=%s | mensaje visible=[%s]\n" "$k" "$cod" "${loc:--}" "$fin" "${msg:-NINGUNO}"
  rm -f $J
done
