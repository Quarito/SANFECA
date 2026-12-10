#!/bin/bash
# ANFECA · Fase 17.1 final · Simula el DESPLIEGUE HABITUAL de un TAR en el LABORATORIO (no es el 8097 ni producción): extrae el commit versionado (git archive) en un directorio nuevo,
# añade la llave PÚBLICA institucional (en el árbol de código: config/institucional/) y la autorización FIRMADA ficticia que la institución incluiría al empaquetar, y deja el .env EXISTENTE sin modificar (se comprueba su huella). Después NO se ejecuta
# ningún comando Artisan, ningún SQL ni se edita el .env: la activación del Admin debe funcionar solo con lo que trae el paquete. Uso: preparar_despliegue_simulado.sh <destino> <app_lab_con_vendor_y_build>
set -eu
DEST=${1:?destino}; LAB=${2:?app de laboratorio (vendor, public/build y .env)}; REPO=$(cd "$(dirname "$0")/../../.." && pwd)
CORREO=${CORREO_AUTORIZADO:-responsable.tecnico@lab.invalid}; PUERTO=${PUERTO_APP:-8099}
rm -rf "$DEST"; mkdir -p "$DEST"; if [ -n "${TAR_REAL:-}" ]; then tar -xzpf "$TAR_REAL" -C "$DEST"; else git -C "$REPO" archive HEAD | tar -x --no-same-owner --no-same-permissions -C "$DEST"; fi   # TAR_REAL = TAR 1.1.0 construido (prueba sobre el artefacto real)
ln -s "$LAB/vendor" "$DEST/vendor"; mkdir -p "$DEST/public/build" && cp -r "$LAB/public/build/." "$DEST/public/build/"
cp "$LAB/.env" "$DEST/.env"; sha256sum "$DEST/.env" > "$DEST/../env.sha256.antes"
mkdir -p "$DEST"/storage/{app,framework/{cache,sessions,views},logs} "$DEST/bootstrap/cache"
K=$(mktemp -d)   # las llaves y la autorización las produce la institución FUERA del servidor
php "$REPO/scripts/operacion/autorizacion_admin/emitir_autorizacion.php" claves --privada="$K/privada.pem" --publica="$K/llave_publica_admin.pem" >/dev/null
# Fase 18 · INC-01: el despliegue habitual NO conserva directorios adicionales de la raíz (autorizacion_admin/, config/institucional/): la llave PÚBLICA y la autorización firmada se
# incorporan DENTRO de config/anfeca_institucional.php (script reproducible, fuera de Git). No se crea ninguno de esos directorios.
mkdir -p "$K/aut" && printf '%s\n' "$CORREO" | php "$REPO/scripts/operacion/autorizacion_admin/emitir_autorizacion.php" firmar --privada="$K/privada.pem" --salida="$K/aut" \
  --id=lab-despliegue-simulado-0001 --ambiente=pruebas-lab --puertos="$PUERTO" --facultades=tecnico,usuarios >/dev/null 2>&1
php "$REPO/scripts/operacion/paquete/incorporar_autorizacion.php" --llave="$K/llave_publica_admin.pem" --autorizacion="$K/aut/autorizacion.json" --destino="$DEST" >/dev/null
rm -rf "$DEST/autorizacion_admin/autorizacion.json" "$DEST/config/institucional"
cp "$K/aut/autorizacion.json" "$K/" ; echo "$K" > "$DEST/../llaves_dir.txt"
echo "despliegue simulado en $DEST (autorización firmada INCORPORADA en config/anfeca_institucional.php, sin directorios adicionales; .env intacto: $(cut -c1-12 "$DEST/../env.sha256.antes"))"
