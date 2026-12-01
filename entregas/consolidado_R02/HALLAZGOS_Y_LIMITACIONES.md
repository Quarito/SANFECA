# Hallazgos pendientes y limitaciones reales (R02)

1. **Formación académica es por persona, no por solicitud** (`persona_estudio_profesional`; el código ya lo documenta: «sin historial documental por solicitud»). En un refrendo, el expediente de coordinación mostrará las referencias vigentes de la persona, no necesariamente las presentadas en ese folio. No hay relación solicitud↔estudio en el modelo; no se infirió ninguna. Impacto para EXP-11 y ADMIN-001 (sustitución documental).
2. **Archivos de probatorios sin columna de ruta**: la ubicación se deriva de la PK (`{carpeta}/{SOLI}/{SOCU}.ext`). Si el archivo falta en disco, solo queda la fila: ahora se informa «No disponible».
3. **Enviada con obligatorio faltante** puede ocurrir por datos históricos o pérdida de archivos; R02 lo informa con un aviso y no modifica registros. Causa en 8097 por determinar con datos reales.
4. **Catálogos reales de 8097** sin confirmar (consulta de solo lectura en `MATRIZ_CORRESPONDENCIA_POSTGRESQL.md`). El informe previo hablaba de 7 documentos y 3 estados; el código necesita 5 documentos probatorios/enlace y «Entregado»/«Sustituido»: si faltan, el módulo de solicitantes ya los rechazaría, por lo que se espera que 8097 los tenga.
5. **EXP-01** (coordinación regional) y **COORD-019…026** siguen pendientes de decisión institucional (`INFORME_DECISIONES_PENDIENTES.md`).
6. **Pruebas**: PHP 8.3.6 y PostgreSQL 16 en laboratorio; PHP 8.3.37 / 8.5.12 y PostgreSQL 18.6 sin ejecutar; Chromium no repetido en R02; flujo completo de solicitantes y PHPUnit sin ejecutar.
7. **Menú**: las opciones sin ruta conservan el tooltip «Opción aún no disponible» (no es referencia a fases).
8. **Acuse**: sin cambios; su generación depende de Dompdf y de los directorios temporales ya resueltos en el módulo de solicitantes; no probado bajo PHP-FPM institucional.
