# Fase 18.3 · Correcciones de la auditoría independiente

Base auditada 3f87fdc97b2025e142a4f919e48aeaa5635739fa. Incidencia [#27](https://github.com/Quarito/SANFECA/issues/27).

| Hallazgo | Cambio | Prueba focalizada |
|---|---|---|
| A18-01 | Se elimina la inferencia a partir de secuencias. Para vínculos 1.0.9, una directiva de recuperación dentro del documento renovado firmado liga ambos ID, huella de los bytes, identidad de ambos documentos, origen, finalidad y caducidad. El movimiento atómico del vínculo a resguardo conserva los bytes y registra su uso. | Directiva ausente, alteración, otra identidad, otro origen, vencimiento, revocación, cierre, uso correcto y segundo uso. |
| A18-02 | Alta técnica exclusivamente con rol Admin y privilegio `admin_tecnico`. Se bloquea el alta en instalaciones de tres roles y el comando existente de recuperación exige rol y privilegio. | Denegación con tres roles y ausencia de acceso técnico para Superusuario. |
| A18-03 | Testigo HMAC v2 cubre documento firmado, origen exacto, fecha, XID, persona, cuenta y versión. Solo `aborted` verificable autoriza el resguardo automático. | XID alterado, confirmado, desconocido y abortado. |
| A18-04 | Se conserva el historial por ID, sin descartar ventanas por antigüedad. La rotación y la reconciliación comparten bloqueo transaccional. | A → B → A y rechazo de fecha de recuperación vencida. |
| A18-05 | Frontera fijada antes del primer ID nuevo. Metadato pendiente prevalece frente al corte. Consultas numéricas usan la misma clasificación comprobada en filas, filtros y conteos. | Corte ausente, inicialización y pendiente con ID menor al corte. |
| A18-06 | La lectura exige estado válido, coincidencia de folio, evaluación y puntuación, y tamaño y SHA-256 correctos. | Contenido distinto del mismo tamaño y metadatos alterados. |
| A18-07 | La hoja Contexto recibe la cantidad de filas del propio escritor XLSX. | Generador iterable, total, autofiltro y texto sin fórmulas. |
| A18-08 | Una fila por folio. El folio con evaluaciones múltiples se muestra con el número de antecedentes y sin puntaje singular, aprobación ni descarga atribuida arbitrariamente. El filtro de fecha acepta un folio ambiguo cuando existe una evaluación histórica en el intervalo. | Fila ambigua sin resultado académico. |

## Decisión de persistencia y limitaciones

PostgreSQL conserva usuario, persona, rol, asignación, evaluaciones y resultado de la transacción. Se reusan los directorios privados existentes para el vínculo, la ventana, el resguardo, el corte y los metadatos de Excel. El modelo vigente no tiene una columna autorizada para diferenciar un «Superusuario técnico» de coordinación nacional ni para guardar la prueba del vínculo o la frontera histórica. La recuperación de 1.0.9 es una excepción acotada y autorizada para esta fase. La separación durable proviene del rol Admin en PostgreSQL.

El candidato de 18.1 se auditó antes de su liberación. Si un ambiente de laboratorio usó su variante de tres roles, debe inventariar esas cuentas y conciliarlas antes de utilizarlo como destino. Una cuenta preliminar con su vínculo perdido no puede distinguirse de una académica legítima solamente por su rol. El código excluye del acceso técnico a todo Superusuario. No cambia roles a cuentas existentes ni retira facultades a coordinaciones académicas legítimas.

Conservar los archivos de ventanas, resguardo y evidencia junto al respaldo de PostgreSQL. La pérdida total de ambos indicios de un corte, o una restauración no coordinada de base y disco, requiere conciliación institucional antes de habilitar nuevas operaciones. Tras una restauración PostgreSQL que pueda reutilizar XID se debe suspender la recuperación automática hasta verificar consistencia del estado privado. El mecanismo de sesiones, los catálogos, el esquema, PDM y H-20 quedan fuera del cambio.

### Incorporación institucional posterior a la aceptación

La autoridad concilia el incidente en un inventario preservado. Debe acreditar la identidad autorizada y que no hubo un alta legítima, revocada o concluida. La ausencia actual del usuario y el estado de una secuencia no acreditan por sí mismos el resultado. Si no se dispone de evidencia suficiente, se conserva el bloqueo.

Para una recuperación aprobada, en el equipo institucional autorizado usar el emisor existente con la opción `firmar` y los parámetros habituales. Agregar `--recuperar-vinculo` con una copia byte a byte del vínculo, `--recuperar-origen` con la URL institucional exacta y `--recuperar-hasta` con fecha y zona horaria explícitas. Usar un ID nuevo, la llave institucional existente, el ambiente original y el correo autorizado de ambos documentos. El mismo documento firmado contiene la directiva. La herramienta verifica que la firma previa, la identidad y el origen correspondan al vínculo. El firmante debe validar antes la evidencia institucional de cierre o revocación; la herramienta de firma no consulta producción. La autorización real y la llave pública se incorporan fuera de GitHub con el procedimiento de empaquetado vigente. El solicitante pide su nueva liga desde `/activacion-admin`. No se requiere editar JSON ni ejecutar comandos de recuperación en producción.

### Pruebas y alcance

`php scripts/anfeca_verificacion/laboratorio/pruebas_f183_sin_red.php` ejecuta pruebas de componentes sin sockets. Usa llaves ficticias, archivos temporales, OpenSSL, ZipArchive y un doble de acceso a BD. Acepta la ruta de otro checkout para ejecutar las mismas comprobaciones contra la base. Las suites completas publicadas por Claude conservan sus arneses; las expectativas de reapertura por secuencia y de alta en tres roles se reemplazan por las políticas de 18.3.

La comprobación integrada queda pendiente en un entorno aislado ya autorizado. Incluye navegador, SMTP, PostgreSQL concurrente y despliegue con PHP-FPM. El dictamen institucional sigue sujeto a aceptación.
