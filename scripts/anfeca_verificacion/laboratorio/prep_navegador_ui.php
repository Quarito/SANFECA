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

// FIXTURE DE LABORATORIO (BASE DESECHABLE; NO es código de la aplicación): RecepcionDocumental espera los documentos 6/7 «Fotografías físicas» y «Comprobante de pago original» (el catálogo del
// laboratorio trae otras descripciones). Se reproduce SOLO aquí para ejercer la pantalla de recepción física y se REPORTA como hallazgo institucional (docs/fase17_2/01_MATRIZ_HALLAZGOS.md).
// Las operaciones del NAVEGADOR no alteran catálogos: el ejecutor toma la huella de los 15 catálogos DESPUÉS de este preparado y la compara al terminar.
if (!DB::table('documento')->where('docu_id_documento', 6)->where('docu_descripcion', 'Fotografías físicas')->exists()) {
    foreach ([6 => 106, 7 => 107] as $viejo => $nuevo) {
        $fila = (array) DB::table('documento')->where('docu_id_documento', $viejo)->first();
        DB::table('documento')->insert(['docu_id_documento' => $nuevo] + $fila);
        DB::table('solicitud_documento')->where('socu_id_documento', $viejo)->update(['socu_id_documento' => $nuevo]);
        DB::table('documento')->where('docu_id_documento', $viejo)->delete();
    }
    DB::table('documento')->insert([['docu_id_documento' => 6, 'docu_descripcion' => 'Fotografías físicas', 'docu_estatus' => 'ACT'], ['docu_id_documento' => 7, 'docu_descripcion' => 'Comprobante de pago original', 'docu_estatus' => 'ACT']]);
}
if (!DB::table('c_estado_solicitud')->where('ceso_id_c_estado_solicitud', 9)->exists()) { DB::table('c_estado_solicitud')->insert(['ceso_id_c_estado_solicitud' => 9, 'ceso_estado_solicitud' => 'Completado']); }
echo "fixture documental ok\n";
