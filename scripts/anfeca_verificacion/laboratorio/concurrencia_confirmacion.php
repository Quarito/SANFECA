<?php
// ANFECA · S2 · registrar incidencia o confirmar «Sí» sobre el mismo antecedente (se lanzan a la vez). Solo laboratorio.
use App\Services\Anfeca\IncidenciasAntecedentes;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
[$_, $modo, $uid, $folio, $huella] = $argv;
usleep(random_int(0, 15000));
$s = app(IncidenciasAntecedentes::class);
try {
    if ($modo === 'registrar') { $s->registrar((int) $uid, 'ANFECA', null, $folio, 'Carrera de laboratorio', $huella, true); echo "INCIDENCIA\n"; }
    else { $s->confirmar((int) $uid, $folio, $huella); echo "CONFIRMADA\n"; }
} catch (\Throwable $e) { echo 'RECHAZADA '.$e->getMessage()."\n"; }
