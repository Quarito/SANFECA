# ANFECA — Referencia recuperada para H-20 / Fase 15

Fecha de corte: 8 de diciembre de 2026.
**Material de conciliación, no candidato Fase 15 completo, no instalador, no producción.**
La responsable autorizó recuperar la referencia desde GitHub y las evidencias previas, sin SSH ni intervención del servidor.

## Fuente base y paquete institucional

1. La referencia original de 280 fuentes del 8097 del 7 de diciembre está en `docs/fuentes-8097/` de esta misma rama. Conservar sus seis partes y seguir su LEEME.md. Commit original: 1f4c0663263bb3f296054ec6903df5d2d51a9da8. SHA256 del archivo de referencia, verificado en la preparación previa: `511430b90b4fad1af918c9309c5ac5e55c7587001fc22abee562d2dff3825ee6`. Las seis partes se recuperaron nuevamente de GitHub el 8 de diciembre y están disponibles.
2. Fase 14 de Claude: `2aba713c7211411f3328d6c1f62a60d145945498`. Las ramas divergen 26 commits de Fase 14 y 8 de la referencia original, ancestro `de6a2232d171eccd858232863dc71a999e725f6f`. No hacer merge global de la referencia.
3. La evidencia del 8 de diciembre, captura 190224, muestra que se validó el TAR institucional `certificacion_anfeca-1.0.7.tar.gz`, SHA256 `89a4ef26f066a9d5fc3382456232c3b9be9fa94dd29ba776010dc3538e3888fc`. El candidato Fase 15 se preparó copiando el árbol activo del 8097 y conciliando diez archivos del cambio urgente de liga 1.0.7. **No equivale a partir únicamente de la rama Fase 14.** El TAR institucional 1.0.7 auténtico se recuperó íntegro de la Biblioteca y se publicó en esta misma carpeta bajo `paquete-institucional/`. Su SHA256 coincide exactamente con la huella previamente validada. No se dispone del árbol Fase 15 completo y no se afirma que sea idéntico al TAR 1.0.7. Leer `INSTRUCCIONES_CLAUDE.md` para la secuencia actualizada de trabajo.
4. En `fuentes/` hay once archivos completos extraídos de las lecturas reales del servidor el día 8. No se inventaron partes faltantes. Se normalizó LF y salto final; el inventario registra huellas de estas copias, no necesariamente del archivo remoto original. Ocho archivos PHP ordinarios pasaron `php -l` en PHP 8.4.24 del laboratorio de ChatGPT. No prueba compatibilidad 8.3.37 ni funcionamiento integral. Las vistas y JS no se ejecutaron. Las versiones previas de Vue y app.js están marcadas para no perder las correcciones posteriores.

## Comparación puntual contra Fase 14

| Ruta | Procedencia y alcance | Comparación |
|---|---|---|
| `app/Services/Anfeca/Tramites.php` | Vigente en lectura del 8097 | Diferente con LF normalizado |
| `app/Services/Anfeca/EstadoSolicitud.php` | Vigente en lectura del 8097 | No recuperado de Fase 14; ausencia no confirmada |
| `app/Services/Anfeca/AlmacenPrivado.php` | Vigente en lectura del 8097 | Igual con LF normalizado |
| `app/Services/Anfeca/PendienteAcuse.php` | Vigente en lectura del 8097 | Igual con LF normalizado |
| `app/Services/Coordinacion/EvaluacionNumerica.php` | Vigente en lectura del 8097 | Diferente con LF normalizado |
| `app/Services/Anfeca/SolicitudVista.php` | Vigente en lectura del 8097 | Igual con LF normalizado |
| `app/Http/Controllers/AceptacionCompromisoController.php` | Vigente en lectura del 8097 | Igual con LF normalizado |
| `app/Http/Controllers/Coordinacion/EvaluacionesController.php` | Captura anterior a OBS04; sin cambio posterior de backend documentado | Diferente con LF normalizado |
| `resources/views/coordinacion/evaluaciones.blade.php` | Captura anterior a OBS04 | Diferente con LF normalizado |
| `resources/js/components/coordinacion/EvaluacionesTabla.vue` | PRE-OBS04; NO sobrescribir el archivo final | Diferente con LF normalizado |
| `resources/js/app.js` | PRE-OBS01/02; conservar montaje final y registro EvaluacionesTabla | Diferente con LF normalizado |

Consultar `INVENTARIO.json` y `SHA256SUMS.txt`. La comparación es de estos once archivos; no es una conciliación de todo el árbol.

## Cambios posteriores que deben conservarse

- La integración urgente de liga 1.0.7 afectó DocumentoProbatorioController, RegistroCompletadoController, RequisitosArticulo, CorreccionModalidad, config/anfeca_8088.php, app.js, DocumentosProbatorios.vue, ExpedienteFichaSolicitud.vue, documentos-probatorios.blade.php y routes/web.php. Liga HTTP(S) requerida primera vez y refrendo normal, máximo 300 caracteres, artículos exentos; no cambiar folio/fecha/acuse/evaluación de expedientes anteriores. No revertirla.
- H-20 central: EstadoSolicitud resuelve 7/8/9; sigue leyendo EN histórico por sigla, CO con ID 9 y valida recepción física de fotografías y comprobante original e integridad electrónica. El historial existente todavía conserva BO=5 y EN=3 y RF=1, FA=2, DP=4, CA=6. La proyección 7/8/9 no equivale a persistencia corregida.
- Seguimiento de registros muestra estado general y las 11 etapas; porcentaje de captura no equivale a envío. No mostrar nuevo estado en las pantallas de Solicitantes. En OBS01 se retiró la leyenda redundante junto al badge y se homologaron los badges verde completado, ámbar borrador y neutro sin solicitud.
- OBS02: registro del componente EvaluacionesTabla en el montaje Vue central; conservar ruta GET y POST, bandeja de expedientes completos, captura según modalidad.
- OBS03: se corrigió publicación de recursos Vite que daban 403, conservando propietario/grupo y contexto SELinux de recursos funcionales; no reinstalar ni cambiar de puerto. No publicar compilados de referencia; regenerar desde las fuentes conciliadas y verificar todos los recursos.
- OBS04: homologación visual de EvaluacionesTabla (encabezado, acciones, botones, badges; conservar reglas de evaluación). Se verificó el componente y manifiesto por sha256sum/cmp en candidato y 8097, 13 recursos HTTP 200, login 200, servicio activo, .env intacto. **El Vue íntegro final OBS04 y manifiesto final no están recuperados aquí.** No reemplazarlos por la versión anterior que se adjunta.
- Evaluaciones: primera vez y refrendo normal requieren entero no negativo, mínimo aprobatorio 2000; artículos 13/14 requieren su registro de evaluación con puntuación NULL, sin aprobación ficticia. No crear registros por pruebas de lectura. No iniciar Evaluadores, Dictamen, Actas ni emisión nueva.
- El expediente histórico, las autorizaciones y fechas, documentos y acuses deben permanecer intactos. No alterar las reglas de navegación ni permisos por zona y superusuario.

## H-20: contrato técnico y siguiente acción

La autorización actual permite **desarrollar la corrección H-20 con los archivos reales recuperados como referencia parcial**, sin esperar SSH. No autoriza sustituir todo el candidato Fase 15 por una reconstrucción, fusionar globalmente ramas ni desplegar. Claude debe usar el cambio mínimo modular en su rama de integración, separando los archivos nuevos y diffs puntuales. La integración final debe contrastarse con el árbol real cuando esté disponible.

- Nuevas escrituras de estado BO→7, EN→8, CO→9; leer BO=5 y EN=3 históricos por sigla, sin modificar datos previos.
- RF, FA, DP, CA: no generar nuevas filas asociadas a IDs 1–6 cuando el mecanismo sustituto esté validado. Reutilizar AlmacenPrivado para evidencia JSON privada por solicitud, conservar fechas originales y lectura de eventos históricos. No inventar autorizaciones. El servicio EtapasSolicitud.php se propuso en QA, pero no hay evidencia de que haya sido creado o probado: no tratarlo como implementado.
- Tramites::registrarEvento(), momentoEvento(), tieneEvento(), eventos(), consulta(), vista(), guardarRefrendo() son puntos principales. ConsultaSolicitudes también realiza consultas SQL directas por siglas; revisar consumidores sin alterar las reglas existentes. FormacionPdm recupera la fecha FA; SolicitudVista usa RF; AceptacionCompromisoController y DatosAcuse/GeneradorAcuse requieren CA y su fecha. DP se registra dentro de la transacción de guardado de documentos. No inferir FA/CA por campos completos.
- **Bloqueante transaccional:** AlmacenPrivado usa temporal, rename y flock, pero no verifica el éxito de fsync; no garantiza por sí solo commit atómico con PostgreSQL. FA y CA pueden registrar solamente evidencia sin cambiar otros datos relacionales. Una comparación de huellas antes/después puede no distinguir rollback de commit. Diseñar prueba de recuperación inequívoca incluso en ese escenario; no considerar afterCommit, fases pendiente/confirmada o rename como suficientes por sí solos. Si no se puede probar, dejar nueva persistencia desactivada y documentar. No introducir nuevas tablas/columnas ni un testigo en un campo ajeno a su propósito.
- Garantizar idempotencia y concurrencia, fallo de escritura/rollback, interrupción antes/después de commit, recuperación, reinicio, respaldo coordinado DB/storage, aislamiento por ambiente y reversión de la versión. No usar sesión/caché/navegador como fuente de autorización.
- No crear tablas, columnas, llaves, índices, secuencias ni catálogos. No Password Broker, ANUIES ni PDM activo. Conservar Vue, PHP 8.3.37 y 8.5.12; sin servicios/dependencias nuevos. No cambiar el 8097 ni producción.
- Pruebas HTTP y DB reales en réplica aislada, almacenamiento sintético, no modificar expedientes auditados; verificar 7/8/9, ausencia de nuevas filas IDs 1–6 tras activación, fechas, acuse, cierre/reapertura de sesión, integridad de documentos, roles/regiones, evaluación sin puntuación y regresión.
- El script institucional `/usr/local/bin/despliega-app certificacion` no existe en el servidor 8097: verificar conservación efectiva del almacenamiento privado durante actualización y rollback en producción antes de liberar. No incluir .env, almacenamiento operativo, PDFs, datos personales, SQL de referencia ni credenciales en Git/TAR.
- Entregar código, commits revisables, pruebas efectivamente ejecutadas, matriz de fallos, diferencias y pendientes. No declarar H-20 resuelto ni generar TAR institucional definitivo sin reconciliación final y aceptación.

## Estado de la evidencia

En el último diagnóstico del 8097 había cuatro solicitudes, 23 eventos históricos, cero evaluaciones, cero dictámenes, cuatro certificados y 19 refrendos. Las consultas fueron de solo lectura. No se reproducen datos personales ni filas de usuarios. El catálogo real tiene los IDs 1–9, y no existen columnas JSON/JSONB en el esquema consultado. La meta de 7/8/9 es para nuevos estados generales; las filas históricas no se borran. El almacenamiento privado existe y usa propietario apache y contexto escribible SELinux. No se ha verificado el despliegue institucional.

**No es necesario otro diagnóstico general para empezar el desarrollo modular de H-20. Sí es necesaria la conciliación final del candidato auténtico antes de publicar o empaquetar.**
