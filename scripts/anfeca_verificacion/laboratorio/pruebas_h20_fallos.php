<?php
// ANFECA · H-20 · MATRIZ DE FALLOS Y RECUPERACIÓN de EtapasSolicitud (PostgreSQL + sistema de archivos REALES, procesos reales,
// kill -9 real). Solo laboratorio con datos sintéticos. Requiere ANFECA_ETAPAS_JSON=true y ANFECA_ALMACEN_PRIVADO propio.
use App\Services\Anfeca\AlmacenPrivado;
use App\Services\Anfeca\EtapasSolicitud;
use App\Services\Anfeca\Tramites;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-112s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$almacen = app(AlmacenPrivado::class); $e = app(EtapasSolicitud::class);
$ruta = rtrim((string) config('anfeca_8088.almacen_privado'), '/');
$hijo = function (string $modo, int $s, string $etapa) use ($ruta): array {
    $cmd = 'APP_ENV=testing ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/h20_hijo.php '.$modo.' '.$s.' '.$etapa.' 2>/dev/null';
    exec($cmd, $salida, $rc);

    return ['salida' => trim(implode("\n", $salida)), 'rc' => $rc];
};
$archivo = fn (int $s) => is_file("$ruta/etapas/s$s.json") ? json_decode(file_get_contents("$ruta/etapas/s$s.json"), true) : null;
$libres = DB::table('solicitud as s')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as x')->whereColumn('x.esso_id_solicitud', 's.soli_id_solicitud')->whereIn('x.esso_siglas', ['RF', 'FA', 'DP', 'CA']))
    ->orderBy('soli_id_solicitud')->pluck('soli_id_solicitud')->map(fn ($x) => (int) $x)->all();
// FIXTURE DE LABORATORIO: si faltan solicitudes sin etapas, se clonan filas de SOLICITUD (datos sintéticos) con folio nuevo.
while (count($libres) < 14) {
    $molde = (array) DB::table('solicitud')->where('soli_id_solicitud', $libres[0])->first(); $nuevoId = (int) DB::selectOne("select nextval(pg_get_serial_sequence('solicitud','soli_id_solicitud')) as i")->i;
    DB::table('solicitud')->insert(array_merge($molde, ['soli_id_solicitud' => $nuevoId, 'soli_folio_solicitud' => $nuevoId])); $libres[] = $nuevoId;
}
$ver('H20-00', 'Prerrequisitos: persistencia JSON activa con testigo de commit y solicitudes libres', EtapasSolicitud::activa() && count($libres) >= 14, 'libres='.count($libres).' php='.PHP_VERSION);
$filas16 = fn () => DB::table('estado_solicitud')->whereIn('esso_id_c_estado_solicitud', [1, 2, 3, 4, 5, 6])->count();
$antes16 = $filas16(); $sol = array_values($libres);

echo "== Operación normal e idempotencia\n";
$s = $sol[0]; $r = $hijo('normal', $s, 'FA'); $a = $archivo($s);
$ver('H20-F01', 'Commit normal: evidencia confirmada con fecha/hora, sin filas nuevas en los IDs 1-6', $r['rc'] === 0 && ($a['etapas']['FA']['estado'] ?? '') === 'confirmada' && $e->tiene($s, 'FA') && $filas16() === $antes16 && $e->estado($s, 'FA')['origen'] === 'nueva');
$fecha1 = $e->estado($s, 'FA')['fecha'].' '.$e->estado($s, 'FA')['hora']; sleep(1);
$hijo('normal', $s, 'FA'); $a2 = $archivo($s);
$ver('H20-F02', 'Idempotente: repetir NO duplica ni cambia la fecha/hora original', ($e->estado($s, 'FA')['fecha'].' '.$e->estado($s, 'FA')['hora']) === $fecha1 && count($a2['etapas']) === 1 && ($a2['etapas']['FA']['operacion'] ?? 1) === ($a['etapas']['FA']['operacion'] ?? 2));
$ver('H20-F02b', 'El archivo no contiene datos personales (solo ids, etapa, fechas, operación y huella)', !preg_match('/curp|rfc|nombre|correo|@/i', json_encode($a2)));
$h = (int) DB::table('estado_solicitud')->where('esso_siglas', 'FA')->orderBy('esso_id_solicitud')->value('esso_id_solicitud');
$filasAntes = DB::table('estado_solicitud')->where('esso_id_solicitud', $h)->count(); $est = $e->estado($h, 'FA');
$hijo('normal', $h, 'FA');
$ver('H20-F03', 'Histórico: el evento FA existente se reconoce (origen histórica), no se modifica y no se crea JSON', $est['estado'] === 'confirmada' && $est['origen'] === 'historica' && $archivo($h) === null && DB::table('estado_solicitud')->where('esso_id_solicitud', $h)->count() === $filasAntes);

echo "== Rollback y fallos de escritura\n";
$s = $sol[1]; $hijo('rollback', $s, 'DP'); $a = $archivo($s);
$antes = ($a['etapas']['DP']['estado'] ?? 'sin');
$ver('H20-F04', 'Rollback de PostgreSQL: la evidencia pendiente NO cuenta como autorización', $antes === 'pendiente' && !$e->tiene($s, 'DP'));
$ver('H20-F04b', 'La lectura resuelve por el testigo (aborted) y la descarta; nunca se confirma', ($e->estado($s, 'DP')['estado'] === 'ausente') && ($archivo($s)['etapas']['DP']['estado'] ?? '') === 'descartada');
$s = $sol[2]; $marca = DB::table('solicitud')->where('soli_id_solicitud', $s)->value('soli_fecha_registro_solicitud');
$base = config('anfeca_8088.almacen_privado'); config(['anfeca_8088.almacen_privado' => '/proc/h20_sin_almacen']);
$lanzo = false;
try { DB::transaction(function () use ($s, $e) { DB::table('solicitud')->where('soli_id_solicitud', $s)->update(['soli_fecha_registro_solicitud' => '2001-01-01']); $e->registrar($s, 'CA'); }); } catch (Throwable) { $lanzo = true; }
config(['anfeca_8088.almacen_privado' => $base]);
$ver('H20-F05', 'Almacenamiento no disponible: la operación FALLA y se revierte TODO (ni evidencia ni cambios relacionales)', $lanzo && DB::table('solicitud')->where('soli_id_solicitud', $s)->value('soli_fecha_registro_solicitud') === $marca && !$e->tiene($s, 'CA'));

echo "== Interrupción del proceso (kill -9 real)\n";
$s = $sol[3]; $hijo('crash_antes', $s, 'FA'); $a = $archivo($s);
$ver('H20-F06', 'Muerte ANTES del commit: queda evidencia pendiente y NO se confirma', ($a['etapas']['FA']['estado'] ?? '') === 'pendiente' && !$e->tiene($s, 'FA'));
$rec = $e->recuperar(true);
$ver('H20-F06b', 'Recuperación: PostgreSQL declara «aborted»; la evidencia se descarta (nunca confirmada)', ($archivo($s)['etapas']['FA']['estado'] ?? '') === 'descartada' && !$e->tiene($s, 'FA'), json_encode($rec));
$s = $sol[4]; $hijo('crash_despues', $s, 'FA'); $a = $archivo($s);
$ver('H20-F07', 'Muerte DESPUÉS del commit y antes de confirmar: el JSON sigue pendiente en disco', ($a['etapas']['FA']['estado'] ?? '') === 'pendiente');
$ver('H20-F07b', 'Reinicio/lectura: PostgreSQL declara «committed»; se confirma con la fecha y hora ORIGINALES (inequívoco aunque no haya cambios relacionales)', $e->tiene($s, 'FA') && ($archivo($s)['etapas']['FA']['estado'] ?? '') === 'confirmada' && ($archivo($s)['etapas']['FA']['fecha'] ?? '') === $a['etapas']['FA']['fecha'] && ($archivo($s)['etapas']['FA']['hora'] ?? '') === $a['etapas']['FA']['hora']);
$s = $sol[5]; $r = $hijo('confirmacion_falla', $s, 'CA'); $a = $archivo($s);
$ver('H20-F08', 'Fallo al confirmar el JSON tras el commit: la operación NO se pierde (queda pendiente recuperable)', $r['rc'] === 0 && ($a['etapas']['CA']['estado'] ?? '') === 'pendiente');
@rmdir($almacen->ruta("etapas/s$s.json").'.lock');
$ver('H20-F08b', 'Restablecido el almacén, la lectura confirma por el testigo de PostgreSQL', $e->tiene($s, 'CA') && ($archivo($s)['etapas']['CA']['estado'] ?? '') === 'confirmada');

echo "== Concurrencia\n";
$s = $sol[6]; $procesos = []; for ($i = 0; $i < 6; $i++) { $procesos[] = popen('APP_ENV=testing ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/h20_hijo.php concurrente '.$s.' DP 2>/dev/null', 'r'); }
$sal = ''; foreach ($procesos as $p) { $sal .= stream_get_contents($p); pclose($p); } $a = $archivo($s);
$ver('H20-F09', '6 procesos simultáneos sobre la misma solicitud y etapa: UNA sola evidencia confirmada y 6 respuestas correctas', substr_count($sal, 'ok') === 6 && count($a['etapas']) === 1 && ($a['etapas']['DP']['estado'] ?? '') === 'confirmada', trim($sal));
$s1 = $sol[7]; $procesos = []; foreach (['FA', 'DP', 'CA', 'RF'] as $et) { $procesos[] = popen('APP_ENV=testing ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/h20_hijo.php concurrente '.$s1.' '.$et.' 2>/dev/null', 'r'); }
foreach ($procesos as $p) { stream_get_contents($p); pclose($p); } $a = $archivo($s1);
$ver('H20-F09b', 'Etapas distintas en paralelo sobre la misma solicitud: las cuatro se conservan (sin pérdida por lectura-modificación-escritura)', count($a['etapas'] ?? []) === 4 && collect($a['etapas'])->every(fn ($x) => $x['estado'] === 'confirmada'));

echo "== Transacción abierta y reinicio\n";
$s = $sol[8]; $p = popen('APP_ENV=testing ANFECA_ETAPAS_JSON=true ANFECA_ALMACEN_PRIVADO='.escapeshellarg($ruta).' php scripts/anfeca_verificacion/laboratorio/h20_hijo.php abierta '.$s.' FA 2>/dev/null', 'r'); sleep(3);
$mientras = $e->estado($s, 'FA')['estado'];
$ver('H20-F10', 'Mientras la transacción sigue abierta («in progress») la evidencia NO cuenta', $mientras === 'en_curso' && !$e->tiene($s, 'FA'), $mientras);
stream_get_contents($p); pclose($p);
$ver('H20-F10b', 'Al revertirse, se descarta', !$e->tiene($s, 'FA') && $e->estado($s, 'FA')['estado'] === 'ausente');

echo "== Corrupción y manipulación\n";
$s = $sol[9]; $hijo('normal', $s, 'DP'); $f = "$ruta/etapas/s$s.json"; $orig = file_get_contents($f);
file_put_contents($f, substr($orig, 0, intdiv(strlen($orig), 2)));
$lanzo = false; try { DB::transaction(fn () => $e->registrar($s, 'CA')); } catch (Throwable) { $lanzo = true; }
$ver('H20-F11', 'JSON truncado: se detecta («corrupta»), no se confirma y NO se sobrescribe en silencio', $e->estado($s, 'DP')['estado'] === 'corrupta' && $lanzo && file_get_contents($f) === substr($orig, 0, intdiv(strlen($orig), 2)));
$d = json_decode($orig, true); $d['etapas']['DP']['fecha'] = '2020-01-01'; file_put_contents($f, json_encode($d));
$ver('H20-F12', 'Entrada alterada a mano (huella no coincide): se detecta y no se acepta', $e->estado($s, 'DP')['estado'] === 'corrupta');
$ver('H20-F12b', 'Con JSON corrupto el evento HISTÓRICO sigue reconociéndose', (function () use ($h, $ruta, $e) { @mkdir("$ruta/etapas", 0750, true); file_put_contents("$ruta/etapas/s$h.json", '{roto'); $x = $e->estado($h, 'FA')['estado'] === 'confirmada'; @unlink("$ruta/etapas/s$h.json"); return $x; })());
file_put_contents($f, $orig);

echo "== Respaldo y restauración\n";
$bd = (string) config('database.connections.pgsql.database'); $copia = $bd.'_rest'; $P = 'psql -h '.config('database.connections.pgsql.host').' -p '.config('database.connections.pgsql.port').' -U postgres -q';
$conn = '-h '.config('database.connections.pgsql.host').' -p '.config('database.connections.pgsql.port').' -U postgres';
exec("$P -c \"DROP DATABASE IF EXISTS $copia\" -c \"CREATE DATABASE $copia\" 2>&1");
exec("pg_dump $conn $bd 2>/dev/null | psql $conn -q $copia 2>&1");   // RESPALDO Y RESTAURACIÓN reales (pg_dump | psql) en el instante T0: otra OID y xids nuevos
$s = $sol[10]; $hijo('normal', $s, 'FA');   // autorización POSTERIOR al respaldo
$s11 = $sol[11]; $hijo('crash_despues', $s11, 'DP');   // pendiente (commit hecho) POSTERIOR al respaldo
$molde = (array) DB::table('solicitud')->where('soli_id_solicitud', $sol[0])->first(); $posterior = (int) DB::selectOne("select nextval(pg_get_serial_sequence('solicitud','soli_id_solicitud')) as i")->i;
DB::table('solicitud')->insert(array_merge($molde, ['soli_id_solicitud' => $posterior, 'soli_folio_solicitud' => $posterior])); $hijo('normal', $posterior, 'FA');   // solicitud creada y autorizada DESPUÉS del respaldo
$cambiar = function (string $nombre) { config(['database.connections.pgsql.database' => $nombre]); DB::purge('pgsql'); DB::reconnect('pgsql'); EtapasSolicitud::olvidarSondeo(); };
$cambiar($copia);
$tieneHist = $e->estado($h, 'FA')['estado'] === 'confirmada';
$ver('H20-F13', 'Restauración COORDINADA (base y almacén del mismo instante): lo confirmado sigue confirmado', $e->tiene($sol[0], 'FA') && $tieneHist);
$ver('H20-F14', 'Base restaurada A UN PUNTO ANTERIOR con almacén posterior: el pendiente de otra base queda «ambigua» y NO se confirma', in_array($e->estado($s11, 'DP')['estado'], ['ambigua', 'ausente'], true) && !$e->tiene($s11, 'DP'), $e->estado($s11, 'DP')['estado']);
$rec = $e->recuperar(true);
$ver('H20-F14b', 'La recuperación sobre la base restaurada reporta evidencia huérfana y ambigua y NO confirma nada', $rec['huerfanas'] >= 1 && $rec['ambiguas'] >= 1 && $rec['confirmadas'] === 0 && !$e->tiene($s11, 'DP'), json_encode($rec));
$cambiar($bd); exec("$P -c \"DROP DATABASE IF EXISTS $copia\" 2>&1");

echo "== Integridad global\n";
$ver('H20-F15', 'Tras toda la matriz NO hay filas nuevas con los IDs 1 al 6 de C_ESTADO_SOLICITUD', $filas16() === $antes16, "antes=$antes16 después=".$filas16());
$ver('H20-F16', 'No hay cambios estructurales ni filas nuevas en c_estado_solicitud', DB::table('c_estado_solicitud')->count() === 9);

printf("\nRESUMEN H20-FALLOS: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
