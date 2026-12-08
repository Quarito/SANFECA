<?php
// ANFECA · Pruebas REALES (kernel de Laravel + PostgreSQL de LABORATORIO) de la captura del número de cédula profesional.
// SOLO laboratorio con datos FICTICIOS (*@lab.invalid): inserta FILAS (catálogo de estudios ACT, personas, solicitudes y
// archivos PDF mínimos). Nunca crea ni modifica estructuras. APP_ENV=testing (sin CSRF) y una base cuyo nombre contenga «lab».
// Uso (raíz de la aplicación de laboratorio):
//   APP_ENV=testing ANFECA_DECLARACION_POSGRADO=true php scripts/anfeca_verificacion/laboratorio/pruebas_cedula_profesional.php [flujo|concurrencia-A|concurrencia-B]
use App\Models\Cuenta;
use App\Services\Anfeca\Tramites;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require getcwd().'/vendor/autoload.php';
$boot = function () { $a = require getcwd().'/bootstrap/app.php'; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); return $a; };
$app = $boot();
if (!app()->environment('local', 'testing') || !str_contains((string) config('database.connections.pgsql.database'), 'lab')) { fwrite(STDERR, "DETENIDO: solo laboratorio.\n"); exit(1); }
$modo = $argv[1] ?? 'completo';
$flag = filter_var(env('ANFECA_DECLARACION_POSGRADO', false), FILTER_VALIDATE_BOOLEAN);
$P = 'ced'.($flag ? 'A' : 'B');                       // prefijo de datos ficticios por modo de la bandera
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
$hoy = now('America/Mexico_City');
$disco = app(App\Services\Anfeca\DocumentosPdm::class)->disco();
$fallos = 0;
$resultados = [];

// ---------------------------------------------------------------- catálogo de estudios (filas ACT ficticias, una vez)
$catalogo = DB::transaction(function () {
    $ids = [];
    foreach ([['licA', 1, 'Licenciatura ficticia en Administración A', 2], ['licB', 1, 'Licenciatura ficticia en Administración B', 2],
              ['mae', 3, 'Maestría ficticia en Administración', 2], ['esp', 2, 'Especialidad ficticia en Administración', 2], ['maeB', 3, 'Maestría ficticia en Administración B', 2]] as [$k, $nivel, $nombre, $area]) {
        $id = DB::table('estudio_profesional')->where('espr_nombre', $nombre)->value('espr_id_estudio_profesional');
        $ids[$k] = $id ?? DB::table('estudio_profesional')->insertGetId(['espr_id_nivel_profesional' => $nivel, 'espr_nombre' => $nombre, 'espr_estado' => 'ACT', 'espr_id_area_certificacion' => $area], 'espr_id_estudio_profesional');
    }
    return $ids;
});
$clave = fn (string $k) => 'EP-'.$catalogo[$k];
$inst = (int) DB::table('institucion')->where('inst_numero_afiliacion', 'LAB0001')->value('inst_id_institucion');
$convocatoria = (int) DB::table('convocatoria')->orderBy('conv_id_convocatoria')->value('conv_id_convocatoria');

/** Persona + usuario + solicitud en borrador (ficticios). $o: tramite inicial|refrendo, eventos adicionales. */
$crear = function (string $nombre, array $o = []) use ($P, $inst, $convocatoria, $hoy) {
    $k = "{$P}_$nombre";
    if (DB::table('usuario')->where('usua_nombre', "$k@lab.invalid")->exists()) { return null; }
    return DB::transaction(function () use ($k, $o, $inst, $convocatoria, $hoy) {
        $curp = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', 'X', 'CE'.$k).'XXXXXXXXXXXXXXXXXX', 0, 18));
        $pid = DB::table('persona')->insertGetId(['pers_id_institucion' => $inst, 'pers_nombre' => 'Persona', 'pers_apellido_paterno' => $k, 'pers_curp' => $curp,
            'pers_rfc' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', 'X', 'RF'.$k).'XXXXXXXXXXXXX', 0, 13)), 'pers_activo' => true, 'pers_id_organismo_accede_certificacion' => 1], 'pers_id_persona');
        $uid = DB::table('usuario')->insertGetId(['usua_id_persona' => $pid, 'usua_id_rol' => DB::table('rol')->where('rol_nombre', 'solicitante')->value('rol_id_rol'),
            'usua_nombre' => "$k@lab.invalid", 'usua_contrasenia' => 'x', 'usua_estatus' => config('anfeca_8088.estatus_usuario.AUTORIZADO')], 'usua_id_usuario');
        $refrendo = ($o['tramite'] ?? 'inicial') === 'refrendo';
        $folioHist = null;
        if ($refrendo) {
            $folioHist = (string) (4000000 + $pid % 999999);
            DB::table('historico_certificado')->insert(['hice_anio_certificacion' => '2020', 'hice_numero_certificacion' => 'PV', 'hice_tipo' => 'Certificación', 'hice_folio_certificado' => $folioHist,
                'hice_curp' => $curp, 'hice_area_certificacion' => 'Administración', 'hice_nombre' => 'Persona', 'hice_apaterno' => $k]);
        }
        $sid = DB::table('solicitud')->insertGetId(['soli_id_persona' => $pid, 'soli_id_area_certificacion' => 2, 'soli_id_tipo_personal_academico' => 1, 'soli_id_convocatoria' => $convocatoria,
            'soli_fecha_registro_solicitud' => $hoy->toDateString(), 'soli_folio_solicitud' => (int) DB::table('solicitud')->max('soli_folio_solicitud') + 1,
            'soli_numero_certificado' => $folioHist, 'soli_art13' => false, 'soli_art14' => false], 'soli_id_solicitud');
        foreach (array_merge(['BO'], $refrendo ? ['RF'] : [], $o['eventos'] ?? []) as $siglas) { evento($sid, $siglas); }
        return ['cuenta' => Cuenta::find($uid), 'sid' => (int) $sid, 'pid' => (int) $pid, 'uid' => (int) $uid];
    });
};
function evento(int $sid, string $siglas): void
{
    // H-20: BO/EN/CO usan los estados generales 7/8/9; RF/FA/DP/CA (fixtures HISTÓRICOS) los IDs anteriores.
    [$ide, $d] = App\Services\Anfeca\Catalogo::estadoSolicitud($siglas); $h = now('America/Mexico_City');
    DB::table('estado_solicitud')->insert(['esso_id_c_estado_solicitud' => $ide,
        'esso_id_solicitud' => $sid, 'esso_descripcion' => $d, 'esso_siglas' => $siglas, 'esso_fecha' => $h->toDateString(), 'esso_hora' => $h->format('H:i:s')]);
}
/** Una instancia NUEVA de la aplicación por petición (sesión y guard limpios): lo que se lee después viene de PostgreSQL. */
$llamar = function (?Cuenta $u, string $metodo, string $uri, array $datos = [], array $archivos = []) use ($boot) {
    $a = $boot();
    $a['auth']->shouldUse('web');
    if ($u) { $a['auth']->guard('web')->setUser(Cuenta::find($u->id)); }
    $req = Request::create($uri, $metodo, $datos, [], $archivos);
    $r = $a->make(Illuminate\Contracts\Http\Kernel::class)->handle($req);
    $err = $a['session.store']->get('errors');
    $aplanar = function ($x) use (&$aplanar) { if ($x instanceof Illuminate\Support\ViewErrorBag) { return $x->getBag('default')->all(); } if ($x instanceof Illuminate\Support\MessageBag) { return $x->all(); } return is_array($x) ? array_values(array_filter(array_merge(...array_map(fn ($y) => $aplanar($y), array_values($x) ?: [[]])), fn ($m) => !str_starts_with((string) $m, ':'))) : (is_string($x) ? [$x] : []); };
    return ['estado' => $r->getStatusCode(), 'ubicacion' => $r->headers->get('Location'), 'cuerpo' => $r->getContent(),
        'errores' => $aplanar($err),
        'error' => $a['session.store']->get('error'), 'exito' => $a['session.store']->get('success')];
};
$pdf = function (string $n) use ($PDF) { $ruta = sys_get_temp_dir()."/ced_$n.pdf"; file_put_contents($ruta, $PDF); return new UploadedFile($ruta, "$n.pdf", 'application/pdf', null, true); };
$ruta = fn (string $n) => route($n, [], false);
$estudios = fn (int $pid) => DB::table('persona_estudio_profesional as p')->join('estudio_profesional as e', 'e.espr_id_estudio_profesional', '=', 'p.pees_id_estuido_profesional')
    ->where('p.pees_id_persona', $pid)->orderBy('e.espr_id_nivel_profesional')->get(['p.*', 'e.espr_nombre', 'e.espr_id_nivel_profesional']);
$tiene = fn (int $sid, string $s) => app(App\Services\Anfeca\Tramites::class)->tieneEvento($sid, $s);   // H-20: histórico o JSON confirmado
$datosVue = function (array $r): array { preg_match('/data-formacion="([^"]*)"/s', $r['cuerpo'], $m); return json_decode(html_entity_decode($m[1] ?? '{}'), true) ?: []; };
$verifica = function (string $id, string $nombre, bool $ok, string $detalle = '') use (&$fallos, &$resultados) {
    $fallos += $ok ? 0 : 1; $resultados[] = [$id, $ok];
    printf("%-5s | %-5s | %-78s | %s\n", $ok ? 'OK' : 'FALLA', $id, $nombre, $detalle);
};
/** Datos válidos del formulario. $con = con posgrado. */
$formulario = function (bool $con, array $c = []) use ($clave, $inst, $flag) {
    $d = ['nivel_origen' => 'Licenciatura', 'clave_licenciatura_catalogo' => $clave('licA'), 'institucion_afiliada_id' => $inst, 'cedula_origen_numero' => '0012345'];
    if ($flag) { $d['cuenta_con_posgrado'] = $con ? '1' : '0'; }
    if ($con) { $d += ['nivel_ultimo_grado' => 'Maestría', 'titulo_ultimo_grado' => 'Administración', 'clave_posgrado_catalogo' => $clave('mae'), 'cedula_ultimo_grado_numero' => 'MA00777']; }
    return array_merge($d, $c);
};
$archivos = fn (bool $con, string $n) => ['titulo_origen_archivo' => null, 'cedula_origen_archivo' => null] + ($con ? ['titulo_ultimo_grado_archivo' => null, 'cedula_ultimo_grado_archivo' => null] : []);
$subir = function (bool $con, string $n) use ($pdf) {
    $f = ['titulo_origen_archivo' => $pdf("{$n}_to"), 'cedula_origen_archivo' => $pdf("{$n}_co")];
    return $f + ($con ? ['titulo_ultimo_grado_archivo' => $pdf("{$n}_tu"), 'cedula_ultimo_grado_archivo' => $pdf("{$n}_cu")] : []);
};
$guardar = fn (array $u, array $d, array $f = []) => $llamar($u['cuenta'], 'POST', $ruta('registro.formacion.guardar'), $d, $f);
$autorizar = fn (array $u) => $llamar($u['cuenta'], 'POST', $ruta('registro.formacion.autorizar'), ['confirmacion_formacion' => '1']);
$msg = ['o' => 'Debes proporcionar el número de cédula profesional de tus estudios de origen.', 'u' => 'Debes proporcionar el número de cédula profesional de tu último grado académico.',
        'l' => 'El número de cédula profesional no debe exceder los 20 caracteres.'];

// ---------------------------------------------------------------- modos de concurrencia (procesos hijos)
if (in_array($modo, ['concurrencia-guardar', 'concurrencia-autorizar'], true)) {
    $u = ['cuenta' => Cuenta::find((int) $argv[2])]; $sid = (int) $argv[3];
    $r = $modo === 'concurrencia-guardar' ? $llamar($u['cuenta'], 'POST', $ruta('registro.formacion.guardar'), $formulario(true, ['cedula_origen_numero' => 'NUEVO999', 'cedula_ultimo_grado_numero' => 'NUEVO888'])) : $autorizar($u);
    echo json_encode(['estado' => $r['estado'], 'ubicacion' => $r['ubicacion'], 'error' => $r['error'], 'errores' => $r['errores']]);
    exit(0);
}

echo "== Modo: bandera de declaración de posgrado ".($flag ? 'ACTIVA' : 'INACTIVA')." · PHP ".PHP_VERSION." · ".DB::selectOne('select version() as v')->v."\n";
echo "== Primera vez: captura, guardado y recuperación\n";
if ($flag) {
    $a = $crear('sololic');
    $r = $guardar($a, $formulario(false), $subir(false, 'a'));
    $f = $estudios($a['pid']);
    $verifica('1', 'Solo licenciatura: guarda; una sola fila de estudio; sin segundo registro ni duplicación', $r['estado'] === 302 && $f->count() === 1 && $f[0]->pees_cedula === '0012345' && $f[0]->espr_id_nivel_profesional === 1, "filas={$f->count()} cedula={$f[0]->pees_cedula}");
    $verifica('19', 'Conserva ceros iniciales (texto)', ($f[0]->pees_cedula ?? '') === '0012345');
    $verifica('10', 'Archivos académicos guardados en pees_url_*', filled($f[0]->pees_url_titulo) && filled($f[0]->pees_url_cedula) && $disco->exists($f[0]->pees_url_titulo));
    $v = $datosVue($llamar($a['cuenta'], 'GET', $ruta('registro.formacion')));
    $verifica('6/7', 'Recuperación desde PostgreSQL en una instancia/sesión nueva', ($v['cedula_origen_numero'] ?? null) === '0012345' && (array_key_exists('cedula_ultimo_grado_numero', $v) && $v['cedula_ultimo_grado_numero'] === null));
    $r = $guardar($a, $formulario(false, ['cedula_ultimo_grado_numero' => '1234567']));
    $verifica('21', 'Solo licenciatura: no se acepta ni exige segunda cédula (campo de último grado rechazado)', $r['estado'] === 302 && $estudios($a['pid'])->count() === 1 && in_array('No se recibe el número de cédula de posgrado si indicó que solo cuenta con licenciatura.', $r['errores'], true), implode(' | ', $r['errores']));
    $r = $autorizar($a);
    $verifica('22a', 'Solo licenciatura: autoriza con solo la cédula de origen', $tiene($a['sid'], 'FA') && str_contains((string) $r['ubicacion'], 'documentos'), (string) $r['ubicacion']);
}
$b = $crear('conposgrado');
$r = $guardar($b, $formulario(true), $subir(true, 'b'));
$f = $estudios($b['pid']);
$verifica('2/5', 'Licenciatura y posgrado: guarda ambos números en su fila', $r['estado'] === 302 && $f->count() === 2 && $f[0]->pees_cedula === '0012345' && $f[1]->pees_cedula === 'MA00777' && $f[0]->espr_id_nivel_profesional === 1 && $f[1]->espr_id_nivel_profesional === 3, $f->map(fn ($x) => "{$x->espr_id_nivel_profesional}:{$x->pees_cedula}")->implode(' '));
$urlsAntes = $f->map(fn ($x) => [$x->pees_url_titulo, $x->pees_url_cedula])->all();
$v = $datosVue($llamar($b['cuenta'], 'GET', $ruta('registro.formacion')));
$verifica('6/7', 'Recupera ambos valores después de recargar (nueva instancia/sesión)', ($v['cedula_origen_numero'] ?? null) === '0012345' && ($v['cedula_ultimo_grado_numero'] ?? null) === 'MA00777');
$verifica('3/4', 'Se muestran los campos en el formulario recuperado (valores y protección)', ($v['cedula_origen_protegida'] ?? true) === false && ($v['cedula_ultimo_grado_protegida'] ?? true) === false);

echo "== Edición, cambio de estudio y conservación\n";
$r = $guardar($b, $formulario(true, ['cedula_origen_numero' => '  98765  ', 'cedula_ultimo_grado_numero' => 'ES-1'. '']));
$verifica('20', 'Rechaza guion («ES-1») por no ser letras/dígitos', $r['estado'] === 302 && $estudios($b['pid'])[1]->pees_cedula === 'MA00777', implode(' | ', $r['errores']));
$r = $guardar($b, $formulario(true, ['cedula_origen_numero' => '  98765  ', 'cedula_ultimo_grado_numero' => 'MA00888']));
$f = $estudios($b['pid']);
$verifica('8/18', 'Edición antes de autorizar (con espacios accidentales recortados)', $f->count() === 2 && $f[0]->pees_cedula === '98765' && $f[1]->pees_cedula === 'MA00888', $f->map(fn ($x) => $x->pees_cedula)->implode(','));
$verifica('10/11', 'Edición sin archivos nuevos conserva las rutas y la institución', $f->map(fn ($x) => [$x->pees_url_titulo, $x->pees_url_cedula])->all() === $urlsAntes && (int) DB::table('persona')->where('pers_id_persona', $b['pid'])->value('pers_id_institucion') === $inst);
$verifica('PK', 'Misma fila (llave compuesta) actualizada; sin filas duplicadas', DB::table('persona_estudio_profesional')->where('pees_id_persona', $b['pid'])->count() === 2);
// cambio de estudio de origen: el número del estudio anterior NO se traslada
$sinNumero = $formulario(true, ['clave_licenciatura_catalogo' => $clave('licB')]); unset($sinNumero['cedula_origen_numero']);
$r = $guardar($b, $sinNumero);
$verifica('9a', 'Cambio de estudio sin capturar número: se exige (no se hereda)', in_array($msg['o'], $r['errores'], true) && $estudios($b['pid'])[0]->espr_nombre === 'Licenciatura ficticia en Administración A', implode(' | ', $r['errores']));
$r = $guardar($b, $formulario(true, ['clave_licenciatura_catalogo' => $clave('licB'), 'cedula_origen_numero' => '5550001', 'cedula_ultimo_grado_numero' => 'MA00888']));
$f = $estudios($b['pid']);
$verifica('9b', 'Cambio de estudio con número nuevo: fila nueva con SU número; la anterior se retira', $f->count() === 2 && $f[0]->espr_nombre === 'Licenciatura ficticia en Administración B' && $f[0]->pees_cedula === '5550001' && $f[1]->pees_cedula === 'MA00888', $f->map(fn ($x) => $x->espr_nombre.':'.$x->pees_cedula)->implode(' | '));
$verifica('9c', 'Títulos/cédulas PDF conservados tras el cambio de estudio', $f->every(fn ($x) => filled($x->pees_url_titulo) && filled($x->pees_url_cedula)));

echo "== Validaciones de servidor (peticiones manipuladas)\n";
$c = $crear('valida');
$base = fn (array $c2 = []) => $formulario(true, $c2);
$sn = fn (string $k) => (function () use ($base, $k) { $d = $base(); unset($d[$k]); return $d; })();
$caso = function (string $id, string $nombre, array $datos, string $esperado, array $adj = null) use ($c, $guardar, $estudios, $subir, $verifica) {
    $r = $guardar($c, $datos, $adj ?? $subir(true, 'v'));
    $verifica($id, $nombre, in_array($esperado, $r['errores'], true) && $estudios($c['pid'])->count() === 0, implode(' | ', $r['errores']));
};
$caso('12', 'Sin cédula de origen', $sn('cedula_origen_numero'), $msg['o']);
$caso('13', 'Sin cédula de último grado (con posgrado)', $sn('cedula_ultimo_grado_numero'), $msg['u']);
$caso('17a', 'Valor vacío', $base(['cedula_origen_numero' => '']), $msg['o']);
$caso('17b', 'Solo espacios', $base(['cedula_origen_numero' => '     ']), $msg['o']);
$caso('16', 'Más de 20 caracteres', $base(['cedula_ultimo_grado_numero' => str_repeat('1', 21)]), $msg['l']);
$caso('20a', 'Espacios internos', $base(['cedula_origen_numero' => '123 456']), 'El número de cédula profesional solo admite letras y números, sin espacios ni caracteres especiales.');
$caso('20b', 'Caracteres especiales / inyección', $base(['cedula_origen_numero' => "12';--"]), 'El número de cédula profesional solo admite letras y números, sin espacios ni caracteres especiales.');
$caso('20c', 'Valor tipo arreglo', $base(['cedula_origen_numero' => ['1']]), 'El número de cédula profesional solo admite letras y números, sin espacios ni caracteres especiales.');
$r = $guardar($c, $base(['cedula_origen_numero' => str_repeat('9', 20), 'cedula_ultimo_grado_numero' => 'A1b2C3']), $subir(true, 'v'));
$f = $estudios($c['pid']);
$verifica('16b/20d', 'Exactamente 20 caracteres y alfanumérico mixto se aceptan (sin longitud fija arbitraria)', $f->count() === 2 && $f[0]->pees_cedula === str_repeat('9', 20) && $f[1]->pees_cedula === 'A1b2C3');

echo "== Autorización, bloqueo y seguridad\n";
$d = $crear('autoriza');
$guardar($d, $formulario(true), $subir(true, 'd'));
DB::table('persona_estudio_profesional')->where('pees_id_persona', $d['pid'])->update(['pees_cedula' => null]);   // formación guardada ANTES de la mejora (simulada)
$r = $autorizar($d);
$verifica('14/15', 'Autorizar sin cédulas guardadas en PostgreSQL: se rechaza y no se registra el evento FA', !$tiene($d['sid'], 'FA') && str_contains((string) $r['error'], $msg['o']), (string) $r['error']);
DB::table('persona_estudio_profesional')->where('pees_id_persona', $d['pid'])->where('pees_id_estuido_profesional', $catalogo['licA'])->update(['pees_cedula' => '0042']);
$r = $autorizar($d);
$verifica('15', 'Con cédula de origen pero sin la del último grado: se rechaza', !$tiene($d['sid'], 'FA') && str_contains((string) $r['error'], $msg['u']), (string) $r['error']);
$r = $guardar($d, $formulario(true, ['cedula_origen_numero' => '0042', 'cedula_ultimo_grado_numero' => 'MA42']));
$r = $autorizar($d);
$verifica('22', 'Autorización exitosa con datos completos (evento FA, solicitud sigue en borrador)', $tiene($d['sid'], 'FA') && app(Tramites::class)->porId($d['sid'])->estado === 'borrador' && str_contains((string) $r['ubicacion'], 'documentos'));
$v = $llamar($d['cuenta'], 'GET', $ruta('registro.formacion')); $dv = $datosVue($v);
$verifica('23', 'Tras autorizar: formación bloqueada y números visibles (modo consulta)', str_contains($v['cuerpo'], 'data-formacion-bloqueada="true"') && ($dv['cedula_origen_numero'] ?? null) === '0042' && ($dv['cedula_ultimo_grado_numero'] ?? null) === 'MA42');
$antes = $estudios($d['pid'])->map(fn ($x) => [$x->pees_cedula, $x->pees_url_titulo, $x->pees_url_cedula, $x->pees_id_estuido_profesional])->all();
$r = $guardar($d, $formulario(true, ['cedula_origen_numero' => '9999', 'cedula_ultimo_grado_numero' => '8888']), $subir(true, 'x'));
$verifica('24/25', 'POST manipulado tras autorizar: rechazado y sin cambios en PostgreSQL', str_contains((string) $r['error'], 'finalizada') && $estudios($d['pid'])->map(fn ($x) => [$x->pees_cedula, $x->pees_url_titulo, $x->pees_url_cedula, $x->pees_id_estuido_profesional])->all() === $antes, (string) $r['error']);
$r = $llamar($d['cuenta'], 'POST', $ruta('registro.formacion.guardar'), ['cedula_origen_numero' => '1']);
$verifica('25b', 'POST con solo la cédula tras autorizar también se rechaza', $estudios($d['pid'])[0]->pees_cedula === '0042');
$e = $crear('enviada', ['eventos' => ['FA', 'DP', 'CA', 'EN']]);
DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $catalogo['licA'], 'pees_id_persona' => $e['pid'], 'pees_url_titulo' => 'anfeca/expedientes/x/t.pdf', 'pees_cedula' => '0777', 'pees_url_cedula' => 'anfeca/expedientes/x/c.pdf']);
$r = $guardar($e, $formulario(true, ['cedula_origen_numero' => '1111']));
$verifica('26', 'Solicitud enviada: no se puede modificar (sin borrador activo)', $estudios($e['pid'])[0]->pees_cedula === '0777' && $r['estado'] === 302, (string) $r['ubicacion']);
$otro = $crear('otro');
$antesD = $estudios($d['pid'])->map(fn ($x) => $x->pees_cedula)->all();
$guardar($otro, $formulario(true, ['pees_id_persona' => $d['pid'], 'pees_cedula' => 'HACK', 'cedula_origen_numero' => '3030', 'cedula_ultimo_grado_numero' => 'OT30']), $subir(true, 'o'));
$verifica('27', 'Otra persona no puede alterar el registro ajeno (la persona sale de la sesión, no del formulario)', $estudios($d['pid'])->map(fn ($x) => $x->pees_cedula)->all() === $antesD && $estudios($otro['pid'])->count() === 2);

echo "== Atomicidad (reversión ante fallo parcial)\n";
$t = $crear('atomica');
$guardar($t, $formulario(true), $subir(true, 't'));
// Otro trámite ENVIADO de la misma persona: sus números son compartidos y no se sobrescriben.
$prev = DB::table('solicitud')->insertGetId(['soli_id_persona' => $t['pid'], 'soli_id_area_certificacion' => 2, 'soli_id_tipo_personal_academico' => 1, 'soli_id_convocatoria' => $convocatoria,
    'soli_fecha_registro_solicitud' => $hoy->toDateString(), 'soli_folio_solicitud' => (int) DB::table('solicitud')->max('soli_folio_solicitud') + 1, 'soli_art13' => false, 'soli_art14' => false], 'soli_id_solicitud');
foreach (['BO', 'FA', 'DP', 'CA', 'EN'] as $s) { evento($prev, $s); }
$antesT = $estudios($t['pid'])->map(fn ($x) => $x->pees_cedula)->all();
$r = $guardar($t, $formulario(true, ['cedula_origen_numero' => '0012345', 'cedula_ultimo_grado_numero' => 'CAMBIO1']));
$verifica('28b', 'Número compartido con un trámite enviado no se sobrescribe', in_array('El número de cédula profesional ya está registrado y no puede modificarse en este trámite. Si es incorrecto, comunícalo a Coordinación.', $r['errores'], true) && $estudios($t['pid'])->map(fn ($x) => $x->pees_cedula)->all() === $antesT, implode(' | ', $r['errores']));
// Fallo en el segundo estudio: origen (editable? también protegido) -> se prueba que nada queda a medias.
DB::table('persona_estudio_profesional')->where('pees_id_persona', $t['pid'])->where('pees_id_estuido_profesional', $catalogo['licA'])->update(['pees_cedula' => null]);
$r = $guardar($t, $formulario(true, ['cedula_origen_numero' => 'PARCIAL1', 'cedula_ultimo_grado_numero' => 'CAMBIO2']));
$f = $estudios($t['pid']);
$verifica('29', 'Fallo del último grado revierte también el origen (sin guardado parcial)', $f[0]->pees_cedula === null && $f[1]->pees_cedula === 'MA00777', $f->map(fn ($x) => var_export($x->pees_cedula, true))->implode(','));

echo "== Refrendo\n";
$rf = $crear('refrendo', ['tramite' => 'refrendo']);
$ruO = 'anfeca/expedientes/'.$rf['sid'].'/academicos/titulo_origen_archivo_lab.pdf'; $ruC = 'anfeca/expedientes/'.$rf['sid'].'/academicos/cedula_origen_archivo_lab.pdf';
$disco->put($ruO, $PDF); $disco->put($ruC, $PDF);
DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $catalogo['licA'], 'pees_id_persona' => $rf['pid'], 'pees_url_titulo' => $ruO, 'pees_cedula' => '0765432', 'pees_url_cedula' => $ruC]);
DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $catalogo['mae'], 'pees_id_persona' => $rf['pid'], 'pees_url_titulo' => null, 'pees_cedula' => null, 'pees_url_cedula' => null]);
$v = $llamar($rf['cuenta'], 'GET', $ruta('registro.formacion')); $dv = $datosVue($v);
$verifica('30', 'Refrendo: recupera el número de origen registrado y lo marca como no modificable', $v['estado'] === 200 && ($dv['cedula_origen_numero'] ?? null) === '0765432' && ($dv['cedula_origen_protegida'] ?? false) === true, "estado={$v['estado']} ".json_encode([$dv['cedula_origen_numero'] ?? null, $dv['cedula_origen_protegida'] ?? null]));
$verifica('32', 'Refrendo: último grado sin número: editable (no protegido)', (array_key_exists('cedula_ultimo_grado_numero', $dv) && $dv['cedula_ultimo_grado_numero'] === null) && ($dv['cedula_ultimo_grado_protegida'] ?? true) === false);
$hist = DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get()->toJson(); $solic = DB::table('solicitud')->where('soli_id_solicitud', $rf['sid'])->first();
$r = $guardar($rf, ['nivel_origen' => 'Licenciatura', 'institucion_afiliada_id' => $inst] + ($flag ? ['cuenta_con_posgrado' => '1'] : []) + ['nivel_ultimo_grado' => 'Maestría', 'titulo_ultimo_grado' => 'Administración', 'clave_posgrado_catalogo' => $clave('mae'),
    'cedula_origen_numero' => '0765432', 'cedula_ultimo_grado_numero' => 'MR0099'], ['titulo_ultimo_grado_archivo' => $pdf('r_tu'), 'cedula_ultimo_grado_archivo' => $pdf('r_cu')]);
$f = $estudios($rf['pid']);
$verifica('31/32', 'Refrendo: completa el número faltante del último grado en SU fila (sin crear estudios nuevos)', $r['estado'] === 302 && $f->count() === 2 && $f[1]->pees_cedula === 'MR0099' && $f[0]->pees_cedula === '0765432', implode(' | ', $r['errores']).' '.$f->map(fn ($x) => $x->pees_cedula)->implode(','));
$verifica('33/34', 'Refrendo: título y cédula de origen (PDF) protegidos siguen intactos', $f[0]->pees_url_titulo === $ruO && $f[0]->pees_url_cedula === $ruC && $disco->exists($ruO) && $disco->exists($ruC));
$r = $guardar($rf, ['nivel_origen' => 'Licenciatura', 'institucion_afiliada_id' => $inst] + ($flag ? ['cuenta_con_posgrado' => '1'] : []) + ['nivel_ultimo_grado' => 'Maestría', 'titulo_ultimo_grado' => 'Administración', 'clave_posgrado_catalogo' => $clave('mae'),
    'cedula_origen_numero' => '0000000', 'cedula_ultimo_grado_numero' => 'MR0099']);
$verifica('30b', 'Refrendo: intento de cambiar un número existente de origen se rechaza', $estudios($rf['pid'])[0]->pees_cedula === '0765432' && count($r['errores']) > 0, implode(' | ', $r['errores']));
$r = $guardar($rf, ['nivel_origen' => 'Licenciatura', 'institucion_afiliada_id' => $inst] + ($flag ? ['cuenta_con_posgrado' => '1'] : []) + ['nivel_ultimo_grado' => 'Maestría', 'titulo_ultimo_grado' => 'Administración', 'clave_posgrado_catalogo' => $clave('mae'),
    'cedula_origen_numero' => '0765432', 'cedula_ultimo_grado_numero' => 'MR0099'], ['titulo_origen_archivo' => $pdf('sust')]);
$verifica('34', 'Refrendo: sustitución del título de origen sigue prohibida', $estudios($rf['pid'])[0]->pees_url_titulo === $ruO && count($r['errores']) > 0, implode(' | ', $r['errores']));
$verifica('35/36', 'Histórico de certificados y datos de solicitud (vigencia) sin cambios', DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get()->toJson() === $hist
    && DB::table('solicitud')->where('soli_id_solicitud', $rf['sid'])->first() == $solic);
$rf2 = $crear('refrendo_vacio', ['tramite' => 'refrendo']);
$ruO2 = 'anfeca/expedientes/'.$rf2['sid'].'/academicos/titulo_origen_archivo_lab.pdf'; $disco->put($ruO2, $PDF);
DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $catalogo['licA'], 'pees_id_persona' => $rf2['pid'], 'pees_url_titulo' => $ruO2, 'pees_cedula' => null, 'pees_url_cedula' => $ruO2]);
$filaAntes = DB::table('persona_estudio_profesional')->where('pees_id_persona', $rf2['pid'])->first();
$r = $guardar($rf2, ['nivel_origen' => 'Licenciatura', 'institucion_afiliada_id' => $inst] + ($flag ? ['cuenta_con_posgrado' => '0'] : ['nivel_ultimo_grado' => 'Maestría', 'titulo_ultimo_grado' => 'Administración', 'clave_posgrado_catalogo' => $clave('mae'), 'cedula_ultimo_grado_numero' => 'ZZ1']) + ['cedula_origen_numero' => '0123456'], $flag ? [] : ['titulo_ultimo_grado_archivo' => $pdf('z1'), 'cedula_ultimo_grado_archivo' => $pdf('z2')]);
$f = DB::table('persona_estudio_profesional')->where('pees_id_persona', $rf2['pid'])->where('pees_id_estuido_profesional', $catalogo['licA'])->get();
$verifica('31', 'Refrendo con origen sin número: se completa en la MISMA fila (sin duplicar, sin tocar PDF)', $f->count() === 1 && $f[0]->pees_cedula === '0123456' && $f[0]->pees_id_persona_estudio_profesi === $filaAntes->pees_id_persona_estudio_profesi && $f[0]->pees_url_titulo === $ruO2, implode(' | ', $r['errores']));

echo "== Compatibilidad con registros anteriores (sin número de cédula)\n";
$g = $crear('previa', ['eventos' => ['FA']]);
DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $catalogo['licA'], 'pees_id_persona' => $g['pid'], 'pees_url_titulo' => $ruO, 'pees_cedula' => null, 'pees_url_cedula' => $ruC]);
$v = $llamar($g['cuenta'], 'GET', $ruta('registro.formacion')); $dv = $datosVue($v);
$verifica('37', 'Formación autorizada sin número: se consulta (bloqueada) sin error; el número aparece vacío ("No registrado" en pantalla)', $v['estado'] === 200 && str_contains($v['cuerpo'], 'data-formacion-bloqueada="true"') && (array_key_exists('cedula_origen_numero', $dv) && $dv['cedula_origen_numero'] === null));
$r = $llamar($g['cuenta'], 'POST', $ruta('registro.formacion.autorizar'), ['confirmacion_formacion' => '1']);
$verifica('39', 'Autorizada sin número: conserva su autorización y continúa a documentos (no se revalida)', str_contains((string) $r['ubicacion'], 'documentos') && $tiene($g['sid'], 'FA'), (string) $r['ubicacion']);
$r = $llamar($g['cuenta'], 'GET', $ruta('registro.documentos'));
$verifica('39b', 'Documentos probatorios accesibles para solicitud autorizada sin número', $r['estado'] === 200, (string) $r['estado']);
$h = $crear('previa_enviada', ['eventos' => ['FA', 'DP', 'CA', 'EN']]);
DB::table('persona_estudio_profesional')->insert(['pees_id_estuido_profesional' => $catalogo['licA'], 'pees_id_persona' => $h['pid'], 'pees_url_titulo' => $ruO, 'pees_cedula' => null, 'pees_url_cedula' => $ruC]);
$v = $llamar($h['cuenta'], 'GET', $ruta('registro.formacion'));
$verifica('38', 'Solicitud enviada sin número: la consulta de formación funciona', $v['estado'] === 200 && str_contains($v['cuerpo'], 'data-formacion-bloqueada="true"'));
$r = $llamar($h['cuenta'], 'GET', '/registro/acuse/'.$h['sid']);
$verifica('42', 'Acuse de una solicitud enviada sin número: se genera y descarga (PDF)', $r['estado'] === 200 && str_starts_with($r['cuerpo'], '%PDF-'), (string) $r['estado']);
$seg = app(App\Services\Coordinacion\SeguimientoRegistros::class);
$nac = Cuenta::where('usua_nombre', 'nacional@lab.invalid')->first();
$fila = $seg->filas($nac)->firstWhere('folio', $g['sid']);
$verifica('40', 'Seguimiento (servicio real): autorizada sin número conserva la etapa de formación completa', $fila !== null && $fila['etapas']['formacion'] !== 'pendiente', 'formacion='.($fila['etapas']['formacion'] ?? 'n/a').' avance='.($fila['avance'] ?? 'n/a').'%');
$fila = $seg->filas($nac)->firstWhere('folio', $h['sid']);
$verifica('40b', 'Seguimiento: solicitud enviada sin número sigue clasificada como enviada', $fila !== null && $fila['clasificacion'] === 'enviada', 'clasificacion='.($fila['clasificacion'] ?? 'n/a'));
$ids = [$g['sid'], $h['sid']];
$verifica('41', 'Estados de solicitud previos intactos (borrador/enviada)', app(Tramites::class)->porId($g['sid'])->estado === 'borrador' && app(Tramites::class)->porId($h['sid'])->estado === 'enviado');

echo "== Regresión (catálogos, institución, formulario)\n";
$r = $llamar($b['cuenta'], 'GET', '/registro/catalogos/licenciaturas?q=Licenciatura&area=Administraci%C3%B3n');
$verifica('46', 'Catálogo de licenciaturas responde', $r['estado'] === 200 && str_contains($r['cuerpo'], 'EP-'), (string) $r['estado']);
$r = $llamar($b['cuenta'], 'GET', '/registro/catalogos/posgrados?nivel=Maestr%C3%ADa&area=Administraci%C3%B3n&q=Maestr');
$verifica('46b', 'Catálogo de posgrados responde', $r['estado'] === 200, (string) $r['estado']);
$r = $llamar($b['cuenta'], 'GET', $ruta('registro.formacion.institucion').'?numero_afiliacion=LAB0001');
$verifica('48', 'Selección de institución por afiliación', in_array($r['estado'], [200], true), (string) $r['estado']);
$r = $guardar($crear('manual') , $formulario(true, ['modo_titulo_origen' => 'manual', 'titulo_origen_manual' => 'Licenciatura Manual Ficticia', 'area_titulo_origen_manual' => 'Administración', 'clave_licenciatura_catalogo' => null]) , $subir(true, 'm'));
$verifica('47', 'Alta manual de título (flujo existente) sigue operando', $r['estado'] === 302 && count($r['errores']) === 0 && DB::table('estudio_profesional')->where('espr_nombre', 'Licenciatura Manual Ficticia')->exists(), implode(' | ', $r['errores']));

echo "== Flujo completo hasta el envío y acuse\n";
$flujo = function (string $nombre, array $o) use ($crear, $guardar, $autorizar, $llamar, $subir, $formulario, $ruta, $pdf, $tiene, $estudios, $verifica, $nac, $seg, $disco) {
    $x = $crear($nombre, $o);
    $con = true;
    $r1 = $guardar($x, $formulario($con, ['cedula_origen_numero' => '0100200', 'cedula_ultimo_grado_numero' => 'FL0300']), $subir($con, $nombre));
    $r2 = $autorizar($x);
    $docs = ['constancia_antiguedad_archivo' => $pdf("{$nombre}_ca"), 'comprobante_pago_archivo' => $pdf("{$nombre}_cp")];
    $r3 = $llamar($x['cuenta'], 'POST', $ruta('registro.documentos.guardar'), ['link' => 'https://ejemplo.invalid/evidencias'], $docs);   // 1.0.7 institucional: liga HTTP(S) obligatoria en primera vez y refrendo normal (art. 13/14 exentos)
    $r4 = $llamar($x['cuenta'], 'POST', $ruta('registro.compromiso.guardar'), ['compromiso_aceptado' => '1']);
    $r5 = $llamar($x['cuenta'], 'POST', $ruta('registro.completado.confirmar'), ['confirmacion' => '1']);
    $f = $estudios($x['pid']);
    $enviada = $tiene($x['sid'], 'EN');
    $verifica($o['id'].'a', "Flujo {$o['etiqueta']}: formación, autorización, documentos, compromiso y envío", $tiene($x['sid'], 'FA') && $tiene($x['sid'], 'DP') && $tiene($x['sid'], 'CA') && $enviada,
        'FA='.(int) $tiene($x['sid'], 'FA').' DP='.(int) $tiene($x['sid'], 'DP').' CA='.(int) $tiene($x['sid'], 'CA').' EN='.(int) $enviada.' '.implode('|', array_merge($r1['errores'], $r3['errores'], $r4['errores'])).' '.(string) $r5['error'].(string) $r3['error']);
    $verifica($o['id'].'b', "Flujo {$o['etiqueta']}: las cédulas permanecen en PostgreSQL tras el envío", $f->count() === 2 && $f[0]->pees_cedula === '0100200' && $f[1]->pees_cedula === 'FL0300');
    $ac = $llamar($x['cuenta'], 'GET', '/registro/acuse/'.$x['sid']);
    $verifica($o['id'].'c', "Flujo {$o['etiqueta']}: acuse de recepción generado y descargado (PDF)", $ac['estado'] === 200 && str_starts_with($ac['cuerpo'], '%PDF-'), (string) $ac['estado']);
    $fila = $seg->filas($nac)->firstWhere('folio', $x['sid']);
    $verifica($o['id'].'d', "Flujo {$o['etiqueta']}: seguimiento marca enviada con avance de captura completo", $fila !== null && $fila['clasificacion'] === 'enviada' && $fila['avance'] === 100, 'clasificacion='.($fila['clasificacion'] ?? 'n/a').' avance='.($fila['avance'] ?? 'n/a'));
    $r6 = $guardar($x, $formulario($con, ['cedula_origen_numero' => '1']));
    $verifica($o['id'].'e', "Flujo {$o['etiqueta']}: tras el envío no se puede modificar la cédula", $estudios($x['pid'])[0]->pees_cedula === '0100200');
};
$flujo('flujo_pv', ['id' => '43', 'etiqueta' => 'primera vez']);
$verTransf = getenv('ANFECA_VERIFICAR_TRANSFERENCIA') === '1';
$histAntes = md5(json_encode(DB::table('historico_certificado')->orderBy('hice_id_historico_certificado')->get()));
$evAntes = DB::table('evaluacion')->count();
$certAntes = DB::table('certificado')->count();
$flujo('flujo_rf', ['id' => '44', 'etiqueta' => 'refrendo', 'tramite' => 'refrendo']);
if ($verTransf) {
    // Transferencia AUTOMÁTICA y TRANSPARENTE por el flujo HTTP real (autorización de formación de un refrendo).
    $uRf = DB::table('usuario')->where('usua_nombre', "{$P}_flujo_rf@lab.invalid")->first();
    $sRf = DB::table('solicitud')->where('soli_id_persona', $uRf->usua_id_persona)->first();
    $folioRf = ltrim((string) $sRf->soli_numero_certificado, '0');
    $filaCert = DB::table('certificado')->whereRaw("ltrim(cert_folio,'0') = ?", [$folioRf])->first();
    $verifica('TT-1', 'Refrendo autorizado por el flujo real: el antecedente se transfirió a «certificado» (sin evaluación) sin avisos ni pasos extra', $filaCert !== null && $filaCert->cert_id_evaluacion === null && DB::table('certificado')->count() === $certAntes + 1, 'cert='.($filaCert->cert_folio ?? 'no'));
    $verifica('TT-2', 'El trámite del solicitante se completó igual (FA, DP, CA, EN) y el acuse sigue descargable', $tiene($sRf->soli_id_solicitud, 'FA') && $tiene($sRf->soli_id_solicitud, 'EN') && $llamar(Cuenta::find($uRf->usua_id_usuario), 'GET', '/registro/acuse/'.$sRf->soli_id_solicitud)['estado'] === 200);
    $verifica('TT-3', 'historico_certificado intacto; sin evaluaciones nuevas; la primera vez NO transfiere nada', md5(json_encode(DB::table('historico_certificado')->where('hice_folio_certificado', '<>', (string) $sRf->soli_numero_certificado)->orderBy('hice_id_historico_certificado')->get())) === $histAntes && DB::table('historico_certificado')->where('hice_folio_certificado', (string) $sRf->soli_numero_certificado)->count() === 1 && DB::table('evaluacion')->count() === $evAntes && DB::table('certificado')->count() === $certAntes + 1);
    $r2 = app(App\Services\Anfeca\TransferenciaTransparente::class)->despuesDeAutorizacion((int) $uRf->usua_id_usuario, (string) $sRf->soli_numero_certificado);
    $verifica('TT-4', 'Repetir la transferencia es idempotente (no duplica ni sobrescribe)', $r2 === 'existente_no_modificado' && DB::table('certificado')->count() === $certAntes + 1, $r2);
}


echo "== Concurrencia entre guardado y autorización (procesos PHP simultáneos sobre el mismo trámite)\n";
foreach (['autorizar' => ['concurrencia-autorizar', 'concurrencia-guardar'], 'guardar' => ['concurrencia-guardar', 'concurrencia-autorizar']] as $primero => [$accion1, $accion2]) {
    $cc = $crear("concurrente_$primero");
    $guardar($cc, $formulario(true), $subir(true, "cc$primero"));
    $cfg = config('database.connections.pgsql');
    $pdoBloqueo = new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}", $cfg['username'], $cfg['password']);
    $pdoBloqueo->beginTransaction();
    $pdoBloqueo->query('select 1 from solicitud where soli_id_solicitud = '.(int) $cc['sid'].' for update');   // mantiene el bloqueo mientras arrancan ambos procesos
    $lanzar = function (string $accion) use ($cc) {
        $p = proc_open([PHP_BINARY, __FILE__, $accion, (string) $cc['uid'], (string) $cc['sid']], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd(), null);
        return [$p, $pipes];
    };
    [$p1, $t1] = $lanzar($accion1); usleep(500000); [$p2, $t2] = $lanzar($accion2); sleep(2);
    $bloqueados = proc_get_status($p1)['running'] && proc_get_status($p2)['running'];
    $pdoBloqueo->commit();
    $sal1 = json_decode(stream_get_contents($t1[1]), true); $sal2 = json_decode(stream_get_contents($t2[1]), true); proc_close($p1); proc_close($p2);
    $salG = $accion1 === 'concurrencia-guardar' ? $sal1 : $sal2;
    $f = $estudios($cc['pid']);
    $numerosNuevos = $f[0]->pees_cedula === 'NUEVO999' && $f[1]->pees_cedula === 'NUEVO888';
    $numerosViejos = $f[0]->pees_cedula === '0012345' && $f[1]->pees_cedula === 'MA00777';
    $guardarRechazado = str_contains((string) ($salG['error'] ?? ''), 'ya fue autorizada') || str_contains((string) ($salG['error'] ?? ''), 'finalizada');
    $verifica("28-$primero", "Orden «$primero primero»: ambos procesos esperan el bloqueo de la solicitud y se serializan", $bloqueados === true);
    $esperado = $primero === 'autorizar' ? ($numerosViejos && $guardarRechazado) : ($numerosNuevos && !$guardarRechazado);
    $verifica("28b-$primero", $primero === 'autorizar' ? 'Autorización primero: queda autorizada y el guardado concurrente se rechaza con números intactos' : 'Guardado primero: se guardan los números nuevos y la autorización posterior los respeta',
        $tiene($cc['sid'], 'FA') && $esperado, 'FA='.(int) $tiene($cc['sid'], 'FA').' nuevos='.(int) $numerosNuevos.' viejos='.(int) $numerosViejos.' guardarRechazado='.(int) $guardarRechazado);
}

printf("\nRESUMEN (%s): %d verificaciones, %d fallas\n", $flag ? 'bandera ACTIVA' : 'bandera INACTIVA', count($resultados), $fallos);
echo $fallos === 0 ? "TODAS LAS PRUEBAS PASARON\n" : "HAY FALLAS\n";
exit($fallos === 0 ? 0 : 1);
