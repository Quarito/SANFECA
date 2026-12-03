
## INC-TEC-001 — Prevencion de errores de integracion

Fecha servidor: 2026-12-01T16:22:10-08:00
Fecha Mexico: 2026-12-01T18:22:10-06:00

Incidente:
R02 detenido por ancla Blade duplicada: @if ($rev).

Causa:
Se asumio que la condicion aparecia una sola vez.
La plantilla contenia dos apariciones.

Impacto:
Retraso de integracion.
Sin afectacion al codigo activo ni a PostgreSQL.

Reglas obligatorias:
1. Inspeccionar el codigo real antes de generar modificaciones.
2. Comprobar todas las anclas y su contexto antes de escribir.
3. Validar integralmente el candidato antes del despliegue.
4. Proteger las modificaciones locales previamente aprobadas.
5. Verificar atributos, variables, metodos y relaciones existentes.
6. Validar PHP, Blade y recursos compilados cuando corresponda.
7. Utilizar exclusivamente los catalogos institucionales.
8. No repetir procedimientos concluidos satisfactoriamente.
9. Documentar incidencias, causas y acciones preventivas.
10. Ejecutar pruebas funcionales y de regresion.
11. No declarar una funcionalidad validada solo por HTTP 200.
12. Aplicar estas reglas a futuras entregas propias y de Claude.

Estado:
Medida preventiva establecida.
Validacion de R02 pendiente de concluir.


## INC-TEC-001 — Prevencion de errores de integracion

Fecha servidor: 2026-12-01T16:22:39-08:00
Fecha Mexico: 2026-12-01T18:22:39-06:00

Incidente:
R02 detenido por ancla Blade duplicada: @if ($rev).

Causa:
Se asumio que la condicion aparecia una sola vez.
La plantilla contenia dos apariciones.

Impacto:
Retraso de integracion.
Sin afectacion al codigo activo ni a PostgreSQL.

Reglas obligatorias:
1. Inspeccionar el codigo real antes de generar modificaciones.
2. Comprobar todas las anclas y su contexto antes de escribir.
3. Validar integralmente el candidato antes del despliegue.
4. Proteger las modificaciones locales previamente aprobadas.
5. Verificar atributos, variables, metodos y relaciones existentes.
6. Validar PHP, Blade y recursos compilados cuando corresponda.
7. Utilizar exclusivamente los catalogos institucionales.
8. No repetir procedimientos concluidos satisfactoriamente.
9. Documentar incidencias, causas y acciones preventivas.
10. Ejecutar pruebas funcionales y de regresion.
11. No declarar una funcionalidad validada solo por HTTP 200.
12. Aplicar estas reglas a futuras entregas propias y de Claude.

Estado:
Medida preventiva establecida.
Validacion de R02 pendiente de concluir.


## COORD-027 — Compactacion visual

Fecha: 2026-12-01T18:26:26-06:00

Reglas obligatorias de interfaz:

- Minimizar scroll vertical y horizontal.
- Aprovechar el ancho disponible.
- Reducir alturas, margenes y rellenos innecesarios.
- Priorizar distribuciones horizontales.
- Evitar scroll anidado.
- Mantener tablas compactas con fuente de 13 px.
- Conservar informacion completa y legible.
- Mantener diseno adaptable al ancho de pantalla.
- Optimizar la visualizacion al 100% de zoom.
- Respetar los disenos aprobados del expediente y seguimiento.
- No modificar reglas funcionales por ajustes visuales.


## EXP-23 — Expediente completo para cotejo

Fecha: 2026-12-01T18:49:03-06:00

- Primera implementacion del sistema institucional ANFECA.
- Todos los solicitantes deben integrar su expediente para cotejo.
- Los refrendos tambien presentan documentacion academica aplicable.
- El certificado historico no sustituye los documentos.
- Liga de evidencias obligatoria exclusivamente en certificacion inicial.
- Refrendos por articulo: documentos que acrediten el supuesto.
- Ningun envio con requisitos obligatorios pendientes.
- Coordinacion debe reflejar las reglas del solicitante.
- No duplicar documentos por diferencias de denominacion.
- No alterar solicitudes previamente enviadas.
- No modificar la estructura ni los catalogos de PostgreSQL.


## CAL-PKG-001 - Empaquetado institucional

Las auditorias y pruebas extraordinarias se realizan
en ambientes de desarrollo antes del cierre del TAR.

El aplicativo entregado no incorpora diagnosticos,
scripts de pruebas ni validaciones extraordinarias.

Se conserva el procedimiento institucional anterior
de despliegue, permisos, dependencias y empaquetado.

La conexion PostgreSQL remota y el archivo .env
de produccion permanecen intactos.


## REF-HIST-001 - Proteccion del historico

La tabla historico_certificado permanece en solo lectura.

Las solicitudes no equivalen a certificados otorgados.

Las correcciones acreditadas se gestionaran mediante
las tablas operativas existentes, previa validacion
de identidad, correspondencia y trazabilidad.

No se permiten evaluaciones ficticias, duplicados,
nuevas tablas, columnas ni relaciones.


## CAL-020 - Proteccion del modulo solicitante

REGLA OBLIGATORIA Y PERMANENTE.

1. El desarrollo administrativo no debe modificar
   el comportamiento ni los permisos del solicitante.

2. La edicion administrativa corresponde exclusivamente
   al superusuario nacional.

3. El solicitante no interviene en las correcciones
   administrativas de solicitudes enviadas.

4. Mantener intactos los controladores, middleware,
   policies, modelos, vistas y servicios del solicitante.

5. Las operaciones administrativas deben implementarse
   en controladores y servicios independientes.

6. Las rutas nuevas deben pertenecer exclusivamente
   al modulo de coordinacion.

7. Conservar las 45 rutas protegidas originales.

8. Verificar la linea base de 215 archivos protegidos
   antes y despues de cada intervencion.
   Cualquier adicion administrativa a routes/web.php
   requiere comprobar por separado que solo agrega
   rutas de coordinacion y conserva las rutas originales.

9. No crear estados, tablas, atributos, llaves,
   relaciones, roles ni privilegios adicionales.

10. No desplegar cambios administrativos sin pruebas
    funcionales de autorizacion y no regresion.

11. Las pruebas con escrituras deben realizarse
    exclusivamente en ambientes aislados.

12. No realizar pruebas extraordinarias en produccion.

13. No modificar datos compartidos de una persona
    sin comprobar el impacto sobre otros expedientes.

14. Conservar el folio, fecha de envio, compromiso
    y antecedentes de cada solicitud.

15. Registrar respaldos, diferencias, SHA256,
    pruebas y evidencias en cada intervencion.

Linea base:
CAL020_3_20261202_115815

Validacion funcional parcial:
CAL020_4_1_20261202_120210

Resultado:
215 archivos protegidos.
45 rutas originales identicas.
30 comprobaciones satisfactorias.
3 escenarios pendientes de laboratorio.


## CAL-021 - No duplicacion de registros

Regla obligatoria indicada por el usuario.

Priorizar UPDATE en correcciones administrativas.
No crear registros duplicados ni valores artificiales.
No introducir estados ni valores de catalogo.
No modificar roles ni privilegios.

En PAGO:
Conservar pago_id_pago y pago_id_solicitud.
Actualizar exclusivamente pago_url_comprobante.
Rechazar asociaciones ambiguas.
No incrementar el numero de pagos por sustitucion.

Excepcion documental autorizada:
Cada PDF sustituido conserva su version anterior.
Registrar una nueva identidad documental y su estado
inicial existente, sin inventar estados adicionales.

Las pruebas funcionales deben verificar cardinalidad
antes y despues de cada operacion administrativa.

