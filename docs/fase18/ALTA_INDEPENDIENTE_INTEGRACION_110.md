# ANFECA 1.1.0 · Continuidad de alta administrativa independiente

La implementación local f34c21bcacc6 quedó publicada con el mismo árbol Git sobre 166edfe1c2ac. La API de GitHub genera un objeto commit distinto. El motor de alta y el registro compartido por la aplicación son únicos. El banco y las herramientas de laboratorio quedan fuera del TAR de código aprobado.

## Banco integrado institucional

Requisitos: PHP CLI 8.3.37 o 8.5.12 con pdo_pgsql, OpenSSL, mbstring y DOM; Laravel 13.42.0; un checkout desechable fuera de /var/www con el vendor exacto de composer.lock; base no operativa **ya existente** certificacion_anfeca_alta_qa en PostgreSQL 18.6, con permiso TEMP y conexión previamente autorizada. El banco no lee .env, no inicia un servidor, no copia datos de 8097 y rechaza por nombre y versión cualquier otra conexión. Las tablas de prueba se crean en pg_temp y desaparecen al cerrar la sesión. Usar el servicio libpq ya acreditado y un mecanismo seguro de credenciales como PGPASSFILE. No escribir contraseñas en el comando ni en el log.

```bash
ANFECA_QA_PG_DSN='pgsql:service=anfeca_alta_qa' \
php scripts/anfeca_verificacion/laboratorio/pruebas_alta_independiente_http_pg.php \
  /ruta/al/checkout-qa
```

Ejecutar el mismo banco con ambos binarios PHP. Desde el checkout aislado, configurar previamente el servicio libpq autorizado y sustituir las dos rutas por los binarios institucionales:

```bash
set -euo pipefail
for php_qa in /ruta/php-8.3.37 /ruta/php-8.5.12; do
  "$php_qa" -r 'echo PHP_VERSION, PHP_EOL;'
  ANFECA_QA_PG_DSN='pgsql:service=anfeca_alta_qa'     "$php_qa" scripts/anfeca_verificacion/laboratorio/pruebas_alta_independiente_http_pg.php "$PWD"
done
```

El kernel HTTP procesa GET y POST reales en el mismo proceso con sesión y CSRF, sin TCP nuevo. La notificación real de Laravel se entrega a ArrayTransport y se inspecciona su destinatario y enlace. Esto verifica composición y despacho hacia el transporte de captura. No prueba un servidor SMTP ni entrega en un buzón externo. El banco adelanta el reloj en el proceso, expira la primera liga, solicita otra, provoca un fallo PostgreSQL al confirmar mediante una FK temporal diferida y reintenta con la misma autorización. Comprueba dos altas, verifica sus testigos PostgreSQL y controla reutilización y conservación del primer administrador ficticio, cierre y revocaciones. Código 0 PASS, 1 FAIL, 2 BLOCKED.

## Diseño institucional para un solo despliegue

Conservar el motor de registro, control de reintentos, testigo y conservación de vínculos como código común. La diferencia entre ambientes corresponde únicamente al verificador de confianza y a su política local. El modo QA actual queda limitado a su llave, origen, destinatarios y base aislados. El código actual no habilita producción.

1. La autoridad titular de ANFECA aprueba expresamente el procedimiento de alta técnica independiente y documenta quién puede emitir autorizaciones, con qué finalidad y qué facultades. El responsable de custodia acredita la huella de la llave pública y el canal de firma. El responsable institucional valida el procedimiento de revocación y atención de incidentes. Los operadores QA no pueden firmar producción.
2. Para el futuro habilitador de producción, verificar antes de abrir el formulario una política institucional firmada y de finalidad separada. Debe identificar ambiente, origen HTTPS exacto, clave pública autorizada para altas, vigencia, política de revocaciones y referencia de aprobación. Anclar la validación de esa política a la confianza de producción previamente acreditada. Si falta la aprobación verificable, conservar el bloqueo. Una bandera de entorno por sí sola no habilita altas.
3. Usar el mismo motor de autorización para documentos individuales con propósito y confianza separados de QA y de la activación inicial. Vincular cada autorización a una sola identidad, CURP/RFC, correo verificado por liga, facultades, origen, vigencia e ID irrepetible. Revalidar firma, finalidad, revocaciones y privilegio al solicitar y completar. Un intento fallido no consume el documento. El registro confirmado y su vínculo autenticado impiden la reutilización. Conservar el cierre histórico, cuentas y revocaciones.
4. Tras acreditar la política y validar el habilitador en laboratorio, incorporar su configuración pública aprobada en el único despliegue, conforme al empaquetado vigente de 166edfe1c2ac. Las autorizaciones individuales se firman fuera de línea y se presentan en el navegador después del despliegue. Emitir la primera únicamente bajo aprobación y la segunda como autorización independiente. La llave privada, códigos, identidades de prueba y banco quedan fuera del TAR. No trasladar almacenamiento de QA.
5. Antes de liberar: evidencia integrada del banco en la infraestructura existente, prueba de envío con el transporte autorizado en un entorno aislado, validación de la configuración de confianza, prueba cruzada de rechazo QA/producción y dictamen institucional. El contrato concreto de despliega-app y la conservación del catálogo consolidado corresponden al procedimiento ya aprobado.

**Estado: producción BLOCKED.** Esta guía define requisitos y secuencia. El habilitador institucional y la política firmada aún no están implementados ni aprobados. El banco se entrega para su ejecución autorizada en infraestructura institucional sin modificar 8097.
