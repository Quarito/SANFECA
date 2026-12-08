<?php
// Sonda de solo lectura de PostgreSQL para el testigo de commit (H-20). Uso: php scripts/operacion/sonda_pg.php (desde la raíz de la aplicación)
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$v = DB::selectOne("select version() as v, current_setting('server_version_num')::int as n, current_database() as b");
echo "version: {$v->v}\nserver_version_num: {$v->n}\nbase: {$v->b}\n";
$ok = $v->n >= 130000;
echo 'PostgreSQL >= 13 (pg_xact_status/pg_current_xact_id): '.($ok ? 'sí' : 'NO')."\n";
$s = DB::selectOne('select pg_xact_status(pg_current_xact_id()) as s'); echo "pg_xact_status(pg_current_xact_id()) = {$s->s}\n";
$o = DB::selectOne("select oid::text as o from pg_database where datname = current_database()"); echo "oid de la base = {$o->o}\n";
$ok = $ok && in_array($s->s, ['in progress', 'committed'], true);
exit($ok ? 0 : 1);
