# Fase 17 · Propuesta de transición y procedimiento de reversión

**Ninguna conversión de registros históricos se ha aplicado ni se aplica con esta entrega.** Esta propuesta debe autorizarse antes de cualquier cambio masivo de `usuario`.

## 1. Principio
`usua_estatus` pasa a significar solo **cuenta habilitada** (`ACTIVO` / `INACTIVO`). La autorización de datos es evidencia independiente (`AutorizacionDatos`). Durante la transición **ambas representaciones se reconocen**; nada se retira ni se reescribe de forma automática.

## 2. Fases (cada una reversible y con puerta de aceptación)
| Fase | Acción | Cambia datos | Reversión |
|---|---|---|---|
| **T0 — Instalación del código** (bandera apagada) | Instalar el candidato con `ANFECA_AUTORIZACION_JSON=false`. La escritura sigue igual (`DATOS_AUTORIZADOS`); la lectura ya reconoce la evidencia JSON y el valor histórico; el acceso depende de `cuentaHabilitada()` | **No** | Reinstalar el paquete anterior |
| **T1 — Diagnóstico institucional** | `anfeca:autorizacion estatus` y `diagnosticar` + SQL de `DIAGNOSTICO.md §7`; decidir qué hacer con cuentas administrativas con el valor histórico | No (solo lectura) | — |
| **T2 — Activación de nuevas autorizaciones** | `ANFECA_AUTORIZACION_JSON=true` + `config:clear`. Las **nuevas** autorizaciones se guardan en JSON y la cuenta permanece `ACTIVO`. Los históricos siguen siendo `DATOS_AUTORIZADOS` | Solo archivos nuevos | Apagar la bandera y ejecutar `exportar-a-legado` (§4) |
| **T3 — (opcional, requiere autorización expresa)** Normalización de históricos | Registrar la autorización histórica de cada solicitante **sin fecha** (`origen: historica`) y devolver su estatus a `ACTIVO`. Se diseña por lotes, con respaldo, simulación previa y validación posterior | Sí (`usuario` y archivos) | Restaurar el respaldo del lote o `exportar-a-legado` |

La recomendación es **detenerse en T2**: el valor `DATOS_AUTORIZADOS` existente se conserva como valor histórico reconocido, sin riesgo de desbloqueo. T3 solo aportaría uniformidad y puede posponerse indefinidamente.

## 3. Precondiciones de T2
1. Respaldo coordinado (PostgreSQL + almacén privado del mismo instante; `scripts/operacion/respaldo_coordinado.sh`). El directorio `autorizacion_datos/` queda **dentro del almacén privado ya respaldado**: debe incluirse en el inventario de datos persistentes (ya cubierto por el directorio base).
2. Almacén privado fuera de `public/`, escribible por el usuario web, permisos 0750, y **no** sustituible por una actualización (`docs/arquitectura/REGLAS_DESPLIEGUE.md`).
3. `php /ruta/artisan anfeca:autorizacion diagnosticar` sin hallazgos graves.
4. Decisión institucional sobre cuentas administrativas con el valor histórico (§5).

## 4. Reversión
**Caso A — apagar la bandera sin volver a código anterior.** Con `ANFECA_AUTORIZACION_JSON=false` el código sigue **leyendo** la evidencia JSON confirmada, por lo que nadie pierde su autorización; solo cambia dónde se escriben las nuevas.
**Caso B — volver al código anterior (1.0.8 entregado).** Ese código solo conoce `DATOS_AUTORIZADOS`; una persona autorizada solo por JSON aparecería como no autorizada y sus datos serían **editables** (desbloqueo). Procedimiento obligatorio:
1. Modo mantenimiento; respaldo coordinado.
2. `php /ruta/artisan anfeca:autorizacion tras-restauracion` solo si se restauró una copia; `recuperar` para resolver pendientes.
3. `php /ruta/artisan anfeca:autorizacion exportar-a-legado` (**simulación**: revisar `candidatas` y `omitidas`).
4. `php /ruta/artisan anfeca:autorizacion exportar-a-legado --aplicar` (marca `DATOS_AUTORIZADOS` solo en cuentas **ACTIVAS** con evidencia **confirmada**; no toca cuentas inactivas ni evidencia dudosa; no inventa fechas).
5. Instalar el código anterior; verificar HTTP 200 (login, `/registro/certificacion` de una persona autorizada, Coordinación).
6. Conservar `autorizacion_datos/` (no se elimina; es evidencia).
**Caso C — restauración de una copia.** Si PostgreSQL y el almacén no son del mismo instante: pendientes → «ambigua» (no autoriza ni desbloquea), `diagnosticar` informa huérfanas y «solicitud sin evidencia»; cualquier regularización es administrativa y por escrito.

## 5. Decisión requerida a la institución (efecto de acceso)
Con este código, una cuenta de **coordinador regional con el valor histórico** pasa de «bloqueada» a «habilitada» (requisito 11). Antes de instalar, obtenga el conteo (`anfeca:autorizacion estatus`). Si alguna de esas cuentas no debe operar, **inactívela antes** mediante el procedimiento autorizado (no lo hace esta entrega). Las cuentas con roles heredados `coordinador_zona_N` no son coordinadores para este código y no cambian.

## 6. Lo que NO hace esta entrega
No convierte ni borra registros; no migra masivamente; no crea tablas, columnas, índices, llaves ni secuencias; no modifica el TAR 1.0.8 entregado; no se despliega en el 8097 ni en producción.
