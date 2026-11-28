<?php

namespace App\Models\Pdm;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Base de los modelos Eloquent de las tablas institucionales del esquema public (estructura real de 8088).
 *
 * - Misma conexión que Laravel (pgsql); sin esquemas paralelos ni de compatibilidad.
 * - El modelo institucional no tiene created_at/updated_at: sus fechas son columnas de negocio.
 * - Soporta llaves primarias compuestas (comunicacion, historico_certificado, persona_estudio_profesional).
 */
abstract class PdmModel extends Model
{
    public $timestamps = false;

    /** @var list<string> Columnas adicionales de la PK compuesta. */
    protected array $columnasClaveCompuesta = [];

    protected function setKeysForSelectQuery($query): Builder
    {
        return $this->agregarClaveCompuesta(parent::setKeysForSelectQuery($query));
    }

    protected function setKeysForSaveQuery($query): Builder
    {
        return $this->agregarClaveCompuesta(parent::setKeysForSaveQuery($query));
    }

    private function agregarClaveCompuesta(Builder $query): Builder
    {
        foreach ($this->columnasClaveCompuesta as $columna) {
            $query->where($columna, $this->getRawOriginal($columna, $this->getAttribute($columna)));
        }

        return $query;
    }
}
