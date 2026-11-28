---
title: "Sistema de Certificación de la ANFECA · Manual de usuario de la Coordinación Nacional"
subtitle: "Candidato 8090 · versión preliminar para maquetación"
lang: es-MX
---

# Manual de usuario de la Coordinación Nacional

> Documento preliminar elaborado con el candidato `d45c046` (rama `integracion/anfeca-8090-cierre`). Las capturas
> provienen del laboratorio, con datos **ficticios**, a 1366 × 768. Las pruebas en el servidor institucional 8090
> están en curso.

## Alcance y perfil

La Coordinación Nacional consulta **todas las zonas**. El módulo es de **solo consulta**: la coordinación no modifica,
autoriza ni envía trámites de los solicitantes.

En la barra superior se muestran el usuario, el perfil («Coordinación nacional») y el alcance («Todas las zonas»).

Opciones disponibles en esta etapa:
- **Inicio**;
- **Solicitudes**;
- **Seguimiento de registros**.

Las opciones marcadas como **PENDIENTE** no están disponibles: Expedientes, Evaluaciones, Nuevo registro, Actas,
Certificados, Reportes, Historial y Configuración. Tampoco lo están la revisión documental ni la sección
«Evaluación» del inicio («Pendiente de implementación»).

Las cuentas de coordinación no pueden usar el flujo de solicitantes, y un solicitante no puede entrar a coordinación.

---

## 1. Inicio (indicadores)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Inicio |
| 2. Perfil autorizado | Coordinación nacional |
| 3. Objetivo | Consultar los indicadores del registro dentro del alcance |
| 4. Ruta | `/coordinacion` |
| 5. Requisitos previos | Cuenta con perfil de coordinación nacional |
| 6. Campos visibles | Alcance y fecha de corte. Seis tarjetas: Usuarios registrados, Solicitudes, Solicitudes iniciadas, Solicitudes enviadas, Primera vez, Refrendos. «Seguimiento de registros» por personas y por trámites. Personas por etapa actual y por zona. Cuatro distribuciones: zona, institución, certificación y tipo de trámite. Solicitudes recientes |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | Tarjetas de seguimiento con enlace a la lista filtrada; «Ver todas las solicitudes»; folios de las solicitudes recientes |
| 9. Procedimiento | Consulte los indicadores y use las tarjetas o los folios para ir al detalle |
| 10. Validaciones | Los conteos se limitan al alcance del perfil. Un avance del 100 % no significa «enviada» |
| 11. Mensajes de error | Si la carga falla, aparece un aviso con la opción «Reintentar» |
| 12. Resultado esperado | Indicadores actualizados a la fecha de corte |
| 13. Pantalla siguiente | Solicitudes o Seguimiento de registros |
| 14. Capturas | `N01_dashboard.png` |

![Inicio de coordinación](../capturas/N01_dashboard.png)

## 2. Solicitudes (bandeja)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Solicitudes |
| 2. Perfil autorizado | Coordinación nacional |
| 3. Objetivo | Consultar las solicitudes de certificación dentro del alcance |
| 4. Ruta | `/coordinacion/solicitudes` |
| 5. Requisitos previos | Sesión de coordinación |
| 6. Campos visibles | **Filtros:** Buscar (nombre, institución, folio o certificado histórico), Estado, Modalidad, Certificación, Zona, Institución, Por página. **Contadores:** Resultados, Enviadas, Iniciadas. **Tabla:** Núm., Folio, Zona, Nombre, Institución, Facultad, Modalidad, Certificación, Tipo de personal y acciones |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Limpiar filtros», orden por columna, paginación y acceso al detalle |
| 9. Procedimiento | 1) Aplique los filtros necesarios (por ejemplo, Modalidad: Refrendo). 2) Abra el detalle de la solicitud. |
| 10. Validaciones | «Núm.» es un consecutivo visual, no el folio. Las instituciones sin zona se muestran como «Sin clasificar» |
| 11. Mensajes de error | «No hay solicitudes con los criterios seleccionados.» |
| 12. Resultado esperado | Lista filtrada |
| 13. Pantalla siguiente | Detalle de la solicitud |
| 14. Capturas | `N02_bandeja.png`, `N03_bandeja_filtro_refrendo.png` |

![Bandeja de solicitudes](../capturas/N02_bandeja.png)

![Bandeja filtrada por refrendo](../capturas/N03_bandeja_filtro_refrendo.png)

## 3. Detalle de la solicitud (expediente)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Solicitud {folio} |
| 2. Perfil autorizado | Coordinación nacional |
| 3. Objetivo | Consultar la ficha del solicitante, los datos de la solicitud, la formación académica y los documentos |
| 4. Ruta | `/coordinacion/solicitudes/{folio}` |
| 5. Requisitos previos | La solicitud está dentro del alcance |
| 6. Campos visibles | **Ficha del solicitante:** nombre, CURP, correo, institución, escuela o facultad, campus, zona ANFECA. **Formación académica:** nivel, títulos y áreas de origen y del último grado, fecha de autorización. **Datos de solicitud:** folio, estado, tipo de trámite, certificación, tipo de personal, área, fecha de envío, compromiso. **Documentos:** cada documento con su estado de carga y, para los refrendos por artículo, los documentos adicionales del artículo 13/14 |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Ver» en cada documento cargado; «← Volver a Solicitudes» |
| 9. Procedimiento | Revise la información y seleccione «Ver» para abrir un documento |
| 10. Validaciones | Solo lectura. Los documentos solo se consultan si la solicitud fue **enviada**. La revisión documental está pendiente |
| 11. Mensajes de error | Solicitud fuera del alcance o inexistente: página no encontrada (404) |
| 12. Resultado esperado | Consulta del expediente |
| 13. Pantalla siguiente | Visor documental |
| 14. Capturas | `N04_expediente.png` |

![Detalle del expediente](../capturas/N04_expediente.png)

## 4. Visor documental

| Elemento | Descripción |
|---|---|
| 1. Nombre | Visor de documento |
| 2. Perfil autorizado | Coordinación nacional (y regional dentro de su zona) |
| 3. Objetivo | Ver un documento PDF, JPG o PNG del expediente sin salir de la página |
| 4. Ruta | Ventana sobre `/coordinacion/solicitudes/{folio}` |
| 5. Requisitos previos | Solicitud enviada con el documento cargado |
| 6. Campos visibles | Nombre del documento, folio y contenido |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Pantalla completa», «Descargar», «Cerrar ✕» (también con la tecla Esc) |
| 9. Procedimiento | Seleccione «Ver» en el documento y cierre el visor al terminar |
| 10. Validaciones | Solo la versión vigente del documento y solo dentro del alcance |
| 11. Mensajes de error | Documento no disponible: el botón «Ver» aparece deshabilitado |
| 12. Resultado esperado | Documento visible |
| 13. Pantalla siguiente | Detalle de la solicitud |
| 14. Capturas | `N05_visor_documental.png` |

![Visor documental](../capturas/N05_visor_documental.png)

## 5. Seguimiento de registros

| Elemento | Descripción |
|---|---|
| 1. Nombre | Seguimiento de registros |
| 2. Perfil autorizado | Coordinación nacional |
| 3. Objetivo | Consultar el avance de los solicitantes desde la creación de su cuenta hasta el envío |
| 4. Ruta | `/coordinacion/seguimiento` (también con filtros, p. ej. `?estado=borrador`) |
| 5. Requisitos previos | Sesión de coordinación |
| 6. Campos visibles | **Filtros:** Buscar (nombre, correo o folio), Estado, Etapa actual, Zona, Institución, Modalidad, Certificación, Registro desde/hasta, Último avance desde/hasta, Días sin avance, Por página. **Tabla:** Núm., Folio, Solicitante, Correo electrónico, Institución, Zona, Tipo de trámite, Certificación, Etapa actual, Avance |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Limpiar filtros» y acceso al detalle de cada persona |
| 9. Procedimiento | Filtre (por ejemplo, borradores o días sin avance) y abra el detalle |
| 10. Validaciones | Cada fila es una persona con su trámite actual. «Avance» son las etapas de captura completadas, sin contar el envío |
| 11. Mensajes de error | Sin resultados para los criterios |
| 12. Resultado esperado | Lista de seguimiento |
| 13. Pantalla siguiente | Detalle del seguimiento |
| 14. Capturas | `N06_seguimiento.png`, `N08_seguimiento_borradores.png` |

![Seguimiento de registros](../capturas/N06_seguimiento.png)

![Seguimiento: borradores](../capturas/N08_seguimiento_borradores.png)

## 6. Detalle del seguimiento (etapas y avance)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Seguimiento del registro de una persona |
| 2. Perfil autorizado | Coordinación nacional |
| 3. Objetivo | Ver las etapas, el avance y los demás trámites de un solicitante |
| 4. Ruta | `/coordinacion/seguimiento/{usuario}` |
| 5. Requisitos previos | La persona está dentro del alcance |
| 6. Campos visibles | **Solicitante y trámite:** nombre, correo, institución, zona, folio, modalidad, certificación. **Avance:** estado, fecha de registro, último avance, etapa actual, avance de captura, etapas completadas. **Línea de progreso:** creación de cuenta, datos personales, autorización de datos, selección de certificación, validación de certificado histórico, datos de refrendo (artículo 13/14), formación académica, documentos probatorios, documentos adicionales del artículo 13/14, aceptación y compromiso, envío definitivo. **Otros trámites del solicitante** |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «← Volver a Seguimiento» |
| 9. Procedimiento | Consulta |
| 10. Validaciones | Solo lectura. Las etapas que no corresponden al trámite se marcan «No aplica» |
| 11. Mensajes de error | Fuera del alcance: página no encontrada |
| 12. Resultado esperado | Consulta del avance |
| 13. Pantalla siguiente | Seguimiento de registros |
| 14. Capturas | `N07_seguimiento_detalle.png` |

![Detalle del seguimiento](../capturas/N07_seguimiento_detalle.png)
