<?php
require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
$base=(array)DB::table("persona as p")->join("usuario as u","u.usua_id_persona","=","p.pers_id_persona")->where("u.usua_nombre","ui_nuevo@lab.invalid")->select("p.*")->first();
$orig=$base["pers_id_persona"]; unset($base["pers_id_persona"]); $base["pers_curp"]="UICOXCONFIRMAXXXX0"; $base["pers_rfc"]="UICO900101AB1"; $base["pers_nombre"]="Confirma"; $base["pers_apellido_paterno"]="Antecedentes"; $base["pers_apellido_materno"]="Ficticia";
$pid=DB::table("persona")->insertGetId($base,"pers_id_persona");
$u=(array)DB::table("usuario")->where("usua_nombre","ui_nuevo@lab.invalid")->first(); unset($u["usua_id_usuario"]); $u["usua_id_persona"]=$pid; $u["usua_nombre"]="ui_conf@lab.invalid"; $u["usua_contrasenia"]=Hash::make("LabUI#2026");
DB::table("usuario")->insert($u);
foreach(DB::table("comunicacion")->where("comu_id_persona",$orig)->get() as $c){ $c=(array)$c; unset($c["comu_id_comunicacion"]); $c["comu_id_persona"]=$pid; if(str_contains((string)$c["comu_valor"],"@")) $c["comu_valor"]="ui_conf@lab.invalid"; DB::table("comunicacion")->insert($c);}
foreach([[2018,"0","Certificación"],[2021,"1","Refrendo"]] as $f) DB::table("historico_certificado")->insert(["hice_anio_certificacion"=>(string)$f[0],"hice_numero_certificacion"=>$f[1],"hice_tipo"=>$f[2],"hice_folio_certificado"=>"5300010","hice_curp"=>"UICOXCONFIRMAXXXX0","hice_area_certificacion"=>"Administración"]);
echo "solicitante ui_conf listo\n";
DB::table("usuario")->where("usua_nombre","cedA_flujo_rf@lab.invalid")->update(["usua_contrasenia"=>Hash::make("LabUI#2026")]);
