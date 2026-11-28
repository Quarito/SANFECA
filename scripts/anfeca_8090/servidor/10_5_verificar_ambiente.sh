#!/bin/bash
# Comprobación posterior al despliegue local de 8090, sin cambiar configuración ni datos.
set -euo pipefail
APP=/var/www/ANFECA_8090
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
cd "$APP"
sudo -u apache "$PHP_BIN" artisan anfeca:verificar-esquema --referencia=fisica      # 37 tablas exactas de 8088
sudo -u apache "$PHP_BIN" artisan anfeca:verificar-esquema --referencia=oficial | grep -E 'Documentadas|Modelo físico' || true   # informativo
sudo -u apache "$PHP_BIN" -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$esperados = [
    "app.env" => "production",
    "session.lifetime" => 120,
    "session.cookie" => "anfeca_8090_session",
    "session.driver" => "file",
    "session.encrypt" => true,
    "anfeca_sesion.activo" => true,
    "anfeca_sesion.aviso_segundos" => 15,
    "anfeca_sesion.margen_segundos" => 5,
    "database.default" => "pgsql",
    "database.connections.pgsql.host" => "127.0.0.1",
    "database.connections.pgsql.database" => "certificacion_anfeca_8090",
    "database.connections.pgsql.username" => "anfeca_8090",
    "cache.default" => "file",
    "cache.prefix" => "anfeca_8090",
    "mail.default" => "log",
];
foreach ($esperados as $clave => $valor) {
    if (config($clave) !== $valor) {
        fwrite(STDERR, "Configuración efectiva inesperada en ".$clave.PHP_EOL);
        exit(1);
    }
}
if ((int) config("database.connections.pgsql.port") !== 5488) {
    fwrite(STDERR, "Puerto efectivo distinto de 5488.".PHP_EOL);
    exit(1);
}
$permisos = Illuminate\Support\Facades\DB::selectOne("
    SELECT current_user = :usuario AND current_database() = :base AND inet_server_port() = 5488
    AND NOT has_schema_privilege(current_user, :esquema, :crear)
    AND NOT has_database_privilege(current_user, current_database(), :ddl)
    AND has_table_privilege(current_user, :catalogo, :lectura)
    AND NOT has_table_privilege(current_user, :catalogo_protegido, :escritura) AS valido",
    ["usuario"=>"anfeca_8090","base"=>"certificacion_anfeca_8090","esquema"=>"public","crear"=>"CREATE",
     "ddl"=>"CREATE,TEMP","catalogo"=>"public.estudio_profesional","lectura"=>"SELECT",
     "catalogo_protegido"=>"public.estudio_profesional","escritura"=>"INSERT,UPDATE,DELETE,TRUNCATE,TRIGGER"]);
if (!$permisos->valido || !is_writable(storage_path("framework/sessions")) || !is_writable(storage_path("app/private"))) {
    fwrite(STDERR, "Permisos efectivos o almacenamiento de 8090 incorrectos.".PHP_EOL);
    exit(1);
}
echo "Configuración efectiva, almacenamiento y permisos del rol correctos.".PHP_EOL;
'
escucha="$(ss -H -ltn '( sport = :8090 )')"
[[ "$(awk '{print $4}' <<< "$escucha")" = '127.0.0.1:8090' ]]
cabeceras=$(curl -fsS -D - -o /dev/null http://127.0.0.1:8090/login)
grep -Eiq '^set-cookie:[[:space:]]+anfeca_8090_session=' <<< "$cabeceras"
codigo=$(curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1:8090/.env)
[[ "$codigo" = 403 || "$codigo" = 404 ]]
echo '8090 local: login disponible, cookie independiente y .env protegido.'
