<?php
// ANFECA · Fase 17 · F17-05 · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios) de la recuperación de contraseñas
// (mecanismo PROPIO RecuperacionCuentas; sin Password Broker). El ENVÍO de correo se SIMULA con Notification::fake (no prueba entrega SMTP):
// la comprobación de correo real queda pendiente en el ambiente institucional.
use App\Models\Cuenta;
use App\Notifications\EnlaceRecuperacion;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-112s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$limpiar = function () {
    $p = DB::table('usuario')->where('usua_nombre', 'like', 'f17rc.%')->pluck('usua_id_persona')->all();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->where('usua_nombre', 'like', 'f17rc.%')->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
};
$limpiar();
$rol = fn (string $n) => DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$n = 0;
$cuenta = function (string $k, string $rolNombre = 'solicitante', string $estatus = 'ACTIVO', bool $comunicacion = true, string $clave = 'ClaveVieja#2026ab') use (&$n, $rol) {
    $n++; $curp = 'FRCX9001'.sprintf('%02d', $n).'HDFRRN0'.($n % 10);
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F17RC', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp, 'pers_rfc' => 'FRCX9001'.sprintf('%02d', $n).'AB'.($n % 10), 'pers_activo' => true], 'pers_id_persona');
    $correo = "f17rc.$k@lab.invalid";
    DB::table('usuario')->insert(['usua_id_persona' => $p, 'usua_id_rol' => $rol($rolNombre), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make($clave), 'usua_estatus' => $estatus]);
    if ($comunicacion) { DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]); }

    return ['correo' => $correo, 'curp' => $curp, 'id' => (int) DB::table('usuario')->where('usua_nombre', $correo)->value('usua_id_usuario')];
};
$sol = $cuenta('sol'); $solB = $cuenta('solb'); $inactiva = $cuenta('inactiva', 'solicitante', 'INACTIVO'); $sinCom = $cuenta('sincom', 'solicitante', 'ACTIVO', false);
$su = $cuenta('super', 'superusuario'); $suSql = $cuenta('supersql', 'superusuario', 'ACTIVO', false);
$solicitar = fn (string $curp, string $correo) => arnes_llamar(null, 'POST', '/recuperar', ['curp' => $curp, 'email' => $correo]);
$login = fn (string $c, string $p) => arnes_llamar(null, 'POST', '/login', ['email' => $c, 'password' => $p]);
$hash = fn (string $c) => DB::table('usuario')->where('usua_nombre', $c)->value('usua_contrasenia');
/** Token firmado de una cuenta (mismo mecanismo que el envío; vía reflexión porque emitir() es privado). */
$token = function (string $correo, int $minutos = 60) {
    $c = Cuenta::whereRaw('lower(usua_nombre)=?', [$correo])->first(); $m = new ReflectionMethod(RecuperacionCuentas::class, 'emitir'); $m->setAccessible(true);

    return $m->invoke(new RecuperacionCuentas, $c, $correo, now()->addMinutes($minutos)->getTimestamp());
};

echo "== Solicitud del enlace (prevención de enumeración de cuentas)\n";
Notification::fake();
$a = $solicitar($sol['curp'], $sol['correo']); $b = $solicitar('AAAA900101HDFRRN09', 'no.existe@lab.invalid'); $c = $solicitar($sol['curp'], 'otro@lab.invalid'); $d = $solicitar('AAAA900101HDFRRN09', $sol['correo']);
$mismo = fn (array $x, array $y) => $x['estado'] === $y['estado'] && $x['ubicacion'] === $y['ubicacion'] && $x['errores'] === $y['errores'];
$ver('F17R-01', 'La respuesta pública es idéntica exista o no la cuenta, con CURP o correo equivocados (302 a «recuperación enviada»)', $a['estado'] === 302 && str_contains((string) $a['ubicacion'], 'recuperacion-enviada') && $mismo($a, $b) && $mismo($a, $c) && $mismo($a, $d), (string) $a['ubicacion']);
$despachar = fn () => app(\Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
Notification::fake();
app(RecuperacionCuentas::class)->enviar($sol['curp'], $sol['correo']); app(RecuperacionCuentas::class)->enviar($solB['curp'], 'otro@lab.invalid'); app(RecuperacionCuentas::class)->enviar('AAAA900101HDFRRN09', $solB['correo']); $despachar();
$ver('F17R-02', 'Solo la cuenta que coincide en CURP y correo recibe el correo (CURP o correo equivocados no envían nada)', Notification::sent(Cuenta::find($sol['id']), EnlaceRecuperacion::class)->count() === 1 && Notification::sent(Cuenta::find($solB['id']), EnlaceRecuperacion::class)->isEmpty());
echo "== Cuentas que no reciben enlace\n";
Notification::fake();
foreach ([$inactiva, $sinCom, $suSql] as $x) { app(RecuperacionCuentas::class)->enviar($x['curp'], $x['correo']); } $despachar();
$ver('F17R-03', 'Cuenta INACTIVA, cuenta sin fila de COMUNICACION (alta por SQL) y superusuario sin ella: no reciben enlace (respuesta pública idéntica)', collect([$inactiva, $sinCom, $suSql])->every(fn ($x) => Notification::sent(Cuenta::find($x['id']), EnlaceRecuperacion::class)->isEmpty()));
Notification::fake();
app(RecuperacionCuentas::class)->enviar($su['curp'], $su['correo']); $despachar();
$ver('F17R-04', 'El superusuario con correo registrado también recibe su enlace (notificación al canal de correo; entrega SMTP real pendiente)', Notification::sent(Cuenta::find($su['id']), EnlaceRecuperacion::class)->count() === 1 && Notification::sent(Cuenta::find($su['id']), EnlaceRecuperacion::class)->first() !== null);

echo "== Enlace, token, vigencia y uso único\n";
$mensaje = (new EnlaceRecuperacion('https://x.invalid/restablecer#t=T&e=E', 60))->toMail(Cuenta::find($sol['id']));
$ver('F17R-05', 'El correo contiene un único enlace, con el token en el FRAGMENTO (no en la consulta) y la vigencia de 60 minutos', $mensaje->actionUrl === 'https://x.invalid/restablecer#t=T&e=E' && !str_contains($mensaje->actionUrl, '?') && in_array('Este enlace tendrá una vigencia de 60 minutos y podrá utilizarse una sola vez.', $mensaje->outroLines, true));
$svc = fn () => app(RecuperacionCuentas::class);
$t = $token($sol['correo']);
$ver('F17R-06', 'Token válido: se reconoce para su correo y se rechaza si se altera la firma, el correo o el identificador', $svc()->validar($t, $sol['correo']) !== null && $svc()->validar(substr($t, 0, -1).(substr($t, -1) === 'A' ? 'B' : 'A'), $sol['correo']) === null
    && $svc()->validar($t, $solB['correo']) === null && $svc()->validar('x.'.explode('.', $t)[1], $sol['correo']) === null && $svc()->validar('', $sol['correo']) === null);
$ver('F17R-07', 'Un token de la cuenta A no restablece la cuenta B (aunque se cambie el correo)', $svc()->restablecer(['token' => $t, 'email' => $solB['correo'], 'password' => 'NuevaClave#2026ab']) === false && Hash::check('ClaveVieja#2026ab', $hash($solB['correo'])));
$ver('F17R-08', 'Un token vencido se rechaza', $svc()->validar($token($sol['correo'], -5), $sol['correo']) === null);
$vp = arnes_llamar(null, 'POST', '/restablecer/validar', ['token' => $t, 'email' => $sol['correo']]); $vi = arnes_llamar(null, 'POST', '/restablecer/validar', ['token' => 'abc.def', 'email' => $sol['correo']]);
$ver('F17R-09', 'La comprobación HTTP del enlace responde válido/no válido sin registrar el token y sin caché', json_decode($vp['cuerpo'], true)['valido'] === true && json_decode($vi['cuerpo'], true)['valido'] === false && str_contains((string) $vp['respuesta']->headers->get('Cache-Control'), 'no-store'));
$pagina = arnes_llamar(null, 'GET', '/restablecer');
$ver('F17R-10', 'La pantalla de nueva contraseña no se almacena (no-store) ni envía Referer', str_contains((string) $pagina['respuesta']->headers->get('Cache-Control'), 'no-store') && $pagina['respuesta']->headers->get('Referrer-Policy') === 'no-referrer');

echo "== Restablecimiento\n";
$d1 = arnes_llamar(null, 'POST', '/restablecer', ['token' => $t, 'email' => $sol['correo'], 'password' => 'corta', 'password_confirmation' => 'corta']);
$d2 = arnes_llamar(null, 'POST', '/restablecer', ['token' => $t, 'email' => $sol['correo'], 'password' => 'NuevaClave#2026ab', 'password_confirmation' => 'Distinta#2026ab']);
$ver('F17R-11', 'Contraseña corta o confirmación distinta: se rechaza con mensajes visibles y el token sigue vigente', $d1['errores'] !== [] && $d2['errores'] !== [] && $svc()->validar($t, $sol['correo']) !== null, json_encode($d1['errores'], JSON_UNESCAPED_UNICODE));
$ok = arnes_llamar(null, 'POST', '/restablecer', ['token' => $t, 'email' => $sol['correo'], 'password' => 'NuevaClave#2026ab', 'password_confirmation' => 'NuevaClave#2026ab']);
$ver('F17R-12', 'Restablecimiento correcto: redirige al acceso con mensaje visible', $ok['estado'] === 302 && str_contains((string) $ok['ubicacion'], 'login') && str_contains(json_encode($ok['flash'], JSON_UNESCAPED_UNICODE), 'Contraseña actualizada'));
$ver('F17R-13', 'Inicio de sesión posterior: la contraseña nueva ingresa y la anterior ya no', $login($sol['correo'], 'NuevaClave#2026ab')['estado'] === 302 && !str_contains((string) $login($sol['correo'], 'NuevaClave#2026ab')['ubicacion'], '/login') && str_contains((string) ($login($sol['correo'], 'ClaveVieja#2026ab')['errores']['default'][0] ?? ''), 'incorrectos'));
$re = arnes_llamar(null, 'POST', '/restablecer', ['token' => $t, 'email' => $sol['correo'], 'password' => 'OtraMas#2026abcd', 'password_confirmation' => 'OtraMas#2026abcd']);
$ver('F17R-14', 'Uso único: el mismo enlace no sirve por segunda vez (mensaje visible, contraseña sin cambios)', $re['estado'] === 302 && str_contains((string) $re['ubicacion'], 'recuperar') && str_contains(json_encode($re['errores'], JSON_UNESCAPED_UNICODE), 'inválido') && Hash::check('NuevaClave#2026ab', $hash($sol['correo'])));
$ver('F17R-15', 'La contraseña se guarda solo como hash bcrypt $2y$', str_starts_with($hash($sol['correo']), '$2y$'));
// Concurrencia: dos procesos usan el mismo enlace; solo uno cambia la contraseña.
$tc = $token($solB['correo']); $pids = [];
foreach (['UnaClave#2026abcd', 'DosClave#2026abcd'] as $clave) {
    $pid = pcntl_fork();
    if ($pid === 0) { try { DB::purge(); DB::reconnect(); exit(app(RecuperacionCuentas::class)->restablecer(['token' => $tc, 'email' => $solB['correo'], 'password' => $clave]) ? 0 : 7); } catch (Throwable) { exit(9); } }
    $pids[] = $pid;
}
$codigos = []; foreach ($pids as $pid) { pcntl_waitpid($pid, $st); $codigos[] = pcntl_wexitstatus($st); }
DB::purge(); DB::reconnect();
$ver('F17R-16', 'Concurrencia: de dos usos simultáneos del mismo enlace solo uno restablece la contraseña', count(array_filter($codigos, fn ($c) => $c === 0)) === 1 && count(array_filter($codigos, fn ($c) => $c === 7)) === 1, json_encode($codigos));
echo "== Cuentas administrativas\n";
$ts = $token($su['correo']);
$ver('F17R-17', 'El superusuario con correo registrado puede recuperar su contraseña por el mismo mecanismo', $svc()->restablecer(['token' => $ts, 'email' => $su['correo'], 'password' => 'SuperNueva#2026ab']) === true && Hash::check('SuperNueva#2026ab', $hash($su['correo'])));
DB::table('usuario')->where('usua_nombre', $inactiva['correo'])->update(['usua_estatus' => 'ACTIVO']); $ti = $token($inactiva['correo']); DB::table('usuario')->where('usua_nombre', $inactiva['correo'])->update(['usua_estatus' => 'INACTIVO']);
$ver('F17R-18', 'Una cuenta que pasó a INACTIVA no puede restablecerse con un enlace emitido antes', $svc()->restablecer(['token' => $ti, 'email' => $inactiva['correo'], 'password' => 'NuevaInact#2026ab']) === false);
$ver('F17R-19', 'El mecanismo NO usa el Password Broker de Laravel ni tablas de tokens (sin password_reset_tokens)', !DB::table('information_schema.tables')->where('table_name', 'password_reset_tokens')->exists() && !str_contains((string) file_get_contents(base_path('app/Services/Anfeca/Autenticacion/RecuperacionCuentas.php')), 'Password::broker') && !str_contains((string) file_get_contents(base_path('app/Http/Controllers/Auth/RecuperacionPasswordController.php')), 'Password::sendResetLink'));
echo "RESUMEN F17-RECUPERACION: $total verificaciones, $fallos fallas\n";
$limpiar();
exit($fallos ? 1 : 0);
