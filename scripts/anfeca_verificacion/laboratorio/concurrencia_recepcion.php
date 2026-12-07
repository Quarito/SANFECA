<?php
// ANFECA · C5 · Un intento de confirmación de recepción física (se lanzan dos a la vez). Solo laboratorio.
use App\Models\Cuenta;
use App\Services\Coordinacion\RecepcionDocumental;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
usleep(random_int(0, 20000));
try {
    app(RecepcionDocumental::class)->confirmar(Cuenta::where('usua_nombre', 'nacional@lab.invalid')->firstOrFail(), (int) $argv[1], true, true);
    echo "CONFIRMADA\n";
} catch (\Throwable $e) {
    echo 'RECHAZADA '.class_basename($e)."\n";
}
