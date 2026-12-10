<?php
// ANFECA · Fase 14 · Proceso hijo de la prueba de concurrencia de Evaluaciones (solo laboratorio): registra una evaluación por HTTP.
// Uso: php concurrencia_evaluacion.php <usuario> <solicitud> <puntuacion>
use App\Models\Cuenta;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
[$_, $usuario, $solicitud, $puntos] = $argv;
$u = Cuenta::where('usua_nombre', "$usuario@lab.invalid")->firstOrFail();
require_once getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_evidencias.php';
$f = lab_xlsx(sys_get_temp_dir().'/conc_'.getmypid().'.xlsx', [['Folio', 'Puntos'], [$solicitud, getmypid()]]);   // Fase 18: la evidencia es obligatoria (un libro distinto por proceso)
$tok = json_decode(arnes_llamar($u, 'POST', "/coordinacion/evaluaciones/$solicitud/evidencia", [], ['excel' => new Illuminate\Http\UploadedFile($f, 'e.xlsx', null, null, true)], ['Accept' => 'application/json'])['cuerpo'], true)['evidencia']['token'] ?? null; @unlink($f);
usleep(random_int(0, 30000));
$r = arnes_llamar($u, 'POST', "/coordinacion/evaluaciones/$solicitud", ['puntuacion' => $puntos, 'confirmacion' => '1', 'evidencia' => $tok], [], ['Accept' => 'application/json']);
echo $r['estado'].' ';
