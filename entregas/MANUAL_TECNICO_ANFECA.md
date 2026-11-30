# Manual técnico · ANFECA, módulo solicitante (versión final)

## Arquitectura

- **Plataforma:** AlmaLinux, Apache con un PHP-FPM exclusivo y Laravel 13. Blade y Vue 3 se compilan con Vite, que entrega JavaScript y CSS estáticos; PDF.js se incluye localmente. La base es PostgreSQL 18.6.
- **PHP:** `vendor/` exige 8.4.1 o superior. Se probó en el laboratorio con 8.4.11 y 8.5.4; las versiones objetivo son 8.4.27 y 8.5.12.
- **Base de datos:** modelo físico institucional de 38 tablas (`referencia/anfeca_modelo_38_tablas_vigente.sql`, firma `38|190|38|38|38|98`). La aplicación no crea estructuras: `migrate`, `db:wipe` y `schema:dump` están bloqueados en `AppServiceProvider`. No usa brokers de Laravel ni ANUIES externo.
- **Títulos:** se registran solo en `estudio_profesional`. El alta manual está controlada y reutiliza los títulos equivalentes.
- **Sesión:** archivos en `storage/framework/sessions`, con inactividad de 120 minutos. El acuse cierra la sesión después de la descarga.
- **Correo:** `config/mail.php` define el mailer `anfeca-smtp` (EsmtpTransport, CRAM-MD5, puerto 587, STARTTLS automático si el servidor lo ofrece). El valor predeterminado es `MAIL_MAILER=log` hasta confirmar TLS. Ver `SEGURIDAD_PENDIENTE_HTTPS_SMTP.md`.

## Funcionalidades de cierre

| Hallazgo | Componentes |
|---|---|
| H-020 / H-020.1 | `SeleccionCertificacionController` y `certificacion.blade.php`: la solicitud enviada se muestra con su diseño original, preseleccionada y bloqueada (`fieldset disabled`). El servidor responde 409 a cualquier intento de modificarla |
| H-021 | `public/css/anfeca-estructura.css`: el pie queda al fondo con contenido corto y después del contenido con contenido largo (flex). Sin pie fijo, zoom ni transform |
| H-023 | `Catalogo::organismos()` lee `organismo_accede_certificacion` (`orac_estado` BOOLEAN). Se guarda en `persona.pers_id_organismo_accede_certificacion`. No se relaciona con la convocatoria |
| H-024 | `SeleccionCertificacion.vue`: los tres tipos de personal siempre visibles y los incompatibles inhabilitados. El servidor valida contra las reglas de convocatoria |
| H-025 | `data-etiquetas-areas` muestra en Formación las descripciones de `area_certificacion` |
| H-026 | `TextoCompromiso`: texto definitivo con fecha límite fija **26/02/2027** (AUD-003: constante `FECHA_LIMITE`, sin `.env` ni columna) y `ANFECA_COMPROMISO_VIGENTE_DESDE` para conservar el texto anterior en aceptaciones previas |
| H-027 | `App\Services\Anfeca\PdfValido`: extensión, MIME por contenido, `%PDF-`, `%%EOF`, archivo no vacío y máximo 5 MB. `resources/js/utilidades/archivoPdf.js` valida antes en el navegador. Los JPG/PNG históricos siguen consultables |

## Limitación conocida: organismo por persona

El organismo se guarda en `persona`, no en `solicitud`, porque así lo define el modelo autorizado. Si la persona cambia de organismo en un trámite posterior, el nuevo valor se refleja también al consultar los trámites anteriores. La aplicación impide cambiarlo mientras haya una solicitud enviada y ningún borrador, pero un borrador posterior sí puede cambiarlo. Resolverlo requiere una decisión sobre el modelo (por ejemplo, una columna en `solicitud`); no se modificó sin autorización.

## Operación

- **Verificar el esquema:** `php artisan anfeca:verificar-esquema --referencia=fisica`. La ruta de referencia se puede cambiar con `ANFECA_ESQUEMA_REFERENCIA`.
- **Verificar catálogo y privilegios:** `verificar_catalogo_y_rol.php`, de solo lectura.
- **Verificar recursos:** `verificar_recursos.py` comprueba HTTP 200, Content-Type y SHA-256 de cada recurso Vite, PDF.js incluido.
- **Cachés:** `view:clear` después de actualizar. `config:cache` solo si ya estaba en uso. Recargar el PHP-FPM exclusivo.
- **Permisos:** código 0644 y directorios 0755. `storage/` y `bootstrap/cache` escribibles solo por la cuenta web, sin 777. Después, `restorecon -R`.
- **Documentos:** se guardan en `storage/app/private/anfeca/expedientes/<solicitud>/`, privados y servidos solo a su titular.
