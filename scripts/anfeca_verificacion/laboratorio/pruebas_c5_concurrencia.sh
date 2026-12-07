#!/bin/bash
# ANFECA · C5 · Concurrencia de la transferencia individual (laboratorio). Requiere haber corrido pruebas_c5_antecedentes.php.
set -u
RUTA=$(mktemp -d)
sembrar() { php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
 $c=DB::table("persona as p")->join("usuario as u","u.usua_id_persona","=","p.pers_id_persona")->where("u.usua_nombre","cedA_previa@lab.invalid")->value("p.pers_curp");
 foreach ([[2016,"0","Certificación"],[2019,"1","Refrendo"]] as $f) DB::table("historico_certificado")->insert(["hice_anio_certificacion"=>(string)$f[0],"hice_numero_certificacion"=>$f[1],"hice_tipo"=>$f[2],"hice_folio_certificado"=>"5100100","hice_curp"=>$c,"hice_area_certificacion"=>"x"]);'; }
APP_ENV=testing sembrar
APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/concurrencia_transferencia.php cedA_previa "$RUTA" > "$RUTA/a.out" 2>&1 &
APP_ENV=testing php scripts/anfeca_verificacion/laboratorio/concurrencia_transferencia.php cedA_previa "$RUTA" > "$RUTA/b.out" 2>&1 &
wait
cat "$RUTA/a.out" "$RUTA/b.out"
N=$(php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo DB::table("certificado")->where("cert_folio","5100100")->count()."|".DB::table("refrendo_certificado as r")->join("certificado as c","c.cert_id_certificado","=","r.rece_id_certificado")->where("c.cert_folio","5100100")->count();')
echo "certificados|refrendos para 5100100 = $N (esperado 1|1)"
[ "$N" = "1|1" ] && echo "OK concurrencia" || { echo "FALLA concurrencia"; exit 1; }
