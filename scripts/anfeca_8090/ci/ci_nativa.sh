#!/bin/bash
# =====================================================================================================================
# ANFECA · CI NATIVA (sin Docker ni Podman): PHP y PostgreSQL 18 instalados directamente en la máquina de pruebas.
# Se ejecuta igual en GitHub Actions (.github/workflows/anfeca-8090-nativo.yml) y en un laboratorio local.
# Crea una base y un rol DESECHABLES (prefijo ci_anfeca_), restaura la estructura real de 8088 y comprueba:
#   1. sintaxis de PHP, Bash, Python y JavaScript de las pruebas
#   2. ausencia de brokers, tablas de Laravel y dependencias prohibidas en el código de la aplicación
#   3. restauración de esquema.sql + catalogos.sql
#   4. verificador con las DOS referencias: física = 0; oficial = 2 con 17 diferencias documentadas y 0 no documentadas
#   5. programas académicos desde estudio_profesional (datos sintéticos) sin modificar el catálogo
# Variables: PGHOST PGPORT PGUSER PGPASSWORD (administrador del PostgreSQL DESECHABLE de pruebas), PHP (php), PSQL (psql)
# Nunca usar contra una base institucional: el script se niega si la base no empieza por ci_anfeca_.
# =====================================================================================================================
set -uo pipefail
RAIZ="$(cd "$(dirname "$0")/../../.." && pwd)"
PHP="${PHP:-php}"; PSQL="${PSQL:-psql}"
BD="ci_anfeca_$(date +%s)"; ROL="ci_anfeca_app"; CLAVE_ROL="ci_$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')"
fallas=0; total=0
paso() { printf '\n==> %s\n' "$*"; }
verifica() { total=$((total+1)); if eval "$2"; then echo "APROBADA $1"; else echo "FALLIDA  $1"; fallas=$((fallas+1)); fi; }
[[ "$BD" == ci_anfeca_* ]] || { echo "DETENIDO"; exit 1; }

paso "1. Sintaxis"
verifica "PHP sin errores de sintaxis (app, config, routes, bootstrap, scripts)" \
    '! find "$RAIZ/app" "$RAIZ/config" "$RAIZ/routes" "$RAIZ/bootstrap/app.php" "$RAIZ/scripts" -name "*.php" -print0 | xargs -0 -n1 "$PHP" -l 2>&1 | grep -v "^No syntax errors" | grep .'
verifica "Bash sin errores de sintaxis (scripts/anfeca_8088, scripts/anfeca_8090)" \
    '! find "$RAIZ/scripts/anfeca_8088" "$RAIZ/scripts/anfeca_8090" -name "*.sh" -exec bash -n {} \; 2>&1 | grep .'
verifica "Python de las pruebas compila" 'python3 -m py_compile "$RAIZ"/scripts/anfeca_8088/pruebas/*.py'
verifica "JavaScript de las pruebas de navegador compila" 'for f in "$RAIZ"/scripts/anfeca_8088/pruebas/*.cjs; do node --check "$f" || exit 1; done'

paso "2. Dependencias prohibidas en la aplicación"
verifica "Sin Password Broker ni tabla password_reset_tokens" \
    '! grep -rnE "Password::(broker|sendResetLink|reset)|PasswordBroker|password_reset_tokens|CanResetPassword" "$RAIZ/app" "$RAIZ/config" "$RAIZ/routes"'
verifica "Sin JSON ANUIES como fuente operativa" '! grep -rnE "anuies.*\.json|catalogo.*\.json" "$RAIZ/app" "$RAIZ/config"'
verifica "Sin migraciones automáticas en composer.json" '! grep -nE "artisan migrate" "$RAIZ/composer.json"'

paso "3. Base desechable $BD con la estructura real de 8088"
"$PSQL" -X -q -d postgres -v ON_ERROR_STOP=1 <<SQL || { echo "DETENIDO: no se creó la base desechable."; exit 1; }
DO \$\$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '$ROL') THEN CREATE ROLE $ROL LOGIN; END IF; END \$\$;
ALTER ROLE $ROL PASSWORD '$CLAVE_ROL';
CREATE DATABASE $BD OWNER $ROL;
SQL
"$PSQL" -X -q -d "$BD" -c "revoke create on schema public from public; alter schema public owner to $ROL"
limpiar() { "$PSQL" -X -q -d postgres -c "drop database if exists $BD" >/dev/null 2>&1; }
trap limpiar EXIT
for f in esquema catalogos; do
    verifica "Restauración de $f.sql sin errores" \
        'PGUSER=$ROL PGPASSWORD=$CLAVE_ROL "$PSQL" -X -q -d "$BD" -v ON_ERROR_STOP=1 -f "$RAIZ/database/modelo_actual_8088/$f.sql" > /dev/null'
done
verifica "37 tablas, 185 atributos y 37 FK restaurados" \
    '[ "$("$PSQL" -X -At -d "$BD" -c "select (select count(*) from information_schema.tables where table_schema='"'"'public'"'"' and table_type='"'"'BASE TABLE'"'"')||'"'"'/'"'"'||(select count(*) from information_schema.columns c join information_schema.tables t using (table_schema, table_name) where t.table_schema='"'"'public'"'"' and t.table_type='"'"'BASE TABLE'"'"')||'"'"'/'"'"'||(select count(*) from pg_constraint where contype='"'"'f'"'"' and connamespace='"'"'public'"'"'::regnamespace)")" = "37/185/37" ]'

paso "4. Verificador con dos referencias"
ENVCI="$RAIZ/.env"; [ -f "$ENVCI" ] && cp "$ENVCI" "$ENVCI.antes_ci"
sed -e "s/^DB_CONNECTION=.*/DB_CONNECTION=pgsql/" -e "s/^#* *DB_HOST=.*/DB_HOST=${PGHOST:-127.0.0.1}/" -e "s/^#* *DB_PORT=.*/DB_PORT=${PGPORT:-5432}/" \
    -e "s/^#* *DB_DATABASE=.*/DB_DATABASE=$BD/" -e "s/^#* *DB_USERNAME=.*/DB_USERNAME=$ROL/" -e "s/^#* *DB_PASSWORD=.*/DB_PASSWORD=$CLAVE_ROL/" \
    -e "s/^APP_ENV=.*/APP_ENV=testing/" -e "s/^SESSION_DRIVER=.*/SESSION_DRIVER=file/" -e "s/^CACHE_STORE=.*/CACHE_STORE=file/" \
    "$RAIZ/.env.example" > "$ENVCI"
restaurar_env() { limpiar; if [ -f "$ENVCI.antes_ci" ]; then mv "$ENVCI.antes_ci" "$ENVCI"; else rm -f "$ENVCI"; fi; }
trap restaurar_env EXIT
(cd "$RAIZ" && "$PHP" artisan key:generate --force -q && "$PHP" artisan config:clear -q)
(cd "$RAIZ" && "$PHP" artisan anfeca:verificar-esquema --referencia=fisica > /tmp/ci_fisica.txt 2>&1); rf=$?
(cd "$RAIZ" && "$PHP" artisan anfeca:verificar-esquema --referencia=oficial > /tmp/ci_oficial.txt 2>&1); ro=$?
cat /tmp/ci_fisica.txt /tmp/ci_oficial.txt | cut -c1-200
verifica "Referencia física: la restauración coincide (código 0) y se declara no autorizada" '[ $rf = 0 ] && grep -q "NO constituye autorización" /tmp/ci_fisica.txt'
verifica "Referencia oficial: código 2, 17 diferencias documentadas, 0 no documentadas" \
    '[ $ro = 2 ] && grep -q "Documentadas: 17 · no documentadas: 0" /tmp/ci_oficial.txt'

paso "5. Programas académicos desde estudio_profesional (sintéticos)"
(cd "$RAIZ" && "$PHP" artisan anfeca:catalogos --convocatoria-anio="$(date +%Y)" > /dev/null)
PGUSER=$ROL PGPASSWORD=$CLAVE_ROL "$PSQL" -X -q -d "$BD" -v ON_ERROR_STOP=1 -f "$RAIZ/scripts/anfeca_8088/pruebas/estudios_sinteticos.sql"
"$PHP" "$RAIZ/scripts/anfeca_8088/pruebas/prueba_programas_anuies.php" "$RAIZ" | tee /tmp/ci_programas.txt
verifica "Programas: todas las verificaciones aprobadas" 'grep -q "^Resultado" /tmp/ci_programas.txt && ! grep -q "^FALLIDA" /tmp/ci_programas.txt'

echo; echo "Resultado: $((total-fallas))/$total verificaciones de CI nativa aprobadas."
[ "$fallas" = 0 ]
