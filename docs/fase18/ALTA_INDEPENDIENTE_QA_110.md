# ANFECA 1.1.0 · Alta técnica independiente en QA

Base 166edfe1c2acb13a95577f8d9453971e8413f4c9. Este cambio no autoriza su uso institucional ni sustituye el Plan A. La activación histórica conserva su cierre. Cada documento de QA lleva un ID, correo e identidad ficticios, finalidad, huella de firma, facultades y vigencia propia. El alta usa el rol y privilegio existentes y la transacción de registro compartida. La comprobación del testigo PostgreSQL impide volver a usar una autorización confirmada. Si el intento se revierte, se resguarda solo su vínculo autenticado antes del siguiente intento. Un vínculo ambiguo no habilita el alta.

## Condiciones de laboratorio

El acceso exige simultáneamente ambiente Laravel local/testing, APP_URL y origen HTTP exactos `https://anfeca.lab.invalid`, bandera ANFECA_ALTA_INDEPENDIENTE_QA=true y llave QA distinta de la institucional. La escritura exige que PostgreSQL confirme la base `certificacion_anfeca_alta_qa`. Preparar únicamente en una copia desechable con almacenamiento privado aislado y mailer de captura en laboratorio. Las identidades usan buzones `@lab.invalid`. El token se envía en la liga de 30 minutos dentro de la vigencia individual, y se verifica como código de 64 caracteres en el formulario. No se debe cambiar APP_ENV ni APP_URL de una instalación institucional para usar este flujo.

## Emisión fuera de línea

Generar una pareja RSA exclusivamente ficticia en el entorno aislado. Configurar ANFECA_LLAVE_ALTA_INDEPENDIENTE_QA_B64 con el PEM público codificado en base64. Ejecutar el siguiente script para cada una de las dos identidades ficticias. Proporcionar correo `@lab.invalid`, CURP ficticia con formato válido y RFC ficticio en tres líneas de entrada estándar.

```bash
php scripts/operacion/autorizacion_admin/emitir_alta_independiente_qa.php /ruta/llave-qa.pem /ruta/primera-autorizacion-qa.json
```

Abrir `/activacion-admin/alta-qa` desde el origen de QA. Pegar el documento y pedir una liga. Leer la notificación en el correo de captura. Volver a presentar el documento y el código de la liga con los datos de la misma identidad. Repetir para el documento de la segunda identidad. El correo de captura y las credenciales son exclusivamente del laboratorio.

## Banco de componentes

```bash
php scripts/anfeca_verificacion/laboratorio/pruebas_alta_independiente_qa.php "$PWD"
```

Este banco verifica huellas, llama los servicios reales con dobles de PostgreSQL y correo y usa un almacén privado temporal. No acredita el recorrido HTTP, el envío real por SMTP ni las transacciones reales de este flujo. La validación integrada requiere un checkout arrancable con las dependencias exactas, un PostgreSQL de QA con el esquema existente y una instancia web aislada para el formulario y correo de captura.

## Condición de liberación

Producción permanece BLOCKED. El prototipo contiene un bloqueo explícito de producción incluso si se configuran la bandera y la clave QA. El paso institucional pendiente es acreditar la instancia que aprueba el procedimiento, designar al firmante y documentar las dos autorizaciones individuales, cada una con titular, correo, identidad, finalidad, facultades y vigencia. Una eventual implementación del habilitador institucional deberá separar la confianza de producción de este firmante QA y pasar pruebas integradas antes de preparar el único TAR institucional. Esta entrega de código QA no contiene un interruptor para altas reales y no debe desplegarse para intentar habilitarlas.
