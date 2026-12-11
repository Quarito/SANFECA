# Validación del despliegue y recuperación ante fallos

## Validación posterior a la instalación (sin comandos para el responsable de producción)
1. Abrir `https://certificacion.anfeca.unam.mx/activacion-admin/recuperar-cuenta`: debe mostrar el formulario (si muestra «no habilitada», el TAR no trae una autorización válida: **no es un error de operación**, es un TAR mal empaquetado → reemitir).
2. La persona autorizada captura su correo institucional → recibe la liga → fija su contraseña → inicia sesión con su identificador administrativo → entra a Administración técnica.
3. Superusuario, coordinadores y solicitantes deben seguir funcionando como antes (sesiones, solicitudes, documentos y expedientes se conservan; el TAR no toca `.env`, base de datos ni `storage`).

## Fallos y recuperación
| Situación | Comportamiento |
|---|---|
| No llega el correo | La cuota no se consume; se puede solicitar otra liga de inmediato (límite 1/min, 5/h). Si persiste: revisar el correo saliente de la institución. |
| Liga vencida / sustituida / usada | Mensaje claro; se solicita otra liga mientras la autorización siga vigente. |
| Interrupción del servidor durante el alta | Antes del COMMIT: se reconcilia solo (resguardo del vínculo huérfano) y la misma autorización sirve. Después del COMMIT: se cuenta como consumida y la contraseña nueva ya sirve. |
| Autorización vencida | Pantalla «no habilitada»: la institución emite otra y reempaqueta. |
| Cuenta cambiada tras emitir (id/persona/rol distinto) | Se rechaza; la autorización debe reemitirse con la identidad real vigente. |

## Limitaciones declaradas
- La prueba de despliegue es **equivalente** en ambiente aislado (release nuevo con el código del TAR, vendor/.env/storage del laboratorio, servidor `php -S`); **no** reproduce `despliega-app` ni valida su comportamiento interno.
- Laboratorio: PHP 8.3.6, PostgreSQL 16.15, Node 22, Laravel 13.42. **No probado** en PHP 8.3.37/8.5.12 ni PostgreSQL 18.6: no se declara compatibilidad; las verificaciones de plataforma (`verificar_plataforma.php`) se ejecutan en el servidor institucional.
- B15 (fallo real de escritura por permisos) no es reproducible como root en el laboratorio; se cubre parcialmente con B16 (rollback). 
- `pruebas_alta_independiente_qa.php`/`_http_pg.php` están ancladas por huella al commit 1.1.0 y a PHP 8.3.37/8.5.12: no aplican a este candidato (**NO EJECUTADO**); sus escenarios se cubren con `pruebas_f111_alta_autonoma.php`.
- La ruta de alta (Escenarios A/B) en producción requiere la política firmada de `c0b9b9a2` (`--politica`); con la raíz sintética solo se puede probar la ruta QA.
