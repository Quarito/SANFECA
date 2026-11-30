# Dictamen de liberación · ANFECA, módulo solicitante

| Dimensión | Dictamen |
|---|---|
| **Código** | **Funcionalmente aprobado en laboratorio.** H-013 a H-027, H-020.1 y SMTP integrados; 146/146 pruebas en la instalación nueva desde el paquete, más las validaciones de actualización y reversión de 8095 y 8090 |
| **Paquete** | **Validado técnicamente en laboratorio:** integridad, `vendor/` de producción, Vite portable, esquema de 38 tablas, actualizaciones y reversiones. **Pendiente** de validación nativa en 8095 (AlmaLinux, Apache, PHP-FPM 8.5.12, SELinux) con los comandos de `LEEME.md` |
| **Infraestructura de producción** | **No lista para apertura pública** mientras HTTPS y SMTP con TLS no estén acreditados (`SEGURIDAD_PENDIENTE_HTTPS_SMTP.md`) |

## Limitaciones y condiciones

1. Pruebas en contenedores; falta la validación institucional nativa.
2. HTTPS y SMTP cifrado sin evidencia; la recuperación de contraseña debe operar con `MAIL_MAILER=log` hasta acreditarlos.
3. El organismo se guarda por persona; los trámites posteriores pueden cambiarlo (ver el manual técnico). No se modificó el modelo.
4. La excepción temporal de convocatoria de 8095 no viaja en el paquete; su retiro es manual (`LEEME.md`, apartado 2).
5. OBS-034 a OBS-040, H-001 a H-012 y H-022 no tienen registro en el repositorio; deben cotejarse con la bitácora institucional.
6. El texto del compromiso aceptado no se versiona en la base; para conservar el texto anterior en aceptaciones previas, configure `ANFECA_COMPROMISO_VIGENTE_DESDE`.
7. El paquete de datos institucionales se gestiona por separado y no forma parte de esta entrega.
8. **AUD-003:** la fecha límite de documentación es configurable por ambiente (26/02/2027); para tomarla de cada convocatoria se requiere autorizar un campo nuevo (`AUD_003_010_ANALISIS.md`).
9. **AUD-010:** el refrendo solicitado se identifica (último refrendo + 1) y se vincula a la solicitud por el folio histórico; no se persiste en `refrendo_certificado` hasta que se autoricen `rece_id_solicitud` y la carga de certificados históricos en `certificado`. La aplicación no crea certificados, evaluaciones ni dictámenes ficticios.

**Recomendación:** aplicar en 8095 y ejecutar la verificación nativa. Liberar a producción solo con HTTPS y TLS acreditados.
