# Fase 18.1 · Informe de causa raíz, evidencia de actualización 1.0.9 → 1.1.0 y procedimiento

## 1. Causa raíz (lo comprobado y lo no comprobado)
* **Comprobado en laboratorio (reproducción sobre el código 1.0.9 real, `6f12a35`)**: cuando el alta administrativa falla después de escribir el vínculo técnico (p. ej. el rol `admin` sin la asignación `admin_tecnico`, que el 1.0.9 exige al verificar el acceso), PostgreSQL se revierte (0 usuarios) pero el JSON `admin_tecnico/cuenta_<id>.json` queda, y la activación aparece **cerrada**. El script `up_109_prep.php` lo reproduce sobre el release 1.0.9 desplegado.
* **No comprobado**: que esta haya sido la causa exacta en producción. No se asume que el privilegio `admin_tecnico` esté (o no) asignado en producción; con 1.1.0 la aplicación lo verifica antes de escribir y, si falta, lo informa (`rol_admin_sin_privilegio`) sin alterar catálogos.

## 2. Qué resuelve 1.1.0 en una instalación que ya quedó bloqueada
Instalación con vínculo huérfano de 1.0.9 + autorización original vencida + autorización renovada incorporada al TAR:
1. Al iniciar con la autorización renovada se **archiva** la ventana de la anterior (`ventanas_previas.json`); no se reinicia ni se extiende ninguna.
2. El vínculo huérfano se **resguarda** (nunca se borra) solo si: firma RSA válida, HMAC válido, no revocado, origen de esta instalación, usuario inexistente, sin marca de cierre ni cuenta administrativa, `vinculado` dentro de su ventana archivada **y** evidencia independiente de intento fallido (el identificador ya se consumió en la secuencia de `usuario`; con testigo de transacción solo vale `aborted`). La mera ausencia de la cuenta **no** basta. Cualquier duda → denegación con diagnóstico.
3. La cuota/enlaces de la autorización anterior no condicionan a la nueva.
4. La persona solicita una liga (30 min) desde el navegador, recibe el correo, completa el alta (identificador **nuevo**), inicia sesión y la activación queda cerrada de forma definitiva. Una activación legítimamente concluida **no se reabre** con ninguna autorización nueva.

## 3. Evidencia de la actualización (laboratorio; `pruebas_f181_actualizacion.sh`, 25/25)
Release 1.0.9 (código `6f12a35`, vendor propio) con storage persistente compartido, `.env`/APP_KEY y PostgreSQL existentes; expediente ficticio con documentos; evaluación histórica; acuse centinela. Pasos: (1) activación fallida reproducida; (2) vencen liga y autorización (el laboratorio solo puede **simular** el paso del tiempo desplazando las marcas); (3) autorización renovada (id nuevo) incorporada al TAR con `incorporar_en_paquete.sh`; (4) release 1.1.0 nuevo apuntando al mismo storage y `.env`; (5) navegador: recuperación, liga nueva, correo, alta, login, facultades, Reportes (nacional/regional, XLSX), evaluación sin Excel (422), con Excel (200), indicadores; (6) reinicio del servidor y verificación posterior. `.env` y APP_KEY sin cambios (SHA-256), acuse y evaluación histórica intactos, catálogos sin cambios.

## 4. Procedimiento para quien despliega (sin pasos manuales)
1. El TAR institucional ya trae `config/anfeca_institucional.php` con la llave pública y la autorización firmada **incorporadas antes de la entrega** (`incorporar_en_paquete.sh`, equipo institucional, fuera de línea; ver `03_PROCEDIMIENTO_INCORPORACION_AUTORIZACION.md`). Quien despliega solo despliega el TAR: sin generar llaves, sin firmar, sin copiar archivos adicionales, sin editar JSON, sin comandos especiales.
2. Si la autorización de 24 h vence antes de usarse: la institución emite **otra con identificador nuevo en minúsculas** y repite la incorporación; no se extiende automáticamente.
3. Si falta la asignación institucional `admin_tecnico` al rol `admin`, la pantalla/Diagnóstico lo indican; la asignación la realiza la institución (la aplicación nunca inserta roles ni privilegios).
