#!/bin/bash
set -euo pipefail
umask 077
export PYTHONDONTWRITEBYTECODE=1
unset PYTHONOPTIMIZE
b=$(cd "$(dirname "$0")" && pwd)
tarqa=$(realpath -e "${1:?TAR QA}")
vendor=$(realpath -e "${2:?Directorio vendor de referencia}")
: "${ANFECA_QA_PG_DSN:?Definir DSN de QA sin secretos}"
[[ $ANFECA_QA_PG_DSN == pgsql:* && $ANFECA_QA_PG_DSN != *password* ]]
test -r "$vendor/autoload.php"
php -r 'exit(in_array(PHP_VERSION,["8.5.12","8.3.37"],true) && extension_loaded("pdo_pgsql") ? 0:2);'
test "$(sha256sum "$tarqa" | cut -d' ' -f1)" = 9eb71f0956c6552b590a2d8c5325ad679e239b557366359cf817d87189bc7dbc
test "$(date +%s)" -lt 1798260457
base=/root/CERTIFICACION_ANFECA
mkdir -p "$base/EVIDENCIAS" "$base/DESARROLLO"
work=$(mktemp -d "$base/DESARROLLO/BANCO_D_XXXXXX")
trap 'rm -rf -- "$work"' EXIT
ev=$(mktemp -d "$base/EVIDENCIAS/PLAN_D_XXXXXX")
echo "$ev"
exec > >(tee "$ev/ejecucion.txt") 2>&1
php -v
sha256sum "$tarqa"
python3 "$b/verificar.py" "$tarqa" "$ev/TODOS.sha256"
app="$work/instalacion"
mkdir "$app" "$work/datos"
tar -xzf "$tarqa" --no-same-owner -C "$app"
(cd "$app" && sha256sum -c --quiet "$ev/TODOS.sha256")
test -z "$(find "$vendor" -type l -print -quit)"
cp -a "$vendor" "$app/vendor"
cd "$app"
php -r '
$lock=json_decode(file_get_contents("composer.lock"),true)["packages"];
$inst=array_column(json_decode(file_get_contents("vendor/composer/installed.json"),true)["packages"],null,"name");
foreach($lock as $row){
 $pkg=$inst[$row["name"]]??[];
 if(($pkg["version"]??null)!==$row["version"] || ($pkg["source"]["reference"]??null)!==($row["source"]["reference"]??null)){fwrite(STDERR,"Revisar vendor ".$row["name"].PHP_EOL);exit(2);}
}
echo "PASS Dependencias de ejecución del lock".PHP_EOL;'
php "$b/bridge.php" "$app" "$work/datos" escenarios
python3 "$b/browser.py" "$work" "$ev"
echo 'PASS Banco integrado QA'
