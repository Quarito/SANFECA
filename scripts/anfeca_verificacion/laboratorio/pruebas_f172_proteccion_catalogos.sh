#!/bin/bash
# ANFECA · Fase 17.2 · Bloque H · Pruebas PREVENTIVAS de protección de catálogos (SOLO LABORATORIO; cada caso en una base desechable creada desde la plantilla).
#   P1  Con un rol PostgreSQL equivalente al de la aplicación institucional (SELECT sobre catálogos; escritura solo en tablas operativas) todo intento de escribir en los 15
#       catálogos protegidos falla con 42501, y la aplicación (autenticación) funciona igual.
#   P2  El control de liberación (anfeca:verificar-liberacion --antes) FALLA (código 1) ante: nuevo rol, nuevo privilegio, nueva asignación, organismo duplicado, modificación de
#       catálogo, estado no autorizado, estructura inexistente (columna extra / índice retirado), migración operativa y código que escribe en un catálogo.
#   P3  Sin cambios, el control no reporta hallazgos (no hay falsos positivos) y no regenera la referencia.
# Los roles/valores creados aquí existen SOLO en la base de laboratorio desechable; nada de esto pertenece al paquete ni toca bases institucionales.
set -u
cd "$(dirname "$0")/../../.." || exit 1
BASE=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
case "$BASE" in *lab*) ;; *) echo "DETENIDO: la base '$BASE' no es de laboratorio"; exit 1;; esac
PLANTILLA=${PLANTILLA:-certificacion_anfeca_lab_inst4p}
HOST=${DB_HOST:-127.0.0.1}; PORT=${DB_PORT:-54329}
P="psql -h $HOST -p $PORT -U postgres -q"
APP_ROL=anfeca_app_lab; APP_CLAVE=lab-fixture-no-secreta
PROT="rol privilegio rol_privilegio organismo_accede_certificacion c_estado_solicitud documento estado_documento nivel_profesional area_certificacion articulo_subindice tipo_convocatoria tipo_comunicacion tipo_dictamen tipo_personal_academico convocatoria"
fallos=0; total=0
ok() { total=$((total+1)); echo "OK    | $1 | $2"; }
mal() { total=$((total+1)); fallos=$((fallos+1)); echo "FALLA | $1 | $2 | ${3:-}"; }
nueva() { $P -c "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE $PLANTILLA" || exit 1; }
art() { APP_ENV=testing php artisan "$@" 2>&1; }
T=$(mktemp -d)

echo "== P1 · Rol de BD equivalente al de la aplicación: solo lectura sobre catálogos"
nueva
$P -d "$BASE" <<SQL
DO \$\$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '$APP_ROL') THEN CREATE ROLE $APP_ROL LOGIN PASSWORD '$APP_CLAVE'; END IF; END \$\$;
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM $APP_ROL; REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM $APP_ROL;
GRANT USAGE ON SCHEMA public TO $APP_ROL;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO $APP_ROL;
DO \$\$ DECLARE t text; BEGIN FOR t IN SELECT tablename FROM pg_tables WHERE schemaname='public' AND tablename <> ALL (string_to_array('$(echo $PROT | tr ' ' ',')', ',')) LOOP
  EXECUTE format('GRANT INSERT, UPDATE, DELETE ON public.%I TO $APP_ROL', t); END LOOP; END \$\$;
DO \$\$ DECLARE s record; BEGIN FOR s IN SELECT sequencename FROM pg_sequences WHERE schemaname='public' LOOP
  IF NOT EXISTS (SELECT 1 FROM pg_depend d JOIN pg_class c ON c.oid = d.refobjid JOIN pg_class q ON q.oid = d.objid WHERE q.relname = s.sequencename AND c.relname = ANY (string_to_array('$(echo $PROT | tr ' ' ',')', ','))) THEN
    EXECUTE format('GRANT USAGE, SELECT ON SEQUENCE public.%I TO $APP_ROL', s.sequencename); END IF; END LOOP; END \$\$;
SQL
PA="env PGPASSWORD=$APP_CLAVE psql -h $HOST -p $PORT -U $APP_ROL -d $BASE -q -v ON_ERROR_STOP=0"
for t in $PROT; do
  col=$($P -d "$BASE" -Atc "select column_name from information_schema.columns where table_schema='public' and table_name='$t' order by ordinal_position limit 1")
  r=$($PA 2>&1 <<SQL
\set VERBOSITY sqlstate
INSERT INTO public.$t SELECT * FROM public.$t WHERE false;
UPDATE public.$t SET $col = $col WHERE false;
DELETE FROM public.$t WHERE false;
SQL
)
  n=$(echo "$r" | grep -c "42501")
  [ "$n" -ge 3 ] && ok "P1-$t" "INSERT/UPDATE/DELETE denegados (42501)" || mal "P1-$t" "el rol de la aplicación podría escribir" "$r"
done
r=$($PA 2>&1 <<SQL
\set VERBOSITY sqlstate
INSERT INTO public.persona SELECT * FROM public.persona WHERE false;
SELECT count(*) FROM public.rol;
SQL
)
echo "$r" | grep -q "42501" && mal "P1-operativas" "el rol no puede escribir en tablas operativas" "$r" || ok "P1-operativas" "tablas operativas escribibles y catálogos legibles"
# La aplicación funciona con ese rol (autenticación sobre cuentas ficticias) y el control reporta solo lectura sobre catálogos
sal=$(DB_USERNAME=$APP_ROL DB_PASSWORD=$APP_CLAVE ANFECA_ALMACEN_PRIVADO="$T/p1" APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/pruebas_f172_autenticacion.php 2>&1 | grep -E "^FALLA|RESUMEN")
echo "$sal" | grep -q "0 fallas" && ok "P1-app" "autenticación completa con permisos equivalentes a la aplicación: $(echo "$sal" | tail -1)" || mal "P1-app" "la aplicación falla con permisos de solo lectura sobre catálogos" "$sal"
sal=$(DB_USERNAME=$APP_ROL DB_PASSWORD=$APP_CLAVE art anfeca:verificar-liberacion --json | grep -E '"id": "L7"' -A3 | tr -d ' \n')
echo "$sal" | grep -q '"estado":"OK"' && ok "P1-L7" "permisos efectivos del rol de BD sobre catálogos: solo lectura" || mal "P1-L7" "L7 no es OK" "$sal"

echo "== P3 · Sin cambios no hay hallazgos (sin falsos positivos) y la referencia no se regenera"
nueva
HASH0=$(sha256sum database/referencia_institucional/catalogos_referencia.json | cut -d' ' -f1)
rm -f "$T/antes.json"; art anfeca:auditar-catalogos --exportar="$T/antes.json" >/dev/null
sal=$(art anfeca:verificar-liberacion --antes="$T/antes.json"); rc=$?
# L1, L4, L5, L6 verificados; L2 NO VERIFICABLE por la referencia institucional pendiente → código 0 o 4, nunca 1
if [[ "$PLANTILLA" == *_inst || "$PLANTILLA" == *_inst4 || "$PLANTILLA" == *_inst4p ]]; then   # Escenario A: catálogos institucionales sin valores artificiales
  { [ "$rc" -eq 0 ] || [ "$rc" -eq 4 ]; } && ! echo "$sal" | grep -q "FALLA" && ok "P3-sin-cambios" "escenario A: código $rc y sin FALLA" || mal "P3-sin-cambios" "falso positivo (código $rc)" "$sal"
else   # Escenario B: la plantilla CONTIENE valores históricos/no institucionales: el control debe REPORTARLOS (L2) sin que el código ni la estructura fallen
  [ "$rc" -eq 1 ] && echo "$sal" | grep -q "L1  OK" && echo "$sal" | grep -q "L4  OK" && echo "$sal" | grep -q "L5  OK" && echo "$sal" | grep -q "L2  FALLA" && ok "P3-sin-cambios" "escenario B: se reportan los valores históricos (L2) y estructura, integridad y código quedan OK" || mal "P3-sin-cambios" "resultado inesperado (código $rc)" "$sal"
fi
[ "$HASH0" = "$(sha256sum database/referencia_institucional/catalogos_referencia.json | cut -d' ' -f1)" ] && ok "P3-referencia" "la referencia institucional no fue regenerada" || mal "P3-referencia" "la referencia cambió"

echo "== P2 · El control FALLA ante cada alteración (cada caso en una base nueva; exportación «antes» tomada antes de la alteración)"
caso() {   # $1 id · $2 descripción · $3 SQL de la alteración (como superusuario del laboratorio)
  nueva; rm -f "$T/a_$1.json"; art anfeca:auditar-catalogos --exportar="$T/a_$1.json" >/dev/null
  $P -d "$BASE" -c "$3" >/dev/null 2>&1
  sal=$(art anfeca:verificar-liberacion --antes="$T/a_$1.json"); rc=$?
  [ "$rc" -eq 1 ] && ok "$1" "$2 → el control falla (código 1)" || mal "$1" "$2 → el control NO falló (código $rc)" "$(echo "$sal" | head -8)"
}
caso P2-rol "Nuevo rol NO autorizado (id 5)" "INSERT INTO rol (rol_id_rol, rol_nombre) SELECT coalesce(max(rol_id_rol),0)+1, 'rol_no_autorizado' FROM rol"
caso P2-rol-dup "Rol duplicado (segunda fila «admin»)" "INSERT INTO rol (rol_id_rol, rol_nombre) SELECT coalesce(max(rol_id_rol),0)+1, 'admin' FROM rol"
caso P2-rol-zona "Rol heredado por zona (coordinador_zona_3)" "INSERT INTO rol (rol_id_rol, rol_nombre) SELECT coalesce(max(rol_id_rol),0)+1, 'coordinador_zona_3' FROM rol"
caso P2-priv "Nuevo privilegio" "INSERT INTO privilegio (priv_id_privilegio, priv_nombre, priv_descripcion) SELECT coalesce(max(priv_id_privilegio),0)+1, 'admin_tecnico', 'x' FROM privilegio"
caso P2-asig "Nueva asignación rol-privilegio" "INSERT INTO privilegio (priv_id_privilegio, priv_nombre, priv_descripcion) SELECT coalesce(max(priv_id_privilegio),0)+1, 'p_lab', 'x' FROM privilegio; INSERT INTO rol_privilegio (ropr_id_rol_privilegio, ropr_id_rol, ropr_id_privilegio) SELECT coalesce((SELECT max(ropr_id_rol_privilegio) FROM rol_privilegio),0)+1, (SELECT min(rol_id_rol) FROM rol), (SELECT max(priv_id_privilegio) FROM privilegio)"
caso P2-org "Organismo duplicado" "INSERT INTO organismo_accede_certificacion (orac_id_organismo_accede_certificacion, orac_organismo, orac_siglas, orac_estado) SELECT max(orac_id_organismo_accede_certificacion)+1, (SELECT orac_organismo FROM organismo_accede_certificacion ORDER BY 1 LIMIT 1), (SELECT orac_siglas FROM organismo_accede_certificacion ORDER BY 1 LIMIT 1), true FROM organismo_accede_certificacion"
caso P2-mod "Modificación del contenido de un catálogo" "UPDATE tipo_comunicacion SET tico_tipo_comunicacion = tico_tipo_comunicacion || ' (editado)' WHERE tico_id_tipo_comunicacion = (SELECT min(tico_id_tipo_comunicacion) FROM tipo_comunicacion)"
caso P2-est "Estado de solicitud no autorizado" "INSERT INTO c_estado_solicitud (ceso_id_c_estado_solicitud, ceso_estado_solicitud) SELECT max(ceso_id_c_estado_solicitud)+1, 'ESTADO NO AUTORIZADO' FROM c_estado_solicitud"
caso P2-col "Estructura: atributo inexistente en el modelo" "ALTER TABLE persona ADD COLUMN pers_columna_extra integer"
caso P2-tabla "Estructura: tabla inexistente en el modelo" "CREATE TABLE tabla_extra_lab (id integer)"
caso P2-idx "Estructura: índice retirado (clasificado_por_fk)" "DROP INDEX public.clasificado_por_fk"
# Código: migración operativa y escritura en catálogo desde la aplicación (análisis estático; se restablece al terminar)
nueva; rm -f "$T/a_cod.json"; art anfeca:auditar-catalogos --exportar="$T/a_cod.json" >/dev/null
mkdir -p database/migrations
cat > database/migrations/2099_01_01_000000_lab_rol_admin.php <<'PHP'
<?php
use Illuminate\Support\Facades\DB;
return new class { public function up(): void { DB::table('rol')->insert(['rol_nombre' => 'admin']); } };
PHP
sal=$(art anfeca:verificar-liberacion --antes="$T/a_cod.json"); rc=$?
rm -f database/migrations/2099_01_01_000000_lab_rol_admin.php; rmdir database/migrations 2>/dev/null
[ "$rc" -eq 1 ] && echo "$sal" | grep -q "migrations" && ok "P2-migracion" "Migración operativa que escribe en un catálogo → el control falla" || mal "P2-migracion" "no detectó la migración (código $rc)" "$(echo "$sal" | grep -E "L5" -A2)"
cat > app/Services/LabEscrituraCatalogo.php <<'PHP'
<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class LabEscrituraCatalogo { public function f(): void { DB::table('privilegio')->insert(['priv_nombre' => 'x']); } }
PHP
sal=$(art anfeca:verificar-liberacion --antes="$T/a_cod.json"); rc=$?
rm -f app/Services/LabEscrituraCatalogo.php
[ "$rc" -eq 1 ] && echo "$sal" | grep -q "LabEscrituraCatalogo" && ok "P2-codigo" "Código que escribe en un catálogo → el control falla" || mal "P2-codigo" "no detectó la escritura (código $rc)" "$(echo "$sal" | grep -E "L5" -A2)"
# Restablece la base de laboratorio
nueva
echo "== P4 · El rol admin (ID 4) lo crea la institución, NUNCA la aplicación"
$P -c "DROP DATABASE IF EXISTS $BASE" -c "CREATE DATABASE $BASE TEMPLATE certificacion_anfeca_lab_inst" >/dev/null   # plantilla de 3 roles: SIN el rol admin
sal=$(art anfeca:admin-estado 2>&1); n=$($P -d "$BASE" -Atc "select count(*) from rol where rol_nombre='admin'")
echo "$sal" | grep -qi "admin (ID 4) existe.*: no" && [ "$n" = 0 ] && ok "P4-sin-rol" "Sin el rol admin: la activación queda cerrada y la aplicación no lo inserta (0 filas)" || mal "P4-sin-rol" "revisar" "$(echo "$sal" | head -5) n=$n"
nueva
echo; echo "RESUMEN F172-PROTECCION-CATALOGOS: $total verificaciones, $fallos fallas"
rm -rf "$T"
[ "$fallos" -eq 0 ]
