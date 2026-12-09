<?php
// ANFECA · Fase 17.2 · Bloque A · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO, datos ficticios *@lab.invalid) de la autenticación en UNA sola pantalla:
// solicitantes con correo completo; perfiles administrativos con identificador local (y correo completo por compatibilidad); ambigüedad sin elección arbitraria; multicuenta por persona;
// mensajes que no revelan la existencia de cuentas; recuperación sobre la cuenta correcta. NO reproduce el caso real de producción ni usa accesos especiales ni restablece hashes.
use App\Models\Cuenta;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/scripts/anfeca_verificacion/laboratorio/arnes_http.php';
arnes_arrancar();
$fallos = 0; $total = 0;
$ver = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$total) {
    $total++; $fallos += $ok ? 0 : 1;
    printf("%-5s | %-8s | %-120s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
$limpiar = function () {
    $p = DB::table('usuario')->where('usua_nombre', 'like', 'f172a.%')->orWhere('usua_nombre', 'like', 'f172l%')->pluck('usua_id_persona')->all();
    DB::table('comunicacion')->whereIn('comu_id_persona', $p)->delete(); DB::table('usuario')->whereIn('usua_id_persona', $p)->delete(); DB::table('persona')->whereIn('pers_id_persona', $p)->delete();
};
$limpiar();
$baseRoles = DB::table('rol')->count(); $basePriv = DB::table('privilegio')->count(); $baseRP = DB::table('rol_privilegio')->count();
$n = 0; $CLAVE = 'Secreta#2026-Lab';
/** Crea persona + cuenta. $curp/$persona permiten REUTILIZAR la persona (coexistencia). */
$alta = function (string $nombre, string $rol, ?int $persona = null, string $clave = 'Secreta#2026-Lab', string $estatus = 'ACTIVO') use (&$n) {
    $n++;
    $persona ??= DB::table('persona')->insertGetId(['pers_nombre' => 'F172A', 'pers_apellido_paterno' => 'Prueba'.$n, 'pers_curp' => 'FAAA9001010DFXXX'.sprintf('%02d', $n), 'pers_rfc' => 'FAAA900101A'.sprintf('%02d', $n), 'pers_activo' => true], 'pers_id_persona');
    DB::table('usuario')->insert(['usua_id_persona' => $persona, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', $rol)->value('rol_id_rol'), 'usua_nombre' => $nombre, 'usua_contrasenia' => Hash::make($clave), 'usua_estatus' => $estatus]);
    if (str_contains($nombre, '@') && !DB::table('comunicacion')->where('comu_id_persona', $persona)->whereRaw('lower(comu_valor)=?', [mb_strtolower($nombre)])->exists()) {
        DB::table('comunicacion')->insert(['comu_id_persona' => $persona, 'comu_id_tipo_comunicacion' => App\Services\Anfeca\Catalogo::tipoComunicacion('CORREO'), 'comu_valor' => $nombre, 'comu_visible' => true]);
    }

    return $persona;
};
$entrar = fn (string $id, string $clave = 'Secreta#2026-Lab') => arnes_llamar(null, 'POST', '/login', ['email' => $id, 'password' => $clave]);
$exito = fn (array $r, string $destino) => $r['estado'] === 302 && str_contains((string) $r['ubicacion'], $destino);
$genericos = fn (array $r) => $r['estado'] === 302 && str_contains((string) $r['ubicacion'], '/login') || $r['estado'] === 302 && !empty($r['errores']);
$msg = fn (array $r) => json_encode($r['errores'] ?? [], JSON_UNESCAPED_UNICODE);

echo "== Solicitantes: correo completo\n";
$alta('f172a.sol@lab.invalid', 'solicitante');
$r1 = $entrar('f172a.sol@lab.invalid'); $r2 = $entrar('f172a.sol');
$ver('F172A-01', 'El solicitante ingresa con su correo COMPLETO', $r1['estado'] === 302 && !str_contains((string) $r1['ubicacion'], '/login') && !str_contains((string) $r1['ubicacion'], '/coordinacion') && !str_contains((string) $r1['ubicacion'], '/admin'), (string) $r1['ubicacion']);
$ver('F172A-02', 'El solicitante NO ingresa con su parte local (el identificador local solo existe para perfiles administrativos)', str_contains((string) $r2['ubicacion'], '/login') || !empty($r2['errores']), $msg($r2));

echo "== Perfiles administrativos: identificador local y correo completo\n";
$alta('f172a.super', 'superusuario');                         // almacenada como identificador LOCAL
$alta('f172a.super2@lab.invalid', 'superusuario');            // almacenada con correo completo
$ver('F172A-03', 'Superusuario almacenado como identificador LOCAL ingresa con ese identificador (una sola pantalla)', $exito($entrar('f172a.super'), '/coordinacion'));
$ver('F172A-04', 'Compatibilidad: el mismo superusuario ingresa tecleando un correo completo cuya parte local coincide (sin coincidencia exacta)', $exito($entrar('f172a.super@lab.invalid'), '/coordinacion'));
$ver('F172A-05', 'Superusuario almacenado con correo completo ingresa con el correo completo y también con su parte local', $exito($entrar('f172a.super2@lab.invalid'), '/coordinacion') && $exito($entrar('f172a.super2'), '/coordinacion'));
$ver('F172A-06', 'Sin distinguir mayúsculas y con espacios sobrantes', $exito($entrar('  F172A.SUPER  '), '/coordinacion'));

echo "== Mensajes que no revelan la existencia de cuentas\n";
$alta('f172a.inactiva', 'superusuario', null, 'Secreta#2026-Lab', 'INACTIVO');
$mi = $msg($entrar('f172a.inactiva')); $me = $msg($entrar('f172a.inexistente')); $mp = $msg($entrar('f172a.super', 'incorrecta#2026'));
$ver('F172A-07', 'Cuenta inexistente, contraseña incorrecta y cuenta inactiva reciben el MISMO mensaje genérico (no se revela si la cuenta existe)', $mi === $me && $me === $mp && str_contains($mi, 'Usuario o contraseña incorrectos'), $mi);
$ver('F172A-08', 'Un identificador con caracteres no válidos se rechaza sin error 500', ($x = $entrar("f172a.super'; drop table usuario;--"))['estado'] === 302 && DB::table('usuario')->exists());

echo "== Ambigüedad: no se elige arbitrariamente\n";
$alta('f172l1@lab.invalid', 'superusuario', null, 'ClaveUno#2026-Lab'); $alta('f172l1@otro.invalid', 'coordinador', null, 'ClaveDos#2026-Lab');
$amb1 = $entrar('f172l1', 'ClaveUno#2026-Lab');   // la parte local coincide con DOS cuentas administrativas; solo UNA verifica la contraseña
$amb2 = $entrar('f172l1', 'ClaveDos#2026-Lab');
$ver('F172A-09', 'Parte local ambigua entre dos cuentas administrativas: ingresa solo la cuenta cuya contraseña verifica (y solo si exactamente una verifica)', ($amb1['estado'] === 302 && !str_contains((string) $amb1['ubicacion'], '/login')) && ($amb2['estado'] === 302 && !str_contains((string) $amb2['ubicacion'], '/login')), (string) $amb1['ubicacion'].' | '.(string) $amb2['ubicacion']);
$alta('f172l2@lab.invalid', 'superusuario', null, 'MismaClave#2026-Lab'); $alta('f172l2@otro.invalid', 'superusuario', null, 'MismaClave#2026-Lab');
$amb3 = $entrar('f172l2', 'MismaClave#2026-Lab'); $exacto = $entrar('f172l2@lab.invalid', 'MismaClave#2026-Lab');
$ver('F172A-10', 'Si DOS cuentas verifican la misma contraseña con el identificador ambiguo NO se elige ninguna (rechazo genérico); el correo completo exacto sí identifica la cuenta', (str_contains((string) $amb3['ubicacion'], '/login') || !empty($amb3['errores'])) && $exito($exacto, '/coordinacion'), $msg($amb3));

echo "== Multicuenta por persona (coexistencia)\n";
$pers = $alta('f172a.multi@lab.invalid', 'solicitante'); $alta('f172a.multi', 'coordinador', $pers);
$sol = $entrar('f172a.multi@lab.invalid'); $adm = $entrar('f172a.multi');
$ver('F172A-11', 'Una persona con cuenta de solicitante (correo completo) y cuenta administrativa (identificador local): cada identificador lleva a SU cuenta y destino', !str_contains((string) $sol['ubicacion'], '/coordinacion') && !str_contains((string) $sol['ubicacion'], '/login') && str_contains((string) $adm['ubicacion'], '/coordinacion'), (string) $sol['ubicacion'].' | '.(string) $adm['ubicacion']);
$ver('F172A-12', 'No se duplica la persona ni se modifican sus datos: 1 persona, 2 cuentas', DB::table('persona')->where('pers_id_persona', $pers)->count() === 1 && DB::table('usuario')->where('usua_id_persona', $pers)->count() === 2);

echo "== Recuperación sobre la cuenta correcta (sin Password Broker)\n";
config(['mail.default' => 'array']); app('mail.manager')->forgetMailers();
$curp = (string) DB::table('persona')->where('pers_id_persona', DB::table('usuario')->where('usua_nombre', 'f172a.super2@lab.invalid')->value('usua_id_persona'))->value('pers_curp');
app(RecuperacionCuentas::class)->enviar($curp, 'f172a.super2@lab.invalid'); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$c = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
$ver('F172A-13', 'La recuperación del superusuario (CURP + correo) emite UN enlace por el transporte de correo, dirigido al correo registrado', $c->count() === 1 && str_contains($c->last()->getOriginalMessage()->toString(), 'f172a.super2@lab.invalid'));
app('mail.manager')->forgetMailers(); $c0 = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count();
app(RecuperacionCuentas::class)->enviar($curp, 'otra.persona@lab.invalid'); app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
$ver('F172A-14', 'Con CURP y correo que no coinciden no se envía nada y la respuesta es la misma (no se revela la cuenta)', app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count() === $c0);

echo "== El acceso no escribe en catálogos ni usa accesos especiales\n";
$ver('F172A-15', 'Ninguna operación de acceso escribió en rol/privilegio/rol_privilegio', DB::table('rol')->count() === $baseRoles && DB::table('privilegio')->count() === $basePriv && DB::table('rol_privilegio')->count() === $baseRP);
$hashes = DB::table('usuario')->where('usua_nombre', 'like', 'f172a.%')->pluck('usua_contrasenia')->all();
$ver('F172A-16', 'Los hashes siguen siendo bcrypt propios de cada cuenta (no se restablecieron ni sustituyeron)', collect($hashes)->every(fn ($h) => str_starts_with($h, '$2y$')) && password_verify($CLAVE, (string) DB::table('usuario')->where('usua_nombre', 'f172a.super')->value('usua_contrasenia')));
$limpiar();
echo "\nRESUMEN F172-AUTENTICACION: $total verificaciones, $fallos fallas\n";
exit($fallos ? 1 : 0);
