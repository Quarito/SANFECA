<?php
// ANFECA · C5 · Pruebas de antecedentes operativos y transferencia individual (kernel de Laravel + PostgreSQL de
// LABORATORIO, datos ficticios). No es un componente de instalación. Uso: APP_ENV=testing php <este archivo>
// Repetible: recrear la base de laboratorio desde su plantilla antes de cada corrida.
// El laboratorio relaja la nulabilidad de certificado.cert_id_evaluacion SOLO en su copia, para probar el camino que
// en una base estricta se detiene con «impedimento_estructural».
use App\Models\Cuenta;
use App\Services\Anfeca\PersistenciaAntecedentes;
use App\Services\Anfeca\ProcedenciaCertificados;
use App\Services\Anfeca\AlmacenPrivado;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
$app = arnes_arrancar();
$ruta = sys_get_temp_dir().'/anfeca_c5_'.getmypid();
config(['anfeca_8088.almacen_privado' => $ruta]);

$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, $d); };
$cuenta = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$per = app(PersistenciaAntecedentes::class);
$cert = fn () => DB::table('certificado')->count();
$ref = fn () => DB::table('refrendo_certificado')->count();
$hist = fn () => md5(json_encode(DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get()));
$ins = fn (array $f) => DB::table('historico_certificado')->insert($f + ['hice_nombre' => null, 'hice_apaterno' => null, 'hice_amaterno' => null, 'hice_area_certificacion' => 'Área ficticia']);
$fila = fn ($anio, $num, $tipo, $folio, $curp) => ['hice_anio_certificacion' => (string) $anio, 'hice_numero_certificacion' => (string) $num, 'hice_tipo' => $tipo, 'hice_folio_certificado' => (string) $folio, 'hice_curp' => $curp];
$curp = fn (string $c) => DB::table('persona as p')->join('usuario as u', 'u.usua_id_persona', '=', 'p.pers_id_persona')->where('u.usua_nombre', "$c@lab.invalid")->value('p.pers_curp');

// Datos ficticios (idempotentes)
if (!DB::table('historico_certificado')->where('hice_folio_certificado', '5100001')->exists()) {
    $ins($fila(2017, 0, 'Certificación', 5100001, $curp('cedA_valida'))); $ins($fila(2020, 1, 'Refrendo', 5100001, $curp('cedA_valida')));
    $ins($fila(2018, 0, 'Certificación', 5100002, $curp('cedA_otro'))); $ins($fila(2021, 1, 'Refrendo', 5100002, $curp('cedA_otro'))); $ins($fila(2024, 2, 'Refrendo', 5100002, $curp('cedA_otro')));
    $ins($fila(2017, 0, 'Certificación', 5100003, $curp('cedA_manual'))); $ins($fila(2020, 1, 'Refrendo', 5100003, $curp('cedA_manual'))); $ins($fila(2020, 1, 'Refrendo', 5100003, $curp('cedA_manual')));
}
$h0 = $hist();

echo "== Compuerta estructural (defensa): una base que DIFIERE del modelo institucional (cert_id_evaluacion NOT NULL, simulada) no recibe antecedentes\n";
DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion SET NOT NULL');   // laboratorio: simula una base no conforme (el modelo institucional vigente admite NULL, N-01)
$r = $per->transferirIndividual($cuenta('cedA_valida')->id);
$ver('C5-01', 'Base no conforme al modelo (NOT NULL simulado): impedimento_estructural y NO se escribe nada', $r['estado'] === 'impedimento_estructural' && $cert() === 0 && !is_dir($ruta), $r['motivo'] ?? '');
DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL');   // vuelve al modelo institucional
$ver('C5-02', 'Base conforme al modelo institucional (cert_id_evaluacion admite NULL): la estructura es apta para la transferencia', $per->estructuraAptaParaTransferencia()['apta']);

echo "== Transferencia individual\n";
$r = $per->transferirIndividual($cuenta('cedA_valida')->id);
$res = collect($r['resultados'])->keyBy('folio');
$ver('C5-03', 'Titular autorizado: folio propio transferido; anomalía sin apto', ($res['5100001']['estado'] ?? '') === 'transferido', json_encode($r['resultados']));
$ver('C5-04', 'certificado:1, refrendo_certificado:1 con rece_id_evaluacion NULL; art13=false y art14=NULL (no acreditado)', $cert() === 1 && $ref() === 1
    && DB::table('refrendo_certificado')->whereNull('rece_id_evaluacion')->whereNull('rece_art14')->where('rece_art13', false)->count() === 1);
$ver('C5-05', 'historico_certificado no se modificó', $hist() === $h0);
$idc = (int) $res['5100001']['certificado_id'];
$ver('C5-06', 'Evidencia de procedencia confirmada y consultable', ($o = app(ProcedenciaCertificados::class)->consultar($idc)) !== null && $o['folio_historico'] === '5100001', json_encode($o));
$r2 = $per->transferirIndividual($cuenta('cedA_valida')->id);
$ver('C5-07', 'Idempotente: segundo intento reconoce el existente y no duplica', collect($r2['resultados'])->firstWhere('folio', '5100001')['estado'] === 'existente_no_modificado' && $cert() === 1 && $ref() === 1);
$r3 = $per->transferirIndividual($cuenta('cedA_otro')->id);
$ver('C5-08', 'Otro titular: solo transfiere sus folios (2 refrendos) sin tocar los ajenos', $cert() === 2 && $ref() === 3 && DB::table('certificado')->where('cert_folio', '5100002')->exists());
$ver('C5-09', 'Registro con refrendo duplicado: no_apto y sin inserciones', collect($per->transferirIndividual($cuenta('cedA_manual')->id)['resultados'])->firstWhere('folio', '5100003')['estado'] === 'no_apto' && $cert() === 2);
$u = $cuenta('cedA_manual'); $estatusOriginal = $u->usua_estatus; DB::table('usuario')->where('usua_id_usuario', $u->id)->update(['usua_estatus' => 'ACTIVO']);
$ver('C5-10', 'Cuenta sin datos autorizados: no_autorizado', $per->transferirIndividual($u->id)['estado'] === 'no_autorizado');
DB::table('usuario')->where('usua_id_usuario', $u->id)->update(['usua_estatus' => $estatusOriginal]);
$ver('C5-11', 'Identidad inexistente: no_autorizado', $per->transferirIndividual(999999)['estado'] === 'no_autorizado');

echo "== Atomicidad PostgreSQL + evidencia privada\n";
$ins($fila(2019, 0, 'Certificación', 5100004, $curp('cedA_enviada')));
$h0 = $hist();   // la huella de referencia incluye el histórico ficticio recién sembrado
$antes = [$cert(), $ref()];
config(['anfeca_8088.almacen_privado' => '/proc/no_escribible/anfeca']);
$r = $per->transferirIndividual($cuenta('cedA_enviada')->id);
$ver('C5-12', 'Falla de la evidencia privada ⇒ la transacción se revierte, nada queda en PostgreSQL', collect($r['resultados'])->firstWhere('folio', '5100004')['estado'] === 'error_revertido' && [$cert(), $ref()] === $antes);
config(['anfeca_8088.almacen_privado' => $ruta]);
$r = $per->transferirIndividual($cuenta('cedA_enviada')->id);
$ver('C5-13', 'Recuperada la evidencia, el reintento transfiere sin duplicar', collect($r['resultados'])->firstWhere('folio', '5100004')['estado'] === 'transferido' && $cert() === $antes[0] + 1);

echo "== Conciliación de pendientes\n";
$almacen = app(AlmacenPrivado::class); $pro = app(ProcedenciaCertificados::class);
$id4 = (int) DB::table('certificado')->where('cert_folio', '5100004')->value('cert_id_certificado');
$d = $almacen->leer(ProcedenciaCertificados::ARCHIVO);
foreach ($d['antecedentes'] as &$a) { if ((int) $a['certificado']['cert_id_certificado'] === $id4) { $a['estado'] = 'pendiente'; } } unset($a);
$d['antecedentes'][] = ['folio' => '5100099', 'persona_id' => 1, 'estado' => 'pendiente', 'origen' => 'historico_certificado', 'certificado' => ['cert_id_certificado' => 987654, 'cert_anio' => '2019'], 'historicos' => [], 'refrendos' => []];
$almacen->escribir(ProcedenciaCertificados::ARCHIVO, $d);
$ver('C5-14', 'Evidencia «pendiente» NO acredita procedencia', $pro->consultar($id4) === null);
$abortado = false; try { $pro->resolverFolio('5100004'); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $abortado = $e->getStatusCode() === 409; }
$ver('C5-15', 'Certificado con evidencia pendiente ⇒ «requiere revisión» (409), no se usa', $abortado);
$c = $pro->conciliarPendientes();
$ver('C5-16', 'conciliarPendientes confirma el existente y descarta el huérfano', $c['confirmados'] === 1 && $c['descartados'] === 1 && $pro->consultar($id4) !== null, json_encode($c));
$ver('C5-17', 'conciliarPendientes es idempotente', array_sum($pro->conciliarPendientes()) === 0);

echo "== Folio corregido administrativamente\n";
$id1 = $idc;
DB::table('certificado')->where('cert_id_certificado', $id1)->update(['cert_folio' => '5109001']);
$ver('C5-18', 'Folio cambiado SIN auditoría confirmada ⇒ procedencia no acreditada', $pro->consultar($id1) === null);
$almacen->escribir(ProcedenciaCertificados::DIRECTORIO_AUDITORIA."/$id1-lab.confirmado.json", ['certificado_id' => $id1, 'fecha' => '2026-01-01T00:00:00', 'cambios' => [['tabla' => 'certificado', 'campo' => 'cert_folio', 'id' => $id1, 'antes' => '5100001', 'despues' => '5109001']]]);
$ver('C5-19', 'Con auditoría confirmada, el folio vigente se acredita desde el original', ($o = $pro->consultar($id1)) !== null && $o['folio_operativo'] === '5109001' && $o['folio_historico'] === '5100001');
$n = $cert(); $r = $per->transferirIndividual($cuenta('cedA_valida')->id);
$ver('C5-20', 'Tras la corrección, el reintento NO duplica el antecedente bajo el folio original', collect($r['resultados'])->firstWhere('folio', '5100001')['estado'] === 'existente_no_modificado' && $cert() === $n);

echo "== Higiene del código liberable\n";
$ofensivos = trim(shell_exec('grep -rln "certificacion_anfeca_8097\|OPERACION RESTRINGIDA A PRUEBAS\|exclusiva de pruebas" '.escapeshellarg(getcwd().'/app').' 2>/dev/null'));
$ver('C5-21', 'Sin condiciones ligadas al entorno de pruebas (nombre de base, leyendas) en app/', $ofensivos === '', $ofensivos);
$ver('C5-22', 'historico_certificado intacto al terminar', $hist() === $h0);

exec('rm -r '.escapeshellarg($ruta));
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
exit($fallos ? 1 : 0);
