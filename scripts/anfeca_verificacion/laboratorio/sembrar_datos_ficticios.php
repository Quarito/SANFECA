<?php
// ANFECA · Datos FICTICIOS para laboratorio aislado (NUNCA 8097 ni producción). Solo inserta FILAS; no toca estructuras.
// Uso (desde la raíz de la aplicación de laboratorio): php scripts/anfeca_verificacion/laboratorio/sembrar_datos_ficticios.php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local', 'testing') || !str_contains((string) config('database.connections.pgsql.database'), 'lab')) {
    fwrite(STDERR, "DETENIDO: solo APP_ENV=local/testing y una base cuyo nombre contenga 'lab'.\n"); exit(1);
}
$ahora = fn () => [now('America/Mexico_City')->toDateString(), now('America/Mexico_City')->format('H:i:s')];
DB::transaction(function () use ($ahora) {
    foreach ([[1, 'Administración Ficticia ANFECA', 'ANFECA'], [2, 'CACECA ficticio', 'CACECA'], [3, 'CACSLA ficticio', 'CACSLA']] as [$id, $o, $s]) {
        DB::table('organismo_accede_certificacion')->insertOrIgnore(['orac_id_organismo_accede_certificacion' => $id, 'orac_organismo' => $o, 'orac_siglas' => $s, 'orac_estado' => true]);
    }
    // Catálogos como en las evidencias de 8097 (valores institucionales de lectura).
    foreach ([[1, 'Contaduría Pública'], [2, 'Administración'], [3, 'Informática Administrativa'], [4, 'Negocios Internacionales'], [5, 'Otras Disciplinas Vinculadas al Ámbito Económico Administrativo']] as [$i, $d]) {
        DB::table('area_certificacion')->insertOrIgnore(['area_id_area_certificacion' => $i, 'area_descripcion' => $d]);
    }
    foreach ([[1, 'Profesoras y profesores de Tiempo Completo (40 horas)'], [2, 'Profesoras y profesores de Medio Tiempo (20 horas)'], [3, 'Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas']] as [$i, $d]) {
        DB::table('tipo_personal_academico')->insertOrIgnore(['tipa_id_tipo_personal_academico' => $i, 'tipa_descripcion' => $d, 'tipa_estado' => true]);
    }
    DB::table('entidad_federativa')->insertOrIgnore(['enfe_id_entidad_federativa' => 1, 'enfe_nombre' => 'Entidad Ficticia']);
    $inst = fn ($n) => DB::table('institucion')->where('inst_numero_afiliacion', $n)->value('inst_id_institucion');
    // Sin contraseñas en el repositorio: se usa LAB_CLAVE o una aleatoria que se imprime una sola vez (solo laboratorio).
    $plana = getenv('LAB_CLAVE') ?: bin2hex(random_bytes(9));
    echo "Contraseña ficticia de laboratorio para todas las cuentas *@lab.invalid: $plana\n";
    $clave = Hash::make($plana);
    $roles = DB::table('rol')->pluck('rol_id_rol', 'rol_nombre');
    $personas = [
        // clave => [nombre, ap, curp, rfc, institucion, rol, organismo]
        'nacional' => ['Nacional', 'Lab', 'LANA000101HDFXXX01', 'LANA000101AA1', null, 'superusuario', 1],
        'coord' => ['Coordinadora', 'Lab', 'LACO000101MDFXXX02', 'LACO000101AA2', 'LAB0001', 'coordinador', 1],
        'solZ5' => ['Persona', 'Zona Cinco', 'PZCI000101MDFXXX03', 'PZCI000101AA3', 'LAB0001', 'solicitante', 1],
        'solZ7' => ['Persona', 'Zona Siete', 'PZSI000101HDFXXX04', 'PZSI000101AA4', 'LAB0002', 'solicitante', 1],
        'borZ5' => ['Persona', 'Borrador Cinco', 'PBCI000101MDFXXX05', 'PBCI000101AA5', 'LAB0001', 'solicitante', 1],
    ];
    $ids = [];
    foreach ($personas as $k => [$n, $ap, $curp, $rfc, $in, $rol, $org]) {
        $pid = DB::table('persona')->insertGetId(['pers_id_institucion' => $in ? $inst($in) : null, 'pers_nombre' => $n, 'pers_apellido_paterno' => $ap,
            'pers_curp' => $curp, 'pers_rfc' => $rfc, 'pers_activo' => true, 'pers_id_organismo_accede_certificacion' => $org], 'pers_id_persona');
        $uid = DB::table('usuario')->insertGetId(['usua_id_persona' => $pid, 'usua_id_rol' => $roles[$rol], 'usua_nombre' => "$k@lab.invalid",
            'usua_contrasenia' => $clave, 'usua_estatus' => 'DATOS_AUTORIZADOS'], 'usua_id_usuario');
        $ids[$k] = [$pid, $uid];
        $max = (int) DB::table('comunicacion')->max('comu_id_comunicacion');
        DB::table('comunicacion')->insert(['comu_id_comunicacion' => $max + 1, 'comu_id_persona' => $pid, 'comu_id_tipo_comunicacion' => 1, 'comu_valor' => "$k@lab.invalid", 'comu_visible' => true]);
        DB::table('comunicacion')->insert(['comu_id_comunicacion' => $max + 2, 'comu_id_persona' => $pid, 'comu_id_tipo_comunicacion' => 3, 'comu_valor' => '5500000000', 'comu_visible' => true]);
        DB::table('domicilio')->insert(['domi_id_persona' => $pid, 'domi_id_entidad_federativa' => 1, 'domi_calle' => 'Calle Ficticia', 'domi_numero_ext' => '10', 'domi_numero_int' => $k === 'solZ5' ? '2B' : null]);
    }
    $conv = DB::table('convocatoria')->orderBy('conv_id_convocatoria')->value('conv_id_convocatoria');
    $est = function ($sol, $siglas) use ($ahora) {
        [$f, $h] = $ahora();
        $d = config("anfeca_8088.estados_solicitud.$siglas");
        DB::table('estado_solicitud')->insert(['esso_id_c_estado_solicitud' => DB::table('c_estado_solicitud')->where('ceso_estado_solicitud', $d)->value('ceso_id_c_estado_solicitud'),
            'esso_id_solicitud' => $sol, 'esso_descripcion' => $d, 'esso_siglas' => $siglas, 'esso_fecha' => $f, 'esso_hora' => $h]);
    };
    foreach (['solZ5' => [1, 1, true], 'solZ7' => [2, 1, true], 'borZ5' => [3, 2, false]] as $k => [$area, $tp, $enviada]) {
        $sid = DB::table('solicitud')->insertGetId(['soli_id_persona' => $ids[$k][0], 'soli_id_area_certificacion' => $area, 'soli_id_tipo_personal_academico' => $tp,
            'soli_id_convocatoria' => $conv, 'soli_fecha_registro_solicitud' => now('America/Mexico_City')->toDateString(),
            'soli_folio_solicitud' => (int) DB::table('solicitud')->max('soli_folio_solicitud') + 1, 'soli_art13' => false, 'soli_art14' => false], 'soli_id_solicitud');
        $est($sid, 'BO');
        if ($enviada) { foreach (['FA', 'DP', 'CA', 'EN'] as $s) { $est($sid, $s); } }
        echo "$k solicitud=$sid usuario={$ids[$k][1]}\n";
    }
    echo 'nacional usuario='.$ids['nacional'][1].' coord usuario='.$ids['coord'][1]."\n";
});
