<?php
// ANFECA · Fase 18.1 · Proceso hijo (solo laboratorio): carga una evidencia Excel y registra la evaluación por HTTP.
// Uso: php concurrencia_evidencia.php <usuario> <solicitud> <ruta_xlsx> <puntuacion> <instante_unix_us> [falla]
use App\Models\Cuenta;
use App\Services\Coordinacion\EvidenciaEvaluacion;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
[$_, $usuario, $solicitud, $ruta, $puntos, $cuando] = $argv; $falla = $argv[6] ?? null;
$u = Cuenta::where('usua_nombre', "$usuario@lab.invalid")->firstOrFail(); $json = ['Accept' => 'application/json'];
$r = arnes_llamar($u, 'POST', "/coordinacion/evaluaciones/$solicitud/evidencia", [], ['excel' => new Illuminate\Http\UploadedFile($ruta, 'e.xlsx', null, null, true)], $json);
$tok = json_decode($r['cuerpo'], true)['evidencia']['token'] ?? null;
while ((int) (microtime(true) * 1000000) < (int) $cuando) { usleep(200); }   // barrera: ambos procesos guardan en el mismo instante
$falla && EvidenciaEvaluacion::$fallaPrueba = $falla;
$g = arnes_llamar($u, 'POST', "/coordinacion/evaluaciones/$solicitud", ['puntuacion' => $puntos, 'confirmacion' => '1', 'evidencia' => $tok], [], $json);
echo $g['estado'].' ';
