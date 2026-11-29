<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$raiz = $argv[1] ?? getcwd();
require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$identidad = DB::selectOne('select current_database() as base, current_user as rol');
printf("Base %s, rol operativo %s\n", $identidad->base, $identidad->rol);

$esperado = [
    1 => 'Profesoras y profesores de Tiempo Completo (40 horas)',
    2 => 'Profesoras y profesores de Medio Tiempo (20 horas)',
    3 => 'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas',
];
$actual = DB::table('public.tipo_personal_academico')->where('tipa_estado', true)
    ->orderBy('tipa_id_tipo_personal_academico')->pluck('tipa_descripcion', 'tipa_id_tipo_personal_academico')
    ->map(fn ($texto) => rtrim(trim($texto), '.'))->all();
$errores = [];
if ($actual !== $esperado) {
    $errores[] = 'El catálogo activo de personal académico difiere de la referencia aprobada 1–3. Revise referencias antes de corregirlo.';
}
foreach (['espr_id_nivel_profesional', 'espr_nombre', 'espr_estado', 'espr_id_area_certificacion'] as $columna) {
    if (!DB::selectOne("select has_column_privilege(current_user, 'public.estudio_profesional', ?, 'INSERT') as ok", [$columna])->ok) {
        $errores[] = "Falta INSERT en estudio_profesional.$columna.";
    }
}
$privilegios = DB::selectOne("select
    has_sequence_privilege(current_user, 'public.estudio_profesional_espr_id_estudio_profesional_seq', 'USAGE') as secuencia,
    has_table_privilege(current_user, 'public.estudio_profesional', 'INSERT,DELETE,TRUNCATE')
        or has_any_column_privilege(current_user, 'public.estudio_profesional', 'UPDATE') as excesivo");
if (!$privilegios->secuencia) {
    $errores[] = 'Falta USAGE en la secuencia de estudio_profesional.';
}
if ($privilegios->excesivo) {
    $errores[] = 'El rol operativo tiene permisos generales de escritura en estudio_profesional.';
}
if ($errores) {
    fwrite(STDERR, implode(PHP_EOL, $errores).PHP_EOL);
    exit(1);
}
echo "Catálogo de personal y privilegios de títulos verificados.\n";
