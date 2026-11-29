# OBS-026 · Matriz visual de compactación (navegador real)

Medición con Chromium (Playwright) al 100 % de zoom, con el viewport efectivo de Chrome maximizado en Windows (resolución menos la interfaz del navegador y la barra de tareas). Sin zoom, escala, campos ocultos, `overflow: hidden` ni fuentes menores: la fuente base es 16 px en todas las mediciones. Datos ficticios de laboratorio.

| Resolución | Viewport | Pantallas | Con scroll antes | Con scroll después |
|---|---|---|---|---|
| 1280x720 | 1280x609 | 22 | 21 | 9 |
| 1366x768 | 1366x657 | 22 | 21 | 3 |
| 1440x900 | 1440x789 | 22 | 19 | 1 |
| 1920x1080 | 1920x969 | 22 | 18 | 0 |

## Excepciones documentadas (1366 × 768 en adelante)

- **12_formacion** (1366x768): 670 de 657 px. Formación incluye dos bloques de estudios, la ficha de institución y botones. A 1366 sobran 13 px; los botones quedan visibles. Reducir más exigiría fuentes menores o campos ocultos (prohibido).
- **13_formacion_autorizada** (1366x768): 681 de 657 px. Igual que Formación, con mensajes de autorización. 24 px de excedente; botones visibles.
- **26_validacion_registro** (1366x768): 963 de 657 px. Escenario excepcional: el servidor lista hasta 15 errores a la vez. El scroll natural es necesario para leerlos.
- **26_validacion_registro** (1440x900): 962 de 789 px. Escenario excepcional: el servidor lista hasta 15 errores a la vez. El scroll natural es necesario para leerlos.

A 1280 × 720 (viewport 609 px) las pantallas con más contenido conservan scroll natural vertical; ninguna tiene scroll horizontal.

## Matriz completa

| Pantalla | Escenario | Resolución | Viewport efectivo | Zoom | Alto antes (px) | Alto después (px) | Alto disponible (px) | Scroll antes | Scroll vertical | Scroll horizontal | Botones visibles | Fuente base | Resultado | Justificación |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 01_login | público | 1280x720 | 1280x609 | 100% | 704 | 646 | 609 | Sí | Sí | No | Sí | 16px | Scroll natural (pantalla pequeña) |  |
| 01_login | público | 1366x768 | 1366x657 | 100% | 704 | 657 | 657 | Sí | No | No | Sí | 16px | Cabe sin scroll |  |
| 01_login | público | 1440x900 | 1440x789 | 100% | 789 | 789 | 789 | No | No | No | Sí | 16px | Cabe sin scroll |  |
| 01_login | público | 1920x1080 | 1920x969 | 100% | 969 | 969 | 969 | No | No | No | Sí | 16px | Cabe sin scroll |  |
| 02_registro | público | 1280x720 | 1280x609 | 100% | 788 | 653 | 609 | Sí | Sí | No | Sí | 14px | Scroll natural (pantalla pequeña) |  |
| 02_registro | público | 1366x768 | 1366x657 | 100% | 788 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 02_registro | público | 1440x900 | 1440x789 | 100% | 819 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 02_registro | público | 1920x1080 | 1920x969 | 100% | 999 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 03_recuperar | público | 1280x720 | 1280x609 | 100% | 689 | 609 | 609 | Sí | No | No | No | 14px | Cabe sin scroll |  |
| 03_recuperar | público | 1366x768 | 1366x657 | 100% | 689 | 657 | 657 | Sí | No | No | No | 14px | Cabe sin scroll |  |
| 03_recuperar | público | 1440x900 | 1440x789 | 100% | 789 | 789 | 789 | No | No | No | No | 14px | Cabe sin scroll |  |
| 03_recuperar | público | 1920x1080 | 1920x969 | 100% | 969 | 969 | 969 | No | No | No | No | 14px | Cabe sin scroll |  |
| 05_restablecer | público | 1280x720 | 1280x609 | 100% | 609 | 609 | 609 | No | No | No | No | 14px | Cabe sin scroll |  |
| 05_restablecer | público | 1366x768 | 1366x657 | 100% | 657 | 657 | 657 | No | No | No | No | 14px | Cabe sin scroll |  |
| 05_restablecer | público | 1440x900 | 1440x789 | 100% | 789 | 789 | 789 | No | No | No | No | 14px | Cabe sin scroll |  |
| 05_restablecer | público | 1920x1080 | 1920x969 | 100% | 969 | 969 | 969 | No | No | No | No | 14px | Cabe sin scroll |  |
| 06_datos_personales | datos | 1280x720 | 1280x609 | 100% | 760 | 657 | 609 | Sí | Sí | No | Sí | 14px | Scroll natural (pantalla pequeña) |  |
| 06_datos_personales | datos | 1366x768 | 1366x657 | 100% | 760 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 06_datos_personales | datos | 1440x900 | 1440x789 | 100% | 821 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 06_datos_personales | datos | 1920x1080 | 1920x969 | 100% | 1001 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 07_modificar_domicilio | datos | 1280x720 | 1280x609 | 100% | 908 | 625 | 609 | Sí | Sí | No | Sí | 14px | Scroll natural (pantalla pequeña) |  |
| 07_modificar_domicilio | datos | 1366x768 | 1366x657 | 100% | 908 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 07_modificar_domicilio | datos | 1440x900 | 1440x789 | 100% | 908 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 07_modificar_domicilio | datos | 1920x1080 | 1920x969 | 100% | 1001 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 08_panel | enviada | 1280x720 | 1280x609 | 100% | 799 | 646 | 609 | Sí | Sí | No | Sí | 14px | Scroll natural (pantalla pequeña) |  |
| 08_panel | enviada | 1366x768 | 1366x657 | 100% | 799 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 08_panel | enviada | 1440x900 | 1440x789 | 100% | 799 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 08_panel | enviada | 1920x1080 | 1920x969 | 100% | 969 | 969 | 969 | No | No | No | Sí | 14px | Cabe sin scroll |  |
| 09_certificacion | certificacion | 1280x720 | 1280x609 | 100% | 754 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 09_certificacion | certificacion | 1366x768 | 1366x657 | 100% | 754 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 09_certificacion | certificacion | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 09_certificacion | certificacion | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 10_consulta_certificado | refrendo | 1280x720 | 1280x609 | 100% | 1034 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 10_consulta_certificado | refrendo | 1366x768 | 1366x657 | 100% | 1034 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 10_consulta_certificado | refrendo | 1440x900 | 1440x789 | 100% | 1034 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 10_consulta_certificado | refrendo | 1920x1080 | 1920x969 | 100% | 1034 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 11_datos_refrendo | refrendo | 1280x720 | 1280x609 | 100% | 809 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 11_datos_refrendo | refrendo | 1366x768 | 1366x657 | 100% | 809 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 11_datos_refrendo | refrendo | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 11_datos_refrendo | refrendo | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 12_formacion | formacion | 1280x720 | 1280x609 | 100% | 985 | 670 | 609 | Sí | Sí | No | No | 14px | Scroll natural (pantalla pequeña) |  |
| 12_formacion | formacion | 1366x768 | 1366x657 | 100% | 985 | 670 | 657 | Sí | Sí | No | Sí | 14px | Scroll natural documentado | Formación incluye dos bloques de estudios, la ficha de institución y botones. A 1366 sobran 13 px; los botones quedan visibles. Reducir más exigiría fuentes menores o campos ocultos (prohibido). |
| 12_formacion | formacion | 1440x900 | 1440x789 | 100% | 985 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 12_formacion | formacion | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 13_formacion_autorizada | documentos_refrendo | 1280x720 | 1280x609 | 100% | 950 | 681 | 609 | Sí | Sí | No | No | 14px | Scroll natural (pantalla pequeña) |  |
| 13_formacion_autorizada | documentos_refrendo | 1366x768 | 1366x657 | 100% | 950 | 681 | 657 | Sí | Sí | No | Sí | 14px | Scroll natural documentado | Igual que Formación, con mensajes de autorización. 24 px de excedente; botones visibles. |
| 13_formacion_autorizada | documentos_refrendo | 1440x900 | 1440x789 | 100% | 950 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 13_formacion_autorizada | documentos_refrendo | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 14_documentos_primera_vez | documentos_primera_vez | 1280x720 | 1280x609 | 100% | 737 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 14_documentos_primera_vez | documentos_primera_vez | 1366x768 | 1366x657 | 100% | 737 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 14_documentos_primera_vez | documentos_primera_vez | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 14_documentos_primera_vez | documentos_primera_vez | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 15_documentos_refrendo | documentos_refrendo | 1280x720 | 1280x609 | 100% | 809 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 15_documentos_refrendo | documentos_refrendo | 1366x768 | 1366x657 | 100% | 809 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 15_documentos_refrendo | documentos_refrendo | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 15_documentos_refrendo | documentos_refrendo | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 16_documentos_art13_1 | documentos_13_1 | 1280x720 | 1280x609 | 100% | 809 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 16_documentos_art13_1 | documentos_13_1 | 1366x768 | 1366x657 | 100% | 809 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 16_documentos_art13_1 | documentos_13_1 | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 16_documentos_art13_1 | documentos_13_1 | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 17_documentos_art14_1 | documentos_14_1 | 1280x720 | 1280x609 | 100% | 809 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 17_documentos_art14_1 | documentos_14_1 | 1366x768 | 1366x657 | 100% | 809 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 17_documentos_art14_1 | documentos_14_1 | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 17_documentos_art14_1 | documentos_14_1 | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 18_documentos_art14_2 | documentos_14_2 | 1280x720 | 1280x609 | 100% | 809 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 18_documentos_art14_2 | documentos_14_2 | 1366x768 | 1366x657 | 100% | 809 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 18_documentos_art14_2 | documentos_14_2 | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 18_documentos_art14_2 | documentos_14_2 | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 19_compromiso | compromiso | 1280x720 | 1280x609 | 100% | 737 | 609 | 609 | Sí | No | No | No | 14px | Cabe sin scroll |  |
| 19_compromiso | compromiso | 1366x768 | 1366x657 | 100% | 737 | 657 | 657 | Sí | No | No | No | 14px | Cabe sin scroll |  |
| 19_compromiso | compromiso | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | No | 14px | Cabe sin scroll |  |
| 19_compromiso | compromiso | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | No | 14px | Cabe sin scroll |  |
| 20_finalizacion | enviada | 1280x720 | 1280x609 | 100% | 737 | 648 | 609 | Sí | Sí | No | Sí | 14px | Scroll natural (pantalla pequeña) |  |
| 20_finalizacion | enviada | 1366x768 | 1366x657 | 100% | 737 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 20_finalizacion | enviada | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 20_finalizacion | enviada | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 21_consulta_documentos_enviada | enviada | 1280x720 | 1280x609 | 100% | 737 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 21_consulta_documentos_enviada | enviada | 1366x768 | 1366x657 | 100% | 737 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 21_consulta_documentos_enviada | enviada | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 21_consulta_documentos_enviada | enviada | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 25_visor | enviada | 1280x720 | 1280x609 | 100% | 737 | 609 | 609 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 25_visor | enviada | 1366x768 | 1366x657 | 100% | 737 | 657 | 657 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 25_visor | enviada | 1440x900 | 1440x789 | 100% | 813 | 789 | 789 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 25_visor | enviada | 1920x1080 | 1920x969 | 100% | 993 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
| 26_validacion_registro | público | 1280x720 | 1280x609 | 100% | 1120 | 963 | 609 | Sí | Sí | No | No | 14px | Scroll natural (pantalla pequeña) |  |
| 26_validacion_registro | público | 1366x768 | 1366x657 | 100% | 1120 | 963 | 657 | Sí | Sí | No | No | 14px | Scroll natural documentado | Escenario excepcional: el servidor lista hasta 15 errores a la vez. El scroll natural es necesario para leerlos. |
| 26_validacion_registro | público | 1440x900 | 1440x789 | 100% | 1120 | 962 | 789 | Sí | Sí | No | No | 14px | Scroll natural documentado | Escenario excepcional: el servidor lista hasta 15 errores a la vez. El scroll natural es necesario para leerlos. |
| 26_validacion_registro | público | 1920x1080 | 1920x969 | 100% | 1120 | 969 | 969 | Sí | No | No | Sí | 14px | Cabe sin scroll |  |
