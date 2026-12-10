<?php
// ANFECA · Fase 17.2 · CIERRE DEFINITIVO · pruebas específicas (laboratorio, datos ficticios) de las observaciones OBS-17.2-01…07:
//  01 manifiesto de versión · 02 nulabilidad institucional de certificado.cert_id_evaluacion (N-01) · 03 diagnóstico de coordinadores inactivos ·
//  05 clasificación de incidencias de persistencia · 07 estado de cuenta ACTIVO/INACTIVO separado de la autorización de datos.
// (04 persistencia: scripts/operacion/persistencia, probados por pruebas_f172_persistencia.sh; 06 presentación: navegador.)
use App\Models\Cuenta;
use App\Services\Admin\CuentasAdmin;
use App\Services\Admin\PanelTecnico;
use App\Services\Admin\VersionCandidato;
use App\Services\Anfeca\Autenticacion\DiagnosticoAcceso;
use App\Services\Anfeca\AutorizacionDatos;
use App\Services\Coordinacion\AlcanceZona;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/ayuda_admin_tecnico.php';
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-9s | %-124s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, mb_substr($detalle, 0, 220));
};
$raiz = getcwd();
$buf = function (string $cmd, array $args = []) { $b = new Symfony\Component\Console\Output\BufferedOutput(); $c = Artisan::call($cmd, $args, $b); return [$c, $b->fetch()]; };

// ============================================================================================ OBS-01 · manifiesto de versión
echo "== OBS-17.2-01 · identificación del candidato\n";
$tmp = sys_get_temp_dir().'/f172cd_'.bin2hex(random_bytes(4)); mkdir($tmp);
foreach (['app/Servicio.php' => "<?php // a\n", 'config/x.php' => "<?php return [];\n", 'routes/web.php' => "<?php\n", 'resources/js/a.js' => "x\n", 'public/build/manifest.json' => "{}\n", 'public/build/assets/a-1.js' => "var a=1;\n", 'composer.json' => "{}\n", 'config/institucional/llave_publica_admin.pem' => "PEM-A\n", 'database/referencia_institucional/c.json' => "{}\n"] as $r => $c) {
    @mkdir(dirname("$tmp/$r"), 0777, true); file_put_contents("$tmp/$r", $c);
}
$base0 = base_path(); $sha40 = str_repeat('a', 40); $esq = hash('sha256', 'sql');
$usar = function (callable $f) use ($tmp, $base0) { app()->setBasePath($tmp); try { return $f(); } finally { app()->setBasePath($base0); } };
$e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-01', 'Sin VERSION_CANDIDATO.json: NO IDENTIFICABLE y el detalle indica qué falta y quién lo genera (nunca favorable)', $e['estado'] === 'no_identificable' && str_contains($e['detalle'], 'Falta') && str_contains($e['detalle'], 'generar_version.php'));
file_put_contents("$tmp/VERSION_CANDIDATO.json", json_encode(['producto' => 'ANFECA', 'version' => '1.0.8-rc1-qa', 'commit' => $sha40]));   // formato del empaquetado anterior (sin huella)
$e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-02', 'Manifiesto del empaquetado anterior (sin huella_codigo): NO IDENTIFICABLE con causa explícita; no se declara coincidencia', $e['estado'] === 'no_identificable' && str_contains($e['detalle'], 'huella_codigo'));
unlink("$tmp/VERSION_CANDIDATO.json");
[$c, $o] = $buf('anfeca:version', ['--generar' => true]);   // sin numero/commit: rechazo (no se fabrican identificadores)
$ver('CD01-03', 'No se fabrican identificadores: generar sin --numero/--commit se rechaza', $c !== 0 && !is_file("$tmp/VERSION_CANDIDATO.json"));
$salida = shell_exec('php '.escapeshellarg("$raiz/scripts/operacion/paquete/generar_version.php").' '.escapeshellarg($tmp).' --numero=1.0.9 --commit='.$sha40.' --origen=git-archive --esquema-sha256='.$esq.' --rama=x 2>&1');
$m = json_decode((string) @file_get_contents("$tmp/VERSION_CANDIDATO.json"), true);
$ver('CD01-04', 'El generador del empaquetado (sin Laravel) escribe el manifiesto v2: versión, commit, huella global, huella por archivo, origen y referencia SQL', is_array($m) && $m['version'] === '1.0.9' && $m['commit'] === $sha40 && ($m['esquema_manifiesto'] ?? 0) === 2 && count($m['huellas_archivos']) === $m['archivos'] && ($m['referencia_esquema']['sha256'] ?? '') === $esq && $m['origen_del_arbol'] === 'git-archive', (string) $salida);
$ver('CD01-05', 'public/build forma parte de la huella; la llave pública institucional (la coloca la institución) NO', isset($m['huellas_archivos']['public/build/assets/a-1.js']) && !isset($m['huellas_archivos']['config/institucional/llave_publica_admin.pem']) && isset($m['huellas_archivos']['app/Servicio.php']));
$e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-06', 'Paquete íntegro: identificada; corresponde_exactamente_al_commit = true solo porque el árbol salió de git archive', $e['estado'] === 'identificada' && $e['version'] === '1.0.9' && $e['commit'] === $sha40 && $e['corresponde_exactamente_al_commit'] === true);
file_put_contents("$tmp/config/institucional/llave_publica_admin.pem", "PEM-B-colocada-por-la-institucion\n");
$ver('CD01-07', 'Colocar/cambiar la llave pública institucional no altera la identificación del código', $usar(fn () => VersionCandidato::estado())['estado'] === 'identificada');
file_put_contents("$tmp/app/Servicio.php", "<?php // a MODIFICADO\n");
$e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-08', 'Un archivo alterado: modificada, con el archivo identificado (no se oculta ni se declara idéntico)', $e['estado'] === 'modificada' && in_array('app/Servicio.php', $e['cambios']['modificados'], true) && str_contains($e['detalle'], 'app/Servicio.php'));
app()->setBasePath($tmp); [$c, $o] = $buf('anfeca:version', ['--declarar-ajustes' => true, '--motivo' => 'Parche institucional de prueba']); app()->setBasePath($base0);
$e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-09', 'Ajuste institucional DECLARADO: identificada_con_ajustes (nunca «idéntica al commit»), con el archivo y el motivo registrados', $c === 0 && $e['estado'] === 'identificada_con_ajustes' && is_file("$tmp/VERSION_AJUSTES.json") && str_contains(mb_strtolower($e['detalle']), 'no corresponde exactamente'));
file_put_contents("$tmp/app/Servicio.php", "<?php // a MODIFICADO OTRA VEZ\n");
$ver('CD01-10', 'Un cambio posterior al ajuste declarado (huella distinta) vuelve a ser «modificada»', $usar(fn () => VersionCandidato::estado())['estado'] === 'modificada');
file_put_contents("$tmp/app/Nuevo.php", "<?php\n"); unlink("$tmp/VERSION_AJUSTES.json");
$e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-11', 'Un archivo agregado se informa como agregado', in_array('app/Nuevo.php', $e['cambios']['agregados'], true));
shell_exec('php '.escapeshellarg("$raiz/scripts/operacion/paquete/generar_version.php").' '.escapeshellarg($tmp).' --numero=1.0.9 --commit='.$sha40.' --origen=git-archive --ajuste="Recompilación local de Vite" 2>&1');
$m2 = json_decode((string) file_get_contents("$tmp/VERSION_CANDIDATO.json"), true); $e = $usar(fn () => VersionCandidato::estado());
$ver('CD01-12', 'Un empaquetado con modificaciones institucionales declaradas NUNCA afirma correspondencia exacta con el commit (false) y las lista', $m2['corresponde_exactamente_al_commit'] === false && $m2['modificaciones_institucionales'] === ['Recompilación local de Vite'] && $e['estado'] === 'identificada' && str_contains($e['detalle'], 'Recompilación local de Vite') && $e['corresponde_exactamente_al_commit'] === false);
$ver('CD01-13', 'El constructor del paquete usa el generador con huellas (el manifiesto anterior sin huella ya no se produce)', str_contains((string) file_get_contents("$raiz/scripts/operacion/paquete/construir_paquete_qa.sh"), 'generar_version.php') && !str_contains((string) file_get_contents("$raiz/scripts/operacion/paquete/construir_paquete_qa.sh"), '"clasificacion"'));
shell_exec('rm -rf '.escapeshellarg($tmp));

// ============================================================================================ OBS-02 · nulabilidad institucional (N-01)
echo "== OBS-17.2-02 · certificado.cert_id_evaluacion admite NULL (modelo institucional)\n";
$sql = (string) config('anfeca_8088.esquema_referencia');
$ver('CD02-01', 'La referencia SQL de 38 tablas corresponde al SHA-256 institucional ec95c06f…1774', hash_file('sha256', $sql) === 'ec95c06f75da53a00b65ccaca65ac59eb17789733db78409c4f3308fe64a1774', hash_file('sha256', $sql));
$ver('CD02-02', 'En la referencia, cert_id_evaluacion es «integer» sin NOT NULL; la FK y el índice se conservan', preg_match('/cert_id_evaluacion integer,\n/', file_get_contents($sql)) === 1 && !str_contains(file_get_contents($sql), 'cert_id_evaluacion integer NOT NULL') && str_contains(file_get_contents($sql), 'fk_certific_relations_evaluaci') && str_contains(file_get_contents($sql), 'relationship_36_fk'));
$ver('CD02-03', 'El archivo .sha256 acompañante coincide con el SQL', str_starts_with((string) file_get_contents($sql.'.sha256'), hash_file('sha256', $sql)));
[$c, $o] = $buf('anfeca:verificar-esquema');
$ver('CD02-04', 'La base de laboratorio coincide con la referencia corregida (verificar-esquema: sin diferencias)', $c === 0 && str_contains($o, 'Sin diferencias'), mb_substr(trim($o), -160));
$nul = DB::selectOne("select is_nullable n from information_schema.columns where table_schema='public' and table_name='certificado' and column_name='cert_id_evaluacion'")->n;
$ver('CD02-05', 'La base admite NULL en certificado.cert_id_evaluacion (YES)', $nul === 'YES');
$ver('CD02-06', 'Ninguna variante de nulabilidad está autorizada (lista vacía): la diferencia se reporta, no se tolera', config('anfeca_8088.nulabilidad_autorizada') === []);
$adm = lab_admin_tecnico('f172cd.admin@lab.invalid'); $panel = app(PanelTecnico::class)->auditoria($adm);
$filas = collect($panel['grupos'])->pluck('filas')->flatten(1);
$f1 = $filas->firstWhere('etiqueta', 'certificado.cert_id_evaluacion admite NULL (modelo institucional N-01)');
$ver('CD02-07', 'Auditoría (PanelTecnico): informa «sí (conforme)» en estado ok y ya no lo presenta como aviso ni como NOT NULL', $f1 !== null && $f1['valor'] === 'sí (conforme)' && $f1['estado'] === 'ok' && !str_contains(json_encode($panel), 'lo define NOT NULL'));
$f2 = $filas->firstWhere('etiqueta', 'Certificados históricos sin evaluación (informativo)');
$ver('CD02-08', 'Los certificados históricos sin evaluación se informan sin alarma y no se modifican', $f2 !== null && $f2['estado'] === 'ok');
$persist = app(App\Services\Anfeca\PersistenciaAntecedentes::class);
$ver('CD02-09', 'La compuerta de transferencia declara apta la estructura conforme al modelo', $persist->estructuraAptaParaTransferencia()['apta'] === true);
DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion SET NOT NULL');
$g = $persist->estructuraAptaParaTransferencia(); [$c2, $o2] = $buf('anfeca:verificar-esquema');
$ver('CD02-10', 'Una base NOT NULL (diferente del modelo) se detiene como defensa y el verificador de esquema la REPORTA como diferencia', $g['apta'] === false && str_contains($g['motivo'], 'N-01') && $c2 !== 0, mb_substr(trim($o2), -140));
DB::statement('ALTER TABLE certificado ALTER COLUMN cert_id_evaluacion DROP NOT NULL');
$ver('CD02-11', 'Reglas de evaluación conservadas: primera vez y refrendo ordinario 0–5000, mínimo aprobatorio 2000; artículos 13/14 sin puntuación (pendiente de dictamen)', App\Services\Coordinacion\EvaluacionNumerica::minimo() === 2000 && App\Services\Coordinacion\EvaluacionNumerica::maximo() === 5000 && App\Services\Coordinacion\EvaluacionNumerica::resultado(1999) === 'No aprobado' && App\Services\Coordinacion\EvaluacionNumerica::resultado(2000) === 'Aprobado' && App\Services\Coordinacion\EvaluacionNumerica::resultado(null) === 'Pendiente');
$cDoc = DB::table('certificado')->whereNull('cert_id_evaluacion')->count(); $eDoc = DB::table('evaluacion')->count();
$ver('CD02-12', 'Esta suite no modificó certificados ni creó evaluaciones (sin evaluaciones ficticias)', DB::table('certificado')->whereNull('cert_id_evaluacion')->count() === $cDoc && DB::table('evaluacion')->count() === $eDoc);

// ============================================================================================ cuentas de prueba
$lim = function () { $p = DB::table('usuario')->where('usua_nombre', 'like', 'f172cd.%')->pluck('usua_id_persona')->all(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f172cd.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete(); };
$lim(); lab_limpiar_tecnicos(); $adm = lab_admin_tecnico('f172cd.admin@lab.invalid'); $n = 0;
$rolId = fn (string $r) => (int) DB::table('rol')->where('rol_nombre', $r)->value('rol_id_rol');
$alta = function (string $k, string $rol, string $estatus = 'ACTIVO', ?int $inst = null) use (&$n, $rolId) {
    $n++;
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F172CD', 'pers_apellido_paterno' => $k, 'pers_curp' => 'FCDX9001010DFXXX'.sprintf('%02d', $n), 'pers_rfc' => 'FCDX900101A'.sprintf('%02d', $n), 'pers_activo' => true, 'pers_id_institucion' => $inst], 'pers_id_persona');
    $correo = "f172cd.$k@lab.invalid";
    $u = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rolId($rol), 'usua_nombre' => $correo, 'usua_contrasenia' => password_hash('Secreta#2026-Lab', PASSWORD_BCRYPT), 'usua_estatus' => $estatus], 'usua_id_usuario');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);

    return [$u, $correo, $p];
};
$instConZona = null;
foreach (DB::table('institucion')->pluck('inst_id_institucion') as $iid) { $pp = DB::table('persona')->insertGetId(['pers_nombre' => 'T', 'pers_apellido_paterno' => 'T', 'pers_curp' => 'ZZZZ900101HDFXXX00', 'pers_rfc' => 'ZZZZ900101ZZ0', 'pers_activo' => true, 'pers_id_institucion' => $iid], 'pers_id_persona'); $r = app(AlcanceZona::class)->resolucionDePersona($pp); DB::table('persona')->where('pers_id_persona', $pp)->delete(); if ($r['zona'] !== null) { $instConZona = (int) $iid; break; } }

// ============================================================================================ OBS-03 · coordinadores inactivos
echo "== OBS-17.2-03 · diagnóstico de coordinadores inactivos\n";
$dg = new DiagnosticoAcceso; $cod = fn ($d) => collect($d['causas'])->pluck('codigo')->all(); $grav = fn ($d, $c) => collect($d['causas'])->firstWhere('codigo', $c)['gravedad'] ?? null;
[, $cInact] = $alta('inact_sinzona', 'coordinador', 'INACTIVO'); [, $cActSin] = $alta('act_sinzona', 'coordinador', 'ACTIVO');
$dI = $dg->de($cInact); $dA = $dg->de($cActSin);
$ver('CD03-01', 'Coordinador INACTIVO sin zona: NO se marca ALCANCE_DE_ZONA_NO_RESUELTO; se informa (info) que es cuenta inactiva por decisión y que su territorio sigue sin resolver', !in_array('ALCANCE_DE_ZONA_NO_RESUELTO', $cod($dI), true) && $grav($dI, 'CUENTA_INACTIVA_ZONA_NO_RESUELTA') === 'info' && $grav($dI, 'CUENTA_INACTIVA') === 'info', json_encode($cod($dI)));
$ver('CD03-02', 'Coordinador ACTIVO sin zona: inconsistencia REAL de asignación territorial, gravedad alta (no se oculta)', $grav($dA, 'ALCANCE_DE_ZONA_NO_RESUELTO') === 'alta' && !in_array('CUENTA_INACTIVA_ZONA_NO_RESUELTA', $cod($dA), true), json_encode($cod($dA)));
$ver('CD03-03', 'Ninguna cuenta inactiva por decisión aparece con causas ALTAS por el solo hecho de estar bloqueada', collect($dI['causas'])->where('gravedad', 'alta')->isEmpty());
if ($instConZona !== null) {
    [, $cInactOk] = $alta('inact_conzona', 'coordinador', 'INACTIVO', $instConZona); [, $cActOk] = $alta('act_conzona', 'coordinador', 'ACTIVO', $instConZona);
    $dO = $dg->de($cInactOk); $dK = $dg->de($cActOk);
    $ver('CD03-04', 'Con zona resuelta: la inactiva solo informa CUENTA_INACTIVA; la activa queda sin causas altas y con su zona', !in_array('ALCANCE_DE_ZONA_NO_RESUELTO', $cod($dO), true) && !in_array('CUENTA_INACTIVA_ZONA_NO_RESUELTA', $cod($dO), true) && collect($dK['causas'])->where('gravedad', 'alta')->isEmpty(), json_encode([$cod($dO), $cod($dK)]));
    $ver('CD03-05', 'La restricción territorial no cambia: la cuenta inactiva no tiene alcance de consulta (zonasAutorizadas = [])', app(AlcanceZona::class)->zonasAutorizadas(Cuenta::where('usua_nombre', $cInactOk)->first()) === []);
} else {
    $ver('CD03-04', 'Sin institución con zona clasificada en la plantilla: casos con zona omitidos (NO EJECUTADO)', true, 'no ejecutado');
}
$cuentaI = Cuenta::where('usua_nombre', $cInact)->first(); $antes = DB::table('usuario')->where('usua_nombre', $cInact)->first();
$ver('CD03-06', 'El diagnóstico no modifica usuarios ni zonas (solo lectura)', DB::table('usuario')->where('usua_nombre', $cInact)->first() == $antes && !$cuentaI->puedeConsultarSolicitudes());

// ============================================================================================ OBS-07 · estado efectivo vs autorización de datos
echo "== OBS-17.2-07 · estado de cuenta ACTIVO/INACTIVO separado de la autorización de datos\n";
[$uHs, $cHs, $pHs] = $alta('hist_sol', 'solicitante', 'DATOS_AUTORIZADOS'); [$uHc, $cHc] = $alta('hist_coord', 'coordinador', 'DATOS_AUTORIZADOS', $instConZona);
[$uNs, $cNs] = $alta('nuevo_sol', 'solicitante', 'ACTIVO'); [$uIn, $cIn] = $alta('inactivo', 'coordinador', 'INACTIVO'); [$uSn, $cSn] = $alta('sin_aut', 'solicitante', 'ACTIVO');
$antesDB = DB::table('usuario')->where('usua_nombre', 'like', 'f172cd.%')->orderBy('usua_id_usuario')->pluck('usua_estatus', 'usua_nombre')->all();
$svc = app(CuentasAdmin::class);
$esperaJson = AutorizacionDatos::activa();
if ($esperaJson) { app(AutorizacionDatos::class)->autorizar(Cuenta::find($uNs)); }
$lista = $svc->listar(['q' => 'f172cd.', 'por_pagina' => 50]); $fila = fn ($u) => collect($lista['datos'])->firstWhere('id', $u);
$ver('CD07-01', 'Listado: el estado de TODAS las cuentas es exclusivamente ACTIVO o INACTIVO', collect($lista['datos'])->every(fn ($x) => in_array($x['estatus'], ['ACTIVO', 'INACTIVO'], true)));
$ver('CD07-02', 'Cuenta con antecedente DATOS_AUTORIZADOS: estado efectivo ACTIVO y, por separado, «Datos autorizados (antecedente histórico)» sin fecha inventada', $fila($uHs)['estatus'] === 'ACTIVO' && $fila($uHs)['habilitada'] === true && $fila($uHs)['autorizacion_datos']['codigo'] === 'historica' && $fila($uHs)['autorizacion_datos']['fecha'] === null && str_contains($fila($uHs)['autorizacion_datos']['etiqueta'], 'antecedente histórico'));
$ver('CD07-03', 'Nueva autorización (JSON): la cuenta sigue ACTIVO en PostgreSQL y la situación se presenta como «Datos autorizados» con origen json', !$esperaJson || (DB::table('usuario')->where('usua_id_usuario', $uNs)->value('usua_estatus') === 'ACTIVO' && $svc->listar(['q' => 'f172cd.nuevo_sol'])['datos'][0]['autorizacion_datos']['codigo'] === 'confirmada' && $svc->listar(['q' => 'f172cd.nuevo_sol'])['datos'][0]['autorizacion_datos']['origen'] === 'json'), $esperaJson ? '' : 'JSON no activo en esta corrida (no ejecutado)');
$ver('CD07-04', 'Solicitante sin autorizar y cuenta inactiva: «Datos sin autorizar» / «No aplica»; la inactiva se muestra INACTIVO', $fila($uSn)['autorizacion_datos']['codigo'] === 'no_autorizada' && $fila($uIn)['estatus'] === 'INACTIVO' && $fila($uIn)['autorizacion_datos']['codigo'] === 'no_aplica');
$todo = json_encode([$lista, $svc->detalle($uHs), $svc->detalle($uHc), $svc->detalle($uIn)], JSON_UNESCAPED_UNICODE);
$ver('CD07-05', 'Ni el listado ni el detalle de permisos y diagnóstico exponen «DATOS_AUTORIZADOS» como estatus de cuenta', !str_contains($todo, 'DATOS_AUTORIZADOS'));
$dH = $svc->detalle($uHc);
$ver('CD07-06', 'Detalle individual: estado de cuenta ACTIVO + autorización histórica aparte; permisos conservados (acceso previo preservado)', $dH['estatus'] === 'ACTIVO' && $dH['permisos']['estado_cuenta']['valor'] === 'ACTIVO' && $dH['permisos']['estado_cuenta']['habilitada'] === true && $dH['permisos']['autorizacion_datos']['codigo'] === 'historica' && Cuenta::find($uHc)->cuentaHabilitada());
$ver('CD07-07', 'Filtro ACTIVO incluye la cuenta histórica; filtro INACTIVO la excluye e incluye la inactiva (filtros por estado efectivo)', collect($svc->listar(['q' => 'f172cd.', 'estatus' => 'ACTIVO', 'por_pagina' => 50])['datos'])->pluck('id')->contains($uHs) && !collect($svc->listar(['q' => 'f172cd.', 'estatus' => 'INACTIVO', 'por_pagina' => 50])['datos'])->pluck('id')->contains($uHs) && collect($svc->listar(['q' => 'f172cd.', 'estatus' => 'INACTIVO', 'por_pagina' => 50])['datos'])->pluck('id')->contains($uIn));
$h = $svc->listar(['q' => 'f172cd.', 'autorizacion' => 'historica', 'por_pagina' => 50])['datos'];
$ver('CD07-08', 'Filtro «Datos personales: antecedente histórico» devuelve solo las cuentas históricas', collect($h)->pluck('id')->sort()->values()->all() === collect([$uHs, $uHc])->sort()->values()->all());
$ver('CD07-09', 'PostgreSQL no se modifica: los valores originales (incluido DATOS_AUTORIZADOS) permanecen; sin UPDATE masivo ni fechas/JSON fabricados', collect($antesDB)->filter(fn ($v, $k) => in_array($k, ['f172cd.hist_sol@lab.invalid', 'f172cd.hist_coord@lab.invalid', 'f172cd.inactivo@lab.invalid'], true))->all() === ['f172cd.hist_sol@lab.invalid' => 'DATOS_AUTORIZADOS', 'f172cd.hist_coord@lab.invalid' => 'DATOS_AUTORIZADOS', 'f172cd.inactivo@lab.invalid' => 'INACTIVO'] && DB::table('usuario')->where('usua_id_usuario', $uHs)->value('usua_estatus') === 'DATOS_AUTORIZADOS' && !app(App\Services\Anfeca\AlmacenPrivado::class)->existe('autorizacion_datos/p'.$pHs.'.json'));
$ver('CD07-10', 'Nuevas operaciones solo escriben ACTIVO/INACTIVO: la cuenta nueva con autorización JSON nunca pasa a DATOS_AUTORIZADOS', DB::table('usuario')->where('usua_nombre', 'like', 'f172cd.%')->whereNotIn('usua_id_usuario', [$uHs, $uHc])->where('usua_estatus', 'DATOS_AUTORIZADOS')->doesntExist());
$d = $dg->de($cHs);
$ver('CD07-11', 'Diagnóstico de acceso: estado efectivo ACTIVO, valor almacenado solo como dato técnico y causa informativa de autorización histórica (sin error)', ($d['datos']['estatus'] ?? '') === 'ACTIVO' && ($d['datos']['estatus_almacenado'] ?? '') === 'DATOS_AUTORIZADOS' && collect($d['causas'])->firstWhere('codigo', 'AUTORIZACION_DATOS_HISTORICA')['gravedad'] === 'info' && collect($d['causas'])->where('gravedad', 'alta')->isEmpty() === true);
// Auditoría y trazabilidad: único lugar donde el valor almacenado figura como antecedente técnico
$pa = json_encode(app(PanelTecnico::class)->auditoria($adm), JSON_UNESCAPED_UNICODE);
$ver('CD07-12', 'Auditoría/trazabilidad: el antecedente técnico DATOS_AUTORIZADOS aparece rotulado como tal («ACTIVO + antecedente técnico…») y no como estatus de cuenta', str_contains($pa, 'ACTIVO + antecedente técnico DATOS_AUTORIZADOS'));
$dgp = json_encode(app(PanelTecnico::class)->diagnostico($adm), JSON_UNESCAPED_UNICODE);
$ver('CD07-13', 'Diagnóstico del módulo técnico: las cuentas históricas se muestran con estado efectivo y antecedente histórico, sin «estatus DATOS_AUTORIZADOS»', !str_contains($dgp, 'estatus DATOS_AUTORIZADOS'));
// Desactivación/reactivación sin destruir la evidencia histórica
$ses = null;
$ver('CD07-14', 'La cuenta histórica NO se desactiva (409) para no destruir la evidencia; el estado almacenado y el efectivo se conservan', (function () use ($uHc, $adm, $svc) {
    $r = Illuminate\Http\Request::create('/x', 'POST'); $r->setUserResolver(fn () => Cuenta::find($adm->usua_id_usuario));
    try { $svc->desactivar($r, $uHc); return false; } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode() === 409 && DB::table('usuario')->where('usua_id_usuario', $uHc)->value('usua_estatus') === 'DATOS_AUTORIZADOS'; } catch (Throwable $e) { return false; }
})());

// ============================================================================================ OBS-05 · clasificación de incidencias
echo "== OBS-17.2-05 · clasificación de incidencias de persistencia\n";
$m = new ReflectionMethod(PanelTecnico::class, 'clasificarHallazgoJson'); $m->setAccessible(true); $pt = app(PanelTecnico::class);
$cl = fn (string $msg, string $dom = 'ETAPAS') => $m->invoke($pt, $msg, $dom, strtolower($dom));
$a = $cl('El almacén está dentro del directorio de la versión del código y no es un enlace a un volumen compartido: una actualización que sustituya el directorio podría eliminarlo (ver POLITICA_PERSISTENCIA).');
$ver('CD05-01', 'Almacén dentro del directorio de la versión = PERSISTENCIA (configuración), NO «evidencia pendiente»; no recomienda recuperar y remite a la estrategia de persistencia', $a[0] === 'PERSISTENCIA_ALMACEN_EN_VERSION' && !str_contains($a[2], 'pendiente') && str_contains($a[3], 'NO ejecutar recuperar') && str_contains($a[3], '20_ESTRATEGIA_PERSISTENCIA_PRIVADA'));
$ver('CD05-02', 'Almacén inexistente / sin escritura / permisos abiertos = CONFIGURACIÓN (alta); recuperar no corresponde', $cl('El almacén privado no es escribible por el usuario de la aplicación.')[0] === 'CONFIGURACION_ALMACEN_ETAPAS' && !str_contains($cl('Permisos demasiado abiertos (acceso a «otros») en /x; use 0750.')[3], 'recuperar (') );
$p = $cl('Solicitud 5, etapa FA: pendiente desde hace más de 15 min (ejecute anfeca:etapas recuperar).');
$ver('CD05-03', 'Evidencia realmente PENDIENTE: sí recomienda anfeca:etapas recuperar (media)', $p[0] === 'JSON_ETAPAS_PENDIENTE' && $p[1] === 'media' && str_contains($p[3], 'anfeca:etapas recuperar'));
$pa2 = $cl('Persona 7: pendiente desde hace más de 15 min (ejecute anfeca:autorizacion recuperar).', 'AUTORIZACION');
$ver('CD05-04', 'Autorización de datos pendiente: recomienda anfeca:autorizacion recuperar', $pa2[0] === 'JSON_AUTORIZACION_PENDIENTE' && str_contains($pa2[3], 'anfeca:autorizacion recuperar'));
$am = $cl('Persona 7: evidencia ambigua (requiere revisión administrativa; bloquea nuevas autorizaciones).', 'AUTORIZACION');
$ver('CD05-05', 'Evidencia AMBIGUA: alta, sin recomendar recuperar (revisión administrativa)', $am[0] === 'JSON_AUTORIZACION_AMBIGUA' && $am[1] === 'alta' && str_contains($am[3], 'No ejecutar recuperar'));
$co = $cl('Archivo de la solicitud 5: corrupto o ilegible (no se interpreta ni se reconstruye).');
$ver('CD05-06', 'Corrupción: alta, restaurar respaldo; no reconstruir ni recuperar', $co[0] === 'JSON_ETAPAS_CORRUPCION' && $co[1] === 'alta' && str_contains($co[3], 'restaurar'));
$de = $cl('Evidencia de la solicitud 9 sin solicitud en PostgreSQL (restauración desalineada o pérdida de la base).');
$ver('CD05-07', 'Desalineación con PostgreSQL: clase propia (no pendiente) con restauración coordinada', $de[0] === 'JSON_ETAPAS_DESALINEADA' && str_contains($de[3], 'restaurar'));
$inc = collect((new ReflectionMethod(PanelTecnico::class, 'incidenciasOperativas'))->invoke($pt, ['sin_acuse' => 0, 'enviadas' => 0])['datos'] ?? []);
$ver('CD05-08', 'Incidencias operativas reales: ninguna incidencia de persistencia se rotula «Evidencia de etapas pendiente»', $inc->where('titulo', 'Evidencia de etapas pendiente')->isEmpty());

// limpieza
$lim(); lab_limpiar_tecnicos();
echo "RESUMEN F172-CIERRE-DEFINITIVO: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
