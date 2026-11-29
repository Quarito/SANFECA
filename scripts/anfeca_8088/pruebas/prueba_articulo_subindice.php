<?php
/**
 * ANFECA · OBS-023. Reconocimiento de los incisos aprobados en ARTICULO_SUBINDICE aunque el catálogo institucional
 * los registre con otra grafía. Base de PRUEBA: los cambios se hacen en una transacción que se revierte.
 * Uso: php prueba_articulo_subindice.php <copia de ANFECA>
 */
[$_, $dir] = $argv + [null, null];
require $dir.'/vendor/autoload.php';
$app = require $dir.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;

$base = DB::selectOne('select current_database() as b')->b;
if ($base === 'certificacion_anfeca' || str_starts_with($base, 'bd_') || str_ends_with($base, '_8090')) {
    fwrite(STDERR, "DETENIDO: use una base de PRUEBA desechable, no {$base}.\n");
    exit(1);
}
$ok = $total = 0;
$prueba = function (string $n, bool $r, string $d = '') use (&$ok, &$total) {
    $total++; $ok += $r ? 1 : 0;
    echo ($r ? 'APROBADA ' : 'FALLIDA  ').$n.($d !== '' && !$r ? " — {$d}" : '')."\n";
};

$casos = ['14.1' => '14.1', 'Art. 14.1' => '14.1', '14-2' => '14.2', '14,3' => '14.3', '14 inciso 1' => '14.1',
    ' 13.1 ' => '13.1', 'Artículo 14' => '14', '14' => '14', 'XIV' => null, '' => null];
foreach ($casos as $texto => $esperado) {
    $prueba("Subíndice «{$texto}» → ".($esperado ?? 'sin reconocer'), Catalogo::incisoNormalizado($texto) === $esperado,
        var_export(Catalogo::incisoNormalizado($texto), true));
}
$prueba('Descripción «Artículo 14, inciso 14.2» → 14.2', Catalogo::incisoNormalizado('Artículo 14, inciso 14.2', true) === '14.2');

DB::beginTransaction();
try {
    $filas = DB::table('articulo_subindice')->orderBy('arce_id_articulo')->get();
    $prueba('La base de prueba tiene incisos en ARTICULO_SUBINDICE', $filas->count() >= 4, (string) $filas->count());
    $grafias = ['13.1' => 'Art. 13.1', '14' => 'Art 14', '14.1' => '14 inc 1', '14.2' => '14-2', '14.3' => 'XIV-3'];
    foreach ($filas as $f) {
        $actual = Catalogo::incisoNormalizado($f->arce_subindice);
        if (isset($grafias[$actual])) {
            DB::table('articulo_subindice')->where('arce_id_articulo', $f->arce_id_articulo)->update([
                'arce_subindice' => $grafias[$actual],
                // 14.3 solo se reconoce por la descripción.
                'arce_descripcion' => $actual === '14.3' ? 'Artículo 14, inciso 14.3' : $f->arce_descripcion,
            ]);
        }
    }
    Catalogo::olvidar();
    $disponibles = Catalogo::incisosDisponibles();
    $prueba('Grafías institucionales distintas: se reconocen todos los incisos presentes', $disponibles === array_values(array_intersect(
        ['13.1', '14', '14.1', '14.2', '14.3'], array_map(fn ($f) => Catalogo::incisoNormalizado($f->arce_subindice), $filas->all()))),
        implode(',', $disponibles));
    $id = Catalogo::articulo('14.1');
    $prueba('Inciso 14.1 → ARCE_ID_ARTICULO y regreso a la clave aprobada', $id !== null && Catalogo::incisoPorId($id) === '14.1');
    $duplicada = $filas->first();
    DB::table('articulo_subindice')->insert(['arce_subindice' => '14.1', 'arce_descripcion' => 'Duplicado ficticio']);
    Catalogo::olvidar();
    $prueba('Inciso ambiguo (dos filas) no se elige', Catalogo::articulo('14.1') === null && !in_array('14.1', Catalogo::incisosDisponibles(), true));
} finally {
    DB::rollBack();
    Catalogo::olvidar();
}
$prueba('El catálogo de prueba queda intacto', DB::table('articulo_subindice')->where('arce_descripcion', 'Duplicado ficticio')->doesntExist());
echo "Resultado: {$ok}/{$total} verificaciones aprobadas.\n";
exit($ok === $total ? 0 : 1);
