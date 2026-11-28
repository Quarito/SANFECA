# Reporte ejecutivo · Fase 10 (arquitectura directa sobre la estructura real de 8088)

| Dato | Valor |
|---|---|
| Rama de integración | `integracion/anfeca-8088-arquitectura-directa` (nueva; no se modificó `main` ni otras ramas) |
| Rama y commit de origen | `desarrollo/anfeca-8088` `f84a0fb` (incluye `integracion/anfeca-definitivo-8090` `a05c205`) |
| Commits de esta fase | `d1bff73` … final indicado en el historial de la rama |
| Base de laboratorio | `lab8088_real` y bases de prueba desechables (PostgreSQL **18.6** nativo de laboratorio) |
| Estructura restaurada | **37 tablas, 185 atributos, 37 PK, 37 FK, 97 índices, 37 secuencias**, 0 UNIQUE/CHECK |

## Confirmado por los SQL reales
- Estructura completa: `MODELO_FISICO_8088.md`.
- Diferencias frente al PowerDesigner: 17, clasificadas en `AMPLIACIONES_MODELO.md`. Todas se conservan.
- Catálogos con datos: `area_certificacion` (5) y `c_estado_solicitud` (9).

## Hecho en esta fase (código y pruebas)
1. **Verificación de esquema contra la base real.**
   - `anfeca:verificar-esquema` compara contra `esquema.sql`; el PowerDesigner queda como referencia histórica (`--referencia=pdm`).
   - Las bases de prueba se crean desde la estructura real.
2. **Sin brokers.** La recuperación de contraseña es directa:
   - Token firmado, sin almacenamiento, de uso único y con caducidad.
   - Se cierran las sesiones abiertas con la contraseña anterior.
   - Se retiraron el broker, su configuración y su almacén de caché.
3. **`estudio_profesional` como fuente única.** Los catálogos de licenciaturas y posgrados lo consultan directamente, con nivel y área (`espr_id_area_certificacion`):
   - Sin JSON.
   - Persistencia por ID real con validación en el servidor.
   - El catálogo no se modifica.
4. **Áreas con IDs y descripciones reales.** Incluye «Otras Disciplinas…» sin duplicar.
5. **Ficha institucional dinámica.** Usa `inst_campus`, `inst_sede` e `inst_coord_regional_cert_academica`; solo muestra atributos con valor.
6. **Encabezado «SISTEMA DE».** Se retiraron vistas de respaldo y la migración automática de `composer.json`.
7. **Scripts de solo lectura.** Diagnóstico consolidado de catálogos y permisos, y exportación selectiva de catálogos.
8. **Auditoría de dependencias prohibidas.** Ver `AUDITORIA_BROKERS.md`.

## Pruebas
Batería completa **91/91**, más pruebas específicas (54, 24, 9 y 11). Todas en laboratorio, con datos sintéticos.
Detalle y lo no ejecutado: `RESULTADOS_PRUEBAS.md`.

## Pendiente del servidor
- Conteos reales de catálogos y de `estudio_profesional`.
- Permisos reales de `anfeca_8088`.
- Catálogo `certificacion`.
- Comparación visual pantalla por pantalla con 8086.

## Requiere autorización
Ver `PENDIENTES_AUTORIZACION.md`:
- **`domicilio.domi_id_colonia`: bloqueo crítico.**
- Uso de los estados 7, 8 y 9.
- Permisos de mínimo privilegio.
- Flujo de CI con contenedores (su retiro fue bloqueado por el entorno).
- Revisión documental.
- Evaluación académica.

## Clasificación del candidato
- **Candidato técnico: sí.** Arquitectura directa, sin brokers, sin esquemas paralelos ni JSON; pruebas en verde.
- **Candidato funcional: parcial.**
  - Flujos completos en laboratorio.
  - Faltan los datos reales de catálogos y la homologación visual completa.
  - La «X innecesaria» del acuse está por identificar: la «X» actual marca los documentos recibidos.
- **Apto para liberación: no.** Bloqueo crítico del domicilio completo, permisos sin verificar y catálogos reales sin validar.

## Comandos mínimos para el servidor (solo lectura; VS Code SSH)

```bash
PGOPTIONS='-c default_transaction_read_only=on' /usr/pgsql-18/bin/psql -X -h 127.0.0.1 -p 5488 -U anfeca_8088 -d certificacion_anfeca -v ON_ERROR_STOP=0 -f scripts/anfeca_8088/servidor/diagnostico_catalogos_permisos.sql 2>&1 | tee ~/diagnostico_catalogos_$(date +%Y%m%d_%H%M).txt
```
