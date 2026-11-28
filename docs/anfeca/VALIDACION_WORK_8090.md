# Validación de ANFECA 8090

8090 utiliza `database/modelo_actual_8088/esquema.sql`. El contrato físico contiene 37 tablas, 185 atributos, 37 PK, 37 FK, 97 índices y 37 secuencias. La formación consulta estudios activos en PostgreSQL y guarda el identificador en `persona_estudio_profesional`. El rol web solo lee `estudio_profesional`. Las licenciaturas registradas se conservan durante el refrendo.

## Ensayo en el servidor

Desde una copia independiente de `integracion/work-anfeca-8090`, fijada al commit aprobado:

```bash
cd "$HOME/anfeca_trabajo/work-8090" && sudo bash scripts/anfeca_8090/servidor/10_1_diagnostico.sh
```

Este paso consulta la versión, los cambios locales de presentación de 8086, los puertos, la base y los estudios ya cargados. No genera archivos ni actualiza Git.

Si el diagnóstico confirma que la base y los roles de 8090 están disponibles, preparar una copia de estructura y catálogos:

```bash
sudo env CONFIRMAR=si bash scripts/anfeca_8090/servidor/10_2_respaldo_copia.sh
```

El volcado y las huellas de filas se obtienen desde la misma instantánea PostgreSQL. El script compara el DDL, la información y las secuencias del volcado con la restauración. Comprueba privilegios efectivos antes de habilitar el rol. Por defecto el respaldo excluye las filas de expedientes y la carpeta privada de 8088. La instalación de este candidato exige ese respaldo selectivo. Una diferencia detiene el proceso y el rol queda sin login. Los respaldos se conservan en el servidor.

Usar como `RESPALDO_8090` el directorio que reportó 10.2. Revisar el plan sin `--ejecutar`:

```bash
sudo env REPO="$PWD" COMMIT_8090="$(git rev-parse HEAD)" \
  RESPALDO_8090=/var/backups/anfeca8090/10_2_FECHA \
  bash scripts/anfeca_8090/servidor/10_3_crear_ambiente.sh
```

Añadir `--ejecutar` para instalar. El valor predeterminado escucha solo en `127.0.0.1:8090` y no crea reglas de firewall. Para acceder desde navegador puede usarse el reenvío SSH autorizado:

```bash
ssh -N -L 8090:127.0.0.1:8090 servidorweb@192.168.7.130
```

Abrir `http://127.0.0.1:8090/login`. Para una red institucional explícitamente autorizada, indicar `RED_PERMITIDA` con el CIDR IPv4 y `IP_SERVIDOR` con la interfaz autorizada. Apache y firewalld limitan el acceso a esa subred. SELinux permanece activo. La instalación verifica el commit, el SHA del SQL, los permisos y el esquema antes de iniciar el servicio.

## Reversión de 8090

En el servidor, deshabilitar solo el VirtualHost nuevo y detener su PHP-FPM. Conservar la base y el respaldo para diagnóstico.

```bash
sudo mv /etc/httpd/conf.d/anfeca-8090.conf /etc/httpd/conf.d/anfeca-8090.conf.inactivo
sudo apachectl configtest && sudo systemctl reload httpd
sudo systemctl disable --now php-fpm-anfeca8090
```

Si se autorizó una subred, retirar la misma regla rica de 8090 con `firewall-cmd --remove-rich-rule`, tanto en ejecución como de la configuración permanente. Con loopback no hay regla que retirar.

## Bloqueos funcionales

El modelo no persiste código postal, municipio ni colonia en el domicilio. Un despliegue operativo no autoriza domicilios incompletos ni permite enviar nuevos trámites en ese estado. Los expedientes previamente enviados conservan su consulta. Se puede probar el flujo completo con datos ficticios en un laboratorio independiente con `APP_ENV=testing`. La ausencia de un título en el catálogo sigue remitiéndose a Coordinación. No cambia la estructura ni se incorporan fuentes externas.

## Evidencia del laboratorio nativo

- PHP 8.5.12, PostgreSQL 18.6 y Vite. La inspección física coincidió con el SQL vigente.
- El flujo de estudios compara las huellas de `estudio_profesional` antes y después. Cubre licenciatura, especialidad, maestría, doctorado, áreas, selecciones manipuladas, documentos, solo licenciatura y el requisito de posgrado.
- Regresión del candidato: 34/34 verificaciones HTTP y 15/15 de estudios. Chromium comprobó 13 pantallas en tres resoluciones (1366, 768 y 390 px) y abrió documentos PDF, JPG y PNG. Los tres visores rechazaron versiones obsoletas con HTTP 409. Los archivos de Coordinación cotejados coinciden con `desarrollo/modulo-coordinacion` (`ddd4c8d`). Queda pendiente el cotejo con los cambios locales de 8086.
- Sesiones: 22/22 comprobaciones HTTP y 13/13 en Chromium. Se constató el plazo efectivo de 120 minutos y se repitió el ciclo completo con un minuto en copias aisladas. La expiración intencional por inactividad y la eliminación controlada de una sesión de prueba reprodujeron el mensaje. Un token inválido con sesión vigente produjo 419 con marca `token`. Una prueba con dos aplicaciones en el mismo host comprobó cookies separadas, rechazo de CSRF cruzado y cierre independiente.
- La restauración selectiva preservó catálogos y excluyó una persona ficticia del volcado. Una escritura concurrente ficticia después de `pg_dump` no alteró las huellas de la instantánea. Un permiso de escritura deliberado en la base origen impidió habilitar el rol.
- La simulación de 10.3 en laboratorio verificó que el plan de loopback no incluye reglas de firewall, y que se rechazan una red `/0`, un manifiesto alterado y un respaldo de expedientes. Las comprobaciones del servicio Apache y PHP-FPM nativos corresponden al servidor.
- Con `APP_ENV=production` en laboratorio, la autorización del domicilio y el envío de un borrador previamente autorizado quedaron bloqueados.

## Verificación y perfiles de 8090

En la terminal remota, desde la misma copia del candidato:

```bash
sudo bash scripts/anfeca_8090/servidor/10_5_verificar_ambiente.sh
```

Después, si se requiere preparar las cuentas y antecedentes ficticios, usar el mismo respaldo en modo catálogos:

```bash
sudo env CONFIRMAR_PERFILES_8090=si RESPALDO_8090=/var/backups/anfeca8090/10_2_FECHA \
  bash scripts/anfeca_8090/servidor/10_4_perfiles_ficticios.sh
```

El comando se detiene si el destino contiene personas, usuarios, solicitudes o históricos. Los datos ficticios incluyen tres coordinadores (nacional, zona 6 y zona 7) y cuatro folios para tres perfiles de refrendo. Primera vez y posgrado comienzan con un registro nuevo. Las contraseñas quedan en `coordinacion-ficticia.tsv`, protegido y fuera de Git. La [matriz de navegador](MATRIZ_MANUAL_8090.md) señala qué casos pueden probarse en 8090 y cuáles dependen del domicilio o del laboratorio de flujo completo.

No cambiar la sesión de 120 minutos del sitio para ensayar la expiración. Los escenarios de un minuto se ejecutan en copias aisladas. El aviso dura 15 segundos, empieza 20 segundos antes del límite e incluye un margen de cinco segundos. El cierre del servidor ocurre al cumplir los 120 minutos de inactividad.
