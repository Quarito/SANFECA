# H-20 · Dependencias de los registros de `c_estado_solicitud` y estrategia

## Eventos (esso_siglas) y quién los consume
| Sigla | Fila del catálogo (descripción) | Escribe | Lee |
|---|---|---|---|
| BO | 5 Borrador | `Tramites::crear` | `Tramites`, `ConsultaSolicitudes` (fecha de creación) |
| RF | 1 Datos de refrendo registrados | `Tramites` (datos de refrendo) | `SolicitudActiva` (ruta), `Tramites` |
| FA | 2 Formación académica autorizada | `FormacionAcademicaController` | `FormacionPdm` (fecha de autorización), `SolicitudActiva`, `TransferenciaTransparente` |
| DP | 4 Documentos probatorios registrados | `DocumentoProbatorioController` | `SolicitudActiva` |
| CA | 6 Compromiso de entrega aceptado | `AceptacionCompromisoController` | `ConsultaSolicitudes`, `SolicitudActiva`, compromiso/acuse |
| EN | 3 Enviada | `RegistroCompletadoController` | `Tramites`, `ConsultaSolicitudes`, `DatosAcuse`, `RecepcionDocumental`, `SeguimientoCertificaciones`, `FormacionPdm` |
| CO | 9 Completado | `RecepcionDocumental::confirmar` | `RecepcionDocumental::filtrarCompletas`, `SeguimientoCertificaciones`, ahora `ConsultaSolicitudes` (estado_admin) |

Resolución del ID: `Catalogo::estadoSolicitud` busca por **descripción exacta** (config `anfeca_8088.estados_solicitud`); las filas 7 «En borrador» y 8 «Enviado» **no se usan**. Las lecturas se hacen por `esso_siglas`, nunca por ID.

## Separación implementada (sin tocar PostgreSQL)
- **Estado administrativo visible** (3 valores): `ConsultaSolicitudes` calcula `estado_admin` = borrador (sin EN) / enviado (EN sin CO) / completado (EN y CO). El campo lógico `estado` (borrador/enviado) se conserva para no alterar reglas de Solicitantes.
- **Etapas de seguimiento**: `SeguimientoRegistros::evaluar` ya calcula las 11 etapas desde datos reales; `json()` las expone con las claves de la instrucción (`GET /coordinacion/seguimiento/{usuario}/json`, solo lectura, dentro del alcance). No hay columna ni tabla JSON.
- Las etapas **no se amplían** en el catálogo: el código nuevo no inserta estados.

## Lo que NO se hizo (requiere autorización expresa)
- Regularizar producción o reemplazar eventos: RF/FA/DP/CA son **evidencia con fecha y hora de autorizaciones** (datos de refrendo, formación, compromiso). Sustituirlos exige una fuente alternativa confiable de esas autorizaciones; hoy no existe en el modelo.
- Escribir BO/EN/CO con los IDs 7/8/9: es posible sin DDL, pero cambiaría datos de producción; propuesta en `auditoria-catalogos/AUDITORIA_CATALOGOS.md` §5.

## Procedimiento de regularización (borrador, no ejecutado)
1. Respaldo verificable y copia controlada. 2. `anfeca:auditar-catalogos --json` en la copia. 3. Confirmar con la institución los IDs 7/8/9. 4. Prueba en la copia: nuevos eventos BO/EN/CO con 7/8/9, lecturas por sigla. 5. Validar Solicitantes (regresión completa). 6. Autorización expresa. 7. Reversión: retirar el código; los eventos antiguos no se modifican.
