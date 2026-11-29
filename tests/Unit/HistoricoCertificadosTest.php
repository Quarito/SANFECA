<?php

namespace Tests\Unit;

use App\Services\Anfeca\HistoricoCertificados;
use Illuminate\Support\Fluent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HistoricoCertificadosTest extends TestCase
{
    #[DataProvider('identidades')]
    public function test_requiere_identidad_autorizada_sin_admitir_ambiguedad(
        array $curps,
        array $nombresSinCurp,
        bool $contradiccion,
        bool $esperado,
    ): void {
        $persona = (object) [
            'pers_curp' => 'FICT800101HDFCTA01',
            'pers_nombre' => 'José Miguel',
            'pers_apellido_paterno' => 'Díaz',
            'pers_apellido_materno' => 'Ochoa',
        ];
        $certificado = new Fluent([
            'curps' => $curps,
            'nombresSinCurp' => $nombresSinCurp,
            'nombresContradictorios' => $contradiccion,
        ]);

        self::assertSame($esperado, (new HistoricoCertificados())->identidadCoincide($certificado, $persona));
    }

    public static function identidades(): iterable
    {
        $propia = 'FICT800101HDFCTA01';
        $ajena = 'FIXX800101HDFCTA02';
        $nombre = ['JOSÉ MIGUEL', 'DÍAZ', 'OCHOA'];

        yield 'CURP coincidente' => [[$propia], [], false, true];
        yield 'CURP diferente prevalece sobre nombre' => [[$ajena], [$nombre], false, false];
        yield 'CURP de dos titulares' => [[$propia, $ajena], [], false, false];
        yield 'Nombre completo sin CURP' => [[], [$nombre], false, true];
        yield 'Nombre parcial sin CURP' => [[], [['JOSÉ', 'DÍAZ', 'OCHOA']], false, false];
        yield 'Apellido distinto sin CURP' => [[], [['JOSÉ MIGUEL', 'DÍAZ', 'GÓMEZ']], false, false];
        yield 'Apellidos contradictorios entre eventos' => [[$propia], [$nombre], true, false];
        yield 'Varios eventos sin CURP de la misma identidad' => [[], [$nombre, $nombre], false, true];
    }
}
