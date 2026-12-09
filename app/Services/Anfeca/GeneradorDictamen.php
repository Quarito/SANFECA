<?php
namespace App\Services\Anfeca;
use InvalidArgumentException;
use RuntimeException;

/** Prototipo aislado. No consulta BD, no publica, no asigna folios ni resuelve solicitudes. */
final class GeneradorDictamen
{
    private const M = 42;
    private const R = 570;
    private PdfNativo $pdf;
    private float $y;
    public function __construct(private readonly string $logoAnfeca, private readonly string $logoCertificacion) {}

    private function ancho(string $s, float $size): float
    {
        $bytes = iconv('UTF-8', 'Windows-1252', $s);
        if ($bytes === false) throw new InvalidArgumentException('Caracteres fuera de Windows-1252.');
        $w=0; foreach(str_split($bytes) as $b) $w += MetricasDictamen::ANCHOS[ord($b)];
        return $w*$size/1000;
    }
    private function lineas(string $s,float $size,float $width): array
    {
        $lines=[]; $line='';
        foreach(explode(' ',trim(preg_replace('/\s+/u',' ',$s))) as $word) {
            if($this->ancho($word,$size)>$width) throw new InvalidArgumentException('Palabra demasiado extensa: revisión necesaria.');
            $next=$line===''?$word:$line.' '.$word;
            if($this->ancho($next,$size)>$width){$lines[]=$line;$line=$word;}else{$line=$next;}
        }
        if($line!=='')$lines[]=$line;
        return $lines;
    }
    private function bloque(string $s,float $size=10.5,string $align='left',bool $bold=false,float $gap=8): void
    {
        foreach($this->lineas($s,$size,self::R-self::M) as $line){
            if($this->y>724) throw new RuntimeException('El dictamen rebasa el espacio permitido. No se emite.');
            $w=$this->ancho($line,$size);
            $x=match($align){'right'=>self::R-$w,'center'=>(612-$w)/2,default=>self::M};
            $this->pdf->texto($x,$this->y,$line,$size,$bold,[0,0,0]);
            $this->y+=$size+3;
        }
        $this->y+=$gap;
    }
    public function generar(string $formato,array $datos): string
    {
        $t=PlantillasDictamen::FORMATOS[$formato]??throw new InvalidArgumentException('Formato no disponible.');
        $requeridos=['folio','nombre','institucion','area','zona','fecha','coordinador'];
        if(in_array($formato,['DIC-01','DIC-02','DIC-03'],true)) $requeridos[]='puntuacion';
        if($formato==='DIC-04') $requeridos[]='numeral';
        $v=[];
        foreach($requeridos as $k){
            $raw=$datos[$k]??null;
            if(!is_string($raw)&&!is_int($raw)) throw new InvalidArgumentException('Falta '.$k);
            $s=trim((string)$raw);
            if($s===''||preg_match('/[\x00-\x1f\x7f{}]/u',$s))throw new InvalidArgumentException('Dato inválido: '.$k);
            $this->ancho($s,10.5); $v['{'.$k.'}']=$s;
        }
        if(isset($v['{puntuacion}'])){
            $p=$v['{puntuacion}'];
            if(!preg_match('/^(0|[1-9][0-9]{0,3})$/D',$p)|| (int)$p>5000 || (($formato==='DIC-02')!==((int)$p<2000)))throw new InvalidArgumentException('Puntuación incompatible con plantilla de prueba.');
        }elseif(array_key_exists('puntuacion',$datos)&&$datos['puntuacion']!==null){throw new InvalidArgumentException('Esta plantilla no lleva puntuación.');}
        $causas=$datos['causas']??[];
        if($formato==='DIC-06'){
            if(!is_array($causas)||!$causas)throw new InvalidArgumentException('Seleccione causas de improcedencia.');
            foreach($causas as $c)if(!is_int($c)||$c<1||$c>7)throw new InvalidArgumentException('Causa no reconocida.');
        }elseif($causas!==[])throw new InvalidArgumentException('Causas no aplicables.');
        $v['{resultado}']='favorable';$v['{articulo}']='14';
        $this->pdf=new PdfNativo();$this->pdf->pagina();
        $this->pdf->imagenPng($this->logoAnfeca,42,18,58,72);
        $this->pdf->imagenPng($this->logoCertificacion,498,22,72,58);
        $this->y=44;
        if($t['encabezado']){
            foreach(['Asociación Nacional de Facultades y Escuelas','de Contaduría y Administración','Coordinación Nacional de Certificación Académica'] as $h)$this->bloque($h,10,'center',true,0);
        }
        $this->y=110;
        foreach(explode("\n", str_replace([' Por refrendo',' por refrendo art. 14',' para refrendo por Artículo 14'],["\nPor refrendo","\npor refrendo art. 14","\npara refrendo por Artículo 14"],$t['asunto'])) as $asunto) $this->bloque($asunto,11.5,'right',false,0);
        $this->bloque(strtr($t['referencia'],$v),10.5,'right',false,8);
        foreach(['Nombre: '.$v['{nombre}'],'Institución: '.$v['{institucion}'],'Presente.'] as $l)$this->bloque($l,11.5,'left',false,0);
        $this->y+=12;$n=0;
        foreach($t['cuerpo'] as $p){
            $mark=str_contains($p,'{marca}');
            if($mark){$n++;$v['{marca}']=in_array($n,$causas,true)?'( X )':'(   )';}
            $p=strtr($p,$v);
            if(preg_match('/\{[^}]+\}|X{3,}/',$p))throw new RuntimeException('Marcador no sustituido.');
            $this->bloque($p,12,'left',false,$mark?2:14);
        }
        $this->y+=12;
        $this->bloque('ATENTAMENTE',11.5,'center',false,0);
        $this->bloque($v['{fecha}'],11.5,'center',false,24);
        $this->bloque($v['{coordinador}'],11.5,'center',true,0);
        $this->bloque('Coordinación Regional de Certificación Académica',11.5,'center',false,12);
        $this->y=max($this->y,680);
        $this->bloque($t['copia'],9,'left',false,0);
        if($this->y>744)throw new RuntimeException('No cabe el contenido.');
        $this->pdf->texto(42,770,'MUESTRA NO OFICIAL — SIN VALIDEZ',8,true,[100,100,100]);
        $this->pdf->texto(565,770,'1',9,false,[0,0,0]);
        return $this->pdf->salida();
    }
}
