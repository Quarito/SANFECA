# Matriz de pantallas para los manuales

Candidato `d45c046` (`integracion/anfeca-8090-cierre`). El detalle de los 14 puntos de cada pantalla está en cada
manual. Las capturas son de laboratorio, con datos ficticios, a 1366 × 768.

| # | Pantalla (título en el sistema) | Perfil | Ruta | Pantalla siguiente | Capturas | Manual |
|---|---|---|---|---|---|---|
| 1 | Inicio de sesión | Público | `/login` | Autorización de Datos o etapa en curso | S01, S02 | Solicitante §1 |
| 2 | Datos Personales (registro y domicilio SEPOMEX) | Público | `/registro/datos-personales` | Autorización de Datos | S03–S08 | Solicitante §2 |
| 3 | Autorización de Datos | Solicitante | `/mis-datos` | Certificación | S10–S14 | Solicitante §3 |
| 4 | Panel del solicitante | Solicitante | `/panel` | Etapa elegida | S16 | Solicitante §4 |
| 5 | Certificación (primera vez) | Solicitante | `/registro/certificacion` | Formación Académica | S15, S18 | Solicitante §5 |
| 6 | Certificación · consulta de certificado anterior (refrendo, certificados históricos) | Solicitante | `/registro/certificacion` | Datos de Refrendo | R01, R02, R08 | Solicitante §6 |
| 7 | Datos de Refrendo (artículos 13 y 14) | Solicitante (refrendo) | `/registro/refrendo` | Formación Académica | R03, R04 | Solicitante §7 |
| 8 | Formación Académica (estudios profesionales e institución de procedencia) | Solicitante | `/registro/formacion-academica` | Documentos Probatorios | S19–S23, S32 | Solicitante §8 |
| 9 | Documentos Probatorios (incluido el comprobante de pago) | Solicitante | `/registro/documentos-probatorios` | Aceptación y compromiso | S24–S26, R05 | Solicitante §9 |
| 10 | Aceptación y compromiso | Solicitante | `/registro/compromiso` | Finalización del Registro | S27, S28 | Solicitante §10 |
| 11 | Finalización del Registro | Solicitante | `/registro/completado` | Acuse | S29, S30, R06 | Solicitante §11 |
| 12 | Acuse de recepción de solicitud (PDF) | Solicitante | `/registro/acuse/{folio}` | — | S31, R07 | Solicitante §12 |
| 13 | Mis datos (autorizados) | Solicitante | `/mis-datos` | — | S17 | Solicitante §13 |
| 14 | Recuperación de Contraseña / Generación de Nueva Contraseña | Público | `/recuperar`, `/recuperacion-enviada`, `/restablecer` | Inicio de sesión | S33–S37 | Solicitante §14 |
| 15 | Aviso de inactividad / Su sesión finalizó | Cualquier perfil | (todas) / `/sesion-finalizada` | Misma pantalla o inicio de sesión | S38, S39 | Solicitante §15 |
| 16 | Inicio (indicadores de coordinación) | Coordinación nacional | `/coordinacion` | Solicitudes / Seguimiento | N01 | Nacional §1 |
| 17 | Solicitudes (bandeja) | Coordinación nacional | `/coordinacion/solicitudes` | Detalle | N02, N03 | Nacional §2 |
| 18 | Solicitud {folio} (detalle del expediente) | Coordinación nacional | `/coordinacion/solicitudes/{folio}` | Visor | N04 | Nacional §3 |
| 19 | Visor de documento | Coordinación | ventana sobre el detalle | Detalle | N05 | Nacional §4 |
| 20 | Seguimiento de registros | Coordinación nacional | `/coordinacion/seguimiento` | Detalle del seguimiento | N06, N08 | Nacional §5 |
| 21 | Seguimiento de una persona | Coordinación nacional | `/coordinacion/seguimiento/{usuario}` | Seguimiento | N07 | Nacional §6 |
| 22 | Inicio (zona) | Coordinación regional | `/coordinacion` | Solicitudes / Seguimiento | Z01 | Regional §1 |
| 23 | Solicitudes de la zona | Coordinación regional | `/coordinacion/solicitudes` | Detalle | Z02 | Regional §2 |
| 24 | Detalle de solicitud de la zona / otra zona (404) | Coordinación regional | `/coordinacion/solicitudes/{folio}` | Solicitudes | Z03, Z04 | Regional §3 |
| 25 | Seguimiento de la zona | Coordinación regional | `/coordinacion/seguimiento` | Detalle | Z05 | Regional §4 |

## Fuera de alcance en esta etapa (no se documentan como funciones)

- Revisión documental.
- Evaluación («Pendiente de implementación»).
- Dictamen.
- Actas.
- Certificados.
- Reportes.
- Historial.
- Configuración.
- Nuevo registro desde coordinación.

## Limitación del modelo que el manual declara

El código postal, la colonia y la alcaldía o municipio se validan al capturar, pero no se conservan. Mis datos muestra
la calle, los números y la entidad federativa; el acuse no presenta el domicilio.
