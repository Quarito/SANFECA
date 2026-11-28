# Mensajes de validación

Textos **exactos** del candidato `d45c046`. La primera tabla reúne los mensajes que aparecieron en pantalla durante la corrida de capturas (escenarios controlados, datos ficticios). La segunda reúne los mensajes que el sistema devuelve en otras validaciones; se citan desde el código del candidato, sin reescribirlos. Los valores entre `<…>` se sustituyen por los datos capturados.

## Observados en pantalla

| Pantalla | Campo | Origen | Mensaje |
|---|---|---|---|
| Inicio de sesión | Correo / contraseña | Servidor | Usuario o contraseña incorrectos. |
| Registro | Código postal | Navegador (consulta a PostgreSQL) | El código postal no se encuentra en el catálogo nacional de Correos de México. |
| Registro | Colonia | Navegador | Seleccione una de las colonias registradas para el código postal ingresado. |
| Registro | Varios | Servidor | Revisa los siguientes datos: El campo contraseña debe contener al menos 12 caracteres. La confirmación de contraseña no coincide. |
| Mis datos | — | Servidor (confirmación) | Datos actualizados correctamente. |
| Mis datos · autorización | Confirmación | Navegador | Mensaje nativo del navegador para casillas obligatorias (su texto depende del idioma del navegador) |
| Formación académica | Autorización | Servidor | Primero guarda tu formación académica. |
| Documentación probatoria | Comprobante de pago | Servidor | Revisa los siguientes campos: El campo enlace es obligatorio. El campo comprobante de pago es obligatorio. |
| Aceptación y compromiso | Compromiso | Servidor | Debe aceptar el compromiso para continuar. |
| Recuperación de contraseña | CURP | Servidor | La CURP debe tener 18 caracteres. La CURP no tiene un formato válido. |
| Restablecer contraseña | Enlace | Navegador | El enlace es inválido, ya fue utilizado o ha expirado. Solicite uno nuevo. |
| Certificación (refrendo) | Número de certificado | Servidor | No fue posible verificar un certificado con los datos proporcionados. |

## Otras validaciones del sistema

| Pantalla | Campo | Mensaje o regla |
|---|---|---|
| Inicio de sesión | Intentos | Más de 5 intentos por minuto o 15 por hora para la misma cuenta: respuesta de demasiados intentos (429) |
| Registro | CURP | Formato oficial de 18 caracteres; la CURP no debe estar registrada |
| Registro | RFC | El RFC ya está registrado. |
| Registro | Correo electrónico | El correo electrónico ya está registrado. |
| Registro / Mis datos | Teléfonos | Debes proporcionar al menos un teléfono: particular o celular. |
| Registro / Mis datos | Teléfono particular | El teléfono particular debe contener exactamente 10 dígitos. |
| Registro / Mis datos | Teléfono celular | El teléfono celular debe contener exactamente 10 dígitos. |
| Registro / Mis datos | Alcaldía o municipio | La alcaldía o municipio no corresponde al código postal <CP> (<municipios del CP>). |
| Registro / Mis datos | Entidad federativa | La entidad federativa no corresponde al código postal <CP> (<entidad>). |
| Registro / Mis datos | Colonia | La colonia no corresponde al código postal <CP>. Seleccione una de las colonias registradas para ese código. |
| Mis datos · autorización | Confirmación | Debes aceptar la confirmación de tus datos. |
| Mis datos · autorización | Datos obligatorios | Completa los datos personales obligatorios antes de autorizar. |
| Mis datos | Modificación | Los datos personales ya fueron autorizados y no pueden modificarse. |
| Certificación | Certificación | Ya tiene una solicitud en proceso. Debe continuarla antes de iniciar otra certificación. |
| Certificación (refrendo) | Número de certificado | El número proporcionado no corresponde al certificado vinculado al refrendo. |
| Certificación (refrendo) | Número de certificado | Ya existe una solicitud de refrendo de este certificado en el periodo vigente. |
| Certificación | Consulta de antecedentes | Complete y autorice sus datos personales antes de consultar. |
| Datos de refrendo | Acceso | No existe un refrendo activo. Primero debe guardar su selección de certificación. |
| Formación académica | Licenciatura | Seleccione su licenciatura de los estudios profesionales registrados. Si no aparece, consulte a Coordinación. |
| Formación académica | Licenciatura | La licenciatura seleccionada no está disponible. Seleccione un estudio activo o consulte a Coordinación. |
| Formación académica | Licenciatura | El área del estudio seleccionado no permite confirmar esta certificación. Revise su selección o consulte a Coordinación. |
| Formación académica | Posgrado | Indique si cuenta con estudios de posgrado concluidos. |
| Formación académica | Posgrado | Seleccione un posgrado registrado. Si no aparece, consulte a Coordinación. |
| Formación académica | Posgrado | El título debe estar activo y corresponder al nivel y área seleccionados. |
| Formación académica | Último grado | El último grado debe ser Especialidad, Maestría o Doctorado. Si solo cuenta con licenciatura, desmarque la casilla «Cuento con estudios de posgrado concluidos». |
| Formación académica | Archivos | PDF, JPG o PNG. Máximo 5 MB. |
| Formación académica | Edición | La formación académica está finalizada y no puede modificarse. |
| Documentos probatorios | Archivos | PDF, JPG o PNG. Máximo 5 MB por archivo; enlace de hasta 300 caracteres |
| Documentos probatorios | Guardado | No fue posible guardar los documentos. |
| Aceptación y compromiso | Solicitud | La solicitud ya no permite registrar la aceptación. |
| Finalización | Envío | Debe completar todos los requisitos antes del envío. |
| Finalización | Envío | Debe aceptar el compromiso de entrega de documentación antes de enviar su solicitud. |
| Finalización | Envío | La solicitud requiere una nueva revisión antes del envío. |
| Recuperación de contraseña | Intentos | Más de 3 solicitudes por minuto o 5 por hora para el mismo correo: respuesta de demasiados intentos (429) |
| Coordinación regional | Expediente fuera de zona | Página «404 Not Found» (el expediente no existe dentro de su alcance) |
