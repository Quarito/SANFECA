<?php

namespace App\Services\Anfeca;

use RuntimeException;

/**
 * Incidencias que el solicitante notifica a Coordinación cuando NO confirma sus antecedentes de certificación, y
 * confirmaciones «Sí» vinculadas a la huella de los antecedentes consultados.
 *
 * Reglas:
 *  - no genera correo: solo avisos internos (contador y bandeja en Coordinación);
 *  - una incidencia no crea ni modifica solicitudes;
 *  - idempotente: la misma persona con la misma huella y una incidencia abierta no se duplica;
 *  - nunca se cierra sola: solo la resuelve una persona con evidencia de atención;
 *  - no almacena CURP, RFC ni credenciales;
 *  - mientras exista una incidencia abierta no se permite avanzar (guardar ni enviar) con ese solicitante;
 *  - tras resolverla, el solicitante debe volver a confirmar contra los antecedentes vigentes (nueva huella).
 */
final class IncidenciasAntecedentes
{
    public const MAX_OBSERVACION = 300;
    public const MAX_EVIDENCIA = 1000;
    public const MAX_ABIERTAS_POR_USUARIO = 3;

    public const ABIERTA = 'pendiente';
    public const EN_ATENCION = 'en_atencion';
    public const RESUELTA = 'resuelta';

    public function __construct(private readonly RepositorioIncidencias $repositorio)
    {
    }

    public static function limpiarTexto(string $texto, int $maximo): string
    {
        $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto) ?? '';

        return mb_substr(trim($texto), 0, $maximo);
    }

    /** @return array{incidencia:array<string,mixed>,nueva:bool} */
    public function registrar(int $usuario, string $certificacion, ?int $organismo, ?string $folio, string $observacion, string $huella): array
    {
        $observacion = self::limpiarTexto($observacion, self::MAX_OBSERVACION);

        if ($observacion === '') {
            throw new RuntimeException('OBSERVACION REQUERIDA');
        }

        if (!preg_match('/^[a-f0-9]{64}$/D', $huella)) {
            throw new RuntimeException('HUELLA INVALIDA');
        }

        return $this->repositorio->bloqueado('usuario-'.$usuario, function () use ($usuario, $certificacion, $organismo, $folio, $observacion, $huella) {
            $abiertas = array_values(array_filter(
                $this->repositorio->todas(),
                fn ($i) => (int) $i['usuario_id'] === $usuario && $i['estado'] !== self::RESUELTA
            ));

            foreach ($abiertas as $i) {
                if (hash_equals((string) $i['huella'], $huella)) {
                    return ['incidencia' => $i, 'nueva' => false];   // idempotente
                }
            }

            if (count($abiertas) >= self::MAX_ABIERTAS_POR_USUARIO) {
                throw new RuntimeException('LIMITE DE INCIDENCIAS ABIERTAS');
            }

            $incidencia = [
                'id' => bin2hex(random_bytes(16)),
                'usuario_id' => $usuario,
                'certificacion' => self::limpiarTexto($certificacion, 60),
                'organismo' => $organismo,
                'folio' => $folio === null ? null : self::limpiarTexto($folio, 7),
                'observacion' => $observacion,
                'huella' => $huella,
                'estado' => self::ABIERTA,
                'creada_en' => now()->toIso8601String(),
                'atendida_por' => null,
                'atendida_en' => null,
                'evidencia' => null,
                'resuelta_por' => null,
                'resuelta_en' => null,
            ];

            $this->repositorio->guardar($incidencia);   // si falla lanza: no se informa «registrada»

            return ['incidencia' => $incidencia, 'nueva' => true];
        });
    }

    /** @return list<array<string,mixed>> */
    public function abiertas(): array
    {
        return array_values(array_filter($this->repositorio->todas(), fn ($i) => $i['estado'] !== self::RESUELTA));
    }

    public function contarAbiertas(): int
    {
        return count($this->abiertas());
    }

    public function obtener(string $id): ?array
    {
        return $this->repositorio->obtener($id);
    }

    public function abiertaDe(int $usuario): bool
    {
        foreach ($this->repositorio->todas() as $i) {
            if ((int) $i['usuario_id'] === $usuario && $i['estado'] !== self::RESUELTA) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed>|null */
    public function atender(string $id, int $responsable): ?array
    {
        return $this->transicion($id, function (array $i) use ($responsable) {
            if ($i['estado'] === self::RESUELTA) {
                throw new RuntimeException('INCIDENCIA YA RESUELTA');
            }

            if ($i['estado'] === self::EN_ATENCION) {
                return $i;   // idempotente
            }

            $i['estado'] = self::EN_ATENCION;
            $i['atendida_por'] = $responsable;
            $i['atendida_en'] = now()->toIso8601String();

            return $i;
        });
    }

    /** @return array<string,mixed>|null */
    public function resolver(string $id, int $responsable, string $evidencia): ?array
    {
        $evidencia = self::limpiarTexto($evidencia, self::MAX_EVIDENCIA);

        if (mb_strlen($evidencia) < 10) {
            throw new RuntimeException('EVIDENCIA DE ATENCION REQUERIDA');
        }

        return $this->transicion($id, function (array $i) use ($responsable, $evidencia) {
            if ($i['estado'] === self::RESUELTA) {
                return $i;   // idempotente: no sobrescribe la evidencia original
            }

            $i['estado'] = self::RESUELTA;
            $i['evidencia'] = $evidencia;
            $i['resuelta_por'] = $responsable;
            $i['resuelta_en'] = now()->toIso8601String();
            $i['atendida_por'] ??= $responsable;
            $i['atendida_en'] ??= $i['resuelta_en'];

            return $i;
        });
    }

    private function transicion(string $id, callable $cambio): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            return null;
        }

        return $this->repositorio->bloqueado('incidencia-'.$id, function () use ($id, $cambio) {
            $actual = $this->repositorio->obtener($id);

            if ($actual === null) {
                return null;
            }

            $nuevo = $cambio($actual);

            if ($nuevo !== $actual) {
                $this->repositorio->guardar($nuevo);
            }

            return $nuevo;
        });
    }

    /** Registra la confirmación «Sí» del solicitante contra la huella de los antecedentes consultados. */
    public function confirmar(int $usuario, string $huella): void
    {
        $this->repositorio->bloqueado('usuario-'.$usuario, function () use ($usuario, $huella) {
            $this->repositorio->guardarConfirmacion($usuario, ['huella' => $huella, 'confirmada_en' => now()->toIso8601String()]);
        });
    }

    /** Una confirmación solo vale para la huella exacta que se confirmó (huella obsoleta ⇒ nueva confirmación). */
    public function confirmacionVigente(int $usuario, string $huellaActual): bool
    {
        $c = $this->repositorio->confirmacion($usuario);

        return $c !== null && hash_equals((string) ($c['huella'] ?? ''), $huellaActual);
    }
}
