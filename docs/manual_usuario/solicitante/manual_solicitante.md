---
title: "Sistema de Certificación de la ANFECA · Manual de usuario del solicitante"
subtitle: "Candidato 8090 · versión preliminar para maquetación"
lang: es-MX
---

# Manual de usuario del solicitante

**Sistema de Certificación de la ANFECA** · Coordinación Nacional de Certificación Académica

> Documento preliminar elaborado con el candidato `d45c046` (rama `integracion/anfeca-8090-cierre`). Las capturas
> provienen del laboratorio, con datos **ficticios**, a 1366 × 768. Las pruebas en el servidor institucional 8090
> están en curso: este manual no las da por concluidas.

## Alcance

Este manual cubre el registro y el envío de una solicitud de certificación por primera vez o de refrendo (incluidos los
artículos 13 y 14), la consulta del acuse y la recuperación de la contraseña. La revisión documental, la evaluación, el
dictamen y la emisión de certificados no están disponibles en esta etapa.

## Recorrido general

1. Registro de datos personales (con domicilio validado por código postal).
2. Autorización de datos.
3. Certificación: primera vez o refrendo, según los antecedentes históricos.
4. Datos de refrendo, solo para refrendos (artículos 13 y 14).
5. Formación académica: estudios profesionales e institución de procedencia.
6. Documentos probatorios y comprobante de pago.
7. Aceptación y compromiso.
8. Finalización: envío y acuse de recepción.

El menú lateral «Proceso de certificación» marca en verde las etapas concluidas y resalta la actual. Una etapa
posterior no se habilita mientras la anterior no esté completa.

## Reglas generales

- **Sesión:** se cierra tras **120 minutos sin actividad**. Antes de cerrarse aparece un aviso con cuenta regresiva y
  la opción «Continuar sesión».
- **Datos personales:** después de autorizarlos ya no pueden modificarse.
- **Envío:** una vez enviada, la solicitud queda en **solo consulta**.
- **Archivos:** PDF, JPG o PNG, de hasta **5 MB** cada uno.
- **Domicilio:** el código postal, la colonia y la alcaldía o municipio se validan contra el catálogo de Correos de
  México. El sistema conserva calle, números y entidad federativa; el código postal, la colonia y el municipio **no se
  guardan**, y al modificar el domicilio deben capturarse de nuevo.

---

## 1. Inicio de sesión

| Elemento | Descripción |
|---|---|
| 1. Nombre | Inicio de sesión |
| 2. Perfil autorizado | Público (solicitantes con cuenta) |
| 3. Objetivo | Entrar al sistema con correo electrónico y contraseña |
| 4. Ruta | `/login` |
| 5. Requisitos previos | Tener una cuenta registrada |
| 6. Campos visibles | Usuario (correo electrónico), Contraseña |
| 7. Campos obligatorios | Ambos |
| 8. Botones y acciones | «Iniciar sesión», «Registrarse», «Recuperar contraseña», «Guía paso a paso» |
| 9. Procedimiento | 1) Escriba su correo. 2) Escriba su contraseña. 3) Seleccione «Iniciar sesión». |
| 10. Validaciones | Correo y contraseña de una cuenta existente. Límite de 5 intentos por minuto y 15 por hora por cuenta |
| 11. Mensajes de error | «Usuario o contraseña incorrectos.» |
| 12. Resultado esperado | Acceso al sistema en la etapa correspondiente a su avance |
| 13. Pantalla siguiente | Autorización de datos (si no los ha autorizado) o la etapa en curso |
| 14. Capturas | `S01_login.png`, `S02_login_error.png` |

![Inicio de sesión](../capturas/S01_login.png)

![Credenciales incorrectas](../capturas/S02_login_error.png)

## 2. Registro de datos personales y domicilio (SEPOMEX)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Datos Personales (registro) |
| 2. Perfil autorizado | Público (nuevo solicitante) |
| 3. Objetivo | Crear la cuenta con datos personales, domicilio y medios de contacto |
| 4. Ruta | `/registro/datos-personales` |
| 5. Requisitos previos | Ninguno. CURP, RFC y correo aún no registrados |
| 6. Campos visibles | **Datos Personales:** CURP, RFC (homoclave), Género, Nombre(s), Apellido Paterno, Apellido Materno, Contraseña, Confirmación contraseña. **Domicilio:** Calle, Núm. Exterior, Núm. Interior, Código Postal, Entidad Federativa, Alcaldía/Municipio, Colonia. **Comunicación:** Correo Electrónico, Teléfono Particular, Teléfono Celular |
| 7. Campos obligatorios | Los marcados con *: CURP, RFC, Género, Nombre(s), Apellido Paterno, Contraseña y su confirmación, Calle, Núm. Exterior, Código Postal, Entidad Federativa, Alcaldía/Municipio, Colonia y Correo Electrónico. Además, al menos un teléfono |
| 8. Botones y acciones | «Guardar y continuar» |
| 9. Procedimiento | 1) Capture sus datos personales. 2) Escriba el **código postal de 5 dígitos**, incluidos los ceros iniciales (p. ej., 04510): el sistema llena la entidad federativa y la alcaldía o municipio. 3) Elija la colonia de la lista que corresponde a ese código. 4) Capture calle y números. 5) Escriba su correo y al menos un teléfono. 6) Defina su contraseña. 7) Seleccione «Guardar y continuar». |
| 10. Validaciones | CURP con formato oficial de 18 caracteres. RFC de 12 o 13. Código postal existente en el catálogo nacional. Colonia, municipio y entidad deben corresponder al código postal. Teléfonos de 10 dígitos. Contraseña de al menos 12 caracteres y confirmada. CURP, RFC y correo únicos |
| 11. Mensajes de error | Ver `mensajes_validacion.md`. Por ejemplo: «El código postal no se encuentra en el catálogo nacional de Correos de México.» y «Seleccione una de las colonias registradas para el código postal ingresado.» |
| 12. Resultado esperado | Cuenta creada e inicio de sesión automático |
| 13. Pantalla siguiente | Autorización de Datos |
| 14. Capturas | `S03_registro_vacio.png` a `S08_registro_validaciones.png` |

Al **cambiar el código postal**, la entidad, el municipio y la lista de colonias se reemplazan por los del nuevo código.
Si el código tiene varias colonias, se debe elegir una de ellas.

![Formulario de registro](../capturas/S03_registro_vacio.png)

![Código postal inexistente](../capturas/S04_sepomex_cp_inexistente.png)

![Código postal con varias colonias](../capturas/S05_sepomex_varias_colonias.png)

![Colonia seleccionada](../capturas/S06_sepomex_colonia_seleccionada.png)

![Cambio de código postal](../capturas/S07_sepomex_cambio_cp.png)

![Validaciones del servidor](../capturas/S08_registro_validaciones.png)

## 3. Autorización de datos (Mis datos antes de autorizar)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Autorización de Datos |
| 2. Perfil autorizado | Solicitante |
| 3. Objetivo | Revisar, corregir si es necesario y autorizar los datos personales |
| 4. Ruta | `/mis-datos` |
| 5. Requisitos previos | Cuenta registrada |
| 6. Campos visibles | **Datos personales:** CURP, RFC, Nombre(s), apellidos, Género. **Domicilio:** Calle, Número exterior, Número interior, Entidad federativa. **Información de contacto:** teléfonos y correo |
| 7. Campos obligatorios | Casilla «Confirmo que he revisado mis datos personales y que la información proporcionada es correcta.» |
| 8. Botones y acciones | «Modificar datos» (domicilio y teléfonos), «Guardar cambios», «Autorizar y continuar» |
| 9. Procedimiento | 1) Revise sus datos. 2) Si necesita corregir el domicilio o los teléfonos, seleccione «Modificar datos», capture de nuevo el código postal, elija la colonia y seleccione «Guardar cambios». 3) Marque la casilla de confirmación. 4) Seleccione «Autorizar y continuar». |
| 10. Validaciones | Confirmación obligatoria. Datos obligatorios completos. El domicilio modificado se vuelve a validar contra el código postal |
| 11. Mensajes de error | «Debes aceptar la confirmación de tus datos.», «Completa los datos personales obligatorios antes de autorizar.» |
| 12. Resultado esperado | Datos autorizados; a partir de aquí solo pueden consultarse |
| 13. Pantalla siguiente | Certificación |
| 14. Capturas | `S10_mis_datos_antes_autorizar.png`, `S11_mis_datos_modificar.png`, `S12_mis_datos_guardado.png`, `S13_autorizacion_sin_confirmar.png`, `S14_autorizacion_confirmada.png` |

![Autorización de datos](../capturas/S10_mis_datos_antes_autorizar.png)

![Modificar datos](../capturas/S11_mis_datos_modificar.png)

![Cambios guardados](../capturas/S12_mis_datos_guardado.png)

![Autorización confirmada](../capturas/S14_autorizacion_confirmada.png)

## 4. Panel del solicitante

| Elemento | Descripción |
|---|---|
| 1. Nombre | Panel del solicitante |
| 2. Perfil autorizado | Solicitante |
| 3. Objetivo | Consultar el avance del registro y continuar con las etapas pendientes |
| 4. Ruta | `/panel` |
| 5. Requisitos previos | Sesión iniciada |
| 6. Campos visibles | Avance del registro (porcentaje y etapas). Tarjetas: Datos Personales, Selección de Certificación y Formación Académica, cada una con su estado (Registrada o Pendiente) |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Consultar» y «Continuar» en cada tarjeta; «Cerrar sesión» |
| 9. Procedimiento | Seleccione «Continuar» en la etapa pendiente |
| 10. Validaciones | Solo se habilitan las etapas disponibles según el avance |
| 11. Mensajes de error | No aplica |
| 12. Resultado esperado | Acceso a la etapa elegida |
| 13. Pantalla siguiente | La etapa seleccionada |
| 14. Capturas | `S16_panel.png` |

![Panel del solicitante](../capturas/S16_panel.png)

## 5. Certificación (primera vez)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Certificación |
| 2. Perfil autorizado | Solicitante con datos autorizados |
| 3. Objetivo | Elegir la certificación, el tipo de personal académico y el área |
| 4. Ruta | `/registro/certificacion` |
| 5. Requisitos previos | Datos personales autorizados; sin otra solicitud en proceso |
| 6. Campos visibles | Certificación (ANFECA, CACSLA, CACECA), Tipo de Personal Académico, Área de Certificación Personal. Sección «Sólo refrendo»: Número de certificado |
| 7. Campos obligatorios | Certificación, Tipo de Personal Académico, Área de Certificación Personal |
| 8. Botones y acciones | «Anterior», «Siguiente» y, para refrendos, «Consultar» |
| 9. Procedimiento | 1) Elija la certificación. 2) Elija el tipo de personal. 3) Elija el área. 4) Si no tiene un certificado anterior, deje vacío el número de certificado. 5) Seleccione «Siguiente». |
| 10. Validaciones | Valores del catálogo. Una sola solicitud en proceso. La primera vez solo procede si no hay certificado vigente en la misma certificación y área |
| 11. Mensajes de error | «Ya tiene una solicitud en proceso. Debe continuarla antes de iniciar otra certificación.» |
| 12. Resultado esperado | Solicitud creada en borrador con su **folio**; «Se identificó automáticamente un trámite de primera vez.» |
| 13. Pantalla siguiente | Formación Académica |
| 14. Capturas | `S15_certificacion.png`, `S18_certificacion_primera_vez_llena.png` |

![Certificación](../capturas/S18_certificacion_primera_vez_llena.png)

## 6. Certificación (refrendo y certificados históricos)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Certificación · Consulta de certificado anterior |
| 2. Perfil autorizado | Solicitante con datos autorizados y certificado anterior |
| 3. Objetivo | Vincular el refrendo con el certificado histórico propio |
| 4. Ruta | `/registro/certificacion` |
| 5. Requisitos previos | Certificado histórico registrado a nombre de su CURP |
| 6. Campos visibles | Número de certificado. «Antecedentes históricos de certificación»: certificación, primera certificación y refrendos con sus años. Además, los campos de la sección 5 |
| 7. Campos obligatorios | Número de certificado (de 1 a 7 dígitos), además de los de la sección 5 |
| 8. Botones y acciones | «Consultar», «Anterior», «Siguiente» |
| 9. Procedimiento | 1) Elija la certificación. 2) Escriba el número de su certificado anterior y seleccione «Consultar». 3) Verifique sus antecedentes. 4) Complete el tipo de personal y el área. 5) Seleccione «Siguiente». |
| 10. Validaciones | El certificado debe pertenecer a su CURP y a la certificación elegida, y su vigencia debe haberse cumplido. No se admite otro refrendo del mismo certificado en el periodo vigente |
| 11. Mensajes de error | «No fue posible verificar un certificado con los datos proporcionados.», «No fue posible validar el certificado anterior. Verifique el número y la certificación seleccionada.», «Ya existe una solicitud de refrendo de este certificado en el periodo vigente.» |
| 12. Resultado esperado | «Certificado verificado correctamente.»; el sistema identifica el trámite de refrendo |
| 13. Pantalla siguiente | Datos de Refrendo |
| 14. Capturas | `R01_certificado_ajeno.png`, `R02_certificados_historicos.png`, `R08_segundo_certificado_caceca.png` |

Una persona puede tener certificados de distintas certificaciones (en el ejemplo, ANFECA y CACECA). Cada refrendo se
tramita por separado.

![Certificado de otra persona](../capturas/R01_certificado_ajeno.png)

![Antecedentes históricos](../capturas/R02_certificados_historicos.png)

![Segundo certificado (CACECA)](../capturas/R08_segundo_certificado_caceca.png)

## 7. Datos de refrendo (artículos 13 y 14)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Datos de Refrendo |
| 2. Perfil autorizado | Solicitante de refrendo |
| 3. Objetivo | Indicar si el refrendo corresponde a los artículos 13 o 14 |
| 4. Ruta | `/registro/refrendo` |
| 5. Requisitos previos | Certificación de refrendo guardada |
| 6. Campos visibles | Próximo refrendo (número calculado), «¿Corresponde a refrendo por artículo 13 o 14? *», «Seleccione el inciso del artículo 13 o 14 *» |
| 7. Campos obligatorios | La pregunta; el inciso si la respuesta es «Sí» |
| 8. Botones y acciones | «Anterior», «Siguiente» |
| 9. Procedimiento | 1) Verifique el número de refrendo. 2) Responda «Sí» o «No». 3) Si respondió «Sí», elija el inciso (13.1, 14.1, 14.2 o 14.3). 4) Seleccione «Siguiente». |
| 10. Validaciones | Inciso obligatorio cuando aplica |
| 11. Mensajes de error | «No existe un refrendo activo. Primero debe guardar su selección de certificación.» |
| 12. Resultado esperado | «Datos de refrendo guardados correctamente.»; si aplica el artículo, se agregan sus documentos probatorios |
| 13. Pantalla siguiente | Formación Académica |
| 14. Capturas | `R03_refrendo_articulos.png`, `R04_refrendo_articulo14.png` |

![Datos de refrendo](../capturas/R03_refrendo_articulos.png)

![Artículo 14, inciso 14.1](../capturas/R04_refrendo_articulo14.png)

## 8. Formación académica (estudios profesionales e institución)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Formación Académica |
| 2. Perfil autorizado | Solicitante con solicitud en borrador |
| 3. Objetivo | Registrar la licenciatura de origen, el último grado y la institución de procedencia, con sus documentos |
| 4. Ruta | `/registro/formacion-academica` |
| 5. Requisitos previos | Certificación seleccionada (y datos de refrendo, si aplica) |
| 6. Campos visibles | **Formación Académica de Origen:** Nivel (Licenciatura), Área, Nombre del título, Título Profesional, Cédula Profesional. **Último Grado de Estudios:** casilla «Cuento con estudios de posgrado concluidos», Nivel (Especialidad, Maestría o Doctorado), Área, Nombre del título, Título del último grado, Cédula del último grado. **Institución de Procedencia:** Número de Afiliación y ficha (Institución, Escuela o facultad, Campus, Sede, Zona ANFECA, Coordinación regional, solo con los datos registrados) |
| 7. Campos obligatorios | Licenciatura, título y cédula de licenciatura, número de afiliación. Si marca posgrado: nivel, área, título y sus documentos. El posgrado es obligatorio cuando el área de certificación es «Otras Disciplinas Vinculadas al Ámbito Económico Administrativo» |
| 8. Botones y acciones | «Añadir», «Ver» y «Actualizar» en los documentos; «Anterior»; «Guardar y autorizar»; casilla de confirmación y «Autorizar y continuar» |
| 9. Procedimiento | 1) Elija el área y busque su licenciatura escribiendo al menos 3 letras. Seleccione el título en la lista de estudios profesionales. 2) Añada título y cédula. 3) Si tiene posgrado, marque la casilla, elija nivel, área y título, y añada sus documentos. 4) Escriba su número de afiliación tal como aparece, incluidos los ceros iniciales: la ficha de la institución aparece debajo. 5) Seleccione «Guardar y autorizar». 6) Revise, marque «Confirmo que he revisado mi formación académica…» y seleccione «Autorizar y continuar». |
| 10. Validaciones | Solo estudios profesionales activos del nivel y el área correspondientes. Número de afiliación existente (máximo 7 caracteres). Archivos PDF, JPG o PNG de hasta 5 MB. En un refrendo se conserva la licenciatura registrada previamente |
| 11. Mensajes de error | «Primero guarda tu formación académica.», «Seleccione su licenciatura de los estudios profesionales registrados. Si no aparece, consulte a Coordinación.». Otros en `mensajes_validacion.md` |
| 12. Resultado esperado | «Formación académica guardada…» y, al autorizarla, «Formación académica autorizada.» A partir de ese momento queda en solo consulta |
| 13. Pantalla siguiente | Documentos Probatorios |
| 14. Capturas | `S19_formacion_vacia.png`, `S20_formacion_autorizar_incompleta.png`, `S21_institucion_procedencia.png`, `S22_estudios_licenciatura_busqueda.png`, `S23_formacion_guardada.png`, `S32_formacion_solo_consulta.png` |

Si su título no aparece en la lista, **consulte a Coordinación**: el sistema no permite capturar títulos fuera de los
estudios profesionales registrados.

![Formación académica](../capturas/S19_formacion_vacia.png)

![Autorizar sin guardar](../capturas/S20_formacion_autorizar_incompleta.png)

![Institución de procedencia](../capturas/S21_institucion_procedencia.png)

![Búsqueda de licenciatura](../capturas/S22_estudios_licenciatura_busqueda.png)

![Formación guardada](../capturas/S23_formacion_guardada.png)

## 9. Documentos probatorios y pago

| Elemento | Descripción |
|---|---|
| 1. Nombre | Documentos Probatorios |
| 2. Perfil autorizado | Solicitante con formación autorizada |
| 3. Objetivo | Adjuntar la constancia de antigüedad, el comprobante de pago y, si aplica, los documentos del artículo 13 o 14 |
| 4. Ruta | `/registro/documentos-probatorios` |
| 5. Requisitos previos | Formación académica autorizada |
| 6. Campos visibles | **Primera vez:** Constancia de Antigüedad, Comprobante de Pago y Link. **Refrendo por artículo:** Constancia de Antigüedad, Comprobante de Pago, Solicitud por artículo y Constancia probatoria de artículo, además del enlace «Descargar solicitud de refrendo por artículo 14 (Word)» |
| 7. Campos obligatorios | Todos los documentos de la lista. En primera vez también el Link |
| 8. Botones y acciones | «Añadir», «Ver», «Anterior», «Guardar», «Siguiente» |
| 9. Procedimiento | 1) Seleccione «Añadir» en cada documento y elija el archivo. 2) Escriba el enlace, si se solicita. 3) Seleccione «Guardar». 4) Seleccione «Siguiente». |
| 10. Validaciones | Archivos PDF, JPG o PNG de hasta 5 MB. Enlace de hasta 300 caracteres. Todos los documentos requeridos |
| 11. Mensajes de error | «Revisa los siguientes campos: El campo enlace es obligatorio. El campo comprobante de pago es obligatorio.» |
| 12. Resultado esperado | «Tus documentos probatorios han sido guardados. Ahora solo puedes consultarlos.» |
| 13. Pantalla siguiente | Aceptación y compromiso |
| 14. Capturas | `S24_documentos_vacio.png`, `S25_documentos_incompletos.png`, `S26_documentos_pago_registrados.png`, `R05_documentos_articulo14.png` |

![Documentos probatorios](../capturas/S24_documentos_vacio.png)

![Documentos incompletos](../capturas/S25_documentos_incompletos.png)

![Documentos y pago registrados](../capturas/S26_documentos_pago_registrados.png)

![Documentos del artículo 14](../capturas/R05_documentos_articulo14.png)

## 10. Aceptación y compromiso

| Elemento | Descripción |
|---|---|
| 1. Nombre | Aceptación y compromiso |
| 2. Perfil autorizado | Solicitante con documentos registrados |
| 3. Objetivo | Aceptar el compromiso de entrega de documentación |
| 4. Ruta | `/registro/compromiso` |
| 5. Requisitos previos | Documentos probatorios guardados |
| 6. Campos visibles | Texto del compromiso y casilla «He leído la información y acepto el compromiso de entregar la documentación indicada.» |
| 7. Campos obligatorios | La casilla |
| 8. Botones y acciones | «Anterior», «Aceptar y continuar» |
| 9. Procedimiento | 1) Lea el compromiso. 2) Marque la casilla. 3) Seleccione «Aceptar y continuar». |
| 10. Validaciones | Aceptación obligatoria; se registra una sola vez |
| 11. Mensajes de error | «Debe aceptar el compromiso para continuar.» |
| 12. Resultado esperado | «Su compromiso fue registrado correctamente.» |
| 13. Pantalla siguiente | Finalización del Registro |
| 14. Capturas | `S27_compromiso.png`, `S28_compromiso_sin_aceptar.png` |

![Aceptación y compromiso](../capturas/S27_compromiso.png)

## 11. Finalización del registro (envío)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Finalización del Registro |
| 2. Perfil autorizado | Solicitante |
| 3. Objetivo | Confirmar el envío de la solicitud y obtener el acuse |
| 4. Ruta | `/registro/completado` |
| 5. Requisitos previos | Todas las etapas completas y el compromiso aceptado |
| 6. Campos visibles | «¡Su expediente está completo!», fecha del compromiso. Una vez enviada: certificación, tipo de trámite, **folio**, fecha de registro |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Confirmar envío de solicitud», «Revisar mi registro», «Descargar acuse de recepción (PDF)», «Permanecer en la sesión» |
| 9. Procedimiento | 1) Si lo desea, seleccione «Revisar mi registro». 2) Seleccione «Confirmar envío de solicitud». 3) Descargue el acuse. |
| 10. Validaciones | Requisitos completos, compromiso aceptado y selección de certificación vigente. Un expediente al 100 % no está enviado hasta confirmar el envío |
| 11. Mensajes de error | «Debe completar todos los requisitos antes del envío.», «Debe aceptar el compromiso de entrega de documentación antes de enviar su solicitud.» |
| 12. Resultado esperado | «Solicitud enviada correctamente.» Toda la solicitud queda en solo consulta |
| 13. Pantalla siguiente | Acuse de recepción (PDF) |
| 14. Capturas | `S29_finalizacion_previa.png`, `S30_finalizacion_enviada.png`, `R06_refrendo_enviado.png` |

Al descargar el acuse aparece el aviso «Acuse de recepción»: **por seguridad, la sesión se cierra a los pocos segundos**
salvo que seleccione «Permanecer en la sesión» o haga clic en la página.

![Antes del envío](../capturas/S29_finalizacion_previa.png)

![Solicitud enviada](../capturas/S30_finalizacion_enviada.png)

## 12. Acuse de recepción (PDF)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Acuse de recepción de solicitud |
| 2. Perfil autorizado | Solicitante titular de la solicitud |
| 3. Objetivo | Comprobar la recepción de la solicitud en el sistema |
| 4. Ruta | `/registro/acuse/{folio}` |
| 5. Requisitos previos | Solicitud enviada |
| 6. Campos visibles | Folio, fecha y hora de recepción, certificación, tipo de trámite, personal académico, área; datos del solicitante; formación académica; institución de procedencia; documentos adjuntos (la marca **X** indica archivo disponible); compromiso; alcance del acuse |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | Descarga en PDF |
| 9. Procedimiento | Seleccione «Descargar acuse de recepción (PDF)» y conserve el archivo |
| 10. Validaciones | Solo la persona titular puede descargar su acuse |
| 11. Mensajes de error | Folio ajeno o inexistente: página no encontrada |
| 12. Resultado esperado | PDF con el folio. El acuse no implica aprobación, validación de documentos ni otorgamiento de la certificación |
| 13. Pantalla siguiente | No aplica |
| 14. Capturas | `S31_acuse-1.png` (PDF `S31_acuse.pdf`), `R07_acuse_refrendo-1.png` |

![Acuse de recepción](../capturas/S31_acuse-1.png)

## 13. Mis datos (después de autorizar)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Mis datos |
| 2. Perfil autorizado | Solicitante |
| 3. Objetivo | Consultar los datos autorizados |
| 4. Ruta | `/mis-datos` |
| 5. Requisitos previos | Datos autorizados |
| 6. Campos visibles | Datos personales, domicilio (calle, números, entidad federativa) e información de contacto |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | Ninguno para modificar |
| 9. Procedimiento | Consulta |
| 10. Validaciones | Los datos autorizados no se modifican |
| 11. Mensajes de error | «Los datos personales ya fueron autorizados y no pueden modificarse.» |
| 12. Resultado esperado | Consulta |
| 13. Pantalla siguiente | No aplica |
| 14. Capturas | `S17_mis_datos_autorizados.png` |

![Mis datos autorizados](../capturas/S17_mis_datos_autorizados.png)

## 14. Recuperación de contraseña

| Elemento | Descripción |
|---|---|
| 1. Nombre | Recuperación de Contraseña y Generación de Nueva Contraseña |
| 2. Perfil autorizado | Público |
| 3. Objetivo | Definir una nueva contraseña mediante un enlace enviado al correo |
| 4. Ruta | `/recuperar` → `/recuperacion-enviada` → enlace del correo (`/restablecer`) |
| 5. Requisitos previos | Cuenta con la CURP y el correo registrados |
| 6. Campos visibles | CURP y Correo Electrónico. En el enlace: Nueva Contraseña, Confirmar Nueva Contraseña y casilla «Mostrar contraseñas» |
| 7. Campos obligatorios | Todos |
| 8. Botones y acciones | «Anterior», «Siguiente», «Guardar Contraseña» |
| 9. Procedimiento | 1) Escriba su CURP y su correo, y seleccione «Siguiente». 2) Abra el enlace del correo (vigente **60 minutos** y de un solo uso). 3) Escriba y confirme la nueva contraseña. 4) Seleccione «Guardar Contraseña». 5) Inicie sesión con la nueva contraseña. |
| 10. Validaciones | CURP con formato válido. La respuesta es la misma exista o no la cuenta. El enlace caduca y no puede reutilizarse. Contraseña de al menos 12 caracteres. Hay límite de solicitudes por minuto y por hora |
| 11. Mensajes de error | «La CURP debe tener 18 caracteres. La CURP no tiene un formato válido.», «El enlace es inválido, ya fue utilizado o ha expirado. Solicite uno nuevo.» |
| 12. Resultado esperado | «Contraseña actualizada. Ya puedes iniciar sesión.» Las sesiones abiertas con la contraseña anterior se cierran |
| 13. Pantalla siguiente | Inicio de sesión |
| 14. Capturas | `S33_recuperar.png`, `S34_recuperar_curp_invalida.png`, `S35_recuperacion_enviada.png`, `S36_nueva_contrasena.png`, `S37_enlace_invalido.png` |

![Recuperación](../capturas/S33_recuperar.png)

![CURP inválida](../capturas/S34_recuperar_curp_invalida.png)

![Solicitud enviada](../capturas/S35_recuperacion_enviada.png)

![Nueva contraseña](../capturas/S36_nueva_contrasena.png)

![Enlace inválido](../capturas/S37_enlace_invalido.png)

## 15. Sesión por inactividad

| Elemento | Descripción |
|---|---|
| 1. Nombre | Aviso «Su sesión está por finalizar» y pantalla «Su sesión finalizó» |
| 2. Perfil autorizado | Cualquier usuario con sesión |
| 3. Objetivo | Proteger la cuenta tras un periodo sin actividad |
| 4. Ruta | Cualquier pantalla → `/sesion-finalizada` |
| 5. Requisitos previos | Sesión iniciada |
| 6. Campos visibles | Mensaje y cuenta regresiva en segundos |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Continuar sesión», «Actualizar página», «Iniciar sesión» |
| 9. Procedimiento | Si aparece el aviso y desea seguir, seleccione «Continuar sesión» |
| 10. Validaciones | Cierre a los 120 minutos sin actividad; el aviso aparece segundos antes |
| 11. Mensajes de error | «No hemos detectado actividad. Por seguridad, la sesión se cerrará en N segundos…» |
| 12. Resultado esperado | Sesión renovada o cerrada. La información ya guardada se conserva; la no guardada se pierde |
| 13. Pantalla siguiente | La misma pantalla, o «Su sesión finalizó» |
| 14. Capturas | `S38_sesion_aviso_inactividad.png`, `S39_sesion_finalizada.png` (en el laboratorio la sesión se redujo a 1 minuto solo para capturar el aviso) |

![Aviso de inactividad](../capturas/S38_sesion_aviso_inactividad.png)

![Sesión finalizada](../capturas/S39_sesion_finalizada.png)
