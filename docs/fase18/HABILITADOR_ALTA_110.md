# Habilitador institucional del alta independiente

Estado de liberación **BLOCKED**. La autoridad competente debe aprobar el procedimiento, el nombre efectivo de la base, el periodo de habilitación, el respaldo y la revocación. Debe acreditar la huella DER del firmante, autorizar dos altas por separado y asignar un identificador de la política a cada aprobación. La raíz de confianza del habilitador usa la huella institucional vigente. Los datos de cada titular se tramitan fuera de Git.

## Herramientas fuera de línea

PHP CLI con OpenSSL y mbstring. Desde el checkout del candidato, preparar por canal institucional la entrada de la política con los campos `base`, `resolucion_sha256`, `vence` (segundos Unix, límite exclusivo) y `firmante_publica` (ruta al PEM público RSA). La vigencia aprobada debe cubrir ambas altas y dejar 24 horas para la segunda desde su emisión prevista.

```sh
php scripts/operacion/seguridad/emitir_alta_independiente.php \
  politica politica-entrada.json raiz-privada.pem politica.json
```

La política asigna dos identificadores de alta aleatorios. El firmante registra fuera de línea la correspondencia de cada identificador con la aprobación y el titular. Antes de emitir, comprueba que el identificador corresponde al titular aprobado. Para cada alta, su entrada JSON incluye `id`, `correo`, `curp`, `rfc` y `facultades`: `["tecnico"]` o `["tecnico","usuarios"]`. Los campos CURP y RFC se introducen en mayúsculas. La herramienta limita la vigencia a 24 h y al vencimiento de la política.

```sh
php scripts/operacion/seguridad/emitir_alta_independiente.php \
  alta alta-entrada.json firmante-privada.pem autorizacion-individual.json politica.json raiz-publica.pem
```

Si el PEM está cifrado, pasar la frase en el descriptor 3 desde un canal local de custodia. Los modos `politica-sintetica` y `alta-sintetica` son para llaves de prueba y buzones `@lab.invalid`; la aplicación y el empaquetador institucional rechazan la raíz sintética.

## Preparación del único TAR definitivo

Una vez acreditada la aprobación, preparar el candidato institucional conforme al procedimiento existente de 8097 y su comparación de archivos. El incorporador sigue exigiendo que el árbol aprobado coincida con su fuente institucional y verificando la huella del catálogo consolidado. Mantener la autorización inicial que corresponde a ese entorno para preservar su mecanismo existente.

```sh
bash scripts/operacion/paquete/incorporar_en_paquete.sh /ruta/candidato/certificacion_anfeca-1.1.0.tar.gz \
  --instalado=/var/www/ANFECA_8097 --llave=/custodia/raiz-publica.pem \
  --autorizacion=/custodia/autorizacion-inicial-existente.json --politica=/custodia/politica.json \
  --salida=/ruta/liberacion/certificacion_anfeca-1.1.0.tar.gz
```

El material se incorpora fuera de Git y queda registrado en el manifiesto ajustado. Entregar el único TAR y su SHA-256 por el canal institucional. Cada persona recibe su autorización individual por separado y abre `https://certificacion.anfeca.unam.mx/activacion-admin/alta-institucional`. Tras enviar la autorización y el correo, recibe una liga renovable de hasta 30 minutos, acotada por las vigencias firmadas. La misma política cubre la segunda autorización dentro del periodo aprobado. El almacenamiento privado conserva los testigos y el historial. Ante corrupción o un estado de transacción que no puede confirmarse, el flujo deniega el alta. La institución debe conservar con el candidato la huella de la política, los respaldos privados y el procedimiento de revocación.

## Pruebas focalizadas

```sh
php scripts/anfeca_verificacion/laboratorio/pruebas_politica_alta.php
python3 scripts/anfeca_verificacion/laboratorio/verificar_paquete_alta.py /ruta/candidato/certificacion_anfeca-1.1.0.tar.gz
```

La superposición se realiza en un directorio efímero sobre datos ficticios. La prueba del TAR base espera material institucional vacío. La prueba institucional pendiente del verificador y flujo de producción debe realizarse en una instalación aislada antes de certificar el candidato. La prueba PostgreSQL previa del Plan B conserva su evidencia en el commit en que fue ejecutada.
