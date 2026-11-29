#!/bin/bash
# Agrega únicamente antecedentes ficticios y tres cuentas de Coordinación al 8090 de pruebas.
set -euo pipefail
umask 077
[[ "$(id -u)" = 0 && "${CONFIRMAR_PERFILES_8090:-}" = si ]] || {
    echo "Ejecute con sudo y CONFIRMAR_PERFILES_8090=si." >&2
    exit 1
}
respaldo="${RESPALDO_8090:-}"
[[ "$respaldo" =~ ^/var/backups/anfeca8090/10_2_[0-9]{8}_[0-9]{6}$ ]] &&
    [[ "$(stat -c '%u:%a' "$respaldo")" = 0:700 && "$(cat "$respaldo/modo.txt")" = catalogos ]] || {
    echo "Se requiere el respaldo privado de 10.2 en modo catálogos." >&2
    exit 1
}
(cd "$respaldo" && sha256sum --strict --check --quiet SHA256SUMS)
destino=(sudo -u postgres "${PG_BIN:-/usr/pgsql-18/bin}/psql" -X -h "${PG_SOCKET:-/var/run/postgresql}"
         -p 5488 -d certificacion_anfeca_8090 -v ON_ERROR_STOP=1)
unset PGSERVICE PGHOSTADDR PGOPTIONS PGPASSWORD
[[ "$("${destino[@]}" -Atc "SELECT current_database() || '|' || current_setting('port') || '|' ||
    pg_get_userbyid(datdba) FROM pg_database WHERE datname=current_database()")" =     'certificacion_anfeca_8090|5488|anfeca_8090_propietario' ]]
credenciales="$respaldo/coordinacion-ficticia.tsv"
if [[ -e "$credenciales" ]]; then
    echo "El archivo privado de perfiles ya existe. No se reemplaza." >&2
    exit 1
fi
temporal="$(mktemp "$respaldo/.perfiles.XXXXXXXX")"
trap 'rm -f -- "$temporal" "$temporal.sql"' EXIT
export ANFECA_CREDENCIALES_TEMP="$temporal"
{
    "${PHP_BIN:-/usr/bin/php}" <<'PHP'
<?php
$archivo = fopen(getenv('ANFECA_CREDENCIALES_TEMP'), 'wb');
if (!$archivo) {
    exit(1);
}
foreach (['nacional', 'zona6', 'zona7'] as $perfil) {
    $clave = bin2hex(random_bytes(16)).'!Aa5';
    $hash = password_hash($clave, PASSWORD_BCRYPT);
    if (fwrite($archivo, "$perfil.8090@example.test\t$clave\n") === false) {
        exit(1);
    }
    printf("\\set %s '%s'\n", $perfil, $hash);
}
if (!fclose($archivo)) {
    exit(1);
}
PHP
    cat <<'SQL'
BEGIN;
LOCK TABLE public.persona, public.usuario, public.historico_certificado IN SHARE ROW EXCLUSIVE MODE;
DO $$
BEGIN
    IF (SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname='public') <> 37
      OR EXISTS (SELECT 1 FROM public.persona)
      OR EXISTS (SELECT 1 FROM public.usuario)
      OR EXISTS (SELECT 1 FROM public.solicitud)
      OR EXISTS (SELECT 1 FROM public.historico_certificado)
    THEN RAISE EXCEPTION 'El destino debe contener únicamente la estructura y los catálogos'; END IF;

    IF (SELECT count(*) FROM public.rol WHERE rol_nombre IN ('coordinador_nacional','coordinador_zona_6','coordinador_zona_7')) <> 3
      OR (SELECT count(DISTINCT r.rol_nombre) FROM public.rol r JOIN public.rol_privilegio rp ON r.rol_id_rol=rp.ropr_id_rol
          JOIN public.privilegio p ON rp.ropr_id_privilegio=p.priv_id_privilegio
          WHERE (r.rol_nombre,p.priv_nombre) IN (('coordinador_nacional','alcance_nacional'),
              ('coordinador_zona_6','alcance_zona_6'),('coordinador_zona_7','alcance_zona_7'))) <> 3
      OR (SELECT count(*) FROM public.tipo_comunicacion WHERE tico_tipo_comunicacion='Correo electrónico') <> 1
    THEN RAISE EXCEPTION 'Faltan catálogos operativos de Coordinación o hay duplicados'; END IF;
END $$;

WITH perfiles(rol, correo, curp, rfc, hash) AS (
    VALUES ('coordinador_nacional','nacional.8090@example.test','XAXX800101HDFPRT01','XAXX800101AB1',:'nacional'),
           ('coordinador_zona_6','zona6.8090@example.test','XAXX800101HDFPRT06','XAXX800101AB6',:'zona6'),
           ('coordinador_zona_7','zona7.8090@example.test','XAXX800101HDFPRT07','XAXX800101AB7',:'zona7')
), personas AS (
    INSERT INTO public.persona (pers_nombre,pers_apellido_paterno,pers_curp,pers_rfc,pers_activo)
    SELECT 'Coordinación','Ficticia',curp,rfc,true FROM perfiles
    RETURNING pers_id_persona,pers_curp
), usuarios AS (
    INSERT INTO public.usuario (usua_id_persona,usua_id_rol,usua_nombre,usua_contrasenia,usua_estatus)
    SELECT p.pers_id_persona,r.rol_id_rol,f.correo,f.hash,'ACTIVO' FROM personas p
    JOIN perfiles f ON p.pers_curp=f.curp JOIN public.rol r ON r.rol_nombre=f.rol
    RETURNING usua_id_persona,usua_nombre
)
INSERT INTO public.comunicacion (comu_id_persona,comu_id_tipo_comunicacion,comu_valor,comu_visible)
SELECT u.usua_id_persona,t.tico_id_tipo_comunicacion,u.usua_nombre,true
FROM usuarios u JOIN public.tipo_comunicacion t ON t.tico_tipo_comunicacion='Correo electrónico';

-- Solo antecedentes: las personas solicitantes se registran por el formulario.
-- OBS-017: HICE_TIPO es la naturaleza del evento («Certificación» = primera vez, «Refrendo»); todo es ANFECA.
INSERT INTO public.historico_certificado
    (hice_folio_certificado,hice_curp,hice_tipo,hice_area_certificacion,hice_numero_certificacion,hice_anio_certificacion)
SELECT f.folio,f.curp,f.tipo,f.area,'0',
       (EXTRACT(YEAR FROM now() AT TIME ZONE 'America/Mexico_City')::int - 4)::text
FROM (VALUES
    ('9809001','FICT800101HDFCTA01','Certificación','Administración'),
    ('9809002','FICT800101HDFCTA02','Certificación','Administración'),
    ('9809003','FICT800101HDFCTA02','Certificación','Contaduría Pública'),
    ('9809004','FICT800101HDFCTA03','Certificación','Administración')
) AS f(folio,curp,tipo,area);
COMMIT;
SQL
} > "$temporal.sql"
"${destino[@]}" -q -f - < "$temporal.sql"
mv -- "$temporal" "$credenciales"
echo "Perfiles ficticios creados. Contraseñas en el archivo privado $credenciales."
