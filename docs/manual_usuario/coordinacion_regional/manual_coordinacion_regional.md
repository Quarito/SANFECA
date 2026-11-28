---
title: "Sistema de Certificación de la ANFECA · Manual de usuario de la Coordinación Regional"
subtitle: "Candidato 8090 · versión preliminar para maquetación"
lang: es-MX
---

# Manual de usuario de la Coordinación Regional

> Documento preliminar elaborado con el candidato `d45c046` (rama `integracion/anfeca-8090-cierre`). Las capturas
> provienen del laboratorio, con datos **ficticios** (coordinación de la zona 7), a 1366 × 768. Las pruebas en el
> servidor institucional 8090 están en curso.

## Alcance y perfil

La Coordinación Regional tiene las mismas pantallas que la Coordinación Nacional (ver su manual), **limitadas a su
zona**. El alcance lo determina el servidor según el perfil (`coordinador_zona_<n>`) y la zona de la institución del
solicitante; no depende de filtros del navegador.

- Los indicadores, la bandeja y el seguimiento solo incluyen personas y solicitudes de su zona.
- Un expediente de otra zona **no aparece** en la bandeja y su dirección responde «404 Not Found».
- Las instituciones sin zona registrada («Sin clasificar») no forman parte del alcance regional.
- El módulo es de solo consulta. Las opciones marcadas como PENDIENTE no están disponibles.

---

## 1. Inicio (zona)

| Elemento | Descripción |
|---|---|
| 1. Nombre | Inicio |
| 2. Perfil autorizado | Coordinación regional |
| 3. Objetivo | Consultar los indicadores de su zona |
| 4. Ruta | `/coordinacion` |
| 5. Requisitos previos | Cuenta con perfil de coordinación regional de una zona |
| 6. Campos visibles | Los del inicio nacional, con el alcance de su zona (por ejemplo, «Zona 7») |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | Tarjetas de seguimiento, «Ver todas las solicitudes», folios recientes |
| 9. Procedimiento | Consulte los indicadores de su zona |
| 10. Validaciones | Alcance aplicado en el servidor |
| 11. Mensajes de error | Aviso con «Reintentar» si la carga falla |
| 12. Resultado esperado | Indicadores de la zona |
| 13. Pantalla siguiente | Solicitudes o Seguimiento de registros |
| 14. Capturas | `Z01_dashboard_zona7.png` |

![Inicio de la zona](../capturas/Z01_dashboard_zona7.png)

## 2. Solicitudes de la zona

| Elemento | Descripción |
|---|---|
| 1. Nombre | Solicitudes |
| 2. Perfil autorizado | Coordinación regional |
| 3. Objetivo | Consultar las solicitudes de su zona |
| 4. Ruta | `/coordinacion/solicitudes` |
| 5. Requisitos previos | Sesión de coordinación regional |
| 6. Campos visibles | Filtros y tabla iguales a los de la bandeja nacional |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Limpiar filtros», orden, paginación, acceso al detalle |
| 9. Procedimiento | Filtre y abra la solicitud |
| 10. Validaciones | Solo solicitudes de su zona |
| 11. Mensajes de error | «No hay solicitudes con los criterios seleccionados.» |
| 12. Resultado esperado | Lista de su zona |
| 13. Pantalla siguiente | Detalle de la solicitud |
| 14. Capturas | `Z02_bandeja_zona7.png` |

![Bandeja de la zona](../capturas/Z02_bandeja_zona7.png)

## 3. Detalle de la solicitud y visor documental

| Elemento | Descripción |
|---|---|
| 1. Nombre | Solicitud {folio} |
| 2. Perfil autorizado | Coordinación regional (solo su zona) |
| 3. Objetivo | Consultar el expediente y sus documentos |
| 4. Ruta | `/coordinacion/solicitudes/{folio}` |
| 5. Requisitos previos | Solicitud de su zona |
| 6. Campos visibles | Los del detalle nacional |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Ver» (visor con «Pantalla completa», «Descargar» y «Cerrar ✕»), «← Volver a Solicitudes» |
| 9. Procedimiento | Revise la información y abra los documentos |
| 10. Validaciones | Solo lectura; documentos solo de solicitudes enviadas |
| 11. Mensajes de error | Solicitud de otra zona: «404 Not Found» |
| 12. Resultado esperado | Consulta del expediente |
| 13. Pantalla siguiente | Solicitudes |
| 14. Capturas | `Z03_expediente_zona7.png`, `Z04_fuera_de_zona.png` |

![Expediente de la zona](../capturas/Z03_expediente_zona7.png)

![Expediente de otra zona](../capturas/Z04_fuera_de_zona.png)

## 4. Seguimiento de registros de la zona

| Elemento | Descripción |
|---|---|
| 1. Nombre | Seguimiento de registros |
| 2. Perfil autorizado | Coordinación regional |
| 3. Objetivo | Consultar el avance de las personas de su zona |
| 4. Ruta | `/coordinacion/seguimiento` y `/coordinacion/seguimiento/{usuario}` |
| 5. Requisitos previos | Sesión de coordinación regional |
| 6. Campos visibles | Filtros, tabla y detalle iguales a los nacionales, limitados a su zona |
| 7. Campos obligatorios | No aplica |
| 8. Botones y acciones | «Limpiar filtros», detalle de cada persona, «← Volver a Seguimiento» |
| 9. Procedimiento | Filtre y abra el detalle |
| 10. Validaciones | Solo personas de su zona; «Avance» sin contar el envío |
| 11. Mensajes de error | Persona de otra zona: página no encontrada |
| 12. Resultado esperado | Seguimiento de la zona |
| 13. Pantalla siguiente | Detalle del seguimiento |
| 14. Capturas | `Z05_seguimiento_zona7.png` |

![Seguimiento de la zona](../capturas/Z05_seguimiento_zona7.png)
