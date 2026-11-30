<?php

declare(strict_types=1);

/*
 * ANFECA · Verificación integral de SOLO LECTURA de una instalación (nueva o existente) del módulo solicitante.
 *   PHP y extensiones · configuración (.env sin mostrar secretos) · identidad de la base · modelo de 38 tablas (firma) ·
 *   catálogos institucionales · privilegios EFECTIVOS del rol operativo (tablas, columnas, secuencias) · seguridad básica.
 * No escribe en la base ni en archivos. Código de salida 1 si algo BLOQUEA la puesta en servicio.
 * Uso:  sudo -u <cuenta web> <php> verificar_instalacion.php <raíz de la aplicación> [base esperada, por omisión certificacion_anfeca]
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$raiz = rtrim($argv[1] ?? getcwd(), '/');
$baseEsperada = $argv[2] ?? 'certificacion_anfeca';
$bloqueos = 0;
$l = function (string $nivel, string $texto) use (&$bloqueos): void {
    if ($nivel === 'BLOQUEA') {
        $bloqueos++;
    }
    printf("   %-8s %s\n", $nivel, $texto);
};

echo "== PHP\n";
$l(PHP_VERSION_ID >= 80401 ? 'ok' : 'BLOQUEA', 'PHP '.PHP_VERSION.' (mínimo 8.4.1; soportados 8.4 y 8.5)');
foreach (['pdo_pgsql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'dom', 'ctype', 'fileinfo', 'curl', 'intl', 'session', 'json', 'gd', 'zip', 'iconv', 'simplexml', 'xmlreader', 'xmlwriter', 'zlib', 'filter'] as $e) {
    $l(extension_loaded($e) ? 'ok' : ($e === 'pgsql' || $e === 'zip' ? 'AVISO' : 'BLOQUEA'), "extensión $e");
}
$bytes = function (string $v): int { $v = trim($v); $n = (int) $v; return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; };
$l($bytes((string) ini_get('upload_max_filesize')) >= 6 << 20 ? 'ok' : 'AVISO', 'upload_max_filesize = '.ini_get('upload_max_filesize').' (este es el valor del PHP que ejecuta el verificador; el de PHP-FPM se comprueba por HTTP)');

echo "== Aplicación\n";
foreach (['artisan', 'vendor/autoload.php', 'composer.lock', 'public/build/manifest.json', '.env'] as $f) {
    $l(is_file("$raiz/$f") ? 'ok' : 'BLOQUEA', "$f presente");
}
foreach (['storage/framework/sessions', 'storage/framework/views', 'storage/framework/cache', 'storage/logs', 'storage/app/private', 'bootstrap/cache'] as $d) {
    $l(is_dir("$raiz/$d") && is_writable("$raiz/$d") ? 'ok' : 'BLOQUEA', "$d escribible por la cuenta que ejecuta");
}
$manifest = (string) @file_get_contents("$raiz/public/build/manifest.json");
$l($manifest !== '' && !str_contains($manifest, '../') && str_contains($manifest, 'pdf.worker') ? 'ok' : 'BLOQUEA', 'manifest.json portable con PDF.js');
// public/storage: el despliegue institucional (CIFCA) lo crea como enlace al disco PÚBLICO (storage/app/public). Se
// admite solo así y sin expedientes: los documentos de participantes viven en el disco privado (storage/app/private).
if (file_exists("$raiz/public/storage")) {
    $destino = realpath("$raiz/public/storage") ?: '';
    $publico = realpath("$raiz/storage/app/public") ?: '-';
    $sinExpedientes = !is_dir("$publico/anfeca") && !glob("$publico/*.pdf");
    $l(is_link("$raiz/public/storage") && $destino === $publico && $sinExpedientes ? 'ok' : 'BLOQUEA',
        'public/storage es solo el enlace al disco público, sin expedientes (los documentos están en storage/app/private)');
}
foreach (['.env', 'composer.lock', 'vendor', 'database'] as $f) {
    $l(!file_exists("$raiz/public/$f") ? 'ok' : 'BLOQUEA', "public/$f no existe (DocumentRoot = public)");
}

require "$raiz/vendor/autoload.php";
$app = require "$raiz/bootstrap/app.php";
try {
    $app->make(Kernel::class)->bootstrap();
} catch (Throwable $e) {
    $l('BLOQUEA', 'Laravel no arranca ('.get_class($e).').');
    exit(1);
}
echo "== Configuración (sin mostrar secretos)\n";
$l(config('app.env') === 'production' ? 'ok' : 'AVISO', 'APP_ENV='.config('app.env'));
$l(config('app.debug') === false ? 'ok' : 'BLOQUEA', 'APP_DEBUG='.var_export(config('app.debug'), true));
$l(strlen((string) config('app.key')) >= 40 ? 'ok' : 'BLOQUEA', 'APP_KEY definida');
$l(config('app.timezone') === 'America/Mexico_City' ? 'ok' : 'info', 'app.timezone '.config('app.timezone').' (las fechas institucionales —convocatorias, acuse— se calculan explícitamente en America/Mexico_City)');
$https = str_starts_with((string) config('app.url'), 'https://');
$l($https ? 'ok' : 'AVISO', 'APP_URL '.($https ? 'con HTTPS' : 'SIN HTTPS (requisito para la apertura pública)'));
$l(!$https || config('session.secure') === true ? 'ok' : 'AVISO', 'SESSION_SECURE_COOKIE con HTTPS');
$l(config('mail.default') === 'log' || $https ? 'ok' : 'AVISO', 'MAIL_MAILER='.config('mail.default').' (anfeca-smtp solo con HTTPS y TLS acreditados)');
$l(config('database.default') === 'pgsql' ? 'ok' : 'BLOQUEA', 'DB_CONNECTION=pgsql');

echo "== PostgreSQL\n";
try {
    $id = DB::selectOne("select current_database() b, current_user u, current_setting('server_version_num')::int v,
        (select rolsuper from pg_roles where rolname = current_user) su");
} catch (Throwable $e) {
    $l('BLOQUEA', 'sin conexión con los parámetros DB_* del .env');
    exit(1);
}
$l($id->b === $baseEsperada ? 'ok' : 'BLOQUEA', "base conectada «{$id->b}» (esperada «{$baseEsperada}»)");
$l($id->v >= 180000 ? 'ok' : 'BLOQUEA', 'PostgreSQL '.intdiv($id->v, 10000).'.'.($id->v % 100));
$l(!$id->su && $id->u !== 'postgres' ? 'ok' : 'BLOQUEA', "rol operativo «{$id->u}» sin superusuario");
$firma = DB::selectOne("select concat_ws('|', (select count(*) from pg_tables where schemaname='public'),
    (select count(*) from information_schema.columns where table_schema='public'),
    (select count(*) from pg_constraint where contype='p' and connamespace='public'::regnamespace),
    (select count(*) from pg_constraint where contype='f' and connamespace='public'::regnamespace),
    (select count(*) from pg_sequences where schemaname='public'),
    (select count(*) from pg_indexes where schemaname='public')) f")->f;
$l($firma === '38|190|38|38|38|98' ? 'ok' : 'BLOQUEA', "firma del modelo $firma (esperada 38|190|38|38|38|98; detalle: artisan anfeca:verificar-esquema --referencia=fisica)");
$propio = (bool) DB::scalar("select bool_or(pg_has_role(current_user, c.relowner, 'USAGE')) from pg_class c where c.relnamespace = 'public'::regnamespace and c.relkind = 'r'");
$l(!$propio ? 'ok' : 'BLOQUEA', 'el rol operativo no es (ni hereda) propietario de tablas');

echo "== Catálogos institucionales\n";
$n = fn (string $t) => (int) DB::table($t)->count();
$areas = DB::table('area_certificacion')->orderBy('area_id_area_certificacion')->pluck('area_descripcion')->map(fn ($a) => trim($a))->all();
$l(count(array_intersect($areas, ['Contaduría Pública', 'Administración', 'Informática Administrativa', 'Negocios Internacionales',
    'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo'])) === 5 ? 'ok' : 'BLOQUEA', 'area_certificacion: las cinco áreas institucionales');
$personal = DB::table('tipo_personal_academico')->whereIn('tipa_id_tipo_personal_academico', [1, 2, 3])->where('tipa_estado', true)->count();
$l($personal === 3 ? 'ok' : 'BLOQUEA', "tipo_personal_academico: 1, 2 y 3 activos ($personal)");
$org = DB::table('organismo_accede_certificacion')->where('orac_estado', true)->pluck('orac_siglas')->map(fn ($s) => trim($s))->sort()->values()->all();
$l($org === ['ANFECA', 'CACECA', 'CACSLA'] ? 'ok' : 'BLOQUEA', 'organismo_accede_certificacion activos: '.implode(', ', $org));
foreach (['institucion', 'estudio_profesional', 'entidad_federativa', 'alcaldia_municipio', 'colonia', 'convocatoria', 'tipo_convocatoria',
          'articulo_subindice', 'documento', 'estado_documento', 'c_estado_solicitud', 'nivel_profesional', 'tipo_comunicacion', 'rol'] as $t) {
    $c = $n($t);
    $l($c > 0 ? 'ok' : 'BLOQUEA', "$t: $c filas");
}
$l($n('entidad_federativa') === 32 ? 'ok' : 'AVISO', 'entidad_federativa: 32 entidades');
try {
    foreach (array_keys((array) config('anfeca_8088.documentos')) as $campo) {
        if ($campo === 'link') {
            continue;
        }
        App\Services\Anfeca\Catalogo::documento($campo);
    }
    App\Services\Anfeca\Catalogo::estadoDocumento('CARGADO');
    foreach (array_keys((array) config('anfeca_8088.estados_solicitud')) as $s) {
        App\Services\Anfeca\Catalogo::estadoSolicitud($s);
    }
    $l('ok', 'documentos, estados documentales y estados de solicitud reconocidos');
} catch (Throwable $e) {
    $l('BLOQUEA', 'catálogo documental o de estados incompleto: '.$e->getMessage());
}
$s = app(App\Services\Anfeca\Convocatorias::class);
$l('info', 'fecha institucional '.$s->hoy().' (America/Mexico_City)');
foreach ($s->todas() as $c) {
    $l('info', "convocatoria {$c->id} «{$c->nombre}»: {$c->situacion} ({$c->inicio} a {$c->fin})");
}

echo "== Privilegios efectivos del rol operativo\n";
$tp = fn (string $t, string $p) => (bool) DB::scalar('select has_table_privilege(current_user, ?, ?)', ["public.$t", $p]);
$falta = [];
foreach (DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename') as $t) {
    if (!$tp($t, 'SELECT')) {
        $falta[] = "SELECT $t";
    }
}
$escritura = ['INSERT' => ['persona', 'usuario', 'domicilio', 'comunicacion', 'solicitud', 'estado_solicitud', 'solicitud_documento',
    'estado_solicitud_documento', 'pago', 'persona_estudio_profesional'],
    'UPDATE' => ['persona', 'usuario', 'domicilio', 'comunicacion', 'solicitud', 'persona_estudio_profesional'],
    'DELETE' => ['comunicacion', 'persona_estudio_profesional']];
foreach ($escritura as $p => $tablas) {
    foreach ($tablas as $t) {
        if (!$tp($t, $p)) {
            $falta[] = "$p $t";
        }
        if ($p === 'INSERT') {
            $seq = DB::scalar("select pg_get_serial_sequence(?, a.attname) from pg_attribute a join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
                where a.attrelid = ?::regclass and pg_get_expr(d.adbin, d.adrelid) like 'nextval%' limit 1", ["public.$t", "public.$t"]);
            if ($seq && !DB::scalar("select has_sequence_privilege(current_user, ?, 'USAGE')", [$seq])) {
                $falta[] = "USAGE $seq";
            }
        }
    }
}
foreach (['espr_id_nivel_profesional', 'espr_nombre', 'espr_estado', 'espr_id_area_certificacion'] as $c) {
    if (!DB::scalar("select has_column_privilege(current_user, 'public.estudio_profesional', ?, 'INSERT')", [$c])) {
        $falta[] = "INSERT (estudio_profesional.$c)";
    }
}
if (!DB::scalar("select has_sequence_privilege(current_user, 'public.estudio_profesional_espr_id_estudio_profesional_seq', 'USAGE')")) {
    $falta[] = 'USAGE estudio_profesional_espr_id_estudio_profesional_seq';
}
if (!DB::scalar("select has_column_privilege(current_user, 'public.persona', 'pers_id_organismo_accede_certificacion', 'UPDATE')")) {
    $falta[] = 'UPDATE (persona.pers_id_organismo_accede_certificacion)';
}
$l($falta === [] ? 'ok' : 'BLOQUEA', $falta === [] ? 'privilegios mínimos completos' : 'faltan: '.implode(', ', $falta).' (sql/permisos_minimos_rol_operativo.sql)');
$excesivo = DB::scalar("select has_table_privilege(current_user, 'public.estudio_profesional', 'INSERT,DELETE,TRUNCATE')
    or has_any_column_privilege(current_user, 'public.estudio_profesional', 'UPDATE')
    or has_table_privilege(current_user, 'public.historico_certificado', 'INSERT,UPDATE,DELETE,TRUNCATE')
    or has_schema_privilege(current_user, 'public', 'CREATE')");
$l(!$excesivo ? 'ok' : 'AVISO', 'sin escritura general en catálogos/histórico ni CREATE en public (mínimo privilegio)');

echo $bloqueos ? "RESULTADO: $bloqueos impedimento(s). NO ponga en servicio la aplicación.\n" : "RESULTADO: instalación verificada.\n";
exit($bloqueos ? 1 : 0);
