# Fase 18 · Limitaciones y pendientes reales

* **Aceptación institucional pendiente**: toda la evidencia es de laboratorio (PHP 8.3.6, PostgreSQL 16.15, Node 22, Laravel 13.42; `composer check-platform-reqs` sin fallas). No se probó PHP 8.5.12 ni PostgreSQL 18.6, ni Apache/PHP-FPM/SELinux reales: **BLOCKED** por no disponer del entorno. No se intervino en producción ni en 8097.
* **Autorización real**: no está en el repositorio ni se probó; las pruebas usan llaves y autorizaciones ficticias. Debe incorporarse con `incorporar_en_paquete.sh` (ver 03).
* **SMTP**: solo transporte de laboratorio; el SMTP institucional no se acredita. Los fallos de envío se registran sin consumir cuota.
* **Archivos `.xls`**: se rechazan por seguridad (no verificables sin un intérprete); solo `.xlsx`.
* **Sin soporte en el modelo** (no inventado): consecutivo/folio de evaluación, filtro por situación de la evidencia Excel, convocatoria en registros sin solicitud.
* **Evaluaciones históricas**: no se modifican ni se les fabrica evidencia; se informan como «Evaluación histórica sin evidencia Excel». Sin regularización masiva.
* **Superusuario técnico (Escenario B)**: implementado y probado en laboratorio; el despliegue institucional lo usa solo si no existe el rol `admin` con `admin_tecnico`. Sin aceptación institucional aún.
* **Evidencias**: el almacén privado debe estar en el volumen persistente (bind mount de 8097); las evidencias no viajan en el TAR.
* **Tamaño de carga**: `ANFECA_EVIDENCIA_MAX_BYTES` (10 MB) debe ser ≤ `upload_max_filesize`/`post_max_size` de PHP y los límites de Apache; no se modificaron.
