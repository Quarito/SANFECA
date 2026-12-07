# Bloqueadores y pendientes (1.0.6)

1. Validación en el servidor institucional (PHP 8.3.37, PostgreSQL 18.6) y recompilado con Node 24.22.1 / npm 11.19.1 (aquí Node 22.23.5).
2. `certificado.cert_id_evaluacion` NOT NULL en la estructura vigente: la transferencia se omite en silencio y deja traza «omitida_estructura» hasta una decisión institucional (no se altera el esquema ni se inventan evaluaciones).
3. Aprobación y respaldo del almacén privado auxiliar (procedencia, auditoría de correcciones, trazas de transferencia, incidencias, confirmaciones).
4. Confirmación Sí/No y avisos internos: **apagados** hasta contar con el superusuario operativo.
5. Evaluaciones, dictámenes, emisión y actas: sin reglas (pantalla preliminar conservada).
6. Observaciones académicas 004/005; criterio de artículos 13/14 históricos (falta de evidencia ≠ «no aplica»).
7. Excepciones de scripts en Blade inventariadas (control de sesión, cierre de acuse y aviso de formación del solicitante, vista previa, Evaluaciones preliminar): ver `INVENTARIO_ARQUITECTURA.md`.
8. SMTP real para la liga de activación de coordinadores (probada con transporte simulado).
9. Operación del reintento: `php artisan anfeca:reintentar-transferencias` y `anfeca:conciliar-pendientes` (sin programar).
