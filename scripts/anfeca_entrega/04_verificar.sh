#!/bin/bash
# =====================================================================================================================
# ANFECA · VERIFICACIÓN POSTERIOR (SOLO LECTURA). Servidor nuevo: sudo CONF=<archivo> bash scripts/04_verificar.sh
#                                                8090:           sudo bash scripts/04_verificar.sh 8090
# Servicios, HTTP, conexión PostgreSQL con el rol de Laravel, estructura (37 tablas), catálogos, histórico, permisos de
# almacenamiento, compilados Vite, generación de PDF (acuse) y rutas del solicitante. Código 0 = todo correcto.
# =====================================================================================================================
set -uo pipefail
D="$(cd "$(dirname "$0")" && pwd)"
source "$D/comun.inc.sh"
FALLAS=0
if [ "${1:-}" = 8090 ]; then
    APP=/var/www/ANFECA_8090; FPM_SERVICIO=php-fpm-anfeca8090; USUARIO_WEB="${USUARIO_WEB:-apache}"; PHP_BIN="${PHP_BIN:-/usr/bin/php}"
    URL="http://127.0.0.1:8090"
else
    cargar_conf; URL="$APP_URL"
fi
URL="${URL_VERIFICACION:-$URL}"
A() { (cd "$APP" && sudo -u "$USUARIO_WEB" "$PHP_BIN" "$@"); }

paso "1. Servicios"
if [ "${ENSAYO_SIN_SERVICIOS:-}" = 1 ]; then aviso "ensayo sin systemd/Apache: se omite el estado de servicios"
else
    systemctl is-active --quiet "$FPM_SERVICIO" && ok "$FPM_SERVICIO activo" || falla "$FPM_SERVICIO inactivo"
    systemctl is-active --quiet httpd && ok "httpd activo" || falla "httpd inactivo"
fi

paso "2. HTTP ($URL)"
for ruta in /login /registro/datos-personales /recuperar; do
    c=$(curl -s -o /dev/null -w '%{http_code}' "$URL$ruta"); [ "$c" = 200 ] && ok "$ruta 200" || falla "$ruta → $c"
done
c=$(curl -s -o /dev/null -w '%{http_code}' "$URL/registro/certificacion"); [ "$c" = 302 ] && ok "/registro/certificacion sin sesión → 302" || falla "/registro/certificacion → $c"
for ruta in /.env /storage/logs/laravel.log /vendor/autoload.php /composer.json; do
    c=$(curl -s -o /dev/null -w '%{http_code}' "$URL$ruta"); [[ "$c" = 403 || "$c" = 404 ]] && ok "$ruta protegido ($c)" || falla "$ruta → $c"
done
pagina=$(curl -s "$URL/login"); grep -q 'boton-registrarse' <<< "$pagina" && ok "login con botón Registrarse (OBS-021)" || falla "login sin botón Registrarse"

python3 -B "$D/verificar_recursos.py" "$APP/public" "$URL" || falla "recursos Vite por HTTP (rutas, MIME y SHA-256)"

paso "3. Configuración, PostgreSQL con el rol de Laravel, estructura, catálogos e histórico"
A -r '
require "vendor/autoload.php"; $a = require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use App\Services\Anfeca\Catalogo; $f = 0;
function e($ok, $t) { echo ($ok ? "   ok  " : "   FALLA ") . $t . PHP_EOL; if (!$ok) { $GLOBALS["f"] = 1; } }
e(config("app.env") === "production" && !config("app.debug"), "APP_ENV=production y APP_DEBUG=false");
e(strlen((string) config("app.key")) > 20, "APP_KEY propia");
e(true, "sesión " . config("session.lifetime") . " min, cookie " . config("session.cookie") . ", correo " . config("mail.default"));
$r = DB::selectOne("select current_user u, current_database() b, (select count(*) from pg_tables where schemaname=\x27public\x27) t");
e($r->t == 37, "conexión como {$r->u} a {$r->b}: {$r->t} tablas");
$columnas = ["espr_id_nivel_profesional", "espr_nombre", "espr_estado", "espr_id_area_certificacion"];
foreach ($columnas as $columna) {
    $permiso = DB::selectOne("select has_column_privilege(current_user, ?, ?, ?) as permitido", ["public.estudio_profesional", $columna, "INSERT"]);
    e($permiso->permitido, "alta manual de títulos: INSERT en $columna");
}
$permisos = DB::selectOne("select has_sequence_privilege(current_user, ?, ?) as secuencia,
    has_table_privilege(current_user, ?, ?) as tabla,
    has_any_column_privilege(current_user, ?, ?) as edicion", [
        "public.estudio_profesional_espr_id_estudio_profesional_seq", "USAGE",
        "public.estudio_profesional", "INSERT,DELETE,TRUNCATE",
        "public.estudio_profesional", "UPDATE",
    ]);
e($permisos->secuencia, "alta manual de títulos: USAGE en la secuencia");
e(!$permisos->tabla && !$permisos->edicion, "catálogo de títulos protegido de escritura general");
$n = fn ($t) => DB::table($t)->count();
foreach (["area_certificacion","tipo_personal_academico","convocatoria","articulo_subindice","documento","estado_documento","institucion","estudio_profesional","entidad_federativa","alcaldia_municipio","colonia"] as $t) { $c = $n($t); e($c > 0, "$t: $c"); }
echo "   info  personas: " . $n("persona") . " · usuarios: " . $n("usuario") . " · solicitudes: " . $n("solicitud") . " (en una instalación nueva de producción deben ser 0)" . PHP_EOL;
$h = $n("historico_certificado"); print("   " . ($h > 0 ? "ok  " : "AVISO ") . "historico_certificado: $h" . ($h ? "" : " (cargue el histórico con 06_historico.sh)") . PHP_EOL);
e(Catalogo::incisosDisponibles() !== [], "incisos del artículo 13/14: " . implode(", ", Catalogo::incisosDisponibles()));
foreach (["constancia_antiguedad_archivo","comprobante_pago_archivo","solicitud_articulo_14_archivo","constancia_articulo_14_archivo","probatorio_articulo_14_archivo"] as $c) {
    try { Catalogo::documento($c); e(true, "documento: " . config("anfeca_8088.documentos.$c")); } catch (Throwable $x) { e(false, "documento sin catálogo: " . config("anfeca_8088.documentos.$c")); } }
try { Catalogo::estadoDocumento("CARGADO"); e(true, "estado documental inicial «Entregado»"); } catch (Throwable $x) { e(false, "sin estado «Entregado»"); }
$pdf = Barryvdh\DomPDF\Facade\Pdf::loadHTML("<p>ANFECA</p>")->output();
e(str_starts_with($pdf, "%PDF"), "generación de PDF (motor del acuse)");
e(is_file(public_path("build/manifest.json")), "compilados Vite (public/build/manifest.json)");
e(is_file(resource_path("documentos/ANFECA_Formato_Refrendo_Articulo_14.docx")), "formato oficial del artículo 14 (Word)");
e(is_writable(storage_path("app/private")) && is_writable(storage_path("framework/sessions")) && is_writable(storage_path("logs")), "almacenamiento escribible por el usuario web");
exit($f);' || FALLAS=$((FALLAS + 1))
if A artisan anfeca:verificar-esquema --referencia=fisica > /dev/null 2>&1; then ok "anfeca:verificar-esquema física → 0"; else falla "anfeca:verificar-esquema física"; fi
[ "$(stat -c '%a' "$APP/.env")" = 640 ] && ok ".env modo 640" || falla ".env no está en modo 640"

echo; echo "Fallas: $FALLAS"
[ "$FALLAS" = 0 ]
