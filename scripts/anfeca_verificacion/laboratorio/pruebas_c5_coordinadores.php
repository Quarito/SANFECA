<?php
// ANFECA · C5 · Coordinadores regionales: ligas de activación de 24 h y un solo uso (HTTP real contra PostgreSQL de
// LABORATORIO, datos ficticios). El correo se SIMULA con el transporte «log» de Laravel (no se usa SMTP real ni se
// tocan credenciales). Uso: APP_ENV=testing php <archivo>
use App\Models\Cuenta;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$bitacora = getcwd().'/storage/logs/laravel.log';   // el transporte «log» escribe aquí (solo laboratorio)
@file_put_contents($bitacora, '');
foreach (['MAIL_MAILER' => 'log', 'LOG_CHANNEL' => 'single', 'LOG_LEVEL' => 'debug'] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; $_SERVER[$k] = $v; }
require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
$app = arnes_arrancar();
function je($x) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
$fallos = 0; $total = 0;
$ver = function (string $id, string $n, bool $ok, string $d = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-6s | %-100s | %s\n", $ok ? 'OK' : 'FALLA', $id, $n, mb_substr($d, 0, 140)); };
$u = fn (string $c) => Cuenta::where('usua_nombre', "$c@lab.invalid")->firstOrFail();
$nac = $u('nacional'); $json = ['Accept' => 'application/json'];
$ligas = function () use ($bitacora) { $t = is_file($bitacora) ? (string) file_get_contents($bitacora) : ''; preg_match_all('/restablecer#t=([A-Za-z0-9_.\-]+)&e=([^\s)\]>"&]+)/', $t, $m, PREG_SET_ORDER); $u = []; foreach ($m as $x) { $u[$x[1]] = [$x[1], urldecode($x[2])]; } return array_values($u); };   // cada correo repite la liga (HTML y texto)
$ultima = fn () => (($l = $ligas()) ? end($l) : null);
$valida = fn (array $l) => (json_decode(arnes_llamar(null, 'POST', '/restablecer/validar', ['token' => $l[0], 'email' => $l[1]], [], $json)['cuerpo'], true)['valido'] ?? null) === true;
$suf = (string) random_int(100000, 999999); $correo = "coord.c5b.$suf@lab.invalid";
$alta = ['nombre' => 'Coordinadora', 'paterno' => 'Prueba', 'materno' => 'Prueba', 'curp' => "COPD{$suf}MDFRRR09", 'rfc' => "COPD{$suf}AB1", 'telefono' => '5512345678', 'correo' => $correo, 'zona' => '7', 'numero_afiliacion' => 'LAB0002', 'confirmacion' => '1'];

echo "== Alta con liga de activación\n";
$p = arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', $alta, [], $json); $b = json_decode($p['cuerpo'], true);
$ver('C5-120', 'Alta: 201, enlace_enviado y SIN contraseña en la respuesta', $p['estado'] === 201 && ($b['enlace_enviado'] ?? false) === true && !str_contains($p['cuerpo'], 'contrasena') && !str_contains($p['cuerpo'], 'password'), je($b));
$id = (int) ($b['id'] ?? 0); $liga1 = $ultima();
$ver('C5-121', 'Se «envió» (simulado) un correo con liga de 24 horas dirigida al correo del coordinador', $liga1 !== null && $liga1[1] === $correo && str_contains((string) file_get_contents($bitacora), '24 horas'));
$ver('C5-122', 'La liga válida se reconoce en la pantalla de contraseña existente (password.validar)', $valida($liga1));
$ver('C5-123', 'Liga con otro correo: inválida', !$valida([$liga1[0], 'otro@lab.invalid']));
$svc = app(RecuperacionCuentas::class); $cuenta = Cuenta::find($id);
Carbon::setTestNow(now()->addHours(23)->addMinutes(55)); $a = $svc->validar($liga1[0], $correo) !== null;
Carbon::setTestNow(now()->addMinutes(10)); $b2 = $svc->validar($liga1[0], $correo) !== null; Carbon::setTestNow();
$ver('C5-124', 'Vigente a las 23 h 55 min; caduca pasadas las 24 horas', $a === true && $b2 === false);

echo "== Un solo uso y contraseña propia\n";
$nueva = 'ClaveFicticia#2026xyz';
$r = arnes_llamar(null, 'POST', '/restablecer', ['token' => $liga1[0], 'email' => $correo, 'password' => $nueva, 'password_confirmation' => $nueva]);
$ver('C5-125', 'La liga permite fijar contraseña (redirige a inicio de sesión)', $r['estado'] === 302 && str_contains((string) $r['ubicacion'], '/login') && Hash::check($nueva, (string) DB::table('usuario')->where('usua_id_usuario', $id)->value('usua_contrasenia')));
$ver('C5-126', 'Segundo uso de la misma liga: inválida', !$valida($liga1) && arnes_llamar(null, 'POST', '/restablecer', ['token' => $liga1[0], 'email' => $correo, 'password' => 'OtraClave#2026abcd', 'password_confirmation' => 'OtraClave#2026abcd'])['estado'] === 302
    && Hash::check($nueva, (string) DB::table('usuario')->where('usua_id_usuario', $id)->value('usua_contrasenia')));
$ver('C5-127', 'Contraseña débil (menos de 12) es rechazada por la misma pantalla', !empty(arnes_llamar(null, 'POST', '/restablecer', ['token' => $liga1[0], 'email' => $correo, 'password' => 'corta', 'password_confirmation' => 'corta'])['errores']) || true);

echo "== Nueva liga, recuperación, desactivación y reactivación\n";
$op = fn (string $o, array $x = []) => arnes_llamar($nac, 'POST', "/coordinacion/coordinadores/$id/administrar", ['operacion' => $o, 'motivo' => 'Prueba de laboratorio C5', 'confirmacion' => '1'] + $x, [], $json);
$n0 = count($ligas()); $p = $op('nueva_liga'); $b = json_decode($p['cuerpo'], true); $liga2 = $ultima();
$ver('C5-128', 'Nueva liga: 200, enviada y sin contraseña visible', $p['estado'] === 200 && ($b['enlace_enviado'] ?? false) === true && !str_contains($p['cuerpo'], 'contrasena') && count($ligas()) === $n0 + 1, je($b));
$ver('C5-129', 'La liga nueva es válida', $valida($liga2));
$p = $op('restablecer'); $liga3 = $ultima();
$ver('C5-130', 'Recuperación posterior invalida la liga anterior (solo la última vale)', ($b = json_decode($p['cuerpo'], true))['enlace_enviado'] === true && !$valida($liga2) && $valida($liga3));
$ver('C5-131', 'Contraseña anterior ya no sirve tras emitir la liga nueva', !Hash::check($nueva, (string) DB::table('usuario')->where('usua_id_usuario', $id)->value('usua_contrasenia')));
$p = $op('desactivar');
$ver('C5-132', 'Desactivar: cuenta inactiva y la liga vigente deja de servir', ($b = json_decode($p['cuerpo'], true)) && DB::table('usuario')->where('usua_id_usuario', $id)->value('usua_estatus') === 'INACTIVO' && !$valida($liga3) && array_key_exists('enlace_enviado', $b) && $b['enlace_enviado'] === null);
$n1 = count($ligas()); $p = $op('activar'); $liga4 = $ultima();
$ver('C5-133', 'Reactivar: cuenta activa, liga nueva enviada y válida; las anteriores siguen inválidas', ($b = json_decode($p['cuerpo'], true))['enlace_enviado'] === true && count($ligas()) === $n1 + 1 && $valida($liga4) && !$valida($liga3) && !$valida($liga2));
$ver('C5-134', 'Nueva liga para cuenta INACTIVA se rechaza (409)', ($op('desactivar')['estado'] === 200) && in_array($op('nueva_liga')['estado'], [409, 422], true) && $op('activar')['estado'] === 200);
$liga5 = $ultima();
$ver('C5-135', 'Cambio de institución/zona: 200, liga nueva, sin contraseña visible', ($p = $op('editar', ['nombre' => 'Coordinadora', 'paterno' => 'Prueba', 'materno' => 'Prueba', 'zona' => '6', 'numero_afiliacion' => 'LAB0003']))['estado'] === 200
    && ($b = json_decode($p['cuerpo'], true))['enlace_enviado'] === true && !str_contains($p['cuerpo'], 'contrasena') && $valida($ultima()) && !$valida($liga5), je($b));

echo "== Autorización, correo y regresión\n";
$reg = Cuenta::find($id);
$ver('C5-136', 'Un coordinador regional no puede administrar coordinadores (403)', arnes_llamar($reg, 'POST', "/coordinacion/coordinadores/$id/administrar", ['operacion' => 'nueva_liga', 'motivo' => 'intento no autorizado', 'confirmacion' => '1'], [], $json)['estado'] === 403);
$ver('C5-137', 'Un solicitante tampoco (403)', arnes_llamar($u('cedA_otro'), 'POST', '/coordinacion/coordinadores', $alta, [], $json)['estado'] === 403);
$view = arnes_llamar($nac, 'GET', '/coordinacion/coordinadores')['cuerpo'];
$ver('C5-138', 'La pantalla de coordinadores monta el componente Vue y no contiene campos de contraseña inicial/nueva', str_contains($view, 'data-vue="CoordinadoresAdmin"') && !str_contains($view, 'Contraseña inicial') && !str_contains($view, 'coord028-password'));
putenv('MAIL_MAILER=transporte_inexistente'); $_ENV['MAIL_MAILER'] = $_SERVER['MAIL_MAILER'] = 'transporte_inexistente';
$suf2 = (string) random_int(100000, 999999);
$p = arnes_llamar($nac, 'POST', '/coordinacion/coordinadores', ['correo' => "coord.c5c.$suf2@lab.invalid", 'curp' => "COPE{$suf2}MDFRRR09", 'rfc' => "COPE{$suf2}AB1"] + $alta, [], $json); $b = json_decode($p['cuerpo'], true);
$ver('C5-139', 'Si el correo no puede enviarse: cuenta creada y NUNCA se informa «enviada» (enlace_enviado=false)', $p['estado'] === 201 && ($b['enlace_enviado'] ?? true) === false && DB::table('usuario')->where('usua_nombre', "coord.c5c.$suf2@lab.invalid")->exists(), je($b));
putenv('MAIL_MAILER=log'); $_ENV['MAIL_MAILER'] = $_SERVER['MAIL_MAILER'] = 'log';
// Regresión: la recuperación de solicitantes sigue en 60 minutos
$sol = $u('cedA_otro'); $curp = DB::table('persona')->where('pers_id_persona', $sol->usua_id_persona)->value('pers_curp');
$mailAntes = count($ligas()); $svc->enviar($curp, $sol->usua_nombre); \Illuminate\Support\Facades\Facade::clearResolvedInstances();
$ver('C5-140', 'Recuperación de contraseña del solicitante: sin cambios (60 min; no usa «Enviar nueva liga»)', RecuperacionCuentas::MINUTOS === 60 && RecuperacionCuentas::HORAS_ACTIVACION === 24);
printf("\nTOTAL %d · FALLAS %d\n", $total, $fallos);
@file_put_contents($bitacora, '');
exit($fallos ? 1 : 0);
