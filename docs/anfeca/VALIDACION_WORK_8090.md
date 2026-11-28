# Validación de ANFECA 8090

La rama de validación parte del commit `7ccb0108def714e34440568784ea8b12859671e3`. El esquema de referencia es `database/modelo_actual_8088/esquema.sql`. La rama conserva los archivos Vue y Blade de Coordinación de `ddd4c8d`, cotejados por Git, y los servicios directos de la fase 10. La ficha institucional conserva solo valores presentes y puede reducir su ancho al de la pantalla.

## Ensayo en el servidor

Desde una copia separada de `integracion/work-anfeca-8090`, fijada al commit aprobado, ejecutar primero el diagnóstico:

```bash
cd "$HOME/anfeca_trabajo/work-8090"
sudo env REPO="$PWD" bash scripts/anfeca_8090/servidor/10_1_diagnostico.sh
```

Revisar el inventario, la disponibilidad de 8090 y los permisos. Si se autoriza copiar los expedientes al ambiente de pruebas, ejecutar el respaldo y la restauración. El script lee 8088 y crea un nuevo destino en PostgreSQL 5488. Conserva los respaldos en el servidor. El rol Laravel `anfeca_8090` tiene acceso de lectura a catálogos y permisos de escritura limitados a las tablas operativas. El propietario de la base es un rol sin login.

```bash
sudo env CONFIRMAR=si bash scripts/anfeca_8090/servidor/10_2_respaldo_copia.sh
```

Usar como `MANIFIESTO` la ruta de `origen_archivos_privados.sha256` del respaldo generado. Indicar la subred institucional autorizada. Ejecutar primero sin `--ejecutar` para revisar lo que se aplicaría.

```bash
sudo env REPO="$PWD" COMMIT_8090="$(git rev-parse HEAD)" \
  MANIFIESTO=/var/backups/anfeca8090/10_2_FECHA/origen_archivos_privados.sha256 \
  RED_PERMITIDA=SUBRED_INSTITUCIONAL \
  bash scripts/anfeca_8090/servidor/10_3_crear_ambiente.sh
```

El modo de ejecución requiere añadir `--ejecutar`. Antes de iniciar el servicio de 8090, el script verifica el SHA del release, el SHA del SQL y el esquema real. Aceptar el ambiente cuando el login dé HTTP 200 y las pruebas de navegador y permisos estén aprobadas.

## Reversión

Deshabilitar el VirtualHost de 8090, ejecutar `apachectl configtest`, recargar Apache y detener y deshabilitar `php-fpm-anfeca8090`. Retirar únicamente la regla de firewall agregada para 8090. Conservar la base, los expedientes y el respaldo; ninguno de los demás ambientes cambia de conexión.

## Límites de la validación

El SQL oficial conserva 37 tablas, 185 atributos, 37 PK, 37 FK, 97 índices y 37 secuencias. El ensayo local no acredita los permisos, archivos ni catálogos reales del servidor. Queda pendiente cotejar cambios locales de 8086 y completar la revisión visual de todos los módulos con el entorno institucional. El modelo actual no guarda código postal, municipio ni colonia del domicilio. La aplicación consulta estudios activos directamente en PostgreSQL y guarda el identificador en `persona_estudio_profesional`. La búsqueda y el guardado son independientes de los archivos, versiones y banderas anteriores. Si un título falta, el formulario indica consultar a Coordinación. El rol web solo lee `estudio_profesional`. Las licenciaturas ya registradas se conservan durante el refrendo.

El paso 13 del diagnóstico devuelve los conteos por nivel, estado y área, e indica si falta un nivel con programas activos. Antes de abrir el ambiente de prueba, revisar `8088_estudios_areas.txt` con los datos existentes. No se requiere cargar un catálogo externo.
