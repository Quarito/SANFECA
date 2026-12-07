<?php

namespace App\Services\Anfeca;

use RuntimeException;

/**
 * Incidencias que el solicitante notifica a Coordinación cuando NO confirma sus antecedentes de certificación, y
 * confirmaciones «Sí» vinculadas al antecedente y a la huella de lo consultado.
 *
 * Reglas:
 *  - sin correo: solo avisos internos (contador y bandeja en Coordinación);
 *  - una incidencia no crea ni modifica solicitudes;
 *  - ALCANCE POR ANTECEDENTE (AUD-01): una incidencia abierta bloquea únicamente el trámite de la misma persona sobre
 *    el MISMO certificado (folio canónico del histórico, que absorbe alias por corrección de folio) y, cuando ambos
 *    lo conocen, el mismo organismo. Una incidencia sobre otro certificado no impide un trámite válido;
 *  - CONFIRMACIÓN INVALIDADA DE FORMA PERSISTENTE (AUD-02): registrar y resolver eliminan la confirmación previa del
 *    antecedente; tras resolver se exige un NUEVO «Sí», aunque la huella no haya cambiado. Cerrar una incidencia nunca
 *    revalida una confirmación anterior;
 *  - COORDINACIÓN DE BLOQUEOS: registrar, confirmar, resolver y la comprobación del envío usan el mismo bloqueo por
 *    usuario («usuario-N»); el envío mantiene ese bloqueo durante su transacción de PostgreSQL, de modo que no queda
 *    una carrera entre la comprobación y la escritura;
 *  - el almacenamiento (archivos) y PostgreSQL no forman una sola transacción: todo estado de archivo es independiente
 *    y seguro ante fallos parciales (una confirmación sin borrador guardado es inocua; una incidencia nunca se cierra
 *    sola; si la escritura falla no se informa «registrada»);
 *  - incidencias NO verificadas (folio que no se pudo acreditar) se registran con folio_verificado=false: se atienden
 *    en Coordinación pero no bloquean ningún trámite ni revelan titularidad;
 *  - no almacena CURP, RFC ni credenciales.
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

    /** Folio canónico: el del histórico; absorbe ceros a la izquierda y alias por corrección administrativa. */
    public function canonico(string $folio): ?string
    {
        $folio = trim($folio);

        if (!preg_match('/^[0-9]{1,7}$/D', $folio) || ltrim($folio, '0') === '') {
            return null;
        }

        try {
            $relacion = app(ProcedenciaCertificados::class)->resolverFolio($folio);

            return ltrim((string) $relacion['historico'], '0') ?: null;
        } catch (\Throwable) {
            return ltrim($folio, '0');   // ambigüedad: no se infiere identidad; la operación afectada se detiene en otro punto
        }
    }

    /** Ejecuta $accion con el bloqueo por usuario compartido por registrar, confirmar, resolver y el envío. */
    public function conBloqueoUsuario(int $usuario, callable $accion): mixed
    {
        return $this->repositorio->bloqueado('usuario-'.$usuario, $accion);
    }

    private function mismoAntecedente(array $i, string $folioCanonico, ?int $organismo): bool
    {
        if (($i['folio_verificado'] ?? false) !== true || ($i['folio_canonico'] ?? null) !== $folioCanonico) {
            return false;
        }

        $org = $i['organismo'] ?? null;

        return $org === null || $organismo === null || (int) $org === $organismo;
    }

    /**
     * @param ?string $folio folio capturado; $verificado indica que el servidor acreditó titularidad.
     * @return array{incidencia:array<string,mixed>,nueva:bool}
     */
    public function registrar(int $usuario, string $certificacion, ?int $organismo, ?string $folio, string $observacion, string $huella, bool $verificado = true): array
    {
        $observacion = self::limpiarTexto($observacion, self::MAX_OBSERVACION);

        if ($observacion === '') {
            throw new RuntimeException('OBSERVACION REQUERIDA');
        }

        if (!preg_match('/^[a-f0-9]{64}$/D', $huella)) {
            throw new RuntimeException('HUELLA INVALIDA');
        }

        $canonico = $folio !== null ? $this->canonico($folio) : null;
        $verificado = $verificado && $canonico !== null;

        return $this->conBloqueoUsuario($usuario, function () use ($usuario, $certificacion, $organismo, $folio, $observacion, $huella, $canonico, $verificado) {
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
                'folio_canonico' => $canonico,
                'folio_verificado' => $verificado,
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

            // Persistente: una confirmación previa del antecedente deja de valer desde este momento.
            if ($verificado) {
                $this->invalidarConfirmacion($usuario, $canonico);
            }

            return ['incidencia' => $incidencia, 'nueva' => true];
        });
    }

    private function invalidarConfirmacion(int $usuario, string $folioCanonico): void
    {
        if ($this->repositorio->confirmacion($usuario, $folioCanonico) !== null) {
            $this->repositorio->guardarConfirmacion($usuario, $folioCanonico, [
                'huella' => null, 'invalidada_en' => now()->toIso8601String(), 'confirmada_en' => null,
            ]);
        }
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

    /** ¿Hay una incidencia abierta de ESTA persona sobre ESTE certificado (y organismo, si ambos lo conocen)? */
    public function abiertaDe(int $usuario, ?string $folio, ?int $organismo = null): bool
    {
        $canonico = $folio === null ? null : $this->canonico($folio);

        if ($canonico === null) {
            return false;
        }

        foreach ($this->repositorio->todas() as $i) {
            if ((int) $i['usuario_id'] === $usuario && $i['estado'] !== self::RESUELTA && $this->mismoAntecedente($i, $canonico, $organismo)) {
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

        $actual = $this->repositorio->obtener($id);

        if ($actual === null) {
            return null;
        }

        // Mismo bloqueo por usuario que registrar/confirmar/envío: el cierre y la invalidación son indivisibles.
        return $this->conBloqueoUsuario((int) $actual['usuario_id'], function () use ($id, $responsable, $evidencia) {
            $resuelta = $this->transicion($id, function (array $i) use ($responsable, $evidencia) {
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

            // Resolver NO revalida una confirmación anterior: se exige un nuevo «Sí» aunque la huella sea idéntica.
            if ($resuelta !== null && ($resuelta['folio_verificado'] ?? false) === true && !empty($resuelta['folio_canonico'])) {
                $this->invalidarConfirmacion((int) $resuelta['usuario_id'], (string) $resuelta['folio_canonico']);
            }

            return $resuelta;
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

    /**
     * Registra la confirmación «Sí» del solicitante contra la huella de los antecedentes consultados. Se rechaza si
     * existe una incidencia abierta sobre el mismo antecedente (comprobación y escritura bajo el mismo bloqueo).
     */
    public function confirmar(int $usuario, string $folio, string $huella, ?int $organismo = null): void
    {
        $canonico = $this->canonico($folio);

        if ($canonico === null) {
            throw new RuntimeException('FOLIO INVALIDO');
        }

        $this->conBloqueoUsuario($usuario, function () use ($usuario, $folio, $canonico, $huella, $organismo) {
            if ($this->abiertaDe($usuario, $folio, $organismo)) {
                throw new RuntimeException('INCIDENCIA ABIERTA');
            }

            $this->repositorio->guardarConfirmacion($usuario, $canonico, ['huella' => $huella, 'confirmada_en' => now()->toIso8601String(), 'invalidada_en' => null]);
        });
    }

    /** Una confirmación solo vale para la huella exacta confirmada y mientras no haya sido invalidada. */
    public function confirmacionVigente(int $usuario, string $folio, string $huellaActual): bool
    {
        $canonico = $this->canonico($folio);

        if ($canonico === null) {
            return false;
        }

        $c = $this->repositorio->confirmacion($usuario, $canonico);

        return $c !== null && !empty($c['huella']) && hash_equals((string) $c['huella'], $huellaActual);
    }
}
