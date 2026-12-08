# ADR-001 — Persistencia de las etapas RF, FA, DP y CA como evidencia JSON privada

- **Estado:** aceptada como **excepción arquitectónica controlada** (autorización de la responsable del proyecto, Fase 15). Apagada por omisión (`ANFECA_ETAPAS_JSON=false`) hasta superar los controles institucionales.
- **Fecha:** 8-9 de diciembre de 2026. **Referencia de implementación:** rama `integracion/anfeca-h20-1.0.8`, commit `c8bb389` y posteriores.

## Contexto
`c_estado_solicitud` mezclaba estados generales y etapas de captura (IDs 1-6 creados por el desarrollo). El modelo institucional solo debe contener los estados generales 7, 8 y 9. Las etapas RF, FA, DP y CA, sin embargo, son **evidencia con fecha y hora de autorizaciones** (datos de refrendo, formación académica, documentos, compromiso). El modelo no tiene un lugar autorizado para registrarlas, y está prohibido crear tablas/columnas/catálogos o reutilizar atributos con otro fin.

## Decisión
1. Los estados generales BO→7, EN→8 y CO→9 se escriben en PostgreSQL (siglas conservadas; lectura por sigla; históricos BO=5/EN=3 reconocidos).
2. RF, FA, DP y CA se registran como **evidencia JSON privada** por solicitud (`EtapasSolicitud` + `RepositorioEtapas`), con fecha y hora originales, idempotente, con huella SHA-256 y escrituras atómicas y duraderas.
3. La consistencia con PostgreSQL se obtiene con un **testigo de commit**: se escribe «pendiente» con el xid dentro de la transacción de negocio; solo se confirma si `pg_xact_status` declara «committed».
4. Se reconocen siempre las autorizaciones históricas de PostgreSQL; nunca se infiere una autorización a partir de datos completos.
5. Una evidencia corrupta, alterada o ambigua es **fail-closed**: no permite nuevas autorizaciones ni desbloquea el expediente, y no se reconstruye.
6. La persistencia se aísla detrás de la interfaz `RepositorioEtapas` para sustituirla por PostgreSQL cuando exista autorización.

## Alternativas descartadas
- Crear tabla o columnas (prohibido). - Reutilizar un campo existente como testigo (prohibido). - Mantener RF/FA/DP/CA con los IDs 1-6 (contamina el catálogo institucional). - Sesión/caché/navegador (no durable).

## Consecuencias y riesgos
Ver `DT-001`. En resumen: dependencia del almacenamiento privado en cada actualización/restauración; pérdida física del archivo implica pérdida de la autorización (se detecta, no se reconstruye); una restauración desalineada de base y almacén no siempre es detectable para FA/CA.

## Respaldo, recuperación, reversión y pruebas
Respaldo coordinado y validación posterior (`scripts/operacion/`); recuperación `anfeca:etapas recuperar|tras-restauracion|diagnosticar`; reversión `exportar-eventos`; pruebas en `scripts/anfeca_verificacion/laboratorio/` (`pruebas_h20_fallos.php`, `pruebas_h20_aceptacion.php`, `pruebas_h20_operacion.sh`).

## Condiciones para activar en producción
Comprobar que `/usr/local/bin/despliega-app certificacion` conserva el almacenamiento privado (actualización y rollback) y ejecutar el respaldo coordinado y la validación posterior en el ambiente institucional.
