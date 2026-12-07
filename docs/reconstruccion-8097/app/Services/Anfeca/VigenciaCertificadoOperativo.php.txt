<?php

namespace App\Services\Anfeca;

use Illuminate\Support\Collection;

final class VigenciaCertificadoOperativo
{
    public function calcular(
        object $certificado,
        Collection $refrendos,
        ?int $ejercicio = null
    ): array {

        $anio = trim((string) $certificado->cert_anio);

        if (!preg_match('/^[0-9]{4}$/', $anio)) {
            return $this->invalido(
                'anio_certificacion_invalido'
            );
        }

        $ultimoAnio = (int) $anio;
        $ultimoNumero = 0;

        $periodicidad = (int) config(
            'anfeca_8088.periodicidad_refrendo',
            3
        );

        $ejercicio ??= (int) now(
            Tramites::ZONA
        )->year;

        if (
            $ultimoAnio < 1
            || $ultimoAnio > $ejercicio
            || $periodicidad < 1
        ) {
            return $this->invalido(
                'anio_o_periodicidad_invalida'
            );
        }

        $ordenados = $refrendos
            ->sortBy('rece_numero_refrendo')
            ->values();

        foreach ($ordenados as $refrendo) {

            $numero = filter_var(
                $refrendo->rece_numero_refrendo,
                FILTER_VALIDATE_INT
            );

            $fecha = trim(
                (string) $refrendo->rece_anio_refrendo
            );

            if (
                $numero === false
                || $numero <= $ultimoNumero
            ) {
                return $this->invalido(
                    'numero_refrendo_invalido_o_duplicado'
                );
            }

            if ($numero !== $ultimoNumero + 1) {
                return $this->invalido(
                    'secuencia_refrendos_incompleta'
                );
            }

            if (!preg_match('/^[0-9]{4}$/', $fecha)) {
                return $this->invalido(
                    'anio_refrendo_invalido'
                );
            }

            $fecha = (int) $fecha;

            if (
                $fecha <= $ultimoAnio
                || $fecha > $ejercicio
            ) {
                return $this->invalido(
                    'cronologia_refrendos_invalida'
                );
            }

            $ultimoAnio = $fecha;
            $ultimoNumero = $numero;
        }

        $proximo = $ultimoAnio + $periodicidad;

        return [
            'valido' => true,
            'origen' => 'operativo',
            'elegible' => $ejercicio >= $proximo,
            'anio_original' => (int) $anio,
            'ultimo_anio' => $ultimoAnio,
            'ultimo_refrendo' => $ultimoNumero,
            'proximo_anio' => $proximo,
            'refrendo_correspondiente' =>
                $ultimoNumero + 1,
            'ejercicio' => $ejercicio,
            'motivo' => $ejercicio >= $proximo
                ? 'vigencia_cumplida'
                : 'certificado_vigente',
        ];
    }

    private function invalido(string $motivo): array
    {
        return [
            'valido' => false,
            'origen' => 'operativo',
            'elegible' => false,
            'motivo' => $motivo,
        ];
    }
}
