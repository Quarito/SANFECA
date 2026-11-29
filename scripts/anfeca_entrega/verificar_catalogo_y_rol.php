<?php

declare(strict_types=1);

/*
 * ANFECA · Verificación de SOLO LECTURA (H-015 y H-019), con la conexión y el rol operativo que usa Laravel (.env).
 *  - H-015: catálogo activo de public.tipo_personal_academico = referencia autorizada 1, 2 y 3 (y nada más activo);
 *           cada convocatoria con regla autorizada apunta a tipos de personal existentes y activos.
 *  - H-019: el rol operativo tiene INSERT en las cuatro columnas del alta controlada de títulos, USAGE en su secuencia,
 *           INSERT en persona_estudio_profesional (vinculación) y NO tiene escritura general sobre estudio_profesional.
 * No escribe nada. Código de salida 1 si algo no coincide.
 * Uso: sudo -u <usuario web> <php> verificar_catalogo_y_rol.php <raíz de la aplicación>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$raiz = $argv[1] ?? getcwd();
require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$identidad = DB::selectOne('select current_database() as base, current_user as rol, current_setting(\'server_version\') as version');
printf("Base %s, rol operativo %s, PostgreSQL %s, PHP %s\n", $identidad->base, $identidad->rol, $identidad->version, PHP_VERSION);

$errores = [];
$comprobar = function (bool $ok, string $descripcion, string $error) use (&$errores): void {
    echo ($ok ? '   ok     ' : '   FALLA  ').$descripcion.PHP_EOL;
    if (!$ok) {
        $errores[] = $error;
    }
};

// ---------------------------------------------------------------- H-015
$esperado = [
    1 => 'Profesoras y profesores de Tiempo Completo (40 horas)',
    2 => 'Profesoras y profesores de Medio Tiempo (20 horas)',
    3 => 'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas',
];
$actual = DB::table('public.tipo_personal_academico')->where('tipa_estado', true)
    ->orderBy('tipa_id_tipo_personal_academico')->pluck('tipa_descripcion', 'tipa_id_tipo_personal_academico')
    ->map(fn ($texto) => rtrim(trim($texto), '.'))->all();
foreach ($actual as $id => $texto) {
    echo "          personal activo {$id}: {$texto}".PHP_EOL;
}
$comprobar($actual === $esperado, 'H-015 catálogo activo de personal académico = referencia autorizada 1–3',
    'El catálogo activo de personal académico difiere de la referencia aprobada 1–3. Revise referencias antes de corregirlo (sql/h015_diagnostico_personal.sql).');
$anteriores = DB::table('public.tipo_personal_academico')->where('tipa_estado', true)
    ->where(fn ($q) => $q->where('tipa_descripcion', '~*', 'm[ií]nimo')->orWhere('tipa_descripcion', '~*', 'paes\)?\s*(de\s*)?20\s*horas'))->count();
$comprobar($anteriores === 0, 'H-015 sin etiquetas anteriores activas («mínimo 40», «PAES 20 horas»)', 'Hay etiquetas anteriores activas en tipo_personal_academico.');
$activos = array_keys($actual);
foreach ((array) config('anfeca_8088.convocatorias_reglas', []) as $convocatoria => $regla) {
    $tipos = (array) ($regla['tipos_personal'] ?? []);
    $comprobar(array_diff($tipos, $activos) === [] && array_diff($tipos, [1, 2, 3]) === [],
        "H-015 convocatoria {$convocatoria}: personal ".implode(', ', $tipos).' activo y dentro de 1–3',
        "La regla de la convocatoria {$convocatoria} usa tipos de personal inexistentes, inactivos o fuera de 1–3.");
}

// ---------------------------------------------------------------- H-019
foreach (['espr_id_nivel_profesional', 'espr_nombre', 'espr_estado', 'espr_id_area_certificacion'] as $columna) {
    $ok = (bool) DB::selectOne("select has_column_privilege(current_user, 'public.estudio_profesional', ?, 'INSERT') as ok", [$columna])->ok;
    $comprobar($ok, "H-019 INSERT en estudio_profesional.{$columna}", "Falta INSERT en estudio_profesional.{$columna}.");
}
$privilegios = DB::selectOne("select
    has_sequence_privilege(current_user, 'public.estudio_profesional_espr_id_estudio_profesional_seq', 'USAGE') as secuencia,
    has_table_privilege(current_user, 'public.estudio_profesional', 'SELECT') as lectura,
    has_table_privilege(current_user, 'public.persona_estudio_profesional', 'INSERT') as vinculo,
    has_table_privilege(current_user, 'public.estudio_profesional', 'INSERT,DELETE,TRUNCATE')
        or has_any_column_privilege(current_user, 'public.estudio_profesional', 'UPDATE') as excesivo");
$comprobar((bool) $privilegios->secuencia, 'H-019 USAGE en la secuencia estudio_profesional_espr_id_estudio_profesional_seq',
    'Falta USAGE en la secuencia de estudio_profesional.');
$comprobar((bool) $privilegios->lectura, 'H-019 SELECT en estudio_profesional (reutilización de títulos equivalentes)', 'Falta SELECT en estudio_profesional.');
$comprobar((bool) $privilegios->vinculo, 'H-019 INSERT en persona_estudio_profesional (vinculación)', 'Falta INSERT en persona_estudio_profesional.');
$comprobar(!$privilegios->excesivo, 'H-019 sin escritura general (INSERT de tabla, UPDATE, DELETE, TRUNCATE) en estudio_profesional',
    'El rol operativo tiene permisos generales de escritura en estudio_profesional.');

if ($errores) {
    fwrite(STDERR, implode(PHP_EOL, $errores).PHP_EOL);
    exit(1);
}
echo "Catálogo de personal y privilegios de títulos verificados.\n";
