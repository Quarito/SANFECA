<?php

declare(strict_types=1);

/*
 * ANFECA · Compatibilidad de SOLO LECTURA de una instalación existente (8095: /var/www/ANFECA_PRUEBAS) con el parche
 * 3480c68 → 615af32. No escribe archivos ni datos, no muestra credenciales ni el contenido de .env.
 * Ejecutar con la cuenta web y el PHP efectivos:  sudo -u apache /usr/bin/php verificar_compatibilidad_8095.php /var/www/ANFECA_PRUEBAS
 * Código de salida 1 si hay un impedimento (BLOQUEA); los AVISOS no impiden aplicar, pero deben atenderse.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$raiz = rtrim($argv[1] ?? '/var/www/ANFECA_PRUEBAS', '/');
$bloqueos = 0;
$linea = function (string $nivel, string $texto) use (&$bloqueos): void {
    if ($nivel === 'BLOQUEA') {
        $bloqueos++;
    }
    printf("   %-8s %s\n", $nivel, $texto);
};

echo "== PHP\n";
$linea(PHP_VERSION_ID >= 80401 ? 'ok' : 'BLOQUEA', 'PHP '.PHP_VERSION.' (las dependencias instaladas exigen 8.4.1 o superior; probado en 8.4 y 8.5)');
foreach (['pdo_pgsql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'fileinfo'] as $ext) {
    $linea(extension_loaded($ext) ? 'ok' : 'BLOQUEA', "extensión $ext");
}
$linea(extension_loaded('intl') ? 'ok' : 'AVISO', 'extensión intl (normalización Unicode NFC de textos capturados; sin ella se omite la composición NFC)');
$opcache = ini_get('opcache.validate_timestamps');
$linea('info', 'opcache.validate_timestamps (CLI) = '.var_export($opcache, true).'. En PHP-FPM debe ser 1, o recargarse el servicio tras aplicar (decisión del administrador).');

echo "== Archivos de la instalación\n";
foreach (['artisan', 'vendor/autoload.php', 'composer.lock', 'public/build/manifest.json', '.env'] as $f) {
    $linea(is_file("$raiz/$f") ? 'ok' : 'BLOQUEA', $f.' presente');
}
$linea(is_file("$raiz/bootstrap/cache/config.php") ? 'BLOQUEA' : 'ok', 'configuración NO cacheada (el parche cambia config/anfeca_8088.php)');
$linea(glob("$raiz/bootstrap/cache/routes*.php") ? 'BLOQUEA' : 'ok', 'rutas NO cacheadas (el parche cambia routes/web.php)');
foreach (['app/Http/Middleware', 'app/Services/Anfeca', 'app/Services/Catalogos', 'resources/views/components', 'public/build/assets',
    'app/Console/Commands', 'database/sql/oficial'] as $dir) {
    $linea(is_dir("$raiz/$dir") ? 'ok' : 'BLOQUEA', "directorio existente $dir (el parche no crea directorios)");
}
// SMTP local de 8095: EnlaceRecuperacion.php y config/mail.php se CONSERVAN; AppServiceProvider.php se ACTUALIZA a propósito
// (mismo SMTP anfeca-smtp + registro scoped de Convocatorias). Tras aplicar, compárese con HUELLAS_LOCALES_POSTERIORES.txt.
$destino = ['app/Notifications/EnlaceRecuperacion.php' => 'se CONSERVA sin cambios', 'config/mail.php' => 'se CONSERVA sin cambios',
    'app/Providers/AppServiceProvider.php' => 'se ACTUALIZA (SMTP 8095 integrado + scoped Convocatorias); su huella cambia: es lo esperado'];
foreach ($destino as $f => $accion) {
    $linea(is_file("$raiz/$f") ? 'info' : 'AVISO', "$f: $accion (SHA-256 actual ".(is_file("$raiz/$f") ? substr(hash_file('sha256', "$raiz/$f"), 0, 16).'…' : 'ausente').')');
}
$linea('info', 'manifest.json instalado SHA-256 '.(is_file("$raiz/public/build/manifest.json") ? hash_file('sha256', "$raiz/public/build/manifest.json") : '-'));

try {
    require "$raiz/vendor/autoload.php";
    $app = require "$raiz/bootstrap/app.php";
    $app->make(Kernel::class)->bootstrap();
} catch (Throwable $e) {
    $linea('BLOQUEA', 'Laravel no arranca con la configuración actual ('.get_class($e).'). Revise la caché de configuración.');
    echo "RESULTADO: $bloqueos impedimento(s). No aplique el parche.\n";
    exit(1);
}

echo "== PostgreSQL (rol operativo de Laravel)\n";
try {
    $id = DB::selectOne("select current_database() b, current_user u, current_setting('server_version') v, current_setting('TimeZone') z");
} catch (Throwable $e) {
    $linea('BLOQUEA', 'sin conexión a PostgreSQL con la configuración de Laravel');
    exit(1);
}
$linea('info', "base {$id->b}, rol {$id->u}, PostgreSQL {$id->v}, zona de la sesión {$id->z}");
$tablas = (int) DB::scalar("select count(*) from pg_tables where schemaname = 'public'");
$esperadas = (int) (getenv('ANFECA_TABLAS_MODELO') ?: 38);   // modelo físico institucional vigente (H-023)
$linea($tablas === $esperadas ? 'ok' : 'BLOQUEA', "$tablas tablas en public (se esperan $esperadas; no se cambia la estructura)");
$organismo = (bool) DB::scalar("select count(*) = 4 from information_schema.columns where table_schema='public' and table_name='organismo_accede_certificacion'
    and column_name in ('orac_id_organismo_accede_certificacion','orac_organismo','orac_siglas','orac_estado')");
$persona = (bool) DB::scalar("select count(*) = 1 from information_schema.columns where table_schema='public' and table_name='persona' and column_name='pers_id_organismo_accede_certificacion'");
$linea($organismo && $persona ? 'ok' : 'BLOQUEA', 'catálogo organismo_accede_certificacion y persona.pers_id_organismo_accede_certificacion (H-023)');
$linea((bool) DB::scalar("select has_table_privilege(current_user, 'public.organismo_accede_certificacion', 'SELECT') and has_column_privilege(current_user, 'public.persona', 'pers_id_organismo_accede_certificacion', 'UPDATE')") ? 'ok' : 'AVISO',
    'SELECT en organismo_accede_certificacion y UPDATE de persona.pers_id_organismo_accede_certificacion (no se ejecuta GRANT)');
$columnas = [
    'convocatoria' => ['conv_id_convocatoria', 'conv_id_tipo_convocatoria', 'conv_fecha_inicio_registro', 'conv_fecha_fin_registro', 'conv_id_certificacion'],
    'certificacion' => ['certi_id_certificacion', 'certi_nombre'],
    'tipo_convocatoria' => ['tico_id_tipo_convocatoria', 'tico_estado', 'tico_siglas'],
    'tipo_personal_academico' => ['tipa_id_tipo_personal_academico', 'tipa_descripcion', 'tipa_estado'],
    'estudio_profesional' => ['espr_id_nivel_profesional', 'espr_nombre', 'espr_estado', 'espr_id_area_certificacion'],
];
foreach ($columnas as $tabla => $lista) {
    $existentes = DB::table('information_schema.columns')->where('table_schema', 'public')->where('table_name', $tabla)->pluck('column_name')->all();
    $faltan = array_diff($lista, $existentes);
    $linea($faltan === [] ? 'ok' : 'BLOQUEA', "$tabla: ".($faltan === [] ? 'columnas requeridas presentes' : 'faltan '.implode(', ', $faltan)));
}
foreach (['solicitud', 'persona', 'usuario', 'domicilio', 'comunicacion', 'persona_estudio_profesional', 'solicitud_documento', 'estado_solicitud'] as $tabla) {
    $ok = (bool) DB::scalar('select has_table_privilege(current_user, ?, ?)', ["public.$tabla", 'INSERT']);
    $linea($ok ? 'ok' : 'AVISO', "INSERT en $tabla");
}

echo "== Convocatorias (OBS-027: iniciar trámites exige convocatoria vigente)\n";
try {
    $servicio = app(App\Services\Anfeca\Convocatorias::class);
    $linea('info', 'fecha institucional '.$servicio->hoy().' (America/Mexico_City)');
    foreach ($servicio->todas() as $c) {
        $linea($c->situacion === 'vigente' || $c->situacion === 'futura' ? 'info' : 'AVISO',
            "convocatoria {$c->id} «{$c->nombre}»: {$c->situacion}, registro {$c->inicio} a {$c->fin}");
    }
} catch (Throwable $e) {
    $linea('info', 'situación de convocatorias: se informa después de aplicar (el servicio llega con el parche)');
    foreach (DB::table('convocatoria')->orderBy('conv_id_convocatoria')->get(['conv_id_convocatoria', 'conv_nombre', 'conv_fecha_inicio_registro', 'conv_fecha_fin_registro', 'conv_id_certificacion']) as $c) {
        $linea('info', "convocatoria {$c->conv_id_convocatoria} «{$c->conv_nombre}»: registro {$c->conv_fecha_inicio_registro} a {$c->conv_fecha_fin_registro}, certificación ".($c->conv_id_certificacion ?? 'sin registrar'));
    }
}

echo $bloqueos ? "RESULTADO: $bloqueos impedimento(s). No aplique el parche.\n" : "RESULTADO: compatible. Continúe con verificar_catalogo_y_rol.php y la simulación.\n";
exit($bloqueos ? 1 : 0);
