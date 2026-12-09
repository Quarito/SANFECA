<?php
namespace App\Services\Anfeca;
final class MuestrasDictamen
{
    public const FORMATOS = [
        'DIC-01'=>['Primera vez','Favorable',2450],
        'DIC-02'=>['Primera vez','No favorable',1999],
        'DIC-03'=>['Refrendo','Favorable',2450],
        'DIC-04'=>['Artículo 14','Favorable',null],
        'DIC-05'=>['Artículo 14','No favorable',null],
        'DIC-06'=>['Revisión inicial','Improcedencia',null],
    ];
    public static function datos(string $formato): array
    {
        if (!isset(self::FORMATOS[$formato])) throw new \InvalidArgumentException('Formato no disponible');
        $d=['folio'=>'PRUEBA-125','nombre'=>'Persona ficticia Muñoz Pérez','institucion'=>'Institución ficticia de Educación Superior','area'=>'Informática Administrativa','zona'=>'5','fecha'=>'19 de abril de 2027','coordinador'=>'Coordinación de prueba'];
        $p=self::FORMATOS[$formato][2];
        if ($p!==null) $d['puntuacion']=$p;
        if ($formato==='DIC-04') $d['numeral']='NUMERAL DE PRUEBA';
        if ($formato==='DIC-06') $d['causas']=range(1,7);
        return $d;
    }
}
