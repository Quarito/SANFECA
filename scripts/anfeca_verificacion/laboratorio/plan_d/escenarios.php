<?php
use App\Models\Cuenta;
use App\Services\Admin\InvitacionesAdmin;
use App\Services\Admin\AutorizacionTecnica;
use App\Services\Admin\AutorizacionAdmin;
use App\Services\Anfeca\Autenticacion\RecuperacionCuentas;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Carbon;

function checkD(bool $ok, string $caso): void {
    echo ($ok ? 'PASS ' : 'FAIL ').$caso.PHP_EOL;
    if (!$ok) exit(1);
}
function denegadaD(Closure $operacion): bool {
    try { $operacion(); } catch (Throwable) { return true; }
    return false;
}
function pruebasD($db, $priv, $password, $inicial) {
    $app = app();
    $app->instance('request', Illuminate\Http\Request::create('https://plan-d.test/coordinacion/altas-administrativas'));
    $svc = app(InvitacionesAdmin::class);
    $operador = Cuenta::find(1);
    $opciones = $svc->opciones($operador);
    checkD(count($opciones) === 3, 'A02 Tres mandatos sintéticos reconocidos');
    foreach ([3=>'S01',4=>'S02',5=>'S03'] as $id=>$codigo) {
        checkD(!$svc->opciones(Cuenta::find($id)), "$codigo Sin delegación");
    }
    checkD(!AutorizacionAdmin::puedeAcceder($operador) && $operador->tieneAlcanceNacional(), 'S30 Facultad nacional sin acceso técnico');
    $d = ['id'=>$opciones[0]['id'],'email'=>'primera@lab.invalid','password'=>$password];
    $enviar = fn ($datos) => $svc->ejecutar('enviar',$datos,$operador);
    checkD(denegadaD(fn()=>$enviar(array_replace($d,['password'=>'']))),'S06 Reautenticación obligatoria');
    checkD(denegadaD(fn()=>$enviar(array_replace($d,['email'=>'segunda@lab.invalid']))),'S07 Destinatario diferente');
    $ruta = config('anfeca_8088.almacen_privado');
    $bloqueo = $ruta.'/archivo-ocupado';
    file_put_contents($bloqueo,'prueba');
    config(['anfeca_8088.almacen_privado'=>$bloqueo]);
    checkD(denegadaD(fn()=>$enviar($d)),'S22 Almacén inaccesible impide la operación');
    config(['anfeca_8088.almacen_privado'=>$ruta]);
    config(['mail.default'=>'fallo_controlado']);
    checkD(denegadaD(fn()=>$enviar($d)) && $svc->opciones($operador)[0]['estado']==='autorizada',
        'S21 Transporte de correo indisponible conserva autorización');
    config(['mail.default'=>'array']);
    $captura=Mail::mailer('array')->getSymfonyTransport();
    $extraer = function () use ($captura) {
        $m=$captura->messages()->last()->getOriginalMessage();
        preg_match('/#pd-[a-f0-9]{32}\.([a-f0-9]{64})/', $m->getHtmlBody(),$res);
        return $res[1] ?? '';
    };
    $ahora=Carbon::now();
    $avanzar=static function ($s) use ($ahora) { Carbon::setTestNow($ahora->addSeconds($s)); };
    $enviar($d);
    checkD(denegadaD(fn()=>$enviar($d)), 'Intervalo mínimo entre envíos');
    $datos = ['token'=>$extraer(),'curp'=>'BBBB900101HDFCCCA2','rfc'=>'BBBB900101BB2','password'=>bin2hex(random_bytes(16))]+$d;
    $completar=fn ($datos)=>$svc->ejecutar('completar',$datos,null);
    checkD(denegadaD(fn()=>$completar(array_replace($datos, ['token'=>bin2hex(random_bytes(32))]))),
        'S18 Sin secreto de correo no hay autorización');
    $avanzar(1801);
    checkD(denegadaD(fn()=>$completar($datos)), 'S10 Liga vencida rechazada');
    $enviar($d);
    checkD($extraer()!==$datos['token'] && denegadaD(fn()=>$completar($datos)), 'B12 Renovación revoca la liga anterior');
    $datos['token']=$extraer();
    $svc->ejecutar('cancelar',$d,$operador);
    checkD(denegadaD(fn()=>$completar($datos)), 'S11 Liga cancelada');
    $avanzar(65);
    $enviar($d);
    checkD(denegadaD(fn()=>$completar($datos)), 'S13 Liga anterior inválida tras reenvío');
    $datos['token']=$extraer();
    checkD(denegadaD(fn()=>$completar(array_replace($datos,['curp'=>'CCCC900101HDFDDDA3']))), 'S15 Identidad ajena rechazada');
    checkD(denegadaD(fn()=>$completar(array_replace($datos,['email'=>'otra@lab.invalid']))),'S14 Correo ajeno rechazado');
    $db->statement('create temp table permiso (id integer primary key)');
    $db->statement('create temp table prueba_commit (id int references pg_temp.permiso(id) deferrable initially deferred)');
    $db->statement("create function pg_temp.probar_rollback() returns trigger language plpgsql as 'begin insert into pg_temp.prueba_commit values (1); return NEW; end'");
    $db->statement('create trigger diferido after update on pg_temp.usuario for each row execute function pg_temp.probar_rollback()');
    $anterior=Cuenta::find(2)->getAuthPassword();
    $rechazo = denegadaD(fn()=>$completar($datos));
    $testigo=$priv->leer('admin_invitaciones/'.$d['id'].'/estado.json');
    $xid=$testigo['xid']??'0';
    checkD($rechazo && $anterior===Cuenta::find(2)->getAuthPassword()
        && $db->selectOne('select pg_xact_status(?::xid8) as estado',[$xid])->estado==='aborted'
        && !AutorizacionTecnica::vigente(Cuenta::find(2)), 'S23 COMMIT rechazado, credencial intacta, vínculo ineficaz');
    $db->statement('insert into pg_temp.permiso values(1)');
    $completar($datos+['usuario_id'=>1,'persona_id'=>1,'facultades'=>['academica']]);
    $c=Cuenta::find(2);
    checkD(password_verify($datos['password'],$c->getAuthPassword()) && AutorizacionAdmin::puedeAcceder($c), 'S24 Reintento confirmado');
    checkD($c->usua_id_persona===2 && $c->usua_nombre==='admin.previo' && AutorizacionTecnica::facultades($c)===['tecnico','usuarios'],
        'S08 S09 S16 Identidad y facultades exclusivas del mandato');
    checkD(denegadaD(fn()=>$completar($datos)), 'S12 Consumo único');
    checkD(!$c->esCoordinador() && !$c->tieneAlcanceNacional(), 'S29 Sin privilegios académicos');
    $rev = $priv->leer(AutorizacionTecnica::REVOCACIONES);
    foreach ([
        "insert into solicitud values(1,3,1,1,null,null,null,current_date,123,false,false)",
        "insert into solicitud_documento values(1,1,1,current_date,current_time,'qa.pdf')",
        "insert into evaluacion values(1,1,2240,current_date,current_time,'QA123')",
        "insert into persona_estudio_profesional values(1,1,3,'grado.pdf','QA','cedula.pdf')"
    ] as $sql) $db->statement($sql);
    $priv->escribir('qa/acuse.json',['folio'=>123]);
    $foto=fn()=>array_map(fn($t)=>$db->select('select * from '.$t.' order by 1'),['persona','solicitud','solicitud_documento','evaluacion','persona_estudio_profesional','comunicacion']);
    $antes=$foto();
    $otro=['id'=>$opciones[1]['id'],'email'=>'segunda@lab.invalid','password'=>$password];
    $enviar($otro);
    $alta=['token'=>$extraer(),'curp'=>'CCCC900101HDFDDDA3','rfc'=>'CCCC900101CC3','password'=>bin2hex(random_bytes(16))]+$otro;
    $db->corte=true;
    $corte=denegadaD(fn()=>$completar($alta));
    $s=$priv->leer('admin_invitaciones/'.$otro['id'].'/estado.json');
    $segunda=Cuenta::where('usua_nombre','segunda.admin')->sole();
    AutorizacionTecnica::olvidar();
    checkD($corte && !$db->corte && $s['estado']==='confirmando' && $db->selectOne('select pg_xact_status(?::xid8) as estado',[$s['xid']])->estado==='committed'
        && AutorizacionAdmin::puedeAcceder($segunda) && denegadaD(fn()=>$completar($alta))
        && $priv->leer('admin_invitaciones/'.$otro['id'].'/estado.json')['estado']==='completada',
        'Interrupción posterior al COMMIT, acceso comprobado y conciliación sin duplicar');
    $svc->ejecutar('revocar_operador',$d,$operador);
    checkD(!$svc->opciones($operador) && denegadaD(fn()=>$enviar($d)) && AutorizacionAdmin::puedeAcceder($c),
        'S19 Renuncia del operador y acceso técnico separado');
    checkD($priv->leer(AutorizacionTecnica::REVOCACIONES)['cuentas']===$rev['cuentas'],'S25 Revocaciones preservadas');
    checkD($priv->leer('admin_inicializacion/cierre.json')===['cerrada'=>true], 'S26 Cierre preservado');
    checkD($inicial==$db->select('select * from usuario where usua_id_usuario in (1,3,4,5) order by 1'),'C09 Cuentas ajenas intactas');
    checkD($antes==$foto() && $priv->leer('qa/acuse.json')===['folio'=>123], 'B07 C13 Expediente, acuse sintético, solicitudes, comunicación, formación y evaluación intactos');
    $prov=new App\Services\Anfeca\Autenticacion\ProveedorCuentas(app('hash'),Cuenta::class);
    $ingresa=function($alias,$clave) use ($prov) {
        $d=['email'=>$alias,'password'=>$clave];
        $u=$prov->retrieveByCredentials($d);
        return $u && $prov->validateCredentials($u,$d)?$u->id:null;
    };
    $temporal=function($id,$persona,$rol,$alias) use ($db) {
        $pw=bin2hex(random_bytes(16));
        $db->statement("insert into usuario values(?,?,?,?,?,'ACTIVO')",[$id,$persona,$rol,$alias,password_hash($pw,PASSWORD_BCRYPT)]);
        return $pw;
    };
    $n=$temporal(30,3,3,'nacional.qa');
    $his=$temporal(31,4,2,'legado@lab.invalid');
    $pa=bin2hex(random_bytes(16));
    $pr=bin2hex(random_bytes(16));
    foreach ([3=>$pa,4=>$pr] as $id=>$pw) $db->statement('update usuario set usua_contrasenia=? where usua_id_usuario=?',[password_hash($pw,PASSWORD_BCRYPT),$id]);
    checkD($ingresa('segunda@lab.invalid',$pa)===3 && $ingresa('segunda',$pr)===4 && $ingresa('nacional.qa',$n)===30
        && $ingresa('segunda.admin',$alta['password'])===$segunda->id && $ingresa('segunda.admin',$pa)===null,
        'C01-C06 Cuatro perfiles de la misma persona por el proveedor institucional');
    checkD($ingresa('legado',$his)===31 && $ingresa('legado@lab.invalid',$his)===31,'C07 Correo histórico de coordinación y alias');
    $db->statement("update usuario set usua_estatus='INACTIVO' where usua_id_usuario=30");
    checkD($ingresa('nacional.qa',$n)===null && $ingresa('segunda',$pr)===4 && $ingresa('segunda@lab.invalid',$pa)===3 && $ingresa('segunda.admin',$alta['password'])===$segunda->id,
        'C11 Desactivar nacional preserva las otras tres cuentas');
    $rec=app(RecuperacionCuentas::class);
    $rec->enviar($datos['curp'],'admin.previo');
    app(Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();
    $mail=$captura->messages()->last()->getOriginalMessage();
    preg_match('/#t=([A-Za-z0-9_.-]+)/',$mail->getHtmlBody(),$match);
    checkD(isset($match[1]) && $mail->getTo()[0]->getAddress()===$d['email'] &&
        $rec->restablecer(['email'=>'admin.previo','token'=>$match[1],'password'=>bin2hex(random_bytes(16))])
        && !$rec->validar($match[1],'admin.previo'), 'C10 Recuperación de contraseña mediante alias histórico y buzón firmado');
    $contenido='';
    foreach (glob(config('anfeca_8088.almacen_privado').'/auditoria_admin/*.jsonl') as $archivo) $contenido.=file_get_contents($archivo);
    foreach (glob(storage_path('logs/*.log')) as $archivo) $contenido.=file_get_contents($archivo);
    checkD(!str_contains($contenido, $datos['token']) && !str_contains($contenido, $datos['password'])
        && !str_contains($contenido,$password) && !str_contains($contenido,$anterior), 'S27 Auditoría y logs sin secretos de prueba');
    $rev=$priv->leer(AutorizacionTecnica::REVOCACIONES);
    AutorizacionTecnica::revocar(2,'prueba');
    checkD(!AutorizacionAdmin::puedeAcceder(Cuenta::find(2)), 'Revocación efectiva de acceso técnico');
    checkD(App\Services\Admin\AuditoriaAdmin::verificar()['ok'],'Integridad de la auditoría encadenada');
}
