# Sistema de Certificación ANFECA · Manual de Usuario · Módulo Solicitante

**Versión:** 3.0 (versión definitiva) · **Fecha:** 29/11/2026 · **Commit documentado:** `75355c8a04d5`

> **Versión definitiva.** Capturas de la versión definitiva en laboratorio, con datos ficticios. Contactos y liga oficial: marcadores editables.

| Versión | Fecha | Descripción | Commit |
|---|---|---|---|
| 1.0 | 28/11/2026 | Manual preliminar del candidato d45c046 | d45c046 |
| 2.0 | 29/11/2026 | OBS-025 a OBS-028; recorridos A, B, C y D | 75355c8a04d5 |

## 1. Introducción

El Sistema de Certificación ANFECA permite a las personas académicas registrar en línea su solicitud de certificación por primera vez o de refrendo, adjuntar su documentación y obtener un acuse de recepción con folio.

Este manual describe, pantalla por pantalla, cómo completar el trámite desde la creación de la cuenta hasta la descarga del acuse. Las imágenes provienen de un ambiente de laboratorio con datos ficticios; los nombres, CURP, folios y documentos que aparecen no corresponden a personas reales.

> Versión definitiva del módulo solicitante: incluye OBS-001 a OBS-040 y H-001 a H-027 (organismo, tipo de personal académico, áreas institucionales, nuevo compromiso y documentos exclusivamente en PDF).

## 2. Objetivo y alcance

Objetivo: orientar a la persona solicitante para registrar y enviar correctamente su solicitud.

- Incluye: cuenta, recuperación de contraseña, datos personales, convocatorias, certificación por primera vez, refrendo ordinario, refrendo por artículos 13 y 14, formación académica, documentos, compromiso, envío, acuse y consulta posterior.
- No incluye: revisión documental, evaluación, dictamen, emisión de certificados ni funciones de Coordinación.
- Registrar una solicitud no equivale a obtener la certificación: la solicitud se revisará conforme a la convocatoria.

## 3. Requisitos previos

- Equipo con conexión a internet y un navegador actualizado (Chrome, Edge o Firefox) con zoom al 100 %.
- CURP y RFC con homoclave; correo electrónico personal vigente y al menos un teléfono de 10 dígitos.
- Código postal del domicilio (5 dígitos, incluidos los ceros iniciales).
- Número de afiliación de su institución de procedencia.
- Títulos, cédulas, constancia de antigüedad, comprobante de pago y demás documentos exclusivamente en PDF, de hasta 5 MB cada uno.
- Para refrendo: número de su certificado anterior.
- Que exista una convocatoria con periodo de registro vigente (capítulo 10).

## 4. Acceso al sistema

Ingrese a la liga oficial del sistema: [LIGA OFICIAL DE PRODUCCIÓN — pendiente de confirmación institucional].

1. Escriba su correo electrónico.
2. Escriba su contraseña.
3. Seleccione «Iniciar sesión».

Si los datos no coinciden aparece «Usuario o contraseña incorrectos.». Tras varios intentos fallidos el sistema pide esperar unos minutos.

![Figura 1. Pantalla de inicio de sesión](capturas/F01_G01_login.png)
*Figura 1. Pantalla de inicio de sesión*

![Figura 2. Mensaje de credenciales incorrectas](capturas/F02_G02_login_error.png)
*Figura 2. Mensaje de credenciales incorrectas*

## 5. Registro de usuario

Seleccione «Registrarse» en la pantalla de inicio. Crear una cuenta no inicia una solicitud: la solicitud se inicia después, en la etapa de certificación, y solo si existe una convocatoria vigente.

1. Capture CURP, RFC, género, nombre(s) y apellidos.
2. Escriba el código postal: el sistema consulta el catálogo de Correos de México (SEPOMEX) y llena entidad federativa y municipio o alcaldía.
3. Elija la colonia de la lista correspondiente a ese código.
4. Capture calle y números, correo electrónico y al menos un teléfono (particular o celular).
5. Defina su contraseña (mínimo 12 caracteres) y confírmela.
6. Seleccione «Guardar y continuar».

| Campo | Regla |
|---|---|
| Nombre(s) y apellidos | Solo letras (con acentos y Ñ), espacios, guion y apóstrofo. Al salir del campo se ajustan a formato de nombre propio (p. ej., «maría fernanda» → «María Fernanda»; «DE LA GARZA» → «De la Garza»). Cada dato permanece en su campo. |
| CURP | 18 caracteres con formato oficial; no debe estar registrada. |
| RFC | 12 o 13 caracteres; no debe estar registrado. |
| Correo electrónico | Formato válido; no debe estar registrado. |
| Teléfonos | 10 dígitos; al menos uno es obligatorio. |
| Código postal, colonia, municipio, entidad | Deben existir y corresponder entre sí en el catálogo SEPOMEX. |
| Contraseña | Mínimo 12 caracteres; la confirmación debe coincidir. |

![Figura 3. Formulario de registro](capturas/F03_A01_registro_vacio.png)
*Figura 3. Formulario de registro*

![Figura 4. Código postal con varias colonias](capturas/F04_G03_sepomex_colonias.png)
*Figura 4. Código postal con varias colonias*

![Figura 5. Registro capturado; nombres normalizados al salir de cada campo](capturas/F05_A01_registro_lleno.png)
*Figura 5. Registro capturado; nombres normalizados al salir de cada campo*

![Figura 6. Validaciones al guardar](capturas/F06_G04_registro_validaciones.png)
*Figura 6. Validaciones al guardar*

## 6. Recuperación de contraseña

1. En el inicio de sesión seleccione «Recuperar contraseña».
2. Escriba su CURP y su correo y seleccione «Siguiente».
3. Abra el enlace que recibirá por correo. Es válido durante 60 minutos y solo puede usarse una vez.
4. Escriba y confirme la nueva contraseña y seleccione «Guardar Contraseña».
5. Inicie sesión con la nueva contraseña.

Por seguridad, la respuesta es la misma exista o no una cuenta con esos datos, y hay un límite de solicitudes. Si el enlace venció o ya se usó, solicite uno nuevo.

> Las capturas provienen del laboratorio, donde el correo se registra en un archivo. El remitente y el envío institucional se configuran en el servidor de producción.

![Figura 7. Solicitud de recuperación](capturas/F07_G05_recuperar.png)
*Figura 7. Solicitud de recuperación*

![Figura 8. Respuesta genérica](capturas/F08_G06_recuperacion_enviada.png)
*Figura 8. Respuesta genérica*

![Figura 9. Captura de la nueva contraseña (enlace válido)](capturas/F09_G07_nueva_contrasena.png)
*Figura 9. Captura de la nueva contraseña (enlace válido)*

![Figura 10. Enlace inválido, usado o vencido](capturas/F10_G08_enlace_invalido.png)
*Figura 10. Enlace inválido, usado o vencido*

## 7. Panel principal

El panel muestra el avance de su registro y las tarjetas de cada etapa con su estado. Use «Continuar» en la etapa pendiente o «Consultar» para revisar lo registrado. El menú lateral «Proceso de certificación» marca en verde las etapas concluidas; una etapa no se habilita mientras la anterior esté pendiente.

![Figura 11. Panel principal con etapas pendientes](capturas/F11_A04_panel.png)
*Figura 11. Panel principal con etapas pendientes*

![Figura 12. Panel con la solicitud enviada](capturas/F12_A09_panel_enviada.png)
*Figura 12. Panel con la solicitud enviada*

## 8. Datos personales

Después del registro, «Mis datos» muestra la información capturada. Antes de autorizar, únicamente puede modificar el domicilio y los teléfonos con «Modificar datos»; al cambiar el domicilio debe capturar de nuevo el código postal y la colonia. Al menos un teléfono es obligatorio.

![Figura 13. Mis datos antes de autorizar](capturas/F13_A02_mis_datos_antes.png)
*Figura 13. Mis datos antes de autorizar*

![Figura 14. Modificación de domicilio y teléfonos](capturas/F14_A02_mis_datos_modificar.png)
*Figura 14. Modificación de domicilio y teléfonos*

## 9. Autorización de datos personales

1. Revise cuidadosamente sus datos.
2. Marque «Confirmo que he revisado mis datos personales y que la información proporcionada es correcta.».
3. Seleccione «Autorizar y continuar».

Una vez autorizados, los datos quedan bloqueados y solo pueden consultarse. Si detecta un error posterior, comuníquese con soporte.

![Figura 15. Confirmación y autorización](capturas/F15_A02_autorizacion.png)
*Figura 15. Confirmación y autorización*

![Figura 16. Datos autorizados en modo consulta](capturas/F16_A05_mis_datos_autorizados.png)
*Figura 16. Datos autorizados en modo consulta*

## 10. Consulta de convocatorias disponibles

Las opciones de certificación disponibles dependen de las convocatorias registradas por la ANFECA. El sistema compara la fecha oficial del servidor (hora del centro de México) con el periodo de registro de cada convocatoria, incluidos el primer y el último día.

| Situación | Qué verá | Qué puede hacer |
|---|---|---|
| Convocatoria vigente | Las certificaciones, el tipo de personal académico y las modalidades habilitadas por la convocatoria. | Iniciar su solicitud. |
| Sin convocatoria | «Actualmente no existe una convocatoria vigente para iniciar su solicitud de certificación. Consulte los periodos de registro establecidos por la ANFECA.» | Conservar su cuenta y regresar cuando se publique la convocatoria. |
| Antes del periodo | «El periodo de registro de esta convocatoria aún no ha iniciado. Consulte las fechas establecidas para realizar su solicitud.» | Esperar la fecha de inicio. |
| Después del cierre | «El periodo de registro de esta convocatoria ha concluido. Por el momento no es posible iniciar una nueva solicitud.» | No es posible iniciar. Las solicitudes ya enviadas y sus acuses se conservan. |
| Borrador iniciado y periodo cerrado | Su información se conserva, pero el envío queda bloqueado fuera del plazo. | Consultar su borrador; atender las indicaciones de la ANFECA. |

Crear una cuenta es independiente de la convocatoria; iniciar una solicitud sí la requiere. Cuando la convocatoria se limita a una modalidad (primera vez o refrendo) o a ciertos tipos de personal académico, solo se ofrecen esas opciones.

![Figura 17. Pantalla Certificación con convocatoria vigente](capturas/F17_A03_certificacion.png)
*Figura 17. Pantalla Certificación con convocatoria vigente*

> El catálogo de Organismo (ANFECA, CACECA, CACSLA) no depende de la convocatoria: siempre se muestra con los organismos habilitados.

## 11. Certificación por primera vez

1. En «Certificación», sección «Organismo», seleccione el organismo al que pertenece: ANFECA, CACECA o CACSLA (solo uno).
2. En «Personal Académico», elija el tipo de personal académico. Las opciones que no correspondan a la convocatoria vigente aparecen inhabilitadas (en gris) y no pueden elegirse.
3. Elija el área de certificación personal.
4. Deje vacío el número de certificado anterior.
5. Seleccione «Siguiente».

| Tipo de personal académico (catálogo institucional) |
|---|
| Profesoras y profesores de Tiempo Completo (40 horas) |
| Profesoras y profesores de Medio Tiempo (20 horas) |
| Profesoras y profesores de Asignatura de Educación Superior (PAES) de 8 a 19 horas |

El organismo seleccionado se guarda en su expediente y se recupera al volver a iniciar sesión. Para usuarios nuevos no hay un organismo preseleccionado.

El sistema crea la solicitud en borrador con su folio e identifica el trámite como primera vez. Solo puede tener una solicitud en proceso; si existe otra, deberá continuarla.

![Figura 18. Organismo, tipo de personal académico y área (primera vez, recorrido A)](capturas/F18_A06_certificacion_llena.png)
*Figura 18. Organismo, tipo de personal académico y área (primera vez, recorrido A)*

## 12. Refrendo ordinario

1. Escriba el número de su certificado anterior y seleccione «Consultar».
2. Verifique los antecedentes: certificación, área, primera certificación y refrendos con sus años.
3. Seleccione su organismo y el tipo de personal académico (las opciones sin convocatoria de refrendo aparecen inhabilitadas); el área se recupera del certificado.
4. Seleccione «Siguiente».
5. En «Datos de refrendo», responda «No» a la pregunta del artículo 13 o 14 y seleccione «Siguiente».

- El certificado debe corresponder a su CURP y su nombre (sin distinguir mayúsculas).
- El refrendo procede cuando se cumplió la vigencia del último periodo; si el certificado sigue vigente, el sistema lo indica.
- Debe existir una convocatoria vigente que admita refrendo.
- No se permite otro refrendo del mismo certificado en el periodo vigente.
- El sistema nunca inicia un refrendo automáticamente: usted decide consultar y continuar.
- Una persona puede tener certificados distintos; cada refrendo se tramita por separado.

![Figura 19. Consulta del certificado histórico (recorrido B)](capturas/F19_B03_certificado_encontrado.png)
*Figura 19. Consulta del certificado histórico (recorrido B)*

![Figura 20. Selección de certificación para refrendo](capturas/F20_B04_certificacion_refrendo.png)
*Figura 20. Selección de certificación para refrendo*

![Figura 21. Datos de refrendo: refrendo ordinario](capturas/F21_B06_datos_refrendo_llenos.png)
*Figura 21. Datos de refrendo: refrendo ordinario*

## 13. Refrendo por artículo 13

Si su caso corresponde al artículo 13, responda «Sí» en «Datos de refrendo» y elija el inciso 13.1. La etapa de documentos agregará la carta solicitud y la constancia correspondientes. La procedencia del inciso la determina la ANFECA conforme a su normativa.

Los documentos adicionales del inciso se muestran en la tabla del capítulo siguiente.

## 14. Refrendo por artículo 14 y sus incisos

1. Consulte su certificado como en el refrendo ordinario.
2. En «Datos de refrendo», responda «Sí».
3. Elija el inciso (14.1, 14.2 o 14.3).
4. Seleccione «Siguiente» y complete la formación académica, que es obligatoria para todos los solicitantes.

| Inciso | Documentos adicionales |
|---|---|
| 13.1 | Carta solicitud de refrendo por artículo; constancia de refrendo por artículo |
| 14.1 | Carta solicitud de refrendo por Art. 14; constancia de refrendo por Art. 14 |
| 14.2 y 14.3 | Carta solicitud de refrendo por Art. 14; documento probatorio del inciso |

Cuando aplica, la etapa de documentos ofrece el formato oficial de la carta solicitud (Word) para descargarlo y llenarlo.

![Figura 22. Consulta del certificado (recorrido C)](capturas/F22_C03_certificado_encontrado.png)
*Figura 22. Consulta del certificado (recorrido C)*

![Figura 23. Artículo 14, inciso 14.1](capturas/F23_C06_datos_refrendo_llenos.png)
*Figura 23. Artículo 14, inciso 14.1*

![Figura 24. Documentos del inciso 14.1](capturas/F24_C08_documentos.png)
*Figura 24. Documentos del inciso 14.1*

![Figura 25. Documentos del inciso 14.1 registrados](capturas/F25_C08_documentos_cargados.png)
*Figura 25. Documentos del inciso 14.1 registrados*

## 15. Formación académica

1. Formación de origen: elija el área (las mismas descripciones institucionales del catálogo de Área de Certificación Personal) y busque su licenciatura escribiendo al menos 3 letras; seleccione el título del catálogo de estudios profesionales.
2. Si su título no aparece, elija «No encuentro mi título» y escríbalo completo; con «Volver al catálogo» regresa al buscador sin perder el área ni los documentos.
3. Adjunte título y cédula de licenciatura en PDF (máximo 5 MB cada uno).
4. Si tiene posgrado concluido, marque la casilla, elija el nivel (Especialidad, Maestría o Doctorado), el título y adjunte sus documentos. El último grado no puede ser licenciatura.
5. Escriba el número de afiliación de su institución. Escríbalo tal como aparece, incluidos los ceros iniciales; el sistema muestra la ficha de la institución.
6. Seleccione «Guardar y autorizar»; revise, confirme y seleccione «Autorizar y continuar».

La ficha de la institución muestra en una fila el número de afiliación con el indicador de institución encontrada, el nombre de la institución y la zona ANFECA resaltada; en la segunda fila, la escuela o facultad, el campus y la sede, solo cuando existen. Si el número no existe, el sistema lo indica.

Los títulos capturados manualmente se ajustan a formato de título («MAESTRÍA EN ADMINISTRACIÓN» → «Maestría en Administración»). Solo se aceptan archivos PDF de hasta 5 MB; una imagen u otro formato se rechaza con un aviso y el documento guardado se conserva. Los documentos se pueden consultar y sustituir antes de autorizar; después quedan en solo consulta. Todos los solicitantes cumplen esta etapa, incluidos los refrendos por artículo 14.

![Figura 26. Formación académica](capturas/F26_A07_formacion_vacia.png)
*Figura 26. Formación académica*

![Figura 27. Aviso: solo se admiten archivos PDF de máximo 5 MB](capturas/F27_A07_formacion_solo_pdf.png)
*Figura 27. Aviso: solo se admiten archivos PDF de máximo 5 MB*

![Figura 28. Institución de procedencia (afiliación encontrada)](capturas/F28_A07_formacion_institucion.png)
*Figura 28. Institución de procedencia (afiliación encontrada)*

![Figura 29. Búsqueda de estudios profesionales](capturas/F29_A07_formacion_busqueda.png)
*Figura 29. Búsqueda de estudios profesionales*

![Figura 30. Formación guardada antes de autorizar](capturas/F30_A07_formacion_guardada.png)
*Figura 30. Formación guardada antes de autorizar*

## 16. Documentos probatorios

| Modalidad | Documentos |
|---|---|
| Primera vez | Constancia de antigüedad, comprobante de pago y link (exclusivo de primera vez) |
| Refrendo ordinario | Constancia de antigüedad y comprobante de pago |
| Refrendo por artículo 13 o 14 | Constancia de antigüedad, comprobante de pago y los documentos del inciso (capítulo 14) |

1. Seleccione «Añadir» en cada documento y elija el archivo PDF (máximo 5 MB). Bajo cada documento se indica «PDF. Máximo 5 MB.».
2. En primera vez, escriba el link solicitado (dirección web de hasta 300 caracteres).
3. Seleccione «Guardar».
4. Revise los documentos con el visor y seleccione «Siguiente».

La tabla anterior describe el comportamiento actual del sistema; la normativa aplicable es la que publique la ANFECA en cada convocatoria.

![Figura 31. Documentos de primera vez](capturas/F31_A08_documentos.png)
*Figura 31. Documentos de primera vez*

![Figura 32. Validación de documentos obligatorios](capturas/F32_A08_documentos_validacion.png)
*Figura 32. Validación de documentos obligatorios*

![Figura 33. Documentos registrados](capturas/F33_A08_documentos_cargados.png)
*Figura 33. Documentos registrados*

![Figura 34. Documentos de refrendo ordinario (sin link)](capturas/F34_B08_documentos.png)
*Figura 34. Documentos de refrendo ordinario (sin link)*

## 17. Aceptación y compromiso

Lea el «Compromiso de entrega de documentación», marque la casilla de aceptación y seleccione «Aceptar y continuar». La aceptación es obligatoria y se registra una sola vez; después puede consultarse.

> Para completar su solicitud, deberá entregar las fotografías y el comprobante de pago conforme a lo estipulado en la convocatoria.

> La fecha límite de entrega de esta documentación será el 26/02/2027.

![Figura 35. Compromiso aceptado en modo consulta](capturas/F35_A14_compromiso_consulta.png)
*Figura 35. Compromiso aceptado en modo consulta*

![Figura 36. Aceptación y compromiso](capturas/F36_A08_compromiso.png)
*Figura 36. Aceptación y compromiso*

## 18. Finalización

1. Revise el resumen; puede seleccionar «Revisar mi registro».
2. Seleccione «Confirmar envío de solicitud».

> Su solicitud fue registrada correctamente.

- El sistema muestra el folio, la certificación, el tipo de trámite y la fecha de registro.
- A partir del envío la solicitud queda bloqueada: solo puede consultarse.
- El envío solo procede dentro del periodo de registro de la convocatoria.
- Registrar una solicitud no equivale a obtener la certificación.

![Figura 37. Revisión previa al envío](capturas/F37_A08_finalizacion_previa.png)
*Figura 37. Revisión previa al envío*

![Figura 38. Solicitud enviada con folio; al descargar el acuse aparece el aviso de cierre de sesión](capturas/F38_A08_finalizacion_enviada.png)
*Figura 38. Solicitud enviada con folio; al descargar el acuse aparece el aviso de cierre de sesión*

## 19. Descarga de acuse

Seleccione «Descargar acuse de recepción (PDF)» y guarde el archivo. El acuse contiene el folio, la fecha y hora de recepción y el resumen de su solicitud. Solo la persona titular puede descargarlo. Por seguridad, después de la descarga la sesión se cierra a los pocos segundos.

![Figura 39. Primera página del acuse (datos ficticios)](capturas/F39_A08_acuse-1.png)
*Figura 39. Primera página del acuse (datos ficticios)*

## 20. Consulta posterior al envío

Después del envío puede iniciar sesión para consultar sus datos, su formación y sus documentos en modo de solo lectura, y volver a descargar el acuse. No es posible modificar ni sustituir información.

![Figura 40. Documentos en modo consulta](capturas/F40_A10_consulta_posterior.png)
*Figura 40. Documentos en modo consulta*

![Figura 41. Visor de documentos](capturas/F41_A11_visor.png)
*Figura 41. Visor de documentos*

Todas las etapas conservan su diseño: los controles muestran la información registrada y quedan bloqueados.

![Figura 42. Certificación de un expediente enviado (organismo, personal y área bloqueados)](capturas/F42_A12_certificacion_consulta.png)
*Figura 42. Certificación de un expediente enviado (organismo, personal y área bloqueados)*

![Figura 43. Formación académica de un expediente enviado](capturas/F43_A13_formacion_consulta.png)
*Figura 43. Formación académica de un expediente enviado*

## 21. Inactividad y cierre de sesión

La sesión se cierra tras 120 minutos sin actividad. Antes aparece un aviso con cuenta regresiva y la opción «Continuar sesión». La información guardada se conserva; la no guardada se pierde. Use «Cerrar sesión» al terminar, sobre todo en equipos compartidos.

## 22. Preguntas frecuentes

| Pregunta | Respuesta |
|---|---|
| ¿Crear la cuenta inicia mi solicitud? | No. La solicitud se inicia en «Certificación» y requiere una convocatoria vigente. |
| No aparece ninguna certificación. | No hay convocatoria vigente para su caso. Consulte los periodos de registro de la ANFECA. |
| Mi nombre cambió de mayúsculas. | El sistema aplica formato de nombre propio; no cambia el contenido ni lo mueve de campo. |
| Me equivoqué en un dato ya autorizado. | Los datos autorizados no se modifican en línea; contacte a soporte. |
| Mi número de afiliación tiene ceros al inicio. | Escríbalo completo, con los ceros iniciales. |
| No encuentro mi título. | Elija «No encuentro mi título» y escríbalo completo, como aparece en su documento. |
| El sistema rechaza mi archivo. | Solo se aceptan archivos PDF válidos de hasta 5 MB. |
| ¿Qué organismo debo elegir? | El organismo al que pertenece: ANFECA, CACECA o CACSLA. |
| ¿Por qué una opción de personal aparece en gris? | No corresponde a la convocatoria vigente para su trámite. |
| ¿Puedo cambiar algo después de enviar? | No. La solicitud enviada queda en solo consulta. |
| ¿El acuse significa que fui certificado? | No. Solo confirma la recepción de la solicitud. |
| No recibí el correo de recuperación. | Revise la carpeta de correo no deseado y espere unos minutos antes de solicitar otro enlace. |

## 23. Atención y soporte

| Medio | Dato |
|---|---|
| Correo de soporte | [CORREO DE SOPORTE — por confirmar] |
| Teléfono | [TELÉFONO DE SOPORTE — por confirmar] |
| Horario de atención | [HORARIO — por confirmar] |
| Liga oficial del sistema | [LIGA OFICIAL DE PRODUCCIÓN — por confirmar] |
| Convocatorias | [SITIO DE CONVOCATORIAS ANFECA — por confirmar] |

Al solicitar apoyo indique su folio (si ya lo tiene) y describa el paso donde ocurrió la situación. Nunca comparta su contraseña.
