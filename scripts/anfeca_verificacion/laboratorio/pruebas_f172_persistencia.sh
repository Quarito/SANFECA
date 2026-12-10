#!/bin/bash
# ANFECA · Fase 17.2 · OBS-17.2-04 · Pruebas del procedimiento de persistencia privada (laboratorio; datos ficticios; NO toca ningún servidor institucional).
# Usa un almacén de PRUEBA dentro del directorio de la versión de laboratorio (ANFECA_ALMACEN_PRIVADO) y un destino temporal.
set -u; LAB=${LAB:-/tmp/claude-0/labc5}; REPO=$(cd "$(dirname "$0")/../../.." && pwd); S="$REPO/scripts/operacion/persistencia"
cd "$LAB" || exit 1; export APP_DIR="$LAB" APP_ENV=testing; total=0; fallas=0
ver() { total=$((total+1)); if [ "$2" = 1 ]; then printf 'OK    | %-8s | %s\n' "$1" "$3"; else fallas=$((fallas+1)); printf 'FALLA | %-8s | %s\n' "$1" "$3"; fi; }
T=$(mktemp -d); ALM="$LAB/storage/app/private/anfeca_prueba_persistencia_$$"; DEST="$T/volumen/privado"; mkdir -p "$T/volumen"
export ANFECA_ALMACEN_PRIVADO="$ALM"
for d in admin_tecnico admin_inicializacion auditoria_admin autorizacion_datos etapas acuses expedientes/9; do mkdir -p "$ALM/$d"; done
echo '{"v":1}' > "$ALM/autorizacion_datos/p1.json"; echo '{"firma":"x"}' > "$ALM/admin_tecnico/cuenta_1.json"; echo '{"r":1}' > "$ALM/admin_tecnico/revocaciones.json"; echo '{"c":1}' > "$ALM/admin_inicializacion/cierre.json"
echo '{"a":1}' > "$ALM/auditoria_admin/2026-12.jsonl"; echo '{"e":1}' > "$ALM/etapas/s1.json"; printf '%%PDF-lab' > "$ALM/acuses/a1.pdf"; printf '%%PDF-lab2' > "$ALM/expedientes/9/1.pdf"; chmod -R go-rwx "$ALM"
bash "$S/verificar_persistencia.sh" > "$T/v0.txt" 2>&1; rc=$?; ver P-01 $([ $rc -eq 1 ] && grep -q 'RESIDE dentro del directorio de la versión' "$T/v0.txt" && echo 1 || echo 0) "Antes: el almacén dentro de la versión se detecta como HALLAZGO (código 1)"
grep -q 'admin_tecnico *2 archivos' "$T/v0.txt" && grep -q 'autorizacion_datos *1 archivos' "$T/v0.txt" && grep -q 'acuses *1 archivos' "$T/v0.txt" && ver P-02 1 "El informe cuenta autorizaciones técnicas, JSON de datos, auditoría, marcas de inicialización y acuses sin mostrar contenido" || ver P-02 0 "El informe cuenta los componentes persistentes"
grep -q 'PDF-lab' "$T/v0.txt" && ver P-03 0 "El informe no filtra contenido" || ver P-03 1 "El informe no filtra contenido de los archivos"
bash "$S/trasladar_almacen.sh" simular --destino="$DEST" > "$T/s.txt" 2>&1; ver P-04 $([ ! -e "$DEST" ] && grep -q 'Archivos a copiar: 8' "$T/s.txt" && echo 1 || echo 0) "simular: no escribe nada y cuenta los archivos a copiar"
bash "$S/trasladar_almacen.sh" copiar --destino="$DEST" > "$T/c0.txt" 2>&1; ver P-05 $([ ! -e "$DEST" ] && grep -q '\[simulación\]' "$T/c0.txt" && echo 1 || echo 0) "copiar sin --aplicar: solo simulación (no se ejecuta automáticamente)"
MODO_ORIGEN=$(stat -c %a "$ALM"); bash "$S/trasladar_almacen.sh" copiar --destino="$DEST" --aplicar > "$T/c.txt" 2>&1; ver P-06 $(grep -q 'inventario SHA-256 idéntico' "$T/c.txt" && echo 1 || echo 0) "copiar --aplicar: inventario SHA-256 idéntico origen/destino"
ver P-07 $([ "$(stat -c %a "$DEST")" = "$MODO_ORIGEN" ] && [ "$(stat -c %U:%G "$DEST")" = "$(stat -c %U:%G "$ALM")" ] && [ "$(stat -c %a "$DEST/autorizacion_datos/p1.json")" = "$(stat -c %a "$ALM/autorizacion_datos/p1.json")" ] && echo 1 || echo 0) "Permisos y propietario conservados (el destino y sus archivos conservan modo, propietario y grupo del origen)"
echo corrupto >> "$DEST/etapas/s1.json"; bash "$S/trasladar_almacen.sh" activar --destino="$DEST" --aplicar > "$T/a0.txt" 2>&1; ver P-08 $([ ! -L "$ALM" ] && grep -q 'difieren' "$T/a0.txt" && echo 1 || echo 0) "activar rechaza si destino y origen difieren (no activa sobre una copia alterada)"
echo '{"e":1}' > "$DEST/etapas/s1.json"
bash "$S/trasladar_almacen.sh" activar --destino="$DEST" --aplicar > "$T/a.txt" 2>&1; PREV=$(ls -d "$ALM".previo-* 2>/dev/null | head -1)
ver P-09 $([ -L "$ALM" ] && [ -d "$PREV" ] && [ "$(readlink "$ALM")" = "$DEST" ] && echo 1 || echo 0) "activar: enlace al volumen persistente y directorio anterior CONSERVADO (nunca se borra)"
bash "$S/verificar_persistencia.sh" "$T/inv.txt" > "$T/v1.txt" 2>&1; rc=$?; ver P-10 $([ $rc -eq 0 ] && grep -q 'fuera del directorio de la versión' "$T/v1.txt" && grep -q 'es un enlace' "$T/v1.txt" && echo 1 || echo 0) "Después: persistente (fuera de la versión, enlace) y verificación en 0"
ver P-11 $([ "$(grep -c . "$T/inv.txt")" = 8 ] && echo 1 || echo 0) "Inventario SHA-256 de 8 archivos generado"
# Simula la ACTUALIZACIÓN DE CÓDIGO: se sustituye el árbol de la versión (se retira el enlace de la versión nueva y se vuelve a crear) y el volumen persiste
rm "$ALM"; ln -s "$DEST" "$ALM"; ver P-12 $([ "$(sha256sum "$DEST/autorizacion_datos/p1.json" | cut -c1-16)" = "$(sha256sum "$PREV/autorizacion_datos/p1.json" | cut -c1-16)" ] && [ -f "$DEST/admin_tecnico/cuenta_1.json" ] && [ -f "$DEST/admin_inicializacion/cierre.json" ] && echo 1 || echo 0) "Una actualización de código que recrea el enlace no elimina autorizaciones, marcas ni evidencias (viven en el volumen)"
bash "$S/trasladar_almacen.sh" revertir --destino="$DEST" --aplicar > "$T/r.txt" 2>&1; ver P-13 $([ ! -L "$ALM" ] && [ -f "$ALM/etapas/s1.json" ] && [ -d "$DEST" ] && echo 1 || echo 0) "revertir: restaura el directorio previo y conserva el volumen destino"
ver P-14 $([ "$(sha256sum "$ALM/admin_tecnico/cuenta_1.json" | cut -c1-16)" = "$(sha256sum "$DEST/admin_tecnico/cuenta_1.json" | cut -c1-16)" ] && echo 1 || echo 0) "Integridad tras la reversión: mismos archivos"
# destino dentro de la versión: rechazado
bash "$S/trasladar_almacen.sh" simular --destino="$LAB/storage/x" > "$T/d.txt" 2>&1; ver P-15 $([ $? -eq 2 ] && grep -q 'no puede estar dentro' "$T/d.txt" && echo 1 || echo 0) "Un destino dentro del directorio de la versión se rechaza"
rm -rf "$ALM" "$ALM".previo-* "$T"; unset ANFECA_ALMACEN_PRIVADO
echo "RESUMEN F172-PERSISTENCIA: $total verificaciones, $fallas fallas"; [ $fallas -eq 0 ]
