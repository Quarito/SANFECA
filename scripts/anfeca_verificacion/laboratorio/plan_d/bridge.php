<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use App\Services\Admin\AutorizacionTecnica;
umask(0077);
if (PHP_SAPI !== 'cli' || !isset($argv[2]) || !is_dir($argv[2]) || count(scandir($argv[2]))!==2 || !is_file($argv[1].'/VERSION_CANDIDATO.json') || file_exists($argv[1].'/.env')) exit(2);
trait CorteSimulado {
    public bool $corte=false;
    public function transaction(Closure $callback, $attempts=1) {
        $res=parent::transaction($callback,$attempts);
        if ($this->corte) {
            $this->corte=false;
            throw new RuntimeException('interrupcion_controlada');
        }
        return $res;
    }
}
$root=realpath($argv[1]);
$tmp=realpath($argv[2]);
chdir($root);
foreach (['framework/sessions','framework/views','framework/cache/data','logs','private'] as $dir) mkdir("$tmp/$dir",0700,true);
foreach (['APP_ENV'=>'local','APP_URL'=>'https://plan-d.test','APP_DEBUG'=>'false','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION'=>'sqlite','DB_DATABASE'=>':memory:', 'MAIL_MAILER'=>'array','MAIL_FROM_ADDRESS'=>'avisos@lab.invalid',
    'SESSION_DRIVER'=>'file','CACHE_STORE'=>'array','LOG_CHANNEL'=>'single','ANFECA_ALMACEN_PRIVADO'=>"$tmp/private",
    'APP_CONFIG_CACHE'=>"$tmp/config.php",'APP_ROUTES_CACHE'=>"$tmp/routes.php",'APP_SERVICES_CACHE'=>"$tmp/services.php",
    'APP_PACKAGES_CACHE'=>"$tmp/packages.php",'APP_EVENTS_CACHE'=>"$tmp/events.php"] as $k=>$v) {
    $_ENV[$k]=$_SERVER[$k]=$v;putenv("$k=$v");
}
$loader=require "$root/vendor/autoload.php";
$loader->setClassMapAuthoritative(false);
$loader->setPsr4('App\\',"$root/app");
foreach ($loader->getClassMap() as $class=>$path) {
    if(str_starts_with($class,'App\\')) $loader->addClassMap([$class=>"$root/app/".str_replace('\\','/',substr($class,4)).'.php']);
}
$app=require "$root/bootstrap/app.php";
$app->useStoragePath($tmp);
$app->loadEnvironmentFrom('.env-nunca-'.bin2hex(random_bytes(12)));
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (getenv('ANFECA_QA_PG_DSN')) {
    $pdo = new PDO(getenv('ANFECA_QA_PG_DSN'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($pdo->query('select current_database()')->fetchColumn() !== 'certificacion_anfeca_alta_qa'
        || $pdo->query('show server_version_num')->fetchColumn() != 180006
        || $pdo->query("select count(*) from pg_class c join pg_namespace n on n.oid=c.relnamespace where c.relkind in ('r','p','f') and n.nspname not like 'pg_%' and n.nspname <> 'information_schema'")->fetchColumn() != 0) exit(2);
    $pdo->exec("set search_path to pg_temp,pg_catalog; set lock_timeout='2s'; set statement_timeout='12s'");
    $db=new class($pdo,'certificacion_anfeca_alta_qa','',['driver'=>'pgsql']) extends Illuminate\Database\PostgresConnection { use CorteSimulado; };
} else {
    exit(2);
}
config(['database.connections.banco'=>['driver'=>'temporal','database'=>$db->getDatabaseName()]]);
DB::extend('temporal',fn()=>$db);
DB::setDefaultConnection('banco');
foreach (file(__DIR__.'/fixtures.sql',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $sql) $db->statement($sql);
$password=($argv[3]??'')==='escenarios'?bin2hex(random_bytes(16)):trim((string)fgets(STDIN));
if (!preg_match('/^[a-f0-9]{32}$/D',$password)) exit(2);
foreach ([[1,1,3,'operador'],[2,2,4,'admin.previo'],[3,3,1,'segunda@lab.invalid'],[4,3,2,'segunda'],[5,4,3,'nacional']] as [$id,$persona,$rol,$alias]) {
    $db->statement("insert into usuario values(?,?,?,?,?,'ACTIVO')",[$id,$persona,$rol,$alias,password_hash($id===1 || $id===5?$password:bin2hex(random_bytes(16)),PASSWORD_BCRYPT)]);
}
$priv=app(App\Services\Anfeca\AlmacenPrivado::class);
$priv->escribir('admin_inicializacion/cierre.json',['cerrada'=>true]);
$priv->escribir(AutorizacionTecnica::REVOCACIONES,['cuentas'=>['99'=>true]]);
$inicial=$db->select('select * from usuario where usua_id_usuario in (1,3,4,5) order by 1');
if (($argv[3]??'')==='escenarios') {
    require __DIR__.'/escenarios.php';
    pruebasD($db,$priv,$password,$inicial);
    exit(0);
}
$http=$app->make(Kernel::class);
echo json_encode(['version'=>$db->selectOne('select version() as v')->v])."\n";
while (($line=fgets(STDIN))!==false) {
    $q=json_decode($line,true);
    if(isset($q['fin'])){
        echo json_encode(['intactas'=>$inicial==$db->select('select * from usuario where usua_id_usuario in (1,3,4,5) order by 1'),
            'cuentas'=>$db->select('select usua_id_usuario,usua_nombre,usua_id_persona from usuario order by 1'),
            'personas'=>$db->selectOne('select count(*) as total from persona')->total,
            'cierre'=>$priv->leer('admin_inicializacion/cierre.json'),'rev'=>$priv->leer(AutorizacionTecnica::REVOCACIONES),
            'auditoria'=>App\Services\Admin\AuditoriaAdmin::verificar()])."\n";break;
    }
    Auth::forgetGuards();
    AutorizacionTecnica::olvidar();
    $app->forgetInstance('session.store');
    $app['session']->forgetDrivers();
    Illuminate\Support\Facades\Session::clearResolvedInstance('session');
    $tipo=$q['tipo'];
    $params=[];
    if(str_contains($tipo,'urlencoded')) parse_str($q['body'],$params);
    $request=Request::create($q['url'],$q['method'],$params,$q['cookies'],[],['REMOTE_ADDR'=>$q['ip'],'CONTENT_TYPE'=>$tipo,'HTTP_ACCEPT'=>$q['accept'],'HTTP_X_CSRF_TOKEN'=>$q['csrf']],$q['body']);
    $captura=Mail::mailer('array')->getSymfonyTransport();
    $antes=$captura->messages()->count();
    $response=$http->handle($request);
    $http->terminate($request,$response);
    $cookies=[];
    foreach ($response->headers->getCookies() as $c) $cookies[$c->getName()]=$c->getValue();
    $liga='';
    if($captura->messages()->count()>$antes){
        $mail=$captura->messages()->last()->getOriginalMessage();
        preg_match('~https://plan-d.test/invitacion-administrativa#pd-[a-f0-9]{32}\\.[a-f0-9]{64}~',$mail->getHtmlBody(),$m);
        $liga=$m[0]??'';
    }
    echo json_encode(['status'=>$response->getStatusCode(),'cookies'=>$cookies,'liga'=>$liga,'body'=>base64_encode($response->getContent()),
        'location'=>$response->headers->get('Location'),'type'=>$response->headers->get('Content-Type')])."\n";
}
