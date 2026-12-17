#!/bin/bash
# ANFECA 1.1.1 · RC4 · control POSTERIOR a reiniciar PHP-FPM (hallazgo de la instalación del RC3 en 8097): el servicio puede reportarse «activo» antes de que su socket Unix exista.
# Espera la disponibilidad EFECTIVA del socket y reintenta HTTP de forma acotada antes de concluir que la instalación falló. SOLO LECTURA: no reinicia ni modifica servicios.
# uso: verificar_despliegue_http.sh <socket_php_fpm> <url_login> [reintentos=20] [espera_segundos=3]
set -euo pipefail
sock="${1:?ruta del socket de PHP-FPM}"; url="${2:?URL de inicio de sesión}"; n="${3:-20}"; t="${4:-3}"
for i in $(seq 1 "$n"); do [ -S "$sock" ] && break; echo "socket $sock aún no disponible (intento $i/$n)"; sleep "$t"; done
[ -S "$sock" ] || { echo "FALLA: el socket de PHP-FPM no apareció tras $n intentos"; exit 1; }
echo "socket disponible: $sock"
for i in $(seq 1 "$n"); do
  c=$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$url" || true)
  if [ "$c" = 200 ]; then echo "HTTP 200 en $url (intento $i/$n)"; exit 0; fi
  echo "HTTP $c (intento $i/$n)"; sleep "$t"
done
echo "FALLA: la aplicación no respondió 200 tras $n intentos"; exit 1
