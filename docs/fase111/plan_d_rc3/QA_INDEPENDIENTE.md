# RC3 — QA independiente (NO APTO para producción)
Base: 3f299006b0a9b081a2ab0a38c0e0e01344f9314c. No se modifica el código operativo.
## Correcciones
- SHA-256 obligatorio; comparar contra huella publicada por canal confiable.
- No DROP DATABASE en banco. Destinos únicos certificacion_anfeca_qa_pd_<16 hex>; verificar identificador de clúster QA autorizado independientemente (ANFECA_QA_CLUSTER_ID). Plantilla protegida certificacion_anfeca_copia_plan_d, nunca base activa. BANCO_PLANTILLA obligatorio para PASS. Bases creadas se conservan para auditoría; limpieza posterior controlada.
- Comparar multiconjunto de huellas fuera del núcleo y claves del núcleo; exigir 38 tablas y evidencias completas; rechazar almacén vacío.
## Pendientes bloqueantes
No se ha ejecutado el banco modificado en PostgreSQL real. Verificar identidad y procedencia de plantilla, concurrencia y consistencia del snapshot, claves compuestas, exactitud de campos autorizados, auditoría y mínimos privilegios. Comparar todas las tablas en un snapshot consistente, antes de preparar fixtures y después del despliegue. No declarar garantía de producción con datos sintéticos. SMTP real, despliega-app, PHP 8.3.37/8.5.12 y PostgreSQL 18.6 pendientes. Tres suites heredadas con fallas requieren resolución.
## Depuración
Conservar main, ramas activas, referencias de producción y bases históricas de recuperación. Solo retirar referencias plenamente integradas tras verificar ancestry, PRs y etiquetas de respaldo; eliminar ramas no reduce necesariamente objetos históricos. No reescribir historial ni borrar evidencias de aceptación. No eliminar bases ni archivos del servidor. Medir objetos grandes, artefactos y redundancias antes de limpiar. El repositorio se reporta público: revisar acceso institucional y ausencia de datos personales o secretos antes de agregar evidencias.
