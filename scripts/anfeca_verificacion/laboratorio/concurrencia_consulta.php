<?php
// ANFECA · S2 · Una autorización con transferencia automática (se lanzan dos a la vez). Solo laboratorio.
use App\Models\Cuenta;
use App\Services\Anfeca\TransferenciaTransparente;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
usleep(random_int(0, 20000));
$u = Cuenta::where('usua_nombre', $argv[1].'@lab.invalid')->firstOrFail();
echo app(TransferenciaTransparente::class)->despuesDeAutorizacion($u->id, $argv[2]), "\n";
