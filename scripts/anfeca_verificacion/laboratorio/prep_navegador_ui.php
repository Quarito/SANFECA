<?php
// ANFECA · Laboratorio · Datos ficticios para las pruebas de navegador S2 (antecedentes e incidencia). Solo laboratorio. Ejecutar desde la raíz de la aplicación.
require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

$curp=DB::table("persona as p")->join("usuario as u","u.usua_id_persona","=","p.pers_id_persona")->where("u.usua_nombre","cedA_otro@lab.invalid")->value("p.pers_curp");
foreach([[2016,"0","Certificación"],[2019,"1","Refrendo"]] as $f) DB::table("historico_certificado")->insert(["hice_anio_certificacion"=>(string)$f[0],"hice_numero_certificacion"=>$f[1],"hice_tipo"=>$f[2],"hice_folio_certificado"=>"5300001","hice_curp"=>$curp,"hice_area_certificacion"=>"Administración"]);
$u=App\Models\Cuenta::where("usua_nombre","cedA_otro@lab.invalid")->first();
echo json_encode(app(App\Services\Anfeca\PersistenciaAntecedentes::class)->transferirIndividual($u->id)),"\n";
// incidencia para la bandeja
$s=app(App\Services\Anfeca\IncidenciasAntecedentes::class);
$s->registrar($u->id,'ANFECA',null,'5300001','El año del refrendo parece incorrecto',str_repeat('b',64),true);
echo $s->contarAbiertas(),"\n";

// (Fase 17.2) Sin fixture de catálogos: las plantillas de laboratorio ya contienen los documentos 1-10 y los estados 1-9; este preparado NO escribe en catálogos protegidos.
