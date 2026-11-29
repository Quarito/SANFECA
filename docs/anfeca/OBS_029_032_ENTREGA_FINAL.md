# Sistema ANFECA consolidado

La rama OBS-029–032 parte del commit de Claude `87e20c8`. Se conservan sus implementaciones OBS-025–028, la matriz visual y sus cuatro resoluciones. Para OBS-029 se reutiliza el selector de 8086 junto con la escritura controlada de Work. OBS-030 mantiene el evento FA reservado para la confirmación del trámite. OBS-031 documenta los formatos y el tamaño ya validados. OBS-032 agrega un enlace Cancelar al registro inicial que vuelve a acceso sin enviar el formulario.

## Una actualización desde la base instalada

Extraer ANFECA_SISTEMA_FINAL.tar.gz en un directorio privado y verificar su huella. Desde su raíz ejecutar `sudo bash scripts/01_actualizar_8090.sh`. El comando compara las huellas del código contra 3480c68, 87e20c8 y 0ceee6a y se detiene ante discrepancias. Tras aprobación, la misma orden con `--ejecutar` aplica la variante compatible en un paso. El comando guarda el respaldo y muestra la ruta de reversión. La recarga, comprobación de HTTP y reversión se limitan a la instancia de la actualización. Los datos, documentos, sesiones, folios e histórico permanecen en sus ubicaciones.

La captura explícita de un título exige que el rol ya tenga INSERT en `espr_id_nivel_profesional`, `espr_nombre`, `espr_estado` y `espr_id_area_certificacion`, además de USAGE sobre la secuencia existente. Verificar estos privilegios antes de probar ese recorrido. El parche no concede permisos. Con un catálogo de solo lectura se mantiene la selección de títulos existentes y el alta devuelve un mensaje específico.

## Instalación nueva y paquete privado de datos

El sistema consolidado incluye OBS-001 a OBS-033. PostgreSQL aporta las descripciones de los tres tipos de personal aprobados. La regla de convocatoria para PAES admite únicamente el identificador 3 y únicamente primera vez.

El responsable autorizado coloca el TAR del sistema y SHA256_SISTEMA.txt en una ubicación privada. Debe identificar y cotejar las conexiones reales de 8080 y 8090 según la guía EXPORTAR_DATOS_OBS_033.md. Tras el cotejo, 07_generar_datos_final.sh produce ANFECA_DATOS_FINAL.tar.gz y SHA256SUMS.txt. El TAR contiene datos sensibles y se transfiere cifrado por el canal institucional.

Para instalación nueva, verificar ambas huellas y extraer DATOS en un directorio privado. Configurar la instancia nueva con el ejemplo y simular `03_instalar_nuevo.sh` indicando CONF y el subdirectorio `referencia` como REFERENCIA. Tras aprobación, ejecutar el instalador y verificar la instancia. Para cargar y comprobar el histórico usar `06_historico.sh` según OBS-016. Si se actualiza una instalación existente, aplicar exclusivamente el procedimiento incremental anterior. La exportación de referencia es para instalación nueva. Un traslado de expedientes ya existentes requiere un respaldo completo y verificado de su propia base y almacenamiento por el canal institucional.

## Correo y producción

Mantener SMTP institucional pendiente. Los avisos CVE-2026-133751 y CVE-2026-133755 afectan al Mailer fijado cuando se usa STARTTLS. La auditoría adjunta registra la versión, referencias y condición para autorizar SMTP. Esta entrega conserva los archivos de bloqueo y las dependencias de Claude.

## Servidor institucional compartido

Para `/var/www/ANFECA_PRUEBAS` el procedimiento exclusivo está en `docs/ACTUALIZAR_ANFECA_PRUEBAS.md`. Allí se prepara la carga fuera del servidor, se usan ubicaciones autorizadas ya existentes y se verifica el respaldo antes de sustituir archivos. Los instaladores de otros ambientes quedan reservados a sus respectivos destinos.
