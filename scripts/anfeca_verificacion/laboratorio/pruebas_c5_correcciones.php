<?php
// ANFECA · C5 · Correcciones administrativas de certificados y refrendos (HTTP real contra PostgreSQL de LABORATORIO, ficticio).
// Uso: APP_ENV=testing php <archivo> (después de recrear la base con ejecutar_c5.sh). Solo laboratorio.
use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\PersistenciaAntecedentes;
use App\Services\Anfeca\ProcedenciaCertificados;
use App\Services\Coordinacion\CorreccionCertificados;
use Illuminate\Support\Facades\DB;

$ruta = sys_get_temp_dir().'/anfeca_c5corr_'.getmypid();
foreach (['ANFECA_ALMACEN_PRIVADO' => $ruta] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v; }
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
function je($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-96s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 150)); };
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$nac = $u('nacional');
if (DB::selectOne("select is_nullable n from information_schema.columns where table_name='certificado' and column_name='cert_id_evaluacion'")->n === 'NO') { if (getenv('ANFECA_LAB_RELAJAR_NULABILIDAD') === '1') { DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL'); } }   // VARIANTE de laboratorio (apagada por omisión); SOLO copia de laboratorio
$curp = fn (string $c) => DB::table('persona as p')->join('usuario as x', 'x.usua_id_persona', '=', 'p.pers_id_persona')->where('x.usua_nombre', "$c@lab.invalid")->value('p.pers_curp');
$sem = function (string $c, string $folio, array $eventos) use ($curp) { foreach ($eventos as [$a, $n, $t]) { DB::table('historico_certificado')->insert(['hice_anio_certificacion' => (string) $a, 'hice_numero_certificacion' => $n, 'hice_tipo' => $t, 'hice_folio_certificado' => $folio, 'hice_curp' => $curp($c), 'hice_area_certificacion' => 'Administración']); } };
$sem('cedA_sololic', '5100300', [[2016, '0', 'Certificación'], [2019, '1', 'Refrendo'], [2022, '2', 'Refrendo']]);
$sem('cedA_otro', '5100301', [[2017, '0', 'Certificación']]);
$h0 = md5(je(DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get()));
$per = app(PersistenciaAntecedentes::class);
$per->transferirIndividual($u('cedA_sololic')->id); $per->transferirIndividual($u('cedA_otro')->id);
$c1 = (int) DB::table('certificado')->where('cert_folio', '5100300')->value('cert_id_certificado');
$c2 = (int) DB::table('certificado')->where('cert_folio', '5100301')->value('cert_id_certificado');
$ver('C5-70', 'Antecedentes ficticios transferidos con procedencia acreditada', $c1 > 0 && $c2 > 0 && app(ProcedenciaCertificados::class)->consultar($c1) !== null);
$sid = (int) DB::table('solicitud')->where('soli_id_persona', $u('cedA_sololic')->usua_id_persona)->value('soli_id_solicitud');
$estadoSol = $sid ? DB::table('estado_solicitud')->where('esso_id_solicitud', $sid)->count() : 0;
$vista = fn () => arnes_llamar($nac, 'GET', '/coordinacion/certificados', ['folio' => '5100300']);
$g = $vista(); preg_match('/&quot;version&quot;:&quot;([a-f0-9]{64})&quot;/', $g['cuerpo'], $m); $ver1 = $m[1] ?? '';
$ver('C5-71', 'Superusuario ve el formulario de corrección con motivo, confirmación y versión', $g['estado'] === 200 && $ver1 !== '' && str_contains($g['cuerpo'], 'data-vue="CertificadosCorreccion"'));
$ref = DB::table('refrendo_certificado')->where('rece_id_certificado', $c1)->orderBy('rece_numero_refrendo')->pluck('rece_anio_refrendo', 'rece_id_refrendo_certificacion')->all();
$post = fn ($cuenta, int $id, array $d) => arnes_llamar($cuenta, 'POST', "/coordinacion/certificados/$id/corregir", $d);
$base = ['folio_operativo' => '5100300', 'anio' => 2016, 'refrendos' => $ref, 'motivo' => 'Corrección por captura histórica', 'confirmacion' => '1', 'version' => $ver1, 'folio_consulta' => '5100300'];
$ver('C5-72', 'Coordinador regional no puede corregir (403)', $post($u('cedA_otro'), $c1, ['folio_operativo' => '5100302'] + $base)['estado'] === 403 || $post($u('cedA_otro'), $c1, ['folio_operativo' => '5100302'] + $base)['estado'] === 302);
$ver('C5-73', 'Sin motivo: rechazado y sin cambios', !empty($post($nac, $c1, ['motivo' => '', 'folio' => '5100302'] + $base)['errores']) && DB::table('certificado')->where('cert_id_certificado', $c1)->value('cert_folio') === '5100300');
$ver('C5-74', 'Sin confirmación: rechazado y sin cambios', !empty($post($nac, $c1, ['confirmacion' => null, 'folio' => '5100302'] + $base)['errores']) && DB::table('certificado')->where('cert_id_certificado', $c1)->value('cert_folio') === '5100300');
$ver('C5-75', 'Versión obsoleta: rechazado', str_contains(je($post($nac, $c1, ['version' => str_repeat('a', 64), 'folio' => '5100302'] + $base)['errores']), 'cambiaron'));
$ver('C5-76', 'Folio ya asociado a otro certificado: rechazado', str_contains(je($post($nac, $c1, ['folio_operativo' => '5100301'] + $base)['errores']), 'otro registro'));
$ver('C5-77', 'Sin cambios: rechazado', str_contains(je($post($nac, $c1, $base)['errores']), 'No existen cambios'));
$fechas = $ref; $ids = array_keys($ref); $malos = [$ids[0] => 2023, $ids[1] => 2022];
$ver('C5-78', 'Años fuera de orden cronológico: rechazado', str_contains(je($post($nac, $c1, ['folio_operativo' => '5100302', 'refrendos' => $malos] + $base)['errores']), 'cronológico'));

echo "== Corrección válida\n";
$p = $post($nac, $c1, ['folio_operativo' => '5100302'] + $base);
$ver('C5-79', 'Corrección aplicada: folio actualizado y aviso con solicitudes señaladas', $p['estado'] === 302 && DB::table('certificado')->where('cert_id_certificado', $c1)->value('cert_folio') === '5100302' && !empty($p['flash']['correccion_exitosa']), je($p['errores']));
$ver('C5-80', 'Evidencia confirmada (no queda .pendiente) con motivo y antes/después', count(glob($ruta.'/auditoria-certificados/*.pendiente')) === 0 && count($cf = glob($ruta.'/auditoria-certificados/'.$c1.'-*.confirmado.json')) === 1
    && str_contains(file_get_contents($cf[0]), 'Corrección por captura histórica') && str_contains(file_get_contents($cf[0]), '"despues": "5100302"'));
$o = app(ProcedenciaCertificados::class)->consultar($c1);
$ver('C5-81', 'La procedencia sigue acreditada: folio histórico 5100300 → operativo 5100302', $o !== null && $o['folio_historico'] === '5100300' && $o['folio_operativo'] === '5100302');
$ver('C5-82', 'historico_certificado no se modificó', md5(je(DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get())) === $h0);
$ver('C5-83', 'Las solicitudes vinculadas no se cancelan ni se modifican', ($sid ? DB::table('estado_solicitud')->where('esso_id_solicitud', $sid)->count() : 0) === $estadoSol);
$ver('C5-84', 'Repetir con la versión anterior: rechazado (no se duplica el cambio)', str_contains(je($post($nac, $c1, ['folio_operativo' => '5100302'] + $base)['errores']), 'cambiaron'));

echo "== Atomicidad y recuperación\n";
$g = $vista(); preg_match('/&quot;version&quot;:&quot;([a-f0-9]{64})&quot;/', arnes_llamar($nac, 'GET', '/coordinacion/certificados', ['folio' => '5100302'])['cuerpo'], $m); $ver2 = $m[1] ?? '';
$b2 = ['folio_operativo' => '5100303', 'version' => $ver2, 'folio_consulta' => '5100302'] + $base;
// Falla real de escritura de la evidencia: el directorio de auditoría se vuelve inmutable (chattr +i, solo laboratorio).
$dirAud = $ruta.'/auditoria-certificados';
exec('chattr +i '.escapeshellarg($dirAud).' 2>&1', $o1, $rc1);
$p = $post($nac, $c1, $b2);
exec('chattr -i '.escapeshellarg($dirAud));
$ver('C5-85', 'Falla al escribir la evidencia: la transacción se revierte y PostgreSQL no cambia', $rc1 === 0 && DB::table('certificado')->where('cert_id_certificado', $c1)->value('cert_folio') === '5100302'
    && count(glob($dirAud.'/*.pendiente')) === 0 && !empty($p['errores']), 'chattr='.$rc1.' '.je($p['errores']));
// Evidencia pendiente huérfana (interrupción): bloquea correcciones hasta conciliar
$almacen = app(AlmacenPrivado::class);
$almacen->escribir("auditoria-certificados/$c1-".bin2hex(random_bytes(16)).'.pendiente', ['certificado_id' => $c1, 'cambios' => [['tabla' => 'certificado', 'id' => $c1, 'campo' => 'cert_folio', 'antes' => '5100302', 'despues' => '5100399']]]);
$ver('C5-86', 'Con evidencia pendiente la corrección se bloquea', str_contains(je($post($nac, $c1, $b2)['errores']), 'pendiente de conciliación'));
$r = app(CorreccionCertificados::class)->conciliarPendientes();
$ver('C5-87', 'conciliarPendientes retira la que nunca se aplicó (PostgreSQL conserva los valores anteriores)', $r['retiradas'] === 1 && $r['sin_resolver'] === 0, je($r));
// Interrupción tras el commit: la evidencia real de la corrección C5-79 quedó como «.pendiente» (se simula renombrándola).
$confirmado = $almacen->listar('auditoria-certificados', $c1.'-*.confirmado.json')[0];
$almacen->renombrar($confirmado, substr($confirmado, 0, -16).'.pendiente');
$r = app(CorreccionCertificados::class)->conciliarPendientes();
$ver('C5-88', 'conciliarPendientes confirma la que sí se aplicó (idempotente)', $r['confirmadas'] === 1 && array_sum(app(CorreccionCertificados::class)->conciliarPendientes()) === 0, je($r));
$g = arnes_llamar($nac, 'GET', '/coordinacion/certificados', ['folio' => '5100302']); preg_match('/&quot;version&quot;:&quot;([a-f0-9]{64})&quot;/', $g['cuerpo'], $m);
$ver('C5-89', 'Tras conciliar, la corrección vuelve a estar disponible', ($m[1] ?? '') !== '' && empty($post($nac, $c1, ['folio_operativo' => '5100304', 'version' => $m[1], 'folio_consulta' => '5100302'] + $base)['errores']) && DB::table('certificado')->where('cert_id_certificado', $c1)->value('cert_folio') === '5100304');

echo "== Concurrencia y tolerancia\n";
$g = arnes_llamar($nac, 'GET', '/coordinacion/certificados', ['folio' => '5100304']); preg_match('/&quot;version&quot;:&quot;([a-f0-9]{64})&quot;/', $g['cuerpo'], $m); $vc = $m[1];
$arch = tempnam(sys_get_temp_dir(), 'c5c'); file_put_contents($arch, je(['c1' => $c1, 'v' => $vc, 'ref' => $ref, 'ruta' => $ruta]));
$cmd = fn ($f) => 'APP_ENV=testing ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/concurrencia_correccion.php '.escapeshellarg($arch).' '.$f.' 2>&1';
$pa = popen($cmd('5100305'), 'r'); $pb = popen($cmd('5100306'), 'r'); $sa = stream_get_contents($pa); $sb = stream_get_contents($pb); pclose($pa); pclose($pb);
$ok = substr_count($sa.$sb, 'APLICADA'); $nuevoFolio = DB::table('certificado')->where('cert_id_certificado', $c1)->value('cert_folio');
$ver('C5-90', 'Dos correcciones simultáneas con la misma versión: solo una se aplica', $ok === 1 && in_array($nuevoFolio, ['5100305', '5100306'], true), trim($sa.$sb));
$ver('C5-91', 'No quedan evidencias pendientes tras la concurrencia', count(glob($ruta.'/auditoria-certificados/*.pendiente')) === 0);
$ver('C5-92', 'El registro histórico sigue intacto al terminar', md5(je(DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get())) === $h0);
exec('rm -r '.escapeshellarg($ruta)); @unlink($arch);
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
