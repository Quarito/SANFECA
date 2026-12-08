<?php
// ANFECA · Fase 14 · Proceso hijo de la prueba de concurrencia de Evaluaciones (solo laboratorio): registra una evaluación por HTTP.
// Uso: php concurrencia_evaluacion.php <usuario> <solicitud> <puntuacion>
use App\Models\Cuenta;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
[$_, $usuario, $solicitud, $puntos] = $argv;
$u = Cuenta::where('usua_nombre', "$usuario@lab.invalid")->firstOrFail();
usleep(random_int(0, 30000));
$r = arnes_llamar($u, 'POST', "/coordinacion/evaluaciones/$solicitud", ['puntuacion' => $puntos, 'confirmacion' => '1'], [], ['Accept' => 'application/json']);
echo $r['estado'].' ';
