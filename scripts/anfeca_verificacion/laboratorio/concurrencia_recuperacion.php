<?php
// ANFECA · 1.1.1 · Proceso hijo (solo laboratorio): completa la recuperación con la misma liga a la misma hora. Uso: php concurrencia_recuperacion.php <token> <correo> <n> <instante_us>
use App\Services\Admin\RecuperacionCuentaAdmin;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
[$_, $t, $c, $n, $cuando] = $argv;
while ((int) (microtime(true) * 1000000) < (int) $cuando) { usleep(200); }
$r = app(RecuperacionCuentaAdmin::class)->completar($t, $c, ['password' => "Pw-hijo-$n#2026-Lab"]);
echo $r === null ? 'OK' : "NO:$r";
