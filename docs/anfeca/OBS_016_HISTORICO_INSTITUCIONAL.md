# OBS-016 Histórico institucional de certificados

Este procedimiento transfiere exclusivamente `public.historico_certificado` desde `certificacion_anfeca` hacia `certificacion_anfeca_8090`. Se puede ejecutar sobre el 8090 existente. El paquete general contiene el código de OBS-015 y los scripts de OBS-016. La exportación institucional se genera y custodia por separado.

## Orden de ejecución

1. En el servidor de origen, use una cuenta PostgreSQL ya autorizada para leer tabla y secuencia. Los scripts usan conexión local por socket o IPv4 loopback. Indique el puerto real y el directorio de los binarios PostgreSQL 18 cuando no estén en PATH. Los ejemplos usan socket y puerto del clúster 8088. Ajuste esos datos al clúster real.
2. Exporte una instantánea repetible de solo lectura. La carpeta privada de salida debe ser nueva. Archive y cifre la exportación con el mecanismo institucional de transferencia aprobado. Mantenga el original y su manifiesto en el servidor de origen.
3. Transfiera el paquete cifrado al servidor destino. Descifre los tres archivos en un directorio propio con modo 700 y archivos con modo 600. La cuenta del sistema que ejecuta los scripts debe ser propietaria de esos archivos y del directorio de respaldos. Use la convivencia de credenciales existente, por ejemplo autenticación local o un archivo PGPass autorizado.
4. Importe con una cuenta PostgreSQL con los permisos **ya existentes** para insertar en el histórico y controlar su secuencia. No use la cuenta web. Durante importación y reversión, evite escritores directos del histórico y consumidores directos de su secuencia. El bloqueo de la tabla preserva la consistencia durante escrituras normales.
5. Ejecute la verificación por separado. Exija correspondencia exacta y conteo mayor que cero antes de cerrar la entrega o habilitar refrendos. Pruebe la versión de OBS-015 asociada al parche con una cuenta autorizada sin publicar capturas, folios ni datos personales.

Desde un directorio con los scripts, cada comando es independiente:

```bash
# Origen. Ejecutar bajo el usuario institucional que custodia los archivos.
umask 077
PG_BIN=/usr/pgsql-18/bin bash ./historico/exportar.sh \
  /run/anfeca-pg8088 5488 "$ROL_ORIGEN" "$HOME/historico-institucional"

# Destino. Usar la carpeta descifrada y un directorio de respaldo privado.
umask 077
install -d -m 700 "$HOME/respaldos-historico-8090"
PG_BIN=/usr/pgsql-18/bin bash ./historico/importar.sh \
  /run/anfeca-pg8088 5488 "$ROL_DESTINO" "$HOME/historico-institucional" \
  "$HOME/respaldos-historico-8090"

PG_BIN=/usr/pgsql-18/bin bash ./historico/verificar.sh \
  /run/anfeca-pg8088 5488 "$ROL_DESTINO" "$HOME/historico-institucional"
```

En el repositorio los scripts están en `scripts/anfeca_8090/historico`. En el paquete consolidado se encuentran en `historico/`. La verificación devuelve filas, folios distintos y CURP nulas. El CSV conserva el contraste entre NULL y cadena vacía, la PK compuesta y todos los campos tal como fueron exportados. El manifiesto SHA-256 cubre los datos y sus metadatos. Comparta el manifiesto por un canal institucional de confianza para comprobar que corresponde a la exportación autorizada.

La importación bloquea escrituras del histórico mientras verifica la compatibilidad, genera y sella el respaldo, inserta las filas faltantes y compara cada registro. Si el destino tiene una fila modificada o ajena al paquete, detiene la carga y conserva el destino. La secuencia se verifica y solo se adelanta cuando el siguiente valor resulta insuficiente. El ajuste se realiza con `ALTER SEQUENCE ... RESTART` transaccional y conserva el incremento, los límites, la propiedad y las relaciones. Una segunda ejecución inserta cero filas si el histórico ya coincide.

## Reversión del histórico

Conserve la misma exportación y use la ruta de respaldo emitida por la **carga que quiere revertir**. La reversión de un segundo intento idempotente deja el histórico completo porque ese era su estado previo. El script comprueba los sellos y detiene la operación si cambió el contenido del histórico, se utilizó la secuencia o existen dependencias que podrían provocar efectos fuera de la tabla. El respaldo conserva las filas previas y el próximo valor efectivo de su secuencia.

```bash
PG_BIN=/usr/pgsql-18/bin bash ./historico/revertir.sh \
  /run/anfeca-pg8088 5488 "$ROL_DESTINO" "$HOME/historico-institucional" \
  "$HOME/respaldos-historico-8090/historico-8090.REEMPLAZAR"
```

La reversión del código del parche y la reversión del histórico son operaciones independientes. Mantenga los paquetes institucionales y sus respaldos fuera de GitHub y de chats. Preserve los expedientes y las solicitudes existentes, incluido el folio 7. Los mensajes de error de PostgreSQL pueden incluir el contenido de la fila que falló, por lo que su diagnóstico queda en el entorno institucional.
