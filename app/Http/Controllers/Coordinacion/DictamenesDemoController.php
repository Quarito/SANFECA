<?php
namespace App\Http\Controllers\Coordinacion;
use App\Http\Controllers\Controller;
use App\Services\Anfeca\GeneradorDictamen;
use App\Services\Anfeca\MuestrasDictamen;
final class DictamenesDemoController extends Controller
{
    public function index()
    {
        abort_unless(config('anfeca_dictamenes.demo') === true,404);
        $filas=[];
        foreach(MuestrasDictamen::FORMATOS as $id=>[$modalidad,$resultado,$puntos]) {
            $filas[]=['id'=>$id,'modalidad'=>$modalidad,'resultado'=>$resultado,'puntos'=>$puntos,'url'=>route('coordinacion.dictamenes-demo.pdf',['formato'=>$id])];
        }
        return response()->view('coordinacion.dictamenes-demo',compact('filas'))->header('Cache-Control','private, no-store');
    }
    public function pdf(string $formato)
    {
        abort_unless(config('anfeca_dictamenes.demo') === true && isset(MuestrasDictamen::FORMATOS[$formato]),404);
        $g=new GeneradorDictamen(resource_path('dictamenes/logo_anfeca.png'),resource_path('dictamenes/logo_certificacion.png'));
        $pdf=$g->generar($formato,MuestrasDictamen::datos($formato));
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="'.$formato.'-MUESTRA.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer','X-Frame-Options'=>'SAMEORIGIN']);
    }
}
