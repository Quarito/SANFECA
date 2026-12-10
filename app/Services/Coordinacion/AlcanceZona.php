<?php

namespace App\Services\Coordinacion;

use App\Models\Cuenta;
use App\Services\Zonas\ZonasAnfeca;
use Illuminate\Support\Facades\DB;

/**
 * Alcance de la coordinación según el ROL institucional (sin registros de PRIVILEGIO):
 *  - superusuario (académico): todas las zonas (incluidas las solicitudes sin zona determinable).
 *  - coordinador (regional):   solo la zona de la institución de su persona (1 a 7). La zona de cada solicitud es la de la institución de la persona.
 * El alcance lo concede únicamente el rol asignado a la cuenta; un dato capturado nunca lo amplía.
 */
class AlcanceZona
{
    /** @var array<int, list<int>> caché por petición */
    private array $zonas = [];

    public function esNacional(?Cuenta $usuario): bool
    {
        return $usuario?->tieneAlcanceNacional() === true;
    }

    /** @return list<int>|null números de zona autorizados; null = todas */
    public function zonasAutorizadas(?Cuenta $usuario): ?array
    {
        if ($this->esNacional($usuario)) {
            return null;
        }
        if ($usuario === null || !$usuario->esCoordinadorZona()) {
            return [];
        }

        if (!$usuario->puedeConsultarSolicitudes()) {
            return [];
        }

        $persona = DB::table('persona')
            ->where('pers_id_persona', $usuario->usua_id_persona)
            ->where('pers_activo', true)
            ->first(['pers_id_institucion']);

        if (!$persona || !$persona->pers_id_institucion) {
            return [];
        }

        $zona = app(ZonasAnfeca::class)->deInstitucion(
            (int) $persona->pers_id_institucion
        );

        if (!$zona->clasificada()
            || $zona->numero === null
            || !in_array((int) $zona->numero, range(1, 7), true)
            || !empty($zona->advertencias)) {
            return [];
        }

        return [(int) $zona->numero];
    }

    /**
     * RESOLUCIÓN TERRITORIAL de una persona, INDEPENDIENTE del estado de su cuenta (solo diagnóstico; no concede acceso ni lo sustituye a zonasAutorizadas()).
     * Permite distinguir una cuenta inactiva por decisión administrativa de una inconsistencia real de asignación (institución ausente, sin zona clasificada o ambigua).
     *
     * @return array{zona:?int,motivo:?string} motivo: null si se resolvió exactamente una zona 1–7
     */
    public function resolucionDePersona(int $personaId): array
    {
        $persona = DB::table('persona')->where('pers_id_persona', $personaId)->first(['pers_id_institucion']);
        if (!$persona) {
            return ['zona' => null, 'motivo' => 'La cuenta no tiene persona asociada.'];
        }
        if (!$persona->pers_id_institucion) {
            return ['zona' => null, 'motivo' => 'La persona no tiene institución asignada.'];
        }
        $zona = app(ZonasAnfeca::class)->deInstitucion((int) $persona->pers_id_institucion);
        if (!$zona->clasificada() || $zona->numero === null || !in_array((int) $zona->numero, range(1, 7), true)) {
            return ['zona' => null, 'motivo' => 'La institución de la persona no tiene una zona 1–7 clasificada.'];
        }
        if (!empty($zona->advertencias)) {
            return ['zona' => null, 'motivo' => 'La zona de la institución es ambigua o tiene advertencias de clasificación.'];
        }

        return ['zona' => (int) $zona->numero, 'motivo' => null];
    }

    public function permiteZona(?Cuenta $usuario, ?int $zona): bool
    {
        $zonas = $this->zonasAutorizadas($usuario);
        if ($zonas === null) {
            return $this->esNacional($usuario);
        }

        return $zona !== null && in_array($zona, $zonas, true);
    }

    public function descripcion(?Cuenta $usuario): string
    {
        $zonas = $this->zonasAutorizadas($usuario);
        if ($zonas === null) {
            return 'Todas las zonas';
        }
        if ($zonas === []) {
            return 'Sin zona asignada';
        }
        $z = app(\App\Services\Zonas\ZonasAnfeca::class);

        return collect($zonas)->map(fn ($n) => $z->etiquetaOficial($n))->implode(', ');
    }
}
