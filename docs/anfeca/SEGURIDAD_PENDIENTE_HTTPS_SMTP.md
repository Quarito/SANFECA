# Requisitos de seguridad pendientes (bloquean la apertura pública)

| Requisito | Estado | Evidencia requerida |
|---|---|---|
| **HTTPS** en el dominio de producción | PENDIENTE. Los ambientes de prueba usan HTTP (8090, 8095) | Certificado válido, redirección de HTTP a HTTPS, HSTS, `APP_URL=https://…` y `SESSION_SECURE_COOKIE=true` |
| **SMTP cifrado (TLS)** | PENDIENTE de evidencia. El transporte `anfeca-smtp` autentica con CRAM-MD5 en el puerto 587. Symfony intenta STARTTLS automáticamente si el servidor lo anuncia, pero no se ha demostrado que la conexión con `postal.fca.unam.mx` quede cifrada | Bitácora o captura de la sesión SMTP con `STARTTLS` aceptado, o una configuración que exija TLS |
| **Recuperación de contraseña pública** | Probada en código (10/10: uso único, 60 minutos, enumeración, límites, token fuera de registros), con `MAIL_MAILER=log` | Habilitar `MAIL_MAILER=anfeca-smtp` en producción solo cuando HTTPS y TLS estén acreditados |

CRAM-MD5 protege la contraseña SMTP durante la autenticación, pero **no cifra** el contenido del mensaje: el enlace de recuperación viajaría en claro. Hasta acreditar TLS, no deben enviarse enlaces reales por una conexión sin cifrar. Este paquete no cambia `MAIL_MAILER` en ningún ambiente.
