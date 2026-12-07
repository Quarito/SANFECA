<?php
// ANFECA · S2 · Una consulta de certificado anterior (se lanzan dos a la vez). Solo laboratorio.
use App\Models\Cuenta;
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
usleep(random_int(0, 20000));
$r = arnes_llamar(Cuenta::where('usua_nombre', $argv[1].'@lab.invalid')->firstOrFail(), 'POST', '/registro/certificacion/consultar', ['numero_certificado' => $argv[2]], [], ['Accept' => 'application/json']);
echo (json_decode($r['cuerpo'], true)['encontrado'] ?? false) ? "VERIFICADO\n" : "NO_VERIFICADO\n";
