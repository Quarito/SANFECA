# Paquete privado de datos ANFECA

Ejecute los comandos exclusivamente en el servidor de exportación autorizado. En el servidor compartido de ANFECA_PRUEBAS se aplica exclusivamente el procedimiento de sustitución de archivos. Transfiera el paquete de datos por el canal institucional protegido.

## Identidad y correspondencia

1. El operador confirma qué instalación responde en 8080 y cuál en 8090. Comprueba el DocumentRoot o el diagnóstico ya autorizado para cada portal y obtiene de su configuración efectiva el host o socket de PostgreSQL, su puerto y su base. Si Laravel tiene configuración cacheada, confirma los valores efectivos. No copie la configuración ni comparta credenciales.
2. En el servidor de exportación, establezca las variables mostradas con los valores de ambas conexiones. El puerto indicado es el de PostgreSQL, independiente del puerto del portal. La conexión debe funcionar sin interacción para la cuenta postgres, mediante el socket local o el mecanismo institucional ya configurado.
3. Ejecute el primer comando con los seis valores. Confronte los dos identificadores de clúster y las bases con el inventario autorizado. Complete entonces los valores CLUSTER8080 y CLUSTER8090.

```bash
sudo env PG_BIN=/usr/pgsql-18/bin \
  PG8080_HOST="$HOST8080" PG8080_PORT="$PUERTO8080" PG8080_BASE="$BASE8080" \
  PG8090_HOST="$HOST8090" PG8090_PORT="$PUERTO8090" PG8090_BASE="$BASE8090" \
  bash /ruta/existente/ANFECA_SISTEMA_FINAL/scripts/08_verificar_origenes.sh --identificar
```

## Generación

Coloque ANFECA_SISTEMA_FINAL.tar.gz y SHA256_SISTEMA.txt en un directorio privado autorizado de salida, propiedad de root con modo 0700. En el servidor autorizado de exportación ejecute:

```bash
sudo env PG_BIN=/usr/pgsql-18/bin REFERENCIA_EXPORTAR=8080 \
  PG8080_HOST="$HOST8080" PG8080_PORT="$PUERTO8080" PG8080_BASE="$BASE8080" PG8080_CLUSTER="$CLUSTER8080" \
  PG8090_HOST="$HOST8090" PG8090_PORT="$PUERTO8090" PG8090_BASE="$BASE8090" PG8090_CLUSTER="$CLUSTER8090" \
  bash /ruta/existente/ANFECA_SISTEMA_FINAL/scripts/07_generar_datos_final.sh /ruta/privada/autorizada
```

El origen elegido debe ser local al servidor desde el que se exporta. Si se autoriza la exportación desde 8090, cambie REFERENCIA_EXPORTAR=8090. Se exige la misma equivalencia con 8080.

El procedimiento verifica la huella del sistema, la identidad explícita de los clústeres, el esquema público, las huellas de los catálogos y sus secuencias, y los 8,544 registros históricos. Exige el mismo resultado después de exportar y verifica el CSV real, incluidos identificadores, folios y valores NULL. El histórico conserva la posición del siguiente valor en el formato de OBS-016 y deja constancia de last_value e is_called del origen. El volcado solo incluye datos de los catálogos autorizados. Personas, usuarios, solicitudes y documentos de solicitantes quedan fuera. Ante discrepancias se detiene sin publicar archivos finales y sin cambios en PostgreSQL.

Valide desde el directorio autorizado con sha256sum --strict -c SHA256SUMS.txt. Guarde ANFECA_DATOS_FINAL.tar.gz con acceso restringido y transfiera los datos únicamente por el canal cifrado institucional.
