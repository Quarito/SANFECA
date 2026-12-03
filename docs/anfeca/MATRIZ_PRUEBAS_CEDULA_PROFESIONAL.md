# Matriz de pruebas · cédula profesional

Entorno real: PHP **8.3.6** (no 8.3.37), PostgreSQL **16.15**, esquema institucional de 38 tablas, datos ficticios (`*@lab.invalid`), Chromium. `#` = identificador de la verificación en la evidencia. Pruebas automatizadas de laboratorio con el kernel de Laravel (HTTP real, instancia nueva por petición) + Chromium para la interfaz. PHPUnit no se ejecutó (no se recibió `tests/` con dependencias de desarrollo).

Resultados: bandera de declaración activa **69/69**; bandera inactiva **63/63**.

| ID | Escenario | Resultado esperado | Resultado obtenido | Estado | Evidencia | Observaciones |
|---|---|---|---|---|---|---|
| 1 | Primera vez, solo licenciatura | Un campo; sin segunda fila ni cédula | 1 fila, cédula 0012345 | Aprobado | pruebas_bandera_activa.txt #1; captura 01 | Bandera activa |
| 2 | Primera vez, licenciatura y posgrado | Dos filas, cada una con su número | filas nivel 1 y 3 con sus números | Aprobado | #2/5; captura 02/03 |  |
| 3 | Cédula de origen obligatoria | Rechazo sin número | Mensaje esperado; sin filas | Aprobado | #12; captura 04 (servidor) |  |
| 4 | Cédula último grado obligatoria | Rechazo sin número | Mensaje esperado | Aprobado | #13 |  |
| 5 | Guardado de ambos números | En pees_cedula de su fila | OK | Aprobado | #2/5 |  |
| 6 | Recuperación tras recargar | Valores desde PostgreSQL | OK (instancia y sesión nuevas) | Aprobado | #6/7; captura 05 |  |
| 7 | Recuperación tras cerrar sesión e ingresar | Valores recuperados | OK en Chromium con inicio de sesión real | Aprobado | captura 05 |  |
| 8 | Edición antes de autorizar | Actualiza la misma fila | OK, recorte de espacios | Aprobado | #8/18; capturas 06/06b |  |
| 9 | Cambio de estudio antes de autorizar | No traslada el número | Servidor exige número; Vue limpia el campo; fila nueva con su número | Aprobado | #9a/9b/9c; captura 11 |  |
| 10 | Conservación de archivos | Rutas pees_url_* intactas | OK | Aprobado | #10/11, #9c |  |
| 11 | Conservación de otros datos | Institución y demás intactos | OK | Aprobado | #10/11 |  |
| 12-13 | Guardar sin cédula (origen / último) | Rechazo | OK | Aprobado | #12, #13 |  |
| 14-15 | Autorizar sin cédula (origen / último) | Rechazo; sin evento FA | OK | Aprobado | #14/15, #15 |  |
| 16 | Más de 20 caracteres | Mensaje de longitud | OK; 20 exactos se aceptan | Aprobado | #16, #16b/20d |  |
| 17-18 | Vacío / solo espacios / espacios accidentales | Rechazo / recorte | OK | Aprobado | #17a/b, #8/18 |  |
| 19 | Ceros iniciales | Conservados | OK (0012345) | Aprobado | #19 |  |
| 20 | Formatos no permitidos | Rechazo | OK (espacio interno, símbolos, arreglo, guion) | Aprobado | #20, #20a-c |  |
| 21 | Validación solo cuando aplica | Escenario 1 no exige ni acepta la del último grado | OK | Aprobado | #21 |  |
| 22-23 | Autorización exitosa; números visibles | Evento FA; modo consulta | OK | Aprobado | #22, #23; captura 07 |  |
| 24 | Edición tras autorizar desde interfaz | Sin <input> | OK (sin input en el DOM) | Aprobado | captura 07 |  |
| 25 | POST manipulado tras autorizar | Rechazo; sin cambios | OK | Aprobado | #24/25, #25b |  |
| 26 | Solicitud enviada | Sin modificación | OK | Aprobado | #26, #43e |  |
| 27 | Registro de otra persona | Sin efecto | OK | Aprobado | #27 | Prueba por inyección de parámetros; no hay ruta con id de persona |
| 28 | Concurrencia guardado/autorización | Serialización consistente | OK en ambos órdenes (procesos simultáneos) | Aprobado | #28-autorizar/guardar | Una corrida por orden |
| 29 | Reversión ante fallo | Sin guardado parcial | OK | Aprobado | #29 |  |
| 30 | Refrendo con números | Se recuperan y protegen | OK | Aprobado | #30, #30b; captura 09 |  |
| 31-32 | Refrendo con cédula faltante (origen / último) | Completable, misma fila | OK | Aprobado | #31, #31/32 |  |
| 33-34 | Títulos y documentos protegidos | Intactos; sustitución prohibida | OK | Aprobado | #33/34, #34 |  |
| 35-36 | Histórico y vigencia | Sin cambios | Datos idénticos antes/después | Aprobado | #35/36 | Prueba de datos; el código no toca esas rutas |
| 37-38 | Autorizada / enviada sin número | Consulta sin error; «No registrado» | OK | Aprobado | #37, #38; captura 08 |  |
| 39 | Continuación de autorizadas | Sigue a documentos | OK | Aprobado | #39, #39b |  |
| 40-41 | Avance y estado | Sin cambios | Etapa completa; enviada sigue enviada | Aprobado | #40, #40b, #41 |  |
| 42 | Acuse previo | Descarga PDF | OK | Aprobado | #42 |  |
| 43 | Flujo primera vez hasta envío | Envío y acuse | OK | Aprobado | #43a-e |  |
| 44 | Flujo refrendo hasta envío | Envío y acuse | OK | Aprobado | #44a-e | Refrendo sin artículo 13/14 |
| 45 | Acuse | PDF | OK | Aprobado | #43c, #44c | Sin cambios de código; Dompdf probado con PHP 8.3.6, no bajo PHP-FPM institucional |
| 46 | Catálogos académicos | Responden | OK | Aprobado | #46, #46b |  |
| 47 | Alta manual de títulos | Funciona | OK | Aprobado | #47 |  |
| 48 | Selección de institución | Funciona | OK | Aprobado | #48 |  |
| 49 | Documentos probatorios | Funcionan | OK (carga y envío) | Aprobado | #43a, #44a |  |
| 50 | Validaciones de convocatoria | Se conservan | Rama positiva ejercida (middleware en POST); rama negativa no ejecutada | No ejecutado (parcial) | — | Sin cambios de código |
| 51 | Lógica de artículos 13/14 | Se conserva | No se ejecutó refrendo por artículo 13/14 | No ejecutado | — | Sin cambios de código en esa lógica |
| 52 | Bloqueo de formación | Se conserva | OK | Aprobado | #24/25, #23, captura 07 |  |

**No ejecutado:** PHP 8.3.37 y PostgreSQL 18.6; instalación sobre una copia del paquete 1.0.4 real; rama negativa de convocatoria; refrendo por artículo 13/14; PHPUnit.
