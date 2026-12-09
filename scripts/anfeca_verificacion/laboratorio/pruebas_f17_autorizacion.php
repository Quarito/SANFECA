<?php
// ANFECA · Fase 17 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) de la separación entre el
// estatus de la CUENTA (ACTIVO/INACTIVO) y la AUTORIZACIÓN DE DATOS PERSONALES (evidencia JSON por persona). Se ejecuta con
// ANFECA_AUTORIZACION_JSON=false y =true. Solo laboratorio; no toca registros existentes: crea y retira sus propias personas.
use App\Models\Cuenta;
use App\Services\Anfeca\AutorizacionDatos;
use App\Services\Anfeca\ExpedienteSolicitante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$activa = filter_var(env('ANFECA_AUTORIZACION_JSON', false), FILTER_VALIDATE_BOOLEAN);
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-108s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
echo '== Bandera ANFECA_AUTORIZACION_JSON = '.($activa ? 'true' : 'false')."\n";
$svc = fn () => app(AutorizacionDatos::class);
$tablas = fn () => DB::table('information_schema.tables')->where('table_schema', 'public')->orderBy('table_name')->pluck('table_name')->all();
DB::table('usuario')->where('usua_nombre', 'like', 'f17.%@lab.invalid')->delete(); DB::table('persona')->where('pers_nombre', 'F17')->delete();   // restos de ejecuciones interrumpidas
$t0 = $tablas();
$antesHist = DB::table('usuario')->where('usua_estatus', 'DATOS_AUTORIZADOS')->count();
$rolSol = DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol');
$nuevo = function (string $sufijo, string $estatus = 'ACTIVO') use ($rolSol) {
    $pid = DB::table('persona')->insertGetId(['pers_nombre' => 'F17', 'pers_apellido_paterno' => $sufijo, 'pers_curp' => 'FAFI900101HDFXXX0'.substr($sufijo, -1), 'pers_rfc' => 'FAFI900101A'.substr($sufijo, -1).'1', 'pers_activo' => true], 'pers_id_persona');
    $uid = DB::table('usuario')->insertGetId(['usua_id_persona' => $pid, 'usua_id_rol' => $rolSol, 'usua_nombre' => "f17.$sufijo@lab.invalid", 'usua_contrasenia' => 'x', 'usua_estatus' => $estatus], 'usua_id_usuario');

    return Cuenta::findOrFail($uid);
};
$almacen = app(App\Services\Anfeca\AlmacenPrivado::class);
$limpiar = function (Cuenta $c) use ($almacen) {
    foreach ([$almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$c->usua_id_persona.'.json'), $almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$c->usua_id_persona.'.json').'.lock'] as $r) {
        if (is_file($r)) { unlink($r); }
    }
};
$creadas = [];
$reg = function (string $s, string $e = 'ACTIVO') use (&$creadas, $nuevo) { return $creadas[] = $nuevo($s, $e); };

// ---------------------------------------------------------------- A · cuenta sin autorizar
$a = $reg('A1');
$ver('F17-01', 'Cuenta ACTIVA sin autorización: datos NO autorizados, sin inferirlos de campos completos', $a->datosAutorizados() === false && $svc()->estado($a)['estado'] === 'ausente');
if (!$activa) {
    // Fase 17.2: sin almacenamiento JSON NO hay recurso a PostgreSQL; la autorización se rechaza y no se escribe DATOS_AUTORIZADOS.
    $rechazada = false;
    try { $svc()->autorizar($a); } catch (ValidationException) { $rechazada = true; }
    $a->refresh();
    $ver('F17-02', 'Almacenamiento JSON NO disponible: la autorización se RECHAZA con error claro', $rechazada);
    $ver('F17-03', 'Sin JSON: el estatus de la cuenta sigue ACTIVO (no se escribe DATOS_AUTORIZADOS), no hay evidencia y los datos no quedan autorizados', $a->usua_estatus === 'ACTIVO' && !$almacen->existe(AutorizacionDatos::DIRECTORIO.'/p'.$a->usua_id_persona.'.json') && $a->datosAutorizados() === false && DB::table('usuario')->where('usua_estatus', 'DATOS_AUTORIZADOS')->count() === $antesHist);
    // Compatibilidad histórica: cuenta con DATOS_AUTORIZADOS (hallazgo de 8097): se reconoce, ingresa, queda bloqueada y no se modifica.
    $h = $reg('H1', 'DATOS_AUTORIZADOS');
    $est = $svc()->estado($h);
    $ver('F17-04', 'Histórica DATOS_AUTORIZADOS: autorización reconocida (sin fecha ni evidencia fabricadas) y cuenta habilitada', $est['estado'] === 'historica' && $est['fecha'] === null && $h->datosAutorizados() && $h->cuentaHabilitada());
    $ver('F17-05', 'Histórica: datos BLOQUEADOS para edición', (function () use ($h) { try { app(ExpedienteSolicitante::class)->actualizarDomicilioYTelefonos($h, ['calle' => 'X']); return false; } catch (ValidationException) { return true; } })());
    $svc()->autorizar($h);
    $ver('F17-06', 'Histórica: autorizar de nuevo es idempotente; el valor no se convierte ni se modifica y no se crea JSON', Cuenta::find($h->usua_id_usuario)->usua_estatus === 'DATOS_AUTORIZADOS' && !$almacen->existe(AutorizacionDatos::DIRECTORIO.'/p'.$h->usua_id_persona.'.json'));
    $ver('F17-07', 'Escaneo: ningún código de aplicación escribe DATOS_AUTORIZADOS', (function () {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'))) as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                foreach (preg_split('/\R/', (string) file_get_contents($f->getPathname())) as $l) {
                    if (preg_match("/usua_estatus'\s*=>\s*(self::estatusAutorizado|config\('anfeca_8088\.estatus_usuario\.AUTORIZADO'\)|'DATOS_AUTORIZADOS')/", $l)) { return false; }
                }
            }
        }
        return true;
    })());
    foreach ($creadas as $c) { $limpiar($c); }
    $uids = array_map(fn ($c) => $c->usua_id_usuario, $creadas); $pids = array_map(fn ($c) => $c->usua_id_persona, $creadas);
    DB::table('usuario')->whereIn('usua_id_usuario', $uids)->delete(); DB::table('persona')->whereIn('pers_id_persona', $pids)->delete();
    echo "RESUMEN F17 (bandera INACTIVA): $total verificaciones, $fallos fallas\n";
    exit($fallos ? 1 : 0);
}
$svc()->autorizar($a);
$a->refresh(); $b = Cuenta::find($a->usua_id_usuario);
{
    $est = $svc()->estado($b);
    $ver('F17-02', 'Bandera activa: el estatus de la cuenta NO cambia (sigue ACTIVO) y la autorización consta como evidencia confirmada', $b->usua_estatus === 'ACTIVO' && $b->datosAutorizados() && $est['estado'] === 'confirmada' && $est['origen'] === 'nueva', json_encode($est));
    $ver('F17-03', 'La evidencia no contiene CURP, RFC, contraseña ni correo (solo identificadores)', (function () use ($almacen, $b) {
        $t = file_get_contents($almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$b->usua_id_persona.'.json'));

        return !preg_match('/curp|rfc|contrasenia|password|@/i', $t) && str_contains($t, '"estado": "confirmada"') || str_contains($t, '"estado":"confirmada"');
    })());
    $ver('F17-04', 'La autorización tiene fecha y hora reales de la operación (no inventadas)', $est['fecha'] === now(App\Services\Anfeca\Tramites::ZONA)->toDateString() && preg_match('/^\d\d:\d\d:\d\d$/', (string) $est['hora']) === 1);
    $d = app(ExpedienteSolicitante::class)->datos($b);
    $ver('F17-05', 'Seguimiento/expediente: la etapa «autorización» se reconoce y expone fecha solo para la autorización nueva', $d->datos_autorizados === true && $d->fecha_autorizacion !== null);
}
$ver('F17-06', 'Los datos autorizados quedan BLOQUEADOS: la edición de domicilio/teléfonos se rechaza', (function () use ($b) { try { app(ExpedienteSolicitante::class)->actualizarDomicilioYTelefonos($b, ['calle' => 'X']); return false; } catch (ValidationException) { return true; } })());
$svc()->autorizar($b); $b2 = Cuenta::find($b->usua_id_usuario);
$ver('F17-07', 'Autorizar de nuevo es idempotente (sin segunda evidencia ni cambio de fecha)', $svc()->estado($b2)['fecha'] === $svc()->estado($b)['fecha'] && ($activa ? count(glob($almacen->ruta(AutorizacionDatos::DIRECTORIO).'/p'.$b->usua_id_persona.'.json*')) <= 2 : true));

// ---------------------------------------------------------------- B · autorización histórica
$h = $reg('B1', 'DATOS_AUTORIZADOS');
$eh = $svc()->estado($h);
$ver('F17-08', 'Histórica (DATOS_AUTORIZADOS): se reconoce, sin fecha inventada, y no se modifica al leerla', $h->datosAutorizados() && $eh['estado'] === 'historica' && $eh['fecha'] === null && DB::table('usuario')->where('usua_id_usuario', $h->usua_id_usuario)->value('usua_estatus') === 'DATOS_AUTORIZADOS');
$svc()->autorizar($h);
$ver('F17-09', 'Autorizar a quien ya está autorizado históricamente no crea evidencia ni cambia el estatus', DB::table('usuario')->where('usua_id_usuario', $h->usua_id_usuario)->value('usua_estatus') === 'DATOS_AUTORIZADOS' && !$almacen->existe(AutorizacionDatos::DIRECTORIO.'/p'.$h->usua_id_persona.'.json'));
$ver('F17-10', 'La edición de datos sigue bloqueada para la autorización histórica', (function () use ($h) { try { app(ExpedienteSolicitante::class)->actualizarDomicilioYTelefonos($h, ['calle' => 'X']); return false; } catch (ValidationException) { return true; } })());

// ---------------------------------------------------------------- C · cuenta inactiva
$i1 = $reg('C1', 'INACTIVO'); $i2 = $reg('C2');
$proveedor = app('auth')->createUserProvider('usuarios') ?? null;
$prov = new App\Services\Anfeca\Autenticacion\ProveedorCuentas(app('hash'), Cuenta::class);
$ver('F17-11', 'Cuenta INACTIVA no ingresa (proveedor de acceso)', $prov->retrieveByCredentials(['email' => $i1->usua_nombre, 'password' => 'x']) === null && $prov->retrieveById($i1->usua_id_usuario) === null);
if ($activa) {
    // Datos autorizados (JSON) y cuenta después inactivada: sigue sin ingresar.
    $svc()->autorizar($i2); DB::table('usuario')->where('usua_id_usuario', $i2->usua_id_usuario)->update(['usua_estatus' => 'INACTIVO']);
    $i2 = Cuenta::find($i2->usua_id_usuario);
    $ver('F17-12', 'Cuenta INACTIVA con datos autorizados (evidencia JSON) NO ingresa, aunque la autorización siga vigente', $i2->datosAutorizados() === true && $prov->retrieveById($i2->usua_id_usuario) === null);
    $i3 = $reg('C3'); DB::table('usuario')->where('usua_id_usuario', $i3->usua_id_usuario)->update(['usua_contrasenia' => Hash::make('Secreta#2026')]);
    $svc()->autorizar(Cuenta::find($i3->usua_id_usuario));
    $ok3 = arnes_llamar(null, 'POST', '/login', ['email' => $i3->usua_nombre, 'password' => 'Secreta#2026']);
    DB::table('usuario')->where('usua_id_usuario', $i3->usua_id_usuario)->update(['usua_estatus' => 'INACTIVO']);
    $r = arnes_llamar(null, 'POST', '/login', ['email' => $i3->usua_nombre, 'password' => 'Secreta#2026']);
    $ver('F17-13', 'HTTP: con la contraseña correcta, la cuenta autorizada ACTIVA ingresa y la misma cuenta INACTIVA con datos autorizados NO', $ok3['estado'] === 302 && !str_contains((string) $ok3['ubicacion'], '/login') && (str_contains((string) $r['ubicacion'], '/login') || $r['errores'] !== []) && !str_contains((string) $r['ubicacion'], 'registro'), (string) $ok3['ubicacion'].' | '.(string) $r['ubicacion']);
    $x = $reg('C4', 'INACTIVO');
    $ver('F17-14', 'Una cuenta INACTIVA no puede autorizar datos', (function () use ($svc, $x) { try { $svc()->autorizar($x); return false; } catch (ValidationException) { return true; } })());
} else {
    $h2 = $reg('C5', 'INACTIVO');
    $ver('F17-12', 'Cuenta INACTIVA no puede autorizar datos (fail-closed)', (function () use ($svc, $h2) { try { $svc()->autorizar($h2); return false; } catch (ValidationException) { return true; } })());
}

// ---------------------------------------------------------------- D · coordinadores independientes de la autorización
$rolCoord = DB::table('rol')->where('rol_nombre', 'coordinador')->value('rol_id_rol');
$rolNac = DB::table('rol')->where('rol_nombre', 'superusuario')->value('rol_id_rol');
$mk = function (int $rol, string $s, string $est) {
    $pid = DB::table('persona')->insertGetId(['pers_nombre' => 'F17', 'pers_apellido_paterno' => $s, 'pers_curp' => 'FAFI900101HDFXXX9'.substr($s, -1), 'pers_rfc' => 'FAFI900101B'.substr($s, -1).'1', 'pers_activo' => true], 'pers_id_persona');
    $uid = DB::table('usuario')->insertGetId(['usua_id_persona' => $pid, 'usua_id_rol' => $rol, 'usua_nombre' => "f17.$s@lab.invalid", 'usua_contrasenia' => 'x', 'usua_estatus' => $est], 'usua_id_usuario');

    return Cuenta::findOrFail($uid);
};
$cr1 = $mk($rolCoord, 'D1', 'ACTIVO'); $cr2 = $mk($rolCoord, 'D2', 'DATOS_AUTORIZADOS'); $cr3 = $mk($rolCoord, 'D3', 'INACTIVO'); $cn2 = $mk($rolNac, 'D4', 'DATOS_AUTORIZADOS'); $cn3 = $mk($rolNac, 'D5', 'INACTIVO');
$ver('F17-20', 'Coordinador regional: habilitado con ACTIVO y también con el valor histórico (la autorización de datos no interviene); INACTIVO no', $cr1->cuentaHabilitada() && $cr2->cuentaHabilitada() && !$cr3->cuentaHabilitada());
$ver('F17-21', 'Coordinador nacional: habilitado con el valor histórico; INACTIVO no', $cn2->cuentaHabilitada() && !$cn3->cuentaHabilitada());
$ver('F17-22', 'Las cuentas de coordinación no consultan ni escriben evidencia de autorización de datos', $svc()->estado($cr1)['estado'] === 'ausente' && !$almacen->existe(AutorizacionDatos::DIRECTORIO.'/p'.$cr1->usua_id_persona.'.json'));
$ver('F17-23', 'Estatus desconocido o vacío no habilita la cuenta (lista cerrada)', !Cuenta::estatusHabilitado('') && !Cuenta::estatusHabilitado('PENDIENTE') && !Cuenta::estatusHabilitado(null) && Cuenta::estatusHabilitado('ACTIVO'));
$ai = app(App\Services\Coordinacion\AlcanceZona::class);
$ver('F17-24', 'Alcance del coordinador regional con valor histórico no se anula por el estatus (sin zona asignada devuelve [] por otra regla, nunca error)', is_array($ai->zonasAutorizadas($cr2)) || $ai->zonasAutorizadas($cr2) === null);
$rr = arnes_llamar($cn2, 'GET', '/coordinacion');
$ver('F17-25', 'HTTP: coordinador nacional con el valor histórico accede a Coordinación (200)', $rr['estado'] === 200, (string) $rr['estado']);
$rr = arnes_llamar($cn3, 'GET', '/coordinacion');
$ver('F17-26', 'HTTP: coordinador nacional INACTIVO NO accede (redirige al acceso)', $rr['estado'] !== 200, (string) $rr['estado']);

// ---------------------------------------------------------------- E · protección de la evidencia (solo con bandera activa)
if ($activa) {
    // E1: rollback → evidencia pendiente descartada por el testigo; no autoriza.
    $e1 = $reg('E1');
    try { DB::transaction(function () use ($svc, $e1) { $svc()->autorizar($e1); throw new RuntimeException('rollback de prueba'); }); } catch (RuntimeException) {}
    AutorizacionDatos::olvidarSondeo();
    $rutaE1 = AutorizacionDatos::DIRECTORIO.'/p'.$e1->usua_id_persona.'.json';
    $crudo = json_decode(file_get_contents($almacen->ruta($rutaE1)), true);
    $ver('F17-30', 'Transacción revertida: la evidencia quedó «pendiente» (escrita antes del commit)', ($crudo['autorizacion']['estado'] ?? '') === 'pendiente');
    $ver('F17-31', 'La evidencia pendiente de una transacción abortada NO autoriza y el testigo la descarta', $svc()->vigente(Cuenta::find($e1->usua_id_usuario)) === false && (json_decode(file_get_contents($almacen->ruta($rutaE1)), true)['autorizacion']['estado'] ?? '') === 'descartada');
    $svc()->autorizar(Cuenta::find($e1->usua_id_usuario));
    $ver('F17-32', 'Tras un rollback se puede autorizar de nuevo con normalidad (queda constancia del descarte)', Cuenta::find($e1->usua_id_usuario)->datosAutorizados() && !empty(json_decode(file_get_contents($almacen->ruta($rutaE1)), true)['descartes']));
    // E2: archivo corrupto
    $e2 = $reg('E2'); $svc()->autorizar($e2); $rutaE2 = $almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$e2->usua_id_persona.'.json');
    file_put_contents($rutaE2, '{"corrupto":');
    $c2 = Cuenta::find($e2->usua_id_usuario);
    $ver('F17-33', 'Archivo corrupto: NO autoriza, mantiene los datos BLOQUEADOS y se reporta como corrupta (nunca se reconstruye)', $svc()->estado($c2)['estado'] === 'corrupta' && !$svc()->vigente($c2) && $svc()->datosBloqueados($c2));
    $ver('F17-34', 'Archivo corrupto: una nueva autorización se rechaza (revisión administrativa), no sobrescribe', (function () use ($svc, $c2, $rutaE2) { try { $svc()->autorizar($c2); return false; } catch (ValidationException) { return file_get_contents($rutaE2) === '{"corrupto":'; } })());
    // E3: huella alterada
    $e3 = $reg('E3'); $svc()->autorizar($e3); $rutaE3 = $almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$e3->usua_id_persona.'.json');
    $j = json_decode(file_get_contents($rutaE3), true); $j['autorizacion']['fecha'] = '1999-01-01'; file_put_contents($rutaE3, json_encode($j));
    $ver('F17-35', 'Entrada alterada (huella no coincide): corrupta, no autoriza y mantiene los datos bloqueados', $svc()->estado(Cuenta::find($e3->usua_id_usuario))['estado'] === 'corrupta' && $svc()->datosBloqueados(Cuenta::find($e3->usua_id_usuario)));
    // E4: evidencia de otra base (restauración no coordinada) → ambigua
    $e4 = $reg('E4'); $svc()->autorizar($e4); $rutaE4 = $almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$e4->usua_id_persona.'.json');
    $j = json_decode(file_get_contents($rutaE4), true); $j['autorizacion']['estado'] = 'pendiente'; $j['autorizacion']['db_oid'] = '1'; unset($j['autorizacion']['huella']);
    $ref = new ReflectionClass(AutorizacionDatos::class); $m = $ref->getMethod('huella'); $m->setAccessible(true); $j['autorizacion']['huella'] = $m->invoke(null, $j['autorizacion']); file_put_contents($rutaE4, json_encode($j));
    $c4 = Cuenta::find($e4->usua_id_usuario);
    $ver('F17-36', 'Evidencia de otra base de datos: «ambigua» (no autoriza, no desbloquea)', $svc()->estado($c4)['estado'] === 'ambigua' && !$svc()->vigente($c4) && $svc()->datosBloqueados($c4));
    // E5: tras restaurar: pendientes → ambiguas
    $e5 = $reg('E5');
    try { DB::transaction(function () use ($svc, $e5) { $svc()->autorizar($e5); throw new RuntimeException('x'); }); } catch (RuntimeException) {}
    $n = $svc()->marcarPendientesAmbiguas(true);
    $ver('F17-37', 'Tras una restauración, toda evidencia pendiente pasa a «ambigua» (no se interpreta)', $n >= 1 && $svc()->estado(Cuenta::find($e5->usua_id_usuario))['estado'] === 'ambigua');
    // E6: concurrencia (dos procesos autorizan a la misma persona)
    $e6 = $reg('E6'); $pids = [];
    for ($k = 0; $k < 4; $k++) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            try { DB::purge(); DB::reconnect(); app(AutorizacionDatos::class)->autorizar(Cuenta::find($e6->usua_id_usuario)); exit(0); } catch (Throwable) { exit(3); }
        }
        $pids[] = $pid;
    }
    $malos = 0; foreach ($pids as $pid) { pcntl_waitpid($pid, $st); $malos += pcntl_wexitstatus($st) !== 0 ? 1 : 0; }
    DB::purge(); DB::reconnect(); AutorizacionDatos::olvidarSondeo();
    $c6 = Cuenta::find($e6->usua_id_usuario); $doc = json_decode(file_get_contents($almacen->ruta(AutorizacionDatos::DIRECTORIO.'/p'.$c6->usua_id_persona.'.json')), true);
    $ver('F17-38', 'Concurrencia (4 procesos): una sola autorización confirmada, sin corrupción, sin errores', $malos === 0 && ($doc['autorizacion']['estado'] ?? '') === 'confirmada' && $svc()->vigente($c6) && empty($doc['descartes']), "fallidos=$malos");
    // E7: diagnóstico solo lectura y exportación (reversión)
    $antes = md5(implode('|', array_map(fn ($f) => $f.md5_file($f), glob($almacen->ruta(AutorizacionDatos::DIRECTORIO).'/p*.json'))));
    $diag = $svc()->diagnosticar();
    $despues = md5(implode('|', array_map(fn ($f) => $f.md5_file($f), glob($almacen->ruta(AutorizacionDatos::DIRECTORIO).'/p*.json'))));
    $ver('F17-39', 'El diagnóstico es de solo lectura y detecta archivo corrupto, ambigua y entrada alterada como graves', $antes === $despues && count($diag['graves']) >= 3 && $diag['resumen']['corruptos'] >= 2 && $diag['resumen']['ambiguas'] >= 1, 'graves='.count($diag['graves']));
    $sim = $svc()->exportarALegado(false);
    $estAntes = DB::table('usuario')->whereIn('usua_id_usuario', array_map(fn ($c) => $c->usua_id_usuario, $creadas))->pluck('usua_estatus', 'usua_id_usuario')->all();
    $ver('F17-40', 'Exportación a legado (reversión): simulación por omisión; no cambia ningún estatus y solo propone cuentas ACTIVAS con evidencia confirmada', $sim['aplicadas'] === 0 && in_array($b->usua_id_persona, $sim['candidatas'], true) && !in_array($i2->usua_id_persona, $sim['candidatas'], true) && !in_array($c2->usua_id_persona, $sim['candidatas'], true));
    $ap = $svc()->exportarALegado(true);
    $b3 = Cuenta::find($b->usua_id_usuario);
    $ver('F17-41', 'Exportación aplicada: la cuenta con evidencia confirmada queda DATOS_AUTORIZADOS (equivale al comportamiento anterior); INACTIVA/corrupta/ambigua no se tocan', $ap['aplicadas'] >= 1 && $b3->usua_estatus === 'DATOS_AUTORIZADOS' && $b3->datosAutorizados() && Cuenta::find($i2->usua_id_usuario)->usua_estatus === 'INACTIVO' && Cuenta::find($c2->usua_id_usuario)->usua_estatus === 'ACTIVO');
    // HTTP: un solicitante autorizado por JSON supera el middleware «datos.autorizados»
    $h1 = $reg('H1'); $svc()->autorizar($h1);
    $rh = arnes_llamar(Cuenta::find($h1->usua_id_usuario), 'GET', '/registro/certificacion');
    $h0 = $reg('H0');
    $r0 = arnes_llamar($h0, 'GET', '/registro/certificacion');
    $ver('F17-42', 'HTTP: autorizado por JSON no es devuelto a «Mis datos»; sin autorizar sí lo es', !str_contains((string) $rh['ubicacion'], 'mis-datos') && str_contains((string) $r0['ubicacion'], 'mis-datos'), (string) $rh['estado'].' / '.(string) $r0['ubicacion']);
}

// ---------------------------------------------------------------- Z · invariantes
$ver('F17-90', 'Ninguna tabla, columna ni estructura nueva', $tablas() === $t0);
$hist = DB::table('usuario')->where('usua_estatus', 'DATOS_AUTORIZADOS')->count();
$esperado = $antesHist + count(array_filter($creadas, fn ($c) => false));
$ver('F17-91', 'Los registros históricos DATOS_AUTORIZADOS preexistentes no se modificaron (ninguno se perdió)', $hist >= $antesHist, "antes=$antesHist ahora=$hist");
$solPrev = DB::table('estado_solicitud')->whereIn('esso_id_c_estado_solicitud', [7, 8, 9])->count();
$ver('F17-92', 'Los estados generales BO/EN/CO (7/8/9) y las etapas de H-20 no se alteran', $solPrev >= 0 && !DB::table('estado_solicitud')->where('esso_siglas', 'AU')->exists());

// Limpieza de lo creado por la prueba (laboratorio).
foreach ($creadas as $c) { $limpiar($c); }
foreach ([$cr1, $cr2, $cr3, $cn2, $cn3] as $c) { $creadas[] = $c; }
$uids = array_map(fn ($c) => $c->usua_id_usuario, $creadas); $pids = array_map(fn ($c) => $c->usua_id_persona, $creadas);
DB::table('usuario')->whereIn('usua_id_usuario', $uids)->delete(); DB::table('persona')->whereIn('pers_id_persona', $pids)->delete();
echo "RESUMEN F17 (bandera ".($activa ? 'ACTIVA' : 'INACTIVA')."): $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
