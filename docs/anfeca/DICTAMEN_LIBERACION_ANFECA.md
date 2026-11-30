# Dictamen de liberación · ANFECA, módulo solicitante (instalación desde cero)

| Dimensión | Dictamen |
|---|---|
| **Código** | **Funcionalmente aprobado en laboratorio.** H-013 a H-027, H-020.1, SMTP integrado y AUD-003 (texto fijo). Suites completas aprobadas sobre la instalación limpia desde el TAR, con Apache y PHP-FPM reales, en PHP 8.5 y 8.4, con el rol de mínimo privilegio (`RESULTADOS_PRUEBAS_FINAL.md`) |
| **Paquete** | **Validado técnicamente en laboratorio.** Instalación desde cero con `instalar_anfeca.sh`: base `certificacion_anfeca`, verificación de estructura, catálogos y privilegios efectivos, límites efectivos de PHP-FPM, rutas sensibles denegadas, respaldo inicial, publicación y retiro. Se revisó recursivamente que no contenga secretos ni datos |
| **Infraestructura institucional** | **No validada.** AlmaLinux 9 y SELinux no se probaron: sus repositorios no fueron accesibles desde el laboratorio, que usó Ubuntu con Apache y PHP-FPM |
| **Apertura pública** | **No autorizada** hasta acreditar HTTPS/TLS y SMTP cifrado (`SEGURIDAD_PENDIENTE_HTTPS_SMTP.md`) |

El éxito en laboratorio **no** equivale a la liberación institucional.

## Limitaciones y condiciones

1. **Pruebas en contenedores.** Falta la instalación nativa en AlmaLinux 9 con SELinux en modo enforcing. El instalador aplica `semanage fcontext` y `restorecon`, y se detiene si falta `httpd_can_network_connect_db`; ninguno de estos pasos se ejecutó en un sistema con SELinux.
2. **HTTPS y SMTP sin acreditar.** Las pruebas se hicieron sin evidencia de HTTPS ni de SMTP cifrado. La recuperación de contraseña debe operar con `MAIL_MAILER=log` hasta acreditarlos. El envío real **no** se declara acreditado.
3. **AUD-010: limitación pendiente.**
   - Lo que ya funciona: el refrendo solicitado se identifica (último refrendo + 1) y se vincula a la solicitud por el folio histórico.
   - Por qué no se persiste: `refrendo_certificado.rece_id_certificado` es NOT NULL y exige un renglón en `certificado` (los históricos no están cargados ahí; `cert_id_evaluacion` admite NULL por H-INST-002); además, no hay relación con `solicitud`.
   - Lo que la aplicación no hace: no crea certificados, evaluaciones ni dictámenes ficticios, ni modifica `historico_certificado`.
   - Para resolverlo se requiere autorizar `rece_id_solicitud` y el criterio de carga de certificados históricos (`AUD_003_010_ANALISIS.md`).
4. **Documentos de formación (H-INST-001, confirmado).** Los cuatro documentos académicos se guardan en `persona_estudio_profesional.pees_url_titulo` y `pees_url_cedula`; no están en `documento` ni en `solicitud_documento`. El catálogo `documento` solo contiene los documentos del trámite, y el verificador ya no exige los académicos.
5. **Organismo.** Se guarda por persona; los trámites posteriores pueden cambiarlo (manual técnico). No se modificó el modelo.
6. **Excepción temporal de 8095.** La excepción de convocatoria de 8095 no viaja en el paquete; su retiro es manual (`LEEME.md`, apartado 2).
7. **Observaciones sin registro.** OBS-034 a OBS-040, H-001 a H-012 y H-022 no tienen registro en el repositorio; deben cotejarse con la bitácora institucional.
8. **Texto del compromiso.** No se versiona en la base. Para conservar el texto anterior en aceptaciones previas, configure `ANFECA_COMPROMISO_VIGENTE_DESDE`.
9. **AUD-003: resuelto** por decisión institucional. Texto fijo con la fecha **26/02/2027** en negritas, sin columna nueva ni variable de entorno.
10. **Base de datos.** El paquete no restaura ni modifica la base. Los privilegios mínimos los otorga el administrador con `sql/permisos_minimos_rol_operativo.sql`.

**Recomendación:**
1. Instalar en un servidor AlmaLinux 9 institucional de pruebas con `MANUAL_INSTALACION_DESDE_CERO.md` y SELinux en modo enforcing.
2. Ejecutar las pruebas funcionales con una cuenta ficticia.
3. Acreditar HTTPS/TLS y SMTP.
4. Publicar con `--publicar` solo después.
