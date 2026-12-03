# Viabilidad de la revisión documental académica desde coordinación (OBS-106-004/005)

**Conclusión: no implementada.** Se verificó la alternativa «asociación bajo demanda» contra el modelo y contra todos los consumidores de `solicitud_documento`. La estabilidad del sistema en producción tiene prioridad (regla PROD-SOL-001); se conservan Ver y Sustituir.

## Consumidores de `solicitud_documento` / `estado_solicitud_documento` revisados
`DocumentosPdm` (guardar, vigentes, probatorios, ruta), `DocumentosAplicables`, `RevisionDocumental`, `SustitucionDocumental`, `CorreccionModalidad` (token de modalidad = hash de todas las filas del trámite; actualización de la liga de la constancia), `ExpedienteController`. Hallazgos:
- `probatorios()` y los acuses solo leen los campos de `PROBATORIOS`; `vigentes()` devolvería además las claves académicas, pero ningún consumidor itera todas las claves. Agregar filas académicas **no alteraría** conteos, requeridos, acuses ni seguimiento, pero **sí cambiaría el token de modalidad** y el contenido de `vigentes()` que usan los solicitantes.
- El catálogo `estado_documento` de 8097 solo tiene Entregado, Rechazado y Validado (no existe «Sustituido»): cada versión necesitaría su propia fila (la «vigente» sería la más reciente), lo que obliga a registrar una fila **también en cada sustitución**.

## Impedimento exacto
1. En el modelo institucional la identidad de una versión de documento es la **llave primaria de `solicitud_documento`**, y su archivo se localiza por convención `{carpeta}/{SOLI_ID}/{SOCU_ID}.pdf` (`DocumentosPdm::rutaDe`, `SustitucionDocumental`). Los PDF académicos se localizan por la ruta guardada en `persona_estudio_profesional.pees_url_titulo / pees_url_cedula`, compartida por la persona entre trámites.
2. Para que una revisión quede ligada a *ese* PDF sin duplicarlo solo hay dos vías: (a) copiar o mover el archivo a `{SOCU_ID}.pdf` (**duplica PDF**, prohibido) o (b) guardar la ruta o su huella en `sodo_url` / `esdo_observacion` (**usa columnas con otro propósito** y es una persistencia alternativa de la identidad). Sin esa liga, una aprobación podría acreditar un PDF distinto si `pees_url_*` cambia por otra vía, que es exactamente lo que se debe evitar.
3. `RevisionDocumental` exige que la versión tenga archivo `{SOCU_ID}.ext` recuperable; habría que reescribirla para aceptar rutas por persona (modifica un servicio crítico en la ventana de entrega).

## Decisión pendiente (institucional)
Autorizar una de: (A) registrar una fila de `solicitud_documento` por versión académica con el PDF copiado a su convención (duplicación controlada de PDF), o (B) autorizar expresamente el uso de `sodo_url` para la ruta del PDF académico. Hasta entonces no se escribe nada en esas tablas desde el expediente.
