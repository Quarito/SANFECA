#!/bin/bash
# ANFECA · Diagnóstico institucional de SOLO LECTURA (ambiente auditado 8097 u otro). No modifica archivos, base de datos, servicios ni puerto.
# Uso: APP_DIR=/var/www/ANFECA_8097 bash scripts/operacion/diagnostico_institucional.sh > diagnostico_$(date +%Y%m%d_%H%M).txt 2>&1
# No imprime contraseñas ni claves: del .env solo se muestran variables NO secretas.
set -u; DIR_SCRIPT="$(cd "$(dirname "$0")" && pwd)"; . "$DIR_SCRIPT/_comun.sh"
sec() { printf '\n######## %s\n' "$1"; }
sec "1. Versión instalada"
date -Is; hostname; ( cd "$APP_DIR" && pwd -P )
[ -f VERSION_CANDIDATO.json ] && cat VERSION_CANDIDATO.json || echo "(sin VERSION_CANDIDATO.json: instalación anterior a 1.0.8-rc1)"
for f in composer.json composer.lock package.json artisan app/Services/Anfeca/Tramites.php app/Services/Anfeca/GeneradorAcuse.php app/Services/Anfeca/PublicacionAcuse.php app/Services/Anfeca/PdfNativo.php config/anfeca_8088.php routes/web.php; do [ -f "$f" ] && sha256sum "$f" || echo "AUSENTE $f"; done
php artisan --version 2>&1 | head -1
grep -hE '^(APP_ENV|APP_DEBUG|APP_URL|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|ANFECA_[A-Z_]+|FILESYSTEM_DISK|SESSION_DRIVER|CACHE_STORE|QUEUE_CONNECTION|MAIL_MAILER)=' .env 2>/dev/null | sed -E 's/(PASSWORD|KEY|SECRET|TOKEN)=.*/\1=***/'
sec "2. PHP CLI y PHP-FPM"
php -v | head -2; php -r 'echo "PHP_VERSION=", PHP_VERSION, " SAPI=", PHP_SAPI, "\n"; foreach (["pdo_pgsql","mbstring","openssl","json","fileinfo","dom","xml","ctype","tokenizer","gd","zip","intl"] as $e) echo str_pad($e,12), extension_loaded($e) ? "ok" : "FALTA", "\n"; echo "fsync: ", function_exists("fsync") ? "ok" : "FALTA", "\n";'
php --ini | head -3; for b in php-fpm php-fpm8.3 php-fpm8.5 /opt/remi/php83/root/usr/sbin/php-fpm; do command -v $b >/dev/null 2>&1 && { echo "FPM binario: $b"; $b -v 2>&1 | head -1; }; done
systemctl list-units --type=service --no-pager 2>/dev/null | grep -i "php-fpm" ; systemctl status php-fpm-anfeca-8097 --no-pager 2>&1 | head -6
ps -eo user,pid,comm,args 2>/dev/null | grep -E "php-fpm" | grep -v grep | head -6
composer check-platform-reqs --lock 2>&1 | tail -30
sec "3. PostgreSQL y base de datos"
psql --version 2>&1 | head -1; php scripts/operacion/sonda_pg.php 2>&1
php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach (["solicitud","estado_solicitud","c_estado_solicitud","evaluacion","dictamen","certificado","refrendo_certificado","historico_certificado","documento","estado_documento"] as $t) echo str_pad($t,26), Illuminate\Support\Facades\DB::table($t)->count(), "\n";' 2>&1
sec "4. Huellas de archivos relacionados con OBS-01..OBS-04 (comparar con huellas del candidato)"
for f in resources/js/app.js resources/js/components/SeguimientoRegistros.vue resources/js/components/coordinacion/EvaluacionesTabla.vue resources/js/components/BandejaSolicitudes.vue public/css/coordinacion.css public/css/vistas/coordinacion_evaluaciones.css resources/views/coordinacion/evaluaciones.blade.php resources/views/coordinacion/layout.blade.php app/Http/Controllers/Coordinacion/EvaluacionesController.php; do [ -f "$f" ] && sha256sum "$f" || echo "AUSENTE $f"; done
sec "5. Manifiesto Vite, app.js y recursos"
[ -f public/build/manifest.json ] && sha256sum public/build/manifest.json && bash "$DIR_SCRIPT/verificar_recursos_vite.sh" "${BASE_URL:-}" || echo "sin public/build/manifest.json"
ls -l public/build/assets 2>/dev/null | head -40
sec "6. Catálogos (solo lectura)"
php artisan anfeca:auditar-catalogos 2>&1 | head -80
sec "7. Rutas persistentes"
php artisan anfeca:etapas ubicaciones 2>&1 | tail -1
U=$(ubicaciones); for k in almacen_privado documentos acuses; do d=$(echo "$U" | json_campo $k); [ -n "$d" ] && [ -d "$d" ] && { echo "[$k] $d"; ls -ld "$d"; for s in etapas procedencia auditoria-certificados transferencias-pendientes incidencias confirmaciones bloqueos acuses expedientes; do [ -d "$d/$s" ] && echo "   $s: $(find "$d/$s" -type f | wc -l) archivos"; done; }; done
php artisan anfeca:etapas diagnosticar 2>&1 | head -40
sec "8. Permisos y SELinux"
command -v getenforce >/dev/null && getenforce; command -v sestatus >/dev/null && sestatus | head -4
for d in storage storage/app/private public/build bootstrap/cache; do [ -e "$d" ] && { stat -c '%A %U:%G %n' "$d"; ls -ldZ "$d" 2>/dev/null; }; done
for k in almacen_privado documentos acuses; do d=$(echo "$U" | json_campo $k); [ -n "$d" ] && [ -d "$d" ] && { ls -ldZ "$d" 2>/dev/null || ls -ld "$d"; find "$d" -maxdepth 2 \( -perm -o+r -o -perm -o+w \) -printf 'ABIERTO A OTROS: %m %p\n' 2>/dev/null | head -10; }; done
id; df -h . 2>/dev/null | tail -1
sec "9. Fin del diagnóstico (solo lectura)"
