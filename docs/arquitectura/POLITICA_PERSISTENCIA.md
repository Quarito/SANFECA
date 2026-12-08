# Política de persistencia

## 1. Principio
La información crítica vive en PostgreSQL, en las estructuras del modelo autorizado. Cualquier otro almacenamiento es una **excepción controlada** (ver `REGLAS_ARQUITECTURA.md` y los ADR).

## 2. Inventario de persistencia (estado vigente)
| Dato | Dónde persiste | Naturaleza |
|---|---|---|
| Solicitudes, personas, formación, documentos (registro), certificados, evaluaciones | PostgreSQL | Fuente de verdad |
| Estados generales BO=7, EN=8, CO=9 | PostgreSQL `estado_solicitud` (+ catálogo institucional) | Fuente de verdad |
| Etapas RF, FA, DP, CA (con `ANFECA_ETAPAS_JSON=true`) | JSON privado `etapas/s{solicitud}.json` | **Excepción controlada (ADR-001)**; sin la bandera, PostgreSQL con los IDs históricos 1-6 |
| Etapas históricas (RF/FA/DP/CA con IDs 1-6) | PostgreSQL | Solo lectura; no se modifican |
| Acuses y versiones, documentos de solicitantes | Almacenamiento privado (archivos) | Documentos; metadatos relacionales cuando existen |
| Procedencia de antecedentes, auditoría de correcciones, transferencias, incidencias y confirmaciones | JSON privado auxiliar (provisional) | Excepciones heredadas (DT-002 a registrar) |

## 3. Ubicación y protección del almacén privado
- Ubicación vigente: `config('anfeca_8088.almacen_privado')` = `ANFECA_ALMACEN_PRIVADO` o `storage/app/private/anfeca`. **Se conserva** mientras no se acredite la compatibilidad de una alternativa con el despliegue institucional.
- **Independencia del ciclo de actualización:** la ubicación debe ser un volumen o enlace compartido que el despliegue no sustituya (p. ej. `ANFECA_ALMACEN_PRIVADO` apuntando fuera del directorio de la versión, o `storage/` enlazado). `anfeca:etapas diagnosticar` advierte si el almacén está dentro del directorio de la versión sin ser un enlace.
- **Permisos:** directorios 0750 y archivos 0640, propiedad del usuario de la aplicación; sin acceso de «otros» ni dentro de `public/`.
- **Escritura:** temporal + `fsync` verificado + `rename` + `fsync` del directorio + `flock`. **Lectura:** huella SHA-256 por entrada; archivos corruptos o alterados se detectan y nunca se interpretan ni sobrescriben.
- **Paquetes:** el TAR excluye `storage/`, `.env`, documentos, acuses y evidencias; no se incluyen datos operativos.

## 4. Consistencia PostgreSQL ↔ archivos
Mecanismo de testigo de commit (`pg_xact_status`) descrito en `docs/h20/DISENO_H20.md`: la evidencia pendiente solo se acepta si PostgreSQL declara el commit; se descarta si declara aborto; es «ambigua» (no cuenta) si no puede determinarse.

## 5. Respaldo, restauración y actualización
Scripts en `scripts/operacion/` (inventario SHA-256, respaldo coordinado, restauración en destino nuevo, validación posterior, comparación de inventarios). El respaldo de base y almacén es **conjunto**; tras una restauración o PITR se ejecuta `anfeca:etapas tras-restauracion`. Detalle en `docs/h20/INSTALACION_REVERSION_RESPALDO.md`.

## 6. Reversión
`anfeca:etapas exportar-eventos --aplicar` escribe como eventos históricos (IDs 1-6) las etapas solo-JSON con su fecha original, para volver a la 1.0.7 sin pérdida.

## 7. Riesgos residuales
Ver `docs/deuda_tecnica/DT-001-PERSISTENCIA-ETAPAS.md`.
