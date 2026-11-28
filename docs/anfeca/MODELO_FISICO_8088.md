# Modelo físico real de 8088 (referencia estructural vigente)

Fuente: `database/modelo_actual_8088/esquema.sql` (pg_dump 18.6, sin propietarios ni privilegios; SHA-256
`3c044d7293592323f9d07406e165b9d0f7ea61af2319030ee203dfa035a14ea2`) y `catalogos.sql` (área_certificacion y
c_estado_solicitud). Publicados en `desarrollo/anfeca-8088` (`b29c383`, `f84a0fb`).

## Restauración aislada (ejecutada en laboratorio, 28/11/2026)

PostgreSQL 18.6 nativo de laboratorio (no institucional), base nueva `lab8088_real`, cliente `psql` 18.6 (los archivos
usan `\restrict`, que requiere psql 18.x reciente). Orden: `esquema.sql` → `catalogos.sql`. Ambos sin errores.

| Elemento | Modelo PowerDesigner (histórico) | Físico 8088 restaurado |
|---|---:|---:|
| Tablas | 36 | **37** |
| Atributos | 173 | **185** |
| Llaves primarias | 36 | **37** |
| Llaves foráneas | 35 | **37** |
| Índices | 96 | **97** (60 explícitos + 37 de PK) |
| Secuencias | 36 | **37** |
| UNIQUE / CHECK | 0 / 0 | 0 / 0 |

`php artisan anfeca:verificar-esquema` compara ahora contra `esquema.sql` (referencia física): la base restaurada da
**código 0, sin diferencias**. `--referencia=pdm` compara contra el modelo de 36 tablas (17 diferencias: ver
`AMPLIACIONES_MODELO.md`). El lector `scripts/anfeca_8088/ModeloFisico.php` interpreta el volcado (incluidas las
restricciones NOT NULL con nombre que exporta PostgreSQL 18).

Llaves compuestas (se usan tal cual en Laravel, `PdmModel::$columnasClaveCompuesta`):
`comunicacion (comu_id_comunicacion, comu_id_persona, comu_id_tipo_comunicacion)`,
`historico_certificado (hice_id_historico_certificado, hice_folio_certificado)`,
`persona_estudio_profesional (pees_id_persona_estudio_profesi, pees_id_estuido_profesional, pees_id_persona)`.
Nombres físicos no convencionales que se respetan: `pees_id_estuido_profesional`, `esso_id__estado_solicitud`,
`pees_id_persona_estudio_profesi`, `esdo_id_estado_solicitud_docume`.

Las dos FK de ampliaciones (`fk_convocatoria_certificacion`, `fk_estudio_area_certificacion`) son NO ACTION; las 35
originales son RESTRICT. La restauración no acredita permisos reales (exportación sin privilegios): ver
`diagnostico_catalogos_permisos.sql`.
