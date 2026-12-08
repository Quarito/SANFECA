# Reglas de arquitectura ANFECA (permanentes — vigentes para todas las fases)

Estas reglas obligan a toda persona o agente que desarrolle en este repositorio. Se mantienen vigentes mientras no exista una resolución institucional por escrito que las modifique.

1. **PostgreSQL es la fuente de verdad preferente** para la información crítica (autorizaciones, estados, decisiones, evaluaciones).
2. **Antes de desarrollar una funcionalidad debe identificarse dónde persistirá cada dato** (tabla y atributo del modelo autorizado) y dejarse por escrito en la descripción del cambio.
3. **No se utiliza almacenamiento externo** (archivos, caché, sesión, navegador, servicios) **para nuevas autorizaciones, estados o decisiones críticas sin aprobación expresa.**
4. **No se modifica el modelo institucional sin autorización**: ni tablas, columnas, llaves, índices, secuencias ni catálogos; ni migraciones estructurales ni registros de catálogo.
5. **No se reutilizan atributos con una finalidad distinta** de la establecida en el modelo.
6. **Se documentan las limitaciones del modelo antes de implementar soluciones alternativas** (qué falta, por qué, qué se propone y qué se necesita autorizar).
7. **Toda excepción** debe contar con: justificación, respaldo, recuperación, reversión y pruebas. Se registra como ADR y como deuda técnica.
8. **Las actualizaciones de código no eliminan ni sustituyen información operativa** (almacenamiento privado, documentos, acuses, evidencias, `.env`). Los paquetes no incluyen datos operativos.
9. **Se protegen siempre las funcionalidades existentes en producción** (Solicitantes en particular); los cambios llegan con compatibilidad histórica, apagados por bandera si hay riesgo, y con reversión.
10. **Una implementación no se declara cerrada solo con pruebas de laboratorio.** Se distinguen siempre: implementación, validación de laboratorio, validación institucional, riesgos residuales, bloqueadores y deuda técnica.

11. **Generación de PDF:** los documentos PDF nuevos se generan con **PHP nativo (`PdfNativo`)**. No se incorporan Dompdf, TCPDF, FPDF ni nuevas dependencias documentales; no se usan procesos externos ni servicios de Internet. `GeneradorAcuse.php`, `PublicacionAcuse.php` y `PdfNativo.php` no se modifican sin autorización (ADR-002).

## Reglas derivadas (vigentes)
- Laravel conserva autorización, validación, reglas de negocio y transacciones; Vue es la capa de presentación; Blade se limita a estructura y montaje.
- PDM apagado; sin Password Broker; sin ANUIES.
- Los estados administrativos de solicitud son únicamente BO=7 «En borrador», EN=8 «Enviado» y CO=9 «Completado»; las etapas de captura no son estados.
- Lo histórico se lee, no se modifica ni se elimina; las fechas de autorizaciones no se pierden ni se reconstruyen sin evidencia.
- Una inconsistencia detectada **nunca** desbloquea un expediente (fail-closed) y nunca se «arregla» inventando datos.
- Los scripts de operación son de solo lectura o actúan sobre destinos nuevos; ningún procedimiento destructivo se ejecuta sobre servidores institucionales sin autorización.
