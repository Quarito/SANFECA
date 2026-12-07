<?php
// ANFECA · C5 · Un proceso de transferencia individual (se lanzan dos a la vez desde pruebas_c5_concurrencia.sh). Solo laboratorio.
use App\Models\Cuenta;
use App\Services\Anfeca\PersistenciaAntecedentes;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
config(['anfeca_8088.almacen_privado' => $argv[2]]);
usleep(random_int(0, 30000));
$u = Cuenta::where('usua_nombre', $argv[1].'@lab.invalid')->firstOrFail();
echo json_encode(app(PersistenciaAntecedentes::class)->transferirIndividual($u->id)['resultados']), "\n";
