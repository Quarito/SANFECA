<?php
// ANFECA · C5 · Un intento de corrección (lanzado en paralelo por pruebas_c5_correcciones.php). Solo laboratorio.
use App\Models\Cuenta;
use App\Services\Coordinacion\CorreccionCertificados;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$d = json_decode(file_get_contents($argv[1]), true);
usleep(random_int(0, 20000));
try {
    app(CorreccionCertificados::class)->corregir(Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail(), $d['c1'], $argv[2], 2016, array_map('intval', $d['ref']), 'Corrección concurrente de laboratorio', $d['v']);
    echo "APLICADA {$argv[2]}\n";
} catch (\Throwable $e) {
    echo 'RECHAZADA '.class_basename($e)."\n";
}
