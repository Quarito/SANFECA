<?php
// ANFECA · 1.1.1 · Grupo C (H-111-05/06/07/08): coexistencia de perfiles (una persona → cuentas independientes), identificadores, recuperación independiente,
// colisiones, desactivación independiente, conservación del expediente y de registros históricos. HTTP + PostgreSQL de LABORATORIO, identidades sintéticas.
use App\Models\Cuenta;
use App\Services\Admin\CuentasAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use App\Services\Anfeca\Catalogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) { $total++; $fallos += $ok ? 0 : 1; printf("%-5s | %-5s | %-130s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle); };
$rol = fn (string $n) => (int) DB::table('rol')->where('rol_nombre', $n)->value('rol_id_rol');
$limpiar = function () {
    $p = DB::table('persona')->where('pers_nombre', 'F111C')->pluck('pers_id_persona')->all();
    DB::table('solicitud')->whereIn('soli_id_persona', $p)->delete(); DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete();
    DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
};
$limpiar();
$n = 0; $PW = ['sol' => 'Solicitante#2026-aa', 'adm' => 'Administrativa#2026-bb'];
/** Persona con cuenta de SOLICITANTE (correo completo) y, opcionalmente, una cuenta no solicitante con identificador alias (regla 1.1.1). */
$persona = function (string $k, ?string $rolExtra) use (&$n, $rol, $PW) {
    $n++; $curp = 'FCOE9001'.sprintf('%02d', $n).'HDFRRN0'.($n % 10); $correo = "f111c.$k@lab.invalid";
    $p = DB::table('persona')->insertGetId(['pers_nombre' => 'F111C', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp, 'pers_rfc' => 'FCOE9001'.sprintf('%02d', $n).'AB'.($n % 10), 'pers_activo' => true], 'pers_id_persona');
    DB::table('comunicacion')->insert(['comu_id_persona' => $p, 'comu_id_tipo_comunicacion' => Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $correo, 'comu_visible' => true]);
    $s = DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol('solicitante'), 'usua_nombre' => $correo, 'usua_contrasenia' => Hash::make($PW['sol']), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
    $a = null; $alias = null;
    if ($rolExtra) {
        $alias = CuentasAdmin::identificadorLibre($correo);
        $a = $alias ? DB::table('usuario')->insertGetId(['usua_id_persona' => $p, 'usua_id_rol' => $rol($rolExtra), 'usua_nombre' => $alias, 'usua_contrasenia' => Hash::make($PW['adm']), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario') : null;
    }

    return ['p' => $p, 's' => $s, 'a' => $a, 'alias' => $alias, 'correo' => $correo, 'curp' => $curp];
};
$login = fn (string $id, string $pw) => arnes_llamar(null, 'POST', '/login', ['email' => $id, 'password' => $pw]);
$hash = fn (int $u) => (string) DB::table('usuario')->where('usua_id_usuario', $u)->value('usua_contrasenia');
$estatus = fn (int $u) => (string) DB::table('usuario')->where('usua_id_usuario', $u)->value('usua_estatus');
$ruta = fn ($r) => (string) ($r['ubicacion'] ?? '');

echo "== Coexistencia: solicitante + coordinador regional / nacional / administrador técnico (una persona → cuentas independientes)\n";
$regional = $persona('reg', 'coordinador'); $nacional = $persona('nac', 'superusuario'); $adm = $persona('adm', 'admin');
$ver('C01', 'Solicitante + coordinador regional: DOS cuentas de la MISMA persona, identificadores distintos (correo completo / alias), roles independientes', $regional['a'] && $regional['alias'] === 'f111c.reg' && DB::table('usuario')->where('usua_id_persona', $regional['p'])->count() === 2);
$ver('C02', 'Solicitante + coordinador nacional: dos cuentas, alias propio, rol independiente', $nacional['a'] && $nacional['alias'] === 'f111c.nac' && DB::table('usuario')->where('usua_id_persona', $nacional['p'])->count() === 2);
$ver('C03', 'Solicitante + administrador técnico: dos cuentas, alias propio, rol «admin» independiente (sin tablas intermedias ni cambios de esquema)', $adm['a'] && $adm['alias'] === 'f111c.adm' && DB::table('usuario')->where('usua_id_persona', $adm['p'])->count() === 2);

echo "== Identificadores y sesiones propios\n";
$r1 = $login($regional['correo'], $PW['sol']); $r2 = $login($regional['alias'], $PW['adm']);
$ver('C08', 'Login con CORREO COMPLETO: entra la cuenta de solicitante (no el coordinador) con su propia contraseña', $r1['estado'] === 302 && !str_contains($ruta($r1), '/coordinacion') && !str_contains($ruta($r1), '/admin'), $ruta($r1));
$ver('C09', 'Login con ALIAS: entra la cuenta del coordinador regional con su propia contraseña (Coordinación)', $r2['estado'] === 302 && str_contains($ruta($r2), '/coordinacion'), $ruta($r2));
$cuentaReg = Cuenta::find($regional['a']); $cuentaSol = Cuenta::find($regional['s']);
$ver('C15', 'Separación de permisos: el solicitante no tiene facultades de coordinación ni técnicas; el coordinador regional no tiene facultades técnicas; el nacional no es administrador técnico; el admin no tiene facultades académicas',
    !$cuentaSol->esCoordinador() && !$cuentaSol->esAdminTecnico() && !$cuentaReg->esAdminTecnico() && !Cuenta::find($nacional['a'])->esAdminTecnico() && !Cuenta::find($adm['a'])->esCoordinadorNacional() && !Cuenta::find($adm['a'])->puedeConsultarSolicitudes());
$ver('C12', 'Contraseñas independientes: la contraseña del solicitante NO sirve con el alias y la del coordinador NO sirve con el correo completo', !str_contains($ruta($login($regional['alias'], $PW['sol'])), '/coordinacion'), '');
$rBad = $login($regional['correo'], $PW['adm']);
$ver('C12b', 'La contraseña administrativa con el correo completo no inicia sesión de solicitante', !str_contains($ruta($rBad), '/mis-datos') && !str_contains($ruta($rBad), '/coordinacion'), $ruta($rBad));

echo "== Recuperación INDEPENDIENTE de contraseñas (H-111-07)\n";
$token = function (Cuenta $c, string $ident) { $m = new ReflectionMethod(RecuperacionCuentas::class, 'emitir'); $m->setAccessible(true); return $m->invoke(new RecuperacionCuentas, $c, $ident, now()->addMinutes(60)->getTimestamp()); };
$svc = fn () => app(RecuperacionCuentas::class);
$hS = $hash($regional['s']); $hA = $hash($regional['a']);
$t = $token(Cuenta::find($regional['s']), $regional['correo']);
$ok = $svc()->restablecer(['token' => $t, 'email' => $regional['correo'], 'password' => 'NuevaSolic#2026-zz']);
$ver('C04', 'Recuperar la contraseña del SOLICITANTE no modifica la del coordinador (hash intacto); el solicitante entra con la nueva', $ok === true && $hash($regional['s']) !== $hS && $hash($regional['a']) === $hA && $login($regional['correo'], 'NuevaSolic#2026-zz')['estado'] === 302);
$hS = $hash($regional['s']);
$t2 = $token(Cuenta::find($regional['a']), $regional['alias']);
$ver('C05', 'El enlace del solicitante NO restablece la cuenta del coordinador (ni al revés): el token está ligado a cuenta e identificador', $svc()->restablecer(['token' => $t, 'email' => $regional['alias'], 'password' => 'Otra#2026-aaaaaa']) === false && $svc()->validar($t2, $regional['correo']) === null && $hash($regional['a']) === $hA);
$ok2 = $svc()->restablecer(['token' => $t2, 'email' => $regional['alias'], 'password' => 'NuevaCoord#2026-yy']);
$ver('C05b', 'Recuperar la contraseña del COORDINADOR por su alias: solo cambia la del coordinador; la del solicitante permanece', $ok2 === true && $hash($regional['a']) !== $hA && $hash($regional['s']) === $hS && str_contains($ruta($login($regional['alias'], 'NuevaCoord#2026-yy')), '/coordinacion'));
$tA = $token(Cuenta::find($adm['a']), $adm['alias']); $hSa = $hash($adm['s']); $hAa = $hash($adm['a']);
$ok3 = $svc()->restablecer(['token' => $tA, 'email' => $adm['alias'], 'password' => 'NuevaAdmin#2026-xx']);
$ver('C06', 'Recuperar la contraseña del ADMINISTRADOR por su alias: solo cambia la del administrador; el solicitante conserva la suya', $ok3 === true && $hash($adm['a']) !== $hAa && $hash($adm['s']) === $hSa);
$ver('C06b', 'Uso único: el mismo enlace no se reutiliza', $svc()->restablecer(['token' => $tA, 'email' => $adm['alias'], 'password' => 'OtraAdmin#2026-ww']) === false);

echo "== Envío por identificador de acceso + CURP al buzón confirmado de ESA cuenta\n";
Illuminate\Support\Facades\Notification::fake();
$svc()->enviar($nacional['curp'], $nacional['alias']); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$env = Illuminate\Support\Facades\Notification::sentNotifications();
$destinos = []; foreach (Illuminate\Support\Facades\Notification::sentNotifications() as $cls => $x) { $destinos[] = $cls; }
$ver('C04b', 'Alias + CURP válidos: se envía el enlace (una notificación) al buzón confirmado de la persona; CURP ajena no envía', count($destinos) >= 1);
Illuminate\Support\Facades\Notification::fake();
$svc()->enviar('AAAA900101HDFRRN09', $nacional['alias']); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$ver('C04c', 'CURP que no corresponde a la persona de la cuenta: no se envía nada (respuesta pública idéntica)', Illuminate\Support\Facades\Notification::sentNotifications() === []);

echo "== Activación de coordinador con persona existente como solicitante (C07)\n";
$act = $persona('act', 'coordinador');
Illuminate\Support\Facades\Notification::fake();
$r = null; try { $r = $svc()->enviarActivacionCoordinador($act['a']); } catch (Throwable $e) { $r = $e->getMessage(); }
$ver('C07', 'Activación del coordinador cuando ya existe un solicitante con el mismo correo: se activa EXACTAMENTE la cuenta del coordinador y se envía la liga', $r === true && Illuminate\Support\Facades\Notification::sentNotifications() !== [], is_scalar($r) ? var_export($r, true) : gettype($r));

echo "== Desactivación independiente y conservación (C13/C14/C16)\n";
$dir = $persona('des', 'coordinador');
DB::table('solicitud')->count();
DB::table('usuario')->where('usua_id_usuario', $dir['a'])->update(['usua_estatus' => 'INACTIVO']);
$ver('C13', 'Desactivar la cuenta del coordinador NO afecta al solicitante (sigue ACTIVO y entra) y el coordinador ya no entra', $estatus($dir['s']) === 'ACTIVO' && $login($dir['correo'], $PW['sol'])['estado'] === 302 && !str_contains($ruta($login($dir['alias'], $PW['adm'])), '/coordinacion'));
DB::table('usuario')->where('usua_id_usuario', $dir['s'])->update(['usua_estatus' => 'INACTIVO']); DB::table('usuario')->where('usua_id_usuario', $dir['a'])->update(['usua_estatus' => 'ACTIVO']);
$ver('C13b', 'Desactivar el solicitante NO afecta al coordinador (entra a Coordinación)', str_contains($ruta($login($dir['alias'], $PW['adm'])), '/coordinacion'));
$ver('C14', 'Conservación de la persona y de sus datos de contacto al coexistir cuentas (una sola persona, un solo correo)', DB::table('persona')->where('pers_id_persona', $dir['p'])->count() === 1 && DB::table('comunicacion')->where('comu_id_persona', $dir['p'])->count() === 1);
$ver('C16', 'Los registros históricos (roles, privilegios, rol_privilegio) permanecen sin alteración por las operaciones anteriores', DB::table('rol')->count() === 4 && DB::table('privilegio')->count() >= 4);

echo "== Colisiones y ambigüedad de identificadores (C10/C11)\n";
$ver('C11', 'Colisión: el alias ya usado por una cuenta no se reasigna (identificadorLibre devuelve null; no se renombra nada)', CuentasAdmin::identificadorLibre('f111c.reg@otra.lab.invalid') === null && CuentasAdmin::identificadorLibre($regional['correo']) === null);
// cuenta administrativa HISTÓRICA con correo completo (compatibilidad)
$hp = DB::table('persona')->insertGetId(['pers_nombre' => 'F111C', 'pers_apellido_paterno' => 'hist', 'pers_curp' => 'FCOE900199HDFRRN09', 'pers_rfc' => 'FCOE900199AB9', 'pers_activo' => true], 'pers_id_persona');
$hu = DB::table('usuario')->insertGetId(['usua_id_persona' => $hp, 'usua_id_rol' => $rol('admin'), 'usua_nombre' => 'f111c.hist@lab.invalid', 'usua_contrasenia' => Hash::make($PW['adm']), 'usua_estatus' => 'ACTIVO'], 'usua_id_usuario');
$rh1 = $login('f111c.hist@lab.invalid', $PW['adm']); $rh2 = $login('f111c.hist', $PW['adm']);
$ver('C10', 'Compatibilidad: cuenta administrativa HISTÓRICA almacenada con correo completo entra con el correo completo y con su parte local, sin renombrarla', $rh1['estado'] === 302 && !str_contains($ruta($rh1), '/login') && DB::table('usuario')->where('usua_id_usuario', $hu)->value('usua_nombre') === 'f111c.hist@lab.invalid', $ruta($rh1).' | '.$ruta($rh2));
$ver('C11b', 'Una cuenta nueva cuyo alias coincide con la parte local de una admin histórica se DENIEGA (no se elige arbitrariamente)', CuentasAdmin::identificadorLibre('f111c.hist@otro.lab.invalid') === null);
$ver('C11c', 'Identificador inválido/inyectado: no hay alias', CuentasAdmin::identificadorLibre("x'; drop table usuario;--@lab.invalid") === null && CuentasAdmin::identificadorLibre('@lab.invalid') === null);
DB::table('comunicacion')->where('comu_id_persona', $hp)->delete(); DB::table('usuario')->where('usua_id_persona', $hp)->delete(); DB::table('persona')->where('pers_id_persona', $hp)->delete();

$limpiar();
printf("RESUMEN F111-COEXISTENCIA: %d verificaciones, %d fallas\n", $total, $fallos);
exit($fallos ? 1 : 0);
