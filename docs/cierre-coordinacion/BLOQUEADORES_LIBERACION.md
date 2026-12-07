# Bloqueadores para liberar

1. Sin validación en 8097 ni en el servidor institucional (PHP 8.3.37, PostgreSQL 18.6).
2. Decisión institucional sobre `cert_id_evaluacion` NOT NULL (sin ella la transferencia no opera).
3. Aprobación formal del almacenamiento privado provisional y de su respaldo.
4. Recuperar o reescribir `public/js/coordinacion-validaciones.js` (referenciado por el layout de 8097; no enlazado aquí).
5. Recompilar con Node 24.22.1 / npm 11.19.1 (aquí Node 22.23.5 / npm 10.9.9).
6. Confirmar con SMTP real el correo de ligas de activación.
7. Observaciones académicas 004/005 y evidencia institucional de artículos 13/14 históricos.
8. Definir operación de `conciliarPendientes()` (procedencia y correcciones).
9. Evaluaciones, dictámenes y actas: reglas pendientes del superusuario.
