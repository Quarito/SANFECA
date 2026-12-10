# ANFECA 1.1.0 · Cierre de activación y actualización institucional

## Criterio de recuperación

La firma institucional y el HMAC del vínculo demuestran que el vínculo es auténtico. La ausencia actual del usuario, el vencimiento y el valor de una secuencia no prueban que la transacción histórica se revirtió. El navegador devuelve una referencia solo si hay un único vínculo histórico verificable para ambos documentos, sin cuenta, revocación o marca de cierre. La referencia sirve para conciliar la incidencia. No autoriza el alta por sí sola. Sin evidencia institucional suficiente de que el alta no fue legítima, no se emite la directiva.

## Preparación y aplicación en 8097

1. Conservar una copia de la versión, de su configuración institucional y el respaldo coordinado de PostgreSQL y almacén privado. Conservar el propietario, grupo y contexto SELinux que ya son efectivos. Registrar la referencia del 8097 antes de reemplazar el código. No tomar archivos de otra versión.
2. Validar SHA-256 del candidato y extraerlo en un directorio temporal nuevo con `tar -xzpf`. Para la actualización de 8097, copiar únicamente su propio `config/anfeca_institucional.php` al staging antes de aplicar el paquete de pruebas, con modo 0640. Mantener la identificación del ajuste local en el manifiesto con `generar_version.php --origen=directorio --ajuste='Configuración institucional 8097 conservada'` y los parámetros de versión, commit, rama y referencia SQL del candidato. El responsable institucional aplica el staging con el mecanismo ya registrado para **8097**. El nombre/argumentos exactos del perfil instalado deben verificarse en ese servidor. No usar el perfil de producción para esta prueba ni reemplazar .env, vendor, storage ni sus enlaces.
3. Ejecutar en el **8097**, con los scripts de este commit fuera de la raíz pública, `bash scripts/operacion/paquete/verificar_instalacion.sh /var/www/ANFECA_8097 "$URL_8097" apache /ruta/al/php-8.5.12`. El script verifica el arranque de Laravel bajo Apache, lectura y modos efectivos, login HTTP 200 y cada CSS/JS/MJS con MIME correcto. Comprobar los contextos efectivos con `ls -Zd /var/www/ANFECA_8097 /var/www/ANFECA_8097/public /var/www/ANFECA_8097/storage` y compararlos con el respaldo. Los TAR no redefinen etiquetas SELinux. Si el mecanismo de despliegue local fuerza modos 600 o pierde el grupo Apache/release, detener antes de producir o entregar el TAR final. Normalizar modos en el archivo no puede corregir un instalador que los cambia al extraerlo.
4. Confirmar con el titular que la cuenta Admin 11 sigue autorizada, que los ocho módulos de Coordinación y los cuatro de Administración abren, que login y recuperación de contraseña funcionan con cuentas autorizadas de prueba y que el corte conciliado de 8097 sigue siendo 5. Verificar el caso de actualización en un entorno controlado con un vínculo ficticio. No ejecutar estas simulaciones sobre datos operativos.
5. En producción el primer login de Coordinación o primera apertura autorizada de Evaluaciones inicializa el corte ausente antes de registrar nuevas evaluaciones numéricas. Se calcula con el máximo actual más uno bajo el bloqueo de corte. No se traslada el 5. Antes de usar esta transición verificar con el respaldo que las filas previas al estreno de evidencia son históricas. Si existe índice o artefacto de evidencia sin corte, se conserva la clasificación no verificable. Consultas de reportes permanecen de solo lectura.

## TAR de producción desde el 8097 validado

La autoridad usa su **llave existente** fuera de línea. Conservar la huella DER de producción `8df24ad93273cf5b59830e46d90a194bdb80e1d119dd46a3b5d5fd1239b819ba`. Generar un código aleatorio con `openssl rand -hex 32`, guardarlo fuera de GitHub y calcular SHA-256 del texto en minúsculas **sin salto de línea**. Emitir el documento inicial con el generador de este commit, `firmar`, `--id=<ID-nuevo>`, `--ambiente=produccion`, `--hosts=certificacion.anfeca.unam.mx`, `--puertos=443`, `--facultades=tecnico,usuarios`, `--diagnostico-sha256=<huella>`, `--privada=<PEM-existente>` y `--salida=<directorio-seguro>`. El correo se proporciona por entrada estándar. El código se transfiere de forma confidencial al titular. Nunca agregarlo al TAR.

Desde el entorno 8097 validado ejecutar:

```bash
bash scripts/operacion/paquete/incorporar_en_paquete.sh "$CANDIDATO_QA" \
  --instalado=/var/www/ANFECA_8097 --llave="$PUBLICA_PRODUCCION" \
  --autorizacion="$AUTORIZACION_DIAGNOSTICO" --salida="$SALIDA/certificacion_anfeca-1.1.0.tar.gz"
```

El script coteja todos los miembros de código y Vite con el candidato, toma sus bytes de la instalación 8097 validada y se detiene ante diferencias. Configuración institucional y manifiesto se generan en el staging. No se copia el almacenamiento de 8097 ni su autorización. El jefe solo instala **ese TAR** con el perfil de producción ya registrado en despliega-app.

## Después de la única instalación de producción

1. Abrir `https://certificacion.anfeca.unam.mx/activacion-admin/diagnostico`. Enviar correo y código institucional, sin directiva. Si se devuelve `sin_referencia_verificable`, el alta permanece cerrada. La institución debe revisar la evidencia local por sus canales autorizados. No reintentar con una autorización genérica.
2. Si se devuelve una referencia, guardarla como JSON. La autoridad concilia la evidencia del incidente y, solo cuando la apruebe, usa el generador fuera de línea con `autorizar-recuperacion --privada=<PEM-existente> --autorizacion=<autorizacion-inicial.json> --referencia=<referencia.json> --salida=<directiva-firmada.json>`. La autoridad conserva los documentos de conciliación fuera de GitHub.
3. En el mismo formulario presentar correo, código y JSON firmado. Abrir `/activacion-admin` y solicitar liga. Se conserva el vínculo en resguardo y se verifican de nuevo la identidad, huella, vigencia, cierre, cuenta y revocación. La autorización dura hasta su ventana original de 24 horas, con ligas individuales de 30 minutos. Renovar por el mismo navegador dentro de la ventana. Si vence la ventana institucional se requerirá nueva autorización firmada. Confirmar acceso y funcionamiento del restablecimiento de contraseña por la ruta habitual.
4. Si la evidencia indica cierre legítimo o queda indeterminada, no se emite la directiva. El código de diagnóstico no otorga acceso ni permite recuperar cuentas existentes.

Actas queda pendiente de una implementación previamente aprobada comprobable. En el commit base solo se halló una relación de modelo, no una pantalla o ruta aprobada. No se modifican menú, iconos ni textos de otros módulos.
