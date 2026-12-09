<?php
require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Hash;
$est=DB::table("usuario")->where("usua_nombre","cedA_flujo_rf@lab.invalid")->value("usua_estatus");
DB::table("usuario")->where("usua_nombre","cedA_previa@lab.invalid")->update(["usua_contrasenia"=>Hash::make("LabUI#2026"),"usua_estatus"=>$est]);
echo "ok\n";
