# Parche del solicitante para ANFECA 8090

La referencia operativa fue el código de `ANFECA_8090_ACTUAL.tar.gz`. El primer commit conserva los diez archivos distintos del despliegue `d45c046`. El paquete de aplicación compara cada archivo con su huella anterior antes de escribir. Incluye los compilados nuevos y mantiene disponibles los compilados históricos.

| Observación | Cambio |
| --- | --- |
| OBS-001 | Las páginas del solicitante usan el logotipo de Certificación ANFECA como icono explícito. El icono previo del servidor no venía en el paquete y el ICO en Git estaba vacío. |
| OBS-002 | Código postal, entidad, municipio, colonia, calle y números, en ese orden. Se mantienen las validaciones SEPOMEX y la persistencia disponible en el modelo. |
| OBS-003 | Los cuatro tipos se consultan y validan en PostgreSQL. |
| OBS-004 | Solo ANFECA para nuevas solicitudes. La asociación de las convocatorias 1, 2 y 3 de 2027 se aplica también al verificar duplicidad de refrendo. |
| OBS-005 | Ficha institucional azul con captura y ficha en proporción 28/72 en escritorio y apiladas en móvil. Consulta directa con ceros iniciales, campus y sede, omitiendo campos vacíos. |
| OBS-006 | Capitalización de presentación para cadenas en mayúsculas. Se conservan los nombres mixtos, tildes, claves y siglas reconocidas. |
| OBS-007 | Los documentos académicos se guardan en las rutas vigentes de `persona_estudio_profesional`. Se conservan los archivos previos. El modelo no identifica todas las versiones académicas por expediente. |
| OBS-008 | El menú usa los eventos del trámite y la autorización de la persona. Se conserva el verde al navegar y al volver a iniciar sesión. |
| OBS-009 | Se retiran confirmaciones de etapas anteriores. Se mantienen los errores y las confirmaciones pertinentes. |
| OBS-010 | Datos personales y Formación comparten la presentación de autorización. |
| OBS-011 | Visor local del solicitante para PDF, JPG y PNG. Admite ampliar, cerrar con Escape o con el botón y mantiene la pantalla. Los enlaces del acuse y el formato Word mantienen su descarga. |
| OBS-012 | El estado inicial proviene del catálogo Entregado. La constancia recibe `sodo_url` durante el INSERT y la referencia de pago se conserva. |
| OBS-013 | Finalización distingue preparación, confirmación y envío efectivo. |
| OBS-014 | El acuse muestra Escuela o facultad, campus y sede si existen. Usa «No aplica» en campos institucionales vacíos y lista los archivos comprobados sin cruces. La modalidad visible es «Primera vez» o «Refrendo». |
| OBS-015 | Se contrasta el folio con la CURP cuando esta existe. Con CURP ausente, cada evento sin CURP debe coincidir en los tres campos de identidad autorizada. Se rechazan datos contradictorios y se conserva íntegro el histórico. |

## Validación y alcance

El laboratorio utiliza PHP 8.4.28 y PostgreSQL 18.6, con el esquema físico incluido en el paquete. Los catálogos adjuntos solo contienen áreas y estados de solicitud. Los escenarios restantes usan una base desechable con nombres, asociaciones y casos ficticios concordantes con el inventario comunicado. La comprobación de los 1269 programas, del conjunto SEPOMEX cargado y de PHP-FPM 8.4.27 en AlmaLinux queda para 8090. Las pruebas de refrendo usan antecedentes ficticios y comparan el contenido del histórico antes y después.

La aplicación y la reversión copian archivos del árbol de código y sus compilados. No invocan Artisan, Composer, npm, Git ni PostgreSQL. Un conflicto de huellas detiene la aplicación. El respaldo privado conserva los predecesores de los archivos afectados y permite invertir la operación, incluidos los archivos que esta entrega creó.

## OBS-016 Carga del histórico institucional

El [procedimiento independiente](OBS_016_HISTORICO_INSTITUCIONAL.md) preserva los eventos y las CURP nulas que evalúa OBS-015. El programa de carga y los datos institucionales viajan por separado. El instalador del parche de código no invoca la importación.

## Continuación

Las correcciones posteriores (OBS-017 a OBS-024) viajan en un parche incremental propio: [OBS_017_024_PARCHE_SOLICITANTE.md](OBS_017_024_PARCHE_SOLICITANTE.md).
