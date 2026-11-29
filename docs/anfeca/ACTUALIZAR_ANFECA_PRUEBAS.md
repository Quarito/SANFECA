# Sustitución controlada de archivos en ANFECA_PRUEBAS

Procedimiento exclusivo de la instalación existente `/var/www/ANFECA_PRUEBAS` en el servidor institucional compartido. Use únicamente el directorio de transferencia y el de respaldos que el administrador ya tenga autorizados y privados, modo 0700. Ambos deben existir y estar fuera de la aplicación. No se requiere modificar servicios ni instalar componentes.

## Preparación íntegramente fuera del servidor

1. Verificar el SHA-256 del TAR del sistema, extraerlo en la estación autorizada y verificar su `SHA256SUMS` interno.
2. Identificar qué base está instalada. Utilizar `institucional` para 3480c68, `claude` para 87e20c8 u `obs032` para 0ceee6a. Obtener por lectura el Vite `public/build/manifest.json` de esa base y cotejarlo contra el compilado aprobado o su huella documentada. Su sola presencia en el servidor no lo acredita como predecesor.
3. En la estación ejecutar el preparador. La salida contiene archivos planos, numerados por su SHA-256. Guardar las huellas del manifiesto y del actualizador que imprime el programa y transferir los archivos como binarios a la ubicación existente de transferencia, sin subir el TAR ni extraerlo en el servidor.

```bash
python3 -B ANFECA_SISTEMA_FINAL/scripts/preparar_anfeca_pruebas.py \
  ANFECA_SISTEMA_FINAL claude /ruta/verificada/manifest.json ./salida-local
```

El sistema trae el código completo, los compilados y las dependencias de producción sin conexión. En el servidor compartido se sustituyen solo los archivos que utiliza Laravel en ejecución. Los fuentes Vue y JavaScript completos quedan en el TAR y en GitHub. El portal usa los compilados Vite preparados y verificados fuera del servidor. Esta variante comprueba `composer.lock` y que los paquetes instalados de producción tengan la versión y referencia esperadas. Si difieren, se detiene para revisión. La operación no sustituye el árbol `vendor/` de una instalación activa ni ejecuta Composer o npm.

## Simulación de solo lectura y actualización

Verificar el SHA-256 del actualizador recibido contra la huella anotada. Ejecutar con la misma cuenta autorizada que actualizaría los archivos. Usar rutas canónicas a los directorios existentes y la huella que produjo la estación. La simulación coteja todas las preimágenes, los archivos recibidos, los directorios de destino existentes, los permisos básicos y el estado de la caché de configuración. Cualquier discrepancia detiene el procedimiento.

```bash
python3 -B /transferencia/autorizada/actualizar_anfeca_pruebas.py simular \
  --origen /transferencia/autorizada --respaldos /respaldo/autorizado --sha256 HUELLA_MANIFIESTO
```

Antes de autorizar la aplicación, confirmar con el administrador que PHP-FPM reconoce cambios de archivos mediante OPcache y que los trabajadores actuales soportan la versión de la aplicación. Si hay caché de configuración incompatible, falta un directorio de destino, faltan dependencias o la configuración requiere recarga de un servicio compartido, detener y resolver en el proceso institucional. No crear rutas ni vaciar cachés de forma improvisada. Programar un intervalo autorizado para evitar peticiones mezcladas durante las sustituciones.

Solo después de aprobar la simulación, repetir la misma orden con `aplicar`. El programa sella y verifica un archivo de respaldo en la ubicación existente antes de modificar la aplicación. No crea directorios. Únicamente usa un archivo provisional junto a cada archivo autorizado para hacer la sustitución atómica. El manifiesto Vite se sustituye al final. Conservar el nombre y la huella del respaldo que muestra el programa. Verificar desde la estación el acceso, los recursos compilados y las etapas autorizadas con una cuenta ficticia, sin escribir en históricos ni catálogos institucionales durante esta comprobación.

## Reversión

```bash
python3 -B /transferencia/autorizada/actualizar_anfeca_pruebas.py revertir \
  --respaldos /respaldo/autorizado --archivo NOMBRE_RESPALDO.tar.gz --sha256 HUELLA_RESPALDO
```

La reversión comprueba el respaldo y las huellas vigentes de los archivos afectados antes de restaurarlos. Procesa sus archivos en memoria, sin una extracción intermedia en el servidor. Repetir las comprobaciones HTTP desde la estación. Los datos y expedientes siguen en sus ubicaciones. No ejecutar los procedimientos de 8090 o de instalación nueva en esta infraestructura compartida.

## Verificación de catálogo y rol antes y después del cambio

Para partir de `923ad5d` use la variante `estabilizado`. Verifique también la huella del archivo `verificar_catalogo_y_rol.php` que imprime el preparador. Antes de simular o aplicar y nuevamente después de aplicar, ejecute el verificador con la cuenta web y el PHP efectivos de ANFECA_PRUEBAS. Si devuelve un error, detenga el procedimiento.

```bash
sudo -u apache /usr/bin/php /transferencia/autorizada/verificar_catalogo_y_rol.php /var/www/ANFECA_PRUEBAS
```

La comprobación es de solo lectura. Para una discrepancia de catálogo, siga el procedimiento H-015 del paquete.
