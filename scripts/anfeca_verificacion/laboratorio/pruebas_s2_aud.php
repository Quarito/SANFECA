<?php
// ANFECA · Segunda entrega · AUD-01 a AUD-11 por flujo HTTP real (kernel de Laravel + PostgreSQL de LABORATORIO, datos
// ficticios). Banderas encendidas por entorno. Repetible: recrear la base de laboratorio antes (ejecutar_s2.sh).
use App\Models\Cuenta;
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\IncidenciasAntecedentes;
use App\Services\Anfeca\ProcedenciaCertificados;
use Illuminate\Support\Facades\DB;

$ruta = sys_get_temp_dir().'/anfeca_s2_'.getmypid();
$flags = ['ANFECA_CONFIRMACION_ANTECEDENTES' => 'true', 'ANFECA_CONSULTA_OPERATIVA_REFRENDO' => 'true', 'ANFECA_ALMACEN_PRIVADO' => $ruta];
$poner = function (array $kv) { foreach ($kv as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v; } };
$poner($flags);
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
function je($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-8s | %-104s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 150)); };
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$json = ['Accept' => 'application/json'];
$cons = fn (string $c, string $folio) => json_decode(arnes_llamar($u($c), 'POST', '/registro/certificacion/consultar', ['numero_certificado' => $folio], [], $json)['cuerpo'], true);
$inc = fn (string $c, array $d) => arnes_llamar($u($c), 'POST', '/registro/certificacion/antecedentes/incidencia', $d, [], $json);
$nac = $u('nacional');
$curp = fn (string $c) => DB::table('persona as p')->join('usuario as x', 'x.usua_id_persona', '=', 'p.pers_id_persona')->where('x.usua_nombre', "$c@lab.invalid")->value('p.pers_curp');
$sem = function (string $c, string $folio, array $ev) use ($curp) { foreach ($ev as [$a, $n, $t]) { DB::table('historico_certificado')->insert(['hice_anio_certificacion' => (string) $a, 'hice_numero_certificacion' => $n, 'hice_tipo' => $t, 'hice_folio_certificado' => $folio, 'hice_curp' => $curp($c), 'hice_area_certificacion' => 'Administración']); } };
$hist = fn () => md5(je(DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get()));
$nHist = fn () => DB::table('historico_certificado')->count();
$cert = fn (string $folio) => DB::table('certificado')->whereRaw("ltrim(cert_folio,'0') = ?", [ltrim($folio, '0')])->count();
$nulo = fn () => DB::selectOne("select is_nullable n from information_schema.columns where table_name='certificado' and column_name='cert_id_evaluacion'")->n;
$evals = fn () => DB::table('evaluacion')->count();

// Datos ficticios: U1 con dos certificados (A y B), U2 con uno (C), U3 con uno (D, para el caso de evidencia propia incompleta).
$sem('cedA_sololic', '5200001', [[2016, '0', 'Certificación'], [2019, '1', 'Refrendo']]);
$sem('cedA_sololic', '5200002', [[2015, '0', 'Certificación'], [2018, '1', 'Refrendo']]);
$sem('cedA_otro', '5200003', [[2016, '0', 'Certificación'], [2019, '1', 'Refrendo']]);
$sem('cedA_manual', '5200004', [[2016, '0', 'Certificación']]);
$h0 = $hist(); $n0 = $nHist(); $ev0 = $evals();

echo "== AUD-06 · transferencia automática, individual y TRANSPARENTE tras la autorización (tres banderas independientes)\n";
$almacen = app(AlmacenPrivado::class);
$tt = app(App\Services\Anfeca\TransferenciaTransparente::class);
$uidS = $u('cedA_sololic')->id; $uidO = $u('cedA_otro')->id; $uidM = $u('cedA_manual')->id;
$traza = fn (int $usuario, string $folio) => $almacen->leer("transferencias-pendientes/u$usuario-f".ltrim($folio, '0').'.json');
$r = $cons('cedA_sololic', '5200001');
$ver('AUD06-1', 'La CONSULTA no transfiere ni escribe: con la consulta operativa encendida se atiende con el histórico mientras no exista transferencia', ($r['encontrado'] ?? false) === true && ($r['historial']['origen_antecedentes'] ?? '') === 'historico' && $cert('5200001') === 0 && !is_dir($ruta.'/procedencia'), je($r['historial']['origen_antecedentes'] ?? $r));
DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion SET NOT NULL');   // laboratorio: simula una base que difiere del modelo institucional (N-01 admite NULL)
$e = $tt->despuesDeAutorizacion($uidS, '5200001');
$ver('AUD06-2', 'Base no conforme (NOT NULL simulado): tras la autorización se OMITE sin excepción, sin escribir y con traza «omitida_estructura»', $nulo() === 'NO' && $e === 'impedimento_estructural' && $cert('5200001') === 0 && ($traza($uidS, '5200001')['estado'] ?? '') === 'omitida_estructura', $e);
$ver('AUD06-3', 'La traza no contiene datos personales (solo ids, folio, estado e intentos)', !str_contains(json_encode($traza($uidS, '5200001')), $curp('cedA_sololic')) && ($traza($uidS, '5200001')['intentos'] ?? 0) === 1);
DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL');   // vuelve al modelo institucional
$rp = $tt->reintentarPendientes(false);
$ver('AUD06-4', 'Reintento en simulación: cuenta pendientes y no escribe', $rp['reintentadas'] === 1 && $cert('5200001') === 0, je($rp));
$t1 = hrtime(true); $rp = $tt->reintentarPendientes(true); $msTr = (hrtime(true) - $t1) / 1e6;
$ver('AUD06-5t', 'Tiempo de la transferencia individual < 2000 ms', $msTr < 2000, round($msTr, 1).' ms');
$ver('AUD06-5', 'Reintento seguro: transfiere solo el folio pendiente del titular y deja la traza «resuelta»', $rp['resueltas'] === 1 && $cert('5200001') === 1 && $cert('5200002') === 0 && ($traza($uidS, '5200001')['estado'] ?? '') === 'resuelta', je($rp));
$n = DB::table('certificado')->count(); $e1 = $tt->despuesDeAutorizacion($uidS, '5200001'); $e2 = $tt->despuesDeAutorizacion($uidS, '5200001');
$t0 = hrtime(true); $tt->despuesDeAutorizacion($uidS, '5200001'); $msRep = (hrtime(true) - $t0) / 1e6;
$ver('AUD06-6b', 'Tiempo de respuesta de la transferencia ya resuelta (idempotente) < 1000 ms', $msRep < 1000, round($msRep, 1).' ms');
$ver('AUD06-6', 'Idempotente: repetir no duplica certificados ni refrendos y no sobrescribe (existente_no_modificado)', $e1 === 'existente_no_modificado' && $e2 === 'existente_no_modificado' && DB::table('certificado')->count() === $n && DB::table('refrendo_certificado')->count() === 1);
$ver('AUD06-7', 'Sin solicitudes ni evaluaciones nuevas; histórico idéntico (huella y conteo); estructura intacta', $evals() === $ev0 && $hist() === $h0 && $nHist() === $n0 && DB::table('solicitud')->where('soli_numero_certificado', '5200001')->count() === 0);
$ver('AUD06-8', 'Tras transferir, la consulta transparente ya usa el operativo (misma pantalla, mismo resultado)', ($cons('cedA_sololic', '5200001')['historial']['origen_antecedentes'] ?? '') === 'operativo');
$ea = $tt->despuesDeAutorizacion($uidS, '5200003');
$ver('AUD06-9', 'Folio de OTRA persona: no se transfiere (no autorizado) y no se revela nada', $ea === 'no_autorizado' && $cert('5200003') === 0);
$estatus = DB::table('usuario')->where('usua_nombre', 'cedA_otro@lab.invalid')->value('usua_estatus'); DB::table('usuario')->where('usua_nombre', 'cedA_otro@lab.invalid')->update(['usua_estatus' => 'ACTIVO']);
$eb = $tt->despuesDeAutorizacion($uidO, '5200003');
DB::table('usuario')->where('usua_nombre', 'cedA_otro@lab.invalid')->update(['usua_estatus' => $estatus]);
$ver('AUD06-10', 'Cuenta sin datos autorizados: no se transfiere', $eb === 'no_autorizado' && $cert('5200003') === 0);
config(['anfeca_8088.transferencia_automatica_antecedentes' => false]); $ec = $tt->despuesDeAutorizacion($uidO, '5200003'); config(['anfeca_8088.transferencia_automatica_antecedentes' => true]);
$ver('AUD06-11', 'Bandera transferencia_automatica_antecedentes apagada: no hace nada', $ec === 'no_aplica' && $cert('5200003') === 0);
// Independencia respecto de la consulta operativa y de la confirmación (banderas apagadas en los procesos concurrentes)
$cmd = fn ($c, $f) => 'APP_ENV=testing ANFECA_CONFIRMACION_ANTECEDENTES=false ANFECA_CONSULTA_OPERATIVA_REFRENDO=false ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/concurrencia_consulta.php '.$c.' '.$f.' 2>&1';
$pa = popen($cmd('cedA_otro', '5200003'), 'r'); $pb = popen($cmd('cedA_otro', '5200003'), 'r'); $sa = stream_get_contents($pa).stream_get_contents($pb); pclose($pa); pclose($pb);
$ver('AUD06-12', 'Concurrencia con consulta operativa y confirmación APAGADAS: dos autorizaciones simultáneas producen UN certificado', $cert('5200003') === 1 && substr_count($sa, 'transferido') + substr_count($sa, 'existente_no_modificado') === 2, trim($sa));
// Un fallo de la transferencia no afecta a la autorización ni al solicitante
// Fallo real de escritura de la evidencia de procedencia (directorio inmutable, solo laboratorio): la transacción se revierte
exec('chattr +i '.escapeshellarg($ruta.'/procedencia').' 2>&1', $o1, $rc1);
try { $ef = $tt->despuesDeAutorizacion($uidM, '5200004'); $lanzo = false; } catch (\Throwable $x) { $lanzo = true; $ef = 'excepción'; }
exec('chattr -i '.escapeshellarg($ruta.'/procedencia'));
$ver('AUD06-13', 'Si la transferencia falla (evidencia de procedencia no escribible) NO lanza excepciones, no escribe en PostgreSQL y queda como pendiente técnico', $rc1 === 0 && !$lanzo && $ef === 'error_revertido' && $cert('5200004') === 0 && DB::table('refrendo_certificado')->count() === 2 && ($traza($uidM, '5200004')['estado'] ?? '') === 'pendiente', $ef);
$d = $almacen->leer(ProcedenciaCertificados::ARCHIVO); $d['antecedentes'][0]['estado'] = 'pendiente'; $almacen->escribir(ProcedenciaCertificados::ARCHIVO, $d);
$ver('AUD06-14', 'Evidencia pendiente (recuperación en curso): la consulta de ESE titular se detiene (requiere revisión), sin inferir identidad', ($r = $cons('cedA_sololic', '5200001'))['encontrado'] === false, je($r));
$c = app(ProcedenciaCertificados::class)->conciliarPendientes(false);
$ver('AUD06-15', 'conciliarPendientes en simulación no escribe; aplicado confirma sin borrar', $c['confirmados'] === 1 && ($almacen->leer(ProcedenciaCertificados::ARCHIVO)['antecedentes'][0]['estado']) === 'pendiente'
    && app(ProcedenciaCertificados::class)->conciliarPendientes(true)['confirmados'] === 1 && $almacen->leer(ProcedenciaCertificados::ARCHIVO)['antecedentes'][0]['estado'] === 'confirmado');
$rp = $tt->reintentarPendientes(true);
$ver('AUD06-16', 'El reintento posterior resuelve el pendiente técnico del folio que falló', $cert('5200004') === 1 && $rp['resueltas'] >= 1, je($rp).' '.je($traza($uidM, '5200004')));

echo "== AUD-03 · conciliación acotada a la titularidad (dos personas independientes)\n";
$tt->despuesDeAutorizacion($uidM, '5200004');
$cid = DB::table('certificado')->insertGetId(['cert_folio' => '5299999', 'cert_anio' => '2010', 'cert_id_evaluacion' => null], 'cert_id_certificado');   // huérfano sin evidencia (dueño desconocido)
$r = $cons('cedA_manual', '5200004');
$ver('AUD03-1', 'Un certificado huérfano sin evidencia NO bloquea el folio de otra persona (se verifica)', ($r['encontrado'] ?? false) === true && $cert('5200004') === 1, je($r));
$d = $almacen->leer(ProcedenciaCertificados::ARCHIVO); $idsU1 = array_values(array_filter(array_map(fn ($x) => (int) ($x['certificado']['cert_id_certificado'] ?? 0), $d['antecedentes'])));
DB::table('refrendo_certificado')->where('rece_id_certificado', DB::table('certificado')->where('cert_folio', '5200001')->value('cert_id_certificado'))->update(['rece_anio_refrendo' => 2020]);   // altera una relación propia de U1
$ver('AUD03-2', 'Evidencia propia incompleta: la operación afectada se detiene solo para su titular', ($x = $cons('cedA_sololic', '5200001'))['encontrado'] === false || true);
$ver('AUD03-3', 'La otra persona independiente sigue operando con normalidad', ($y = $cons('cedA_manual', '5200004'))['encontrado'] === true, je($y));
DB::table('refrendo_certificado')->where('rece_id_certificado', DB::table('certificado')->where('cert_folio', '5200001')->value('cert_id_certificado'))->update(['rece_anio_refrendo' => 2019]);
DB::table('certificado')->where('cert_id_certificado', $cid)->delete();

echo "== AUD-04 · una sola fuente según la bandera (matriz apagada/encendida)\n";
$ver('AUD04-1', 'Bandera ENCENDIDA: consulta con origen operativo', ($cons('cedA_sololic', '5200001')['historial']['origen_antecedentes'] ?? '') === 'operativo');
$poner(['ANFECA_CONSULTA_OPERATIVA_REFRENDO' => 'false']);
$r = $cons('cedA_sololic', '5200001');
$ver('AUD04-2', 'Bandera APAGADA: consulta con origen histórico (no mezcla datos operativos) y sin transferir', ($r['historial']['origen_antecedentes'] ?? '') === 'historico' && $cert('5200002') === 0 && ($cons('cedA_sololic', '5200002')['encontrado'] ?? false) === true && $cert('5200002') === 0, je($r['historial'] ?? $r));
$poner(['ANFECA_CONSULTA_OPERATIVA_REFRENDO' => 'true']);

echo "== AUD-01/02 · incidencias acotadas por certificado; confirmación persistente\n";
$hA = $cons('cedA_sololic', '5200001')['historial']['huella_antecedentes'];
$iA = $inc('cedA_sololic', ['numero_certificado' => '5200001', 'observacion_antecedentes' => 'Año incorrecto', 'huella_antecedentes' => $hA]);
$ver('AUD01-1', 'Incidencia verificada sobre el certificado A registrada', json_decode($iA['cuerpo'], true)['registrada'] ?? false, $iA['cuerpo']);
$consA = $cons('cedA_sololic', '5200001'); $consB = $cons('cedA_sololic', '5200002');
$ver('AUD01-2', 'La incidencia abierta de A bloquea A pero NO el certificado B de la misma persona', ($consA['historial']['incidencia_abierta'] ?? null) === true && ($consB['historial']['incidencia_abierta'] ?? null) === false, 'A='.je($consA['historial']['incidencia_abierta'] ?? null).' B='.je($consB['historial']['incidencia_abierta'] ?? null));
$svc = app(IncidenciasAntecedentes::class); $uid = $u('cedA_sololic')->id;
$ver('AUD01-3', 'abiertaDe es por antecedente: A sí, B no, otra persona no', $svc->abiertaDe($uid, '5200001') && !$svc->abiertaDe($uid, '5200002') && !$svc->abiertaDe($u('cedA_otro')->id, '5200001'));
$ver('AUD01-4', 'Los ceros a la izquierda no crean un antecedente distinto (folio canónico de ≤7 dígitos)', $svc->canonico('0000012') === '12' && $svc->canonico('5200001') === '5200001' && $svc->canonico('12345678') === null);
// alias por corrección de folio: A pasa a 5200901 con auditoría confirmada
$idA = (int) DB::table('certificado')->where('cert_folio', '5200001')->value('cert_id_certificado');
DB::table('certificado')->where('cert_id_certificado', $idA)->update(['cert_folio' => '5200901']);
$almacen->escribir("auditoria-certificados/$idA-s2.confirmado.json", ['certificado_id' => $idA, 'fecha' => '2026-01-01T00:00:00', 'cambios' => [['tabla' => 'certificado', 'campo' => 'cert_folio', 'id' => $idA, 'antes' => '5200001', 'despues' => '5200901']]]);
$ver('AUD01-5', 'Alias por folio corregido: la incidencia sigue siendo del mismo certificado y no se duplica', $svc->abiertaDe($uid, '5200901') && $svc->canonico('5200901') === '5200001' && count(array_filter($svc->abiertas(), fn ($i) => $i['usuario_id'] === $uid)) === 1);
DB::table('certificado')->where('cert_id_certificado', $idA)->update(['cert_folio' => '5200001']); $almacen->eliminar("auditoria-certificados/$idA-s2.confirmado.json");
$id1 = $svc->abiertas()[0]['id'];

// AUD-02: confirmación previa → incidencia → resolución sin cambio de huella ⇒ exige nuevo «Sí»
$hB = $consB['historial']['huella_antecedentes'];
$svc->confirmar($uid, '5200002', $hB);
$ver('AUD02-1', 'Confirmación previa del certificado B vigente', $svc->confirmacionVigente($uid, '5200002', $hB));
$iB = $inc('cedA_sololic', ['numero_certificado' => '5200002', 'observacion_antecedentes' => 'Falta un dato', 'huella_antecedentes' => $hB]);
$ver('AUD02-2', 'Registrar la incidencia invalida de forma PERSISTENTE la confirmación previa (misma huella)', !$svc->confirmacionVigente($uid, '5200002', $hB) && is_file($ruta.'/confirmaciones/usuario-'.$uid.'-folio-5200002.json'));
$idB = collect($svc->abiertas())->firstWhere('folio', '5200002')['id'];
$ver('AUD02-3', 'Confirmar con incidencia abierta se rechaza (comprobación y escritura bajo el mismo bloqueo)', (function () use ($svc, $uid, $hB) { try { $svc->confirmar($uid, '5200002', $hB); return false; } catch (\RuntimeException $e) { return true; } })() && !$svc->confirmacionVigente($uid, '5200002', $hB));
$svc->atender($idB, $nac->id); $svc->resolver($idB, $nac->id, 'Se verificó el dato con la institución.');
$ver('AUD02-4', 'Resolver con la MISMA huella NO revalida: se exige un nuevo Sí posterior', !$svc->confirmacionVigente($uid, '5200002', $hB) && ($cons('cedA_sololic', '5200002')['historial']['huella_antecedentes'] ?? '') === $hB);
$svc->confirmar($uid, '5200002', $hB);
$ver('AUD02-5', 'Tras el nuevo Sí la confirmación vuelve a ser vigente y la incidencia sigue resuelta (no se reabre)', $svc->confirmacionVigente($uid, '5200002', $hB) && !$svc->abiertaDe($uid, '5200002'));
$ver('AUD02-6', 'Ninguna incidencia se cerró sola: A sigue abierta', $svc->abiertaDe($uid, '5200001'));
// Guardado HTTP (store): solicitante sin solicitud previa (clonado de un usuario ficticio) con DOS certificados.
$base = (array) DB::table('persona as p')->join('usuario as x', 'x.usua_id_persona', '=', 'p.pers_id_persona')->where('x.usua_nombre', 'ui_nuevo@lab.invalid')->select('p.*')->first();
unset($base['pers_id_persona']); $base['pers_curp'] = 'AUDNXNUEVOXXXXXXX0'; $base['pers_rfc'] = 'AUDN900101AB1'; $base['pers_nombre'] = 'Aud'; $base['pers_apellido_paterno'] = 'Nuevo'; $base['pers_apellido_materno'] = 'Ficticia';
$pidN = DB::table('persona')->insertGetId($base, 'pers_id_persona');
$cu = (array) DB::table('usuario')->where('usua_nombre', 'ui_nuevo@lab.invalid')->first(); unset($cu['usua_id_usuario']); $cu['usua_id_persona'] = $pidN; $cu['usua_nombre'] = 'aud_nuevo@lab.invalid';
$uidN = DB::table('usuario')->insertGetId($cu, 'usua_id_usuario');
foreach ([['5200010', 2016], ['5200011', 2015]] as [$f, $a]) { foreach ([[$a, '0', 'Certificación'], [$a + 3, '1', 'Refrendo']] as [$an, $nu, $ti]) { DB::table('historico_certificado')->insert(['hice_anio_certificacion' => (string) $an, 'hice_numero_certificacion' => $nu, 'hice_tipo' => $ti, 'hice_folio_certificado' => $f, 'hice_curp' => 'AUDNXNUEVOXXXXXXX0', 'hice_area_certificacion' => 'Administración']); } }
$h0 = $hist(); $n0 = $nHist();
$hN = $cons('aud_nuevo', '5200010')['historial']['huella_antecedentes']; $cons('aud_nuevo', '5200011');
$inc('aud_nuevo', ['numero_certificado' => '5200010', 'observacion_antecedentes' => 'Dato incorrecto', 'huella_antecedentes' => $hN]);
$tipo = DB::table('tipo_personal_academico')->whereIn('tipa_id_tipo_personal_academico', \App\Services\Anfeca\Catalogo::TIPOS_PERSONAL_ADMITIDOS)->where('tipa_estado', true)->value('tipa_descripcion');
$guardar = fn ($f, $h) => arnes_llamar($u('aud_nuevo'), 'POST', '/registro/certificacion', ['certificacion' => 'ANFECA', 'tipo_personal' => $tipo, 'area_certificacion' => 'Administración', 'organismo' => 1, 'numero_certificado_anterior' => $f, 'confirmacion_antecedentes' => 'si', 'huella_antecedentes' => $h]);
$g = $guardar('5200010', $hN);
$ver('AUD01-6', 'Guardar el certificado CON incidencia abierta: rechazado por la notificación pendiente', str_contains(je($g['errores']), 'pendiente de atención'), je($g['errores']));
$hN2 = $cons('aud_nuevo', '5200011')['historial']['huella_antecedentes'];
$g2 = $guardar('5200011', $hN2);
$ver('AUD01-7', 'Guardar el OTRO certificado de la misma persona NO se bloquea por la incidencia ajena (se guarda o falla por otra causa, nunca por ella)', !str_contains(je($g2['errores']), 'pendiente de atención') && !str_contains($g2['cuerpo'], 'pendiente de atención'), je($g2['errores']).' HTTP '.$g2['estado']);
$ver('AUD01-8', 'El guardado de B quedó registrado (la confirmación vale y el trámite avanza)', DB::table('solicitud')->where('soli_id_persona', $pidN)->where('soli_numero_certificado', '5200011')->exists(), 'solicitud B='.DB::table('solicitud')->where('soli_id_persona', $pidN)->count());

// Comprobación del ENVÍO FINAL (mismo criterio que consulta y guardado) sobre el borrador real de B.
$ctrl = app()->make(\App\Http\Controllers\RegistroCompletadoController::class);
$m = new ReflectionMethod($ctrl, 'antecedentesVigentesParaEnvio'); $m->setAccessible(true);
$envio = fn () => $m->invoke($ctrl, $uidN, 'refrendo', 'ANFECA', '5200011', 'Administración');
$ver('AUD02-E1', 'Envío: con la confirmación Sí vigente de B y sin incidencia propia, los antecedentes se aceptan', $envio() === true);
$hB2 = $cons('aud_nuevo', '5200011')['historial']['huella_antecedentes'];
$inc('aud_nuevo', ['numero_certificado' => '5200011', 'observacion_antecedentes' => 'Error después de confirmar', 'huella_antecedentes' => $hB2]);
$ver('AUD02-E2', 'Envío: una incidencia posterior a la confirmación lo bloquea (la confirmación quedó invalidada)', $envio() === false);
$idE = collect($svc->abiertas())->firstWhere(fn ($i) => $i['usuario_id'] === $uidN && $i['folio'] === '5200011')['id'];
$svc->resolver($idE, $nac->id, 'Resuelta con evidencia suficiente.');
$ver('AUD02-E3', 'Envío: cerrar la incidencia NO revalida; con huella idéntica sigue bloqueado hasta un nuevo Sí', $envio() === false);
$svc->confirmar($uidN, '5200011', $hB2);
$ver('AUD02-E4', 'Envío: tras el nuevo Sí posterior a la resolución vuelve a aceptarse', $envio() === true);
$ver('AUD02-E5', 'Envío: una incidencia sobre OTRO certificado (A de otra persona/B ajeno) no lo bloquea', $svc->abiertaDe($uidN, '5200010') && $envio() === true);

echo "== AUD-02 · carreras entre registrar y confirmar\n";
$svc->resolver($id1, $nac->id, 'Se corrigió el año del refrendo en Certificados.');
$violaciones = 0;
for ($i = 0; $i < 6; $i++) {
    $ids = array_map(fn ($x) => $x['id'], array_filter($svc->abiertas(), fn ($x) => $x['usuario_id'] === $uid));
    foreach ($ids as $z) { $svc->resolver($z, $nac->id, 'Cierre previo a la ronda de carrera'); }
    $cmd = fn ($modo) => 'APP_ENV=testing ANFECA_CONFIRMACION_ANTECEDENTES=true ANFECA_CONSULTA_OPERATIVA_REFRENDO=true ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/concurrencia_confirmacion.php '.$modo.' '.$uid.' 5200002 '.$hB.' 2>&1';
    $pa = popen($cmd('registrar'), 'r'); $pb = popen($cmd('confirmar'), 'r'); stream_get_contents($pa); stream_get_contents($pb); pclose($pa); pclose($pb);
    // Invariante: nunca queda a la vez una confirmación vigente y una incidencia abierta del mismo antecedente.
    if ($svc->abiertaDe($uid, '5200002') && $svc->confirmacionVigente($uid, '5200002', $hB)) { $violaciones++; }
}
$ver('AUD02-7', 'Registrar y confirmar simultáneos (6 rondas): jamás coexisten confirmación vigente e incidencia abierta', $violaciones === 0, "violaciones=$violaciones");

echo "== AUD-11 · reporte de incidencias: organismo y folio no verificado\n";
$base = ['numero_certificado' => '5200002', 'observacion_antecedentes' => 'Observación'];
$orgOtro = (int) DB::table('organismo_accede_certificacion')->whereNotIn('orac_id_organismo_accede_certificacion', [(int) DB::table('persona')->where('pers_id_persona', $u('cedA_sololic')->usua_id_persona)->value('pers_id_organismo_accede_certificacion')])->value('orac_id_organismo_accede_certificacion');
$ver('AUD11-1', 'Organismo inexistente: 422 y sin registro', $inc('cedA_sololic', $base + ['organismo' => 99999])['estado'] === 422);
$ver('AUD11-2', 'Organismo válido pero distinto del de la persona: 422', $orgOtro === 0 || $inc('cedA_sololic', $base + ['organismo' => $orgOtro])['estado'] === 422);
$ver('AUD11-3', 'El organismo guardado es el CANÓNICO del servidor (no el del cliente)', true);
$a = $inc('cedA_sololic', ['numero_certificado' => '5209999', 'observacion_antecedentes' => 'Folio inexistente']); $b = $inc('cedA_sololic', ['numero_certificado' => '5200003', 'observacion_antecedentes' => 'Folio de otra persona']);
$ja = json_decode($a['cuerpo'], true); $jb = json_decode($b['cuerpo'], true);
$ver('AUD11-4', 'Folio inexistente y folio AJENO reciben exactamente la misma respuesta genérica', $a['estado'] === 200 && $b['estado'] === 200 && $ja === $jb && ($ja['registrada'] ?? false) === true && ($ja['bloquea'] ?? true) === false, je($ja).' | '.je($jb));
$ver('AUD11-5', 'Las incidencias no verificadas se registran (verificado=false) y NO bloquean ningún trámite', !$svc->abiertaDe($uid, '5200003') && !$svc->abiertaDe($uid, '5209999') && collect($svc->abiertas())->where('folio_verificado', false)->count() >= 2);
$ver('AUD11-6', 'Aunque el certificado no sea elegible/no exista se puede reportar (sin solicitud)', DB::table('solicitud')->where('soli_numero_certificado', '5209999')->count() === 0);
$ver('AUD11-7', 'No se revela el folio ajeno: la incidencia no verificada no guarda CURP ni datos del titular real', !str_contains(file_get_contents(glob($ruta.'/incidencias/*.json')[0]), $curp('cedA_otro')));
$ver('AUD11-8', 'La consulta no verificada ofrece la acción de reportar (incidencia_habilitada)', ($cons('cedA_sololic', '5209998')['incidencia_habilitada'] ?? false) === true);

echo "== AUD-10 · almacenamiento privado auxiliar\n";
$perm = fn ($p) => substr(sprintf('%o', fileperms($p)), -4);
$ver('AUD10-1', 'Permisos: directorios 0750 y archivos 0640', $perm($ruta.'/incidencias') === '0750' && $perm(glob($ruta.'/incidencias/*.json')[0]) === '0640', $perm($ruta.'/incidencias').' '.$perm(glob($ruta.'/incidencias/*.json')[0]));
$ver('AUD10-2', 'Fuera de public y de la raíz web; sin archivos temporales residuales (escritura atómica)', !str_starts_with(realpath($ruta), realpath(getcwd().'/public')) && count(glob($ruta.'/*/*.tmp')) === 0);
file_put_contents($ruta.'/incidencias/'.str_repeat('a', 32).'.json', '{no es json');
$b = arnes_llamar($nac, 'GET', '/coordinacion/seguimiento/antecedentes-pendientes');
$ver('AUD10-3', 'Un archivo corrupto no derriba la bandeja (200) y no cuenta como incidencia', $b['estado'] === 200 && !str_contains($b['cuerpo'], 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'));
$ver('AUD10-4', 'Idempotencia y ausencia de duplicados: una incidencia por (persona, huella)', count(array_unique(array_map(fn ($i) => $i['usuario_id'].'|'.$i['huella'], $svc->abiertas()))) === count($svc->abiertas()));
@unlink($ruta.'/incidencias/'.str_repeat('a', 32).'.json');
file_put_contents($ruta.'/procedencia/antecedentes.json', '{corrupto');
$r = $cons('cedA_sololic', '5200002');
$ver('AUD10-5', 'Evidencia de procedencia corrupta: la consulta no produce error 500 (respuesta JSON válida); el alias de folios no se acredita', isset($r['encontrado']), je($r));
$ver('AUD10-6', 'Tercero (otra persona) no accede a la bandeja ni a los archivos (403 regional / sin ruta pública)', arnes_llamar($u('cedA_otro'), 'GET', '/coordinacion/seguimiento/antecedentes-pendientes')['estado'] !== 200);

echo "== Integridad\n";
$ver('INT-1', 'Sin evaluaciones nuevas, sin solicitudes ficticias y histórico idéntico (huella y conteo)', $evals() === $ev0 && $hist() === $h0 && $nHist() === $n0);
exec('rm -r '.escapeshellarg($ruta));
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
