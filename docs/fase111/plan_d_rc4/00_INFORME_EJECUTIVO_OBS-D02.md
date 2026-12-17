# ANFECA 1.1.1 · Plan D RC4 — Informe ejecutivo OBS-D02

Rama `integracion/anfeca-1.1.1-plan-d-rc4` (desde `integracion/anfeca-1.1.1-plan-d-obs-e01` @ `001d1c7`). Issue #30. Candidato: `certificacion_anfeca-1.1.1-plan-d-rc4-qa.tar.gz` (QA; **no** es el TAR definitivo de producción).

## 1. Hallazgo y causa raíz
RC3 exigía que el superusuario tuviera la *facultad de emisión* para ver y usar **Altas administrativas**. Esa facultad solo existía por (a) un **emisor inicial** incorporado al armar el TAR (hash en `config/anfeca_institucional.php` o la variable de laboratorio `ANFECA_EMISORES_INICIALES_LAB`) o (b) un **otorgamiento** hecho por un **administrador técnico**. En producción hay un superusuario, **cero** administradores y **cero** emisores ⇒ dependencia circular: para crear al primer administrador técnico hacía falta otro administrador técnico. Las pruebas del RC3 la ocultaban porque preparaban el emisor por variable de entorno (solo `local`/`testing`).
Se demostró con la prueba principal sobre el **TAR RC3 en producción-aislada**: el menú «Altas administrativas» no aparece (`evidencias/control_negativo_rc3_aceptacion.txt`, A2 FALLA).

## 2. Corrección
* **Facultad por rol** (`FacultadEmision`): el superusuario nacional legítimo (rol superusuario, alcance nacional, cuenta habilitada, persona activa, sin revocación de cuenta) tiene la facultad **desde su primer inicio de sesión**. *Ausencia de registro = facultad por rol, nunca revocación.* No requiere administrador previo, otorgamiento, configuración, hashes, identificadores fijos ni variables de entorno.
* **Retirados por completo** los emisores iniciales: `emisores_iniciales_b64`, `iniciales()`, `ANFECA_EMISORES_INICIALES_LAB`, `--emisor-inicial` del empaquetador (que ahora solo conserva la llave pública histórica con `--solo-llave`).
* **Revocaciones y rehabilitaciones coherentes** (sin escalamiento y sin dependencia circular):
  | Situación | Comportamiento |
  |---|---|
  | Primer acceso tras instalar | Facultad por rol; no se crea ningún registro |
  | Retiro por administrador técnico (otra persona) o **renuncia** | Entrada `retirada` en el registro privado (MAC); **prevalece** sobre el rol aunque no haya administradores ni se reinicie la aplicación |
  | Revocación de la cuenta (`admin_tecnico/revocaciones.json`) | Deniega siempre |
  | Rehabilitación | Solo un administrador técnico con `usuarios` de **otra persona** (Administración técnica → Emisores de invitaciones); el propio operador no puede restituirse |
  | Deshabilitar/rehabilitar la cuenta desde la aplicación | Avanza la generación (OBS-E01); enlaces anteriores no reviven |
  | Todos los superusuarios renunciaron y no hay administradores | Caso extremo: ver `03_LIMITACIONES.md` (procedimiento institucional) |
* **Sin convertir al superusuario en administrador técnico**: la facultad solo permite invitar; no da acceso a `/admin` (probado B10/A7).
* **OBS-E01 íntegro**: generaciones, bloqueos (orden único), consumo único, conciliación post-COMMIT, HMAC, rollback: sin cambios; bancos 25/25 y regresión.

## 3. Archivos modificados respecto a RC3 (código de aplicación)
`app/Services/Admin/FacultadEmision.php` · pruebas F14/F16 (menú) · `resources/js/components/admin/AdminEmisores.vue` · `config/anfeca_institucional.php` (se elimina `emisores_iniciales_b64`) · `scripts/operacion/paquete/incorporar_en_paquete.sh` y `incorporar_autorizacion.php` (`--solo-llave`; sin `--emisor-inicial`). Nuevos: `scripts/operacion/paquete/verificar_manifiesto.php`, `verificar_despliegue_http.sh`. Bancos: `plan_d/{aceptacion_produccion.sh,aceptacion_cero_admin.cjs,prep_produccion.php,cero_admin.php}`, ajustes a `banco.php`, `concurrencia.php`, `navegador.cjs`, `validar_plan_d.sh`, `prep_web.php`, `ejecutar_regresion.sh`. Detalle: `04_RELACION_ARCHIVOS_Y_COMMITS.txt`.
Depuración de código obsoleto (documentada): se elimina la designación de emisores iniciales (config, empaquetador, variable de laboratorio, método `iniciales()`), porque sustentaba directamente la dependencia circular; el resto del Plan D no se tocó.

## 4. Lo que NO cambia
Sin migraciones ni cambios al PDM; sin nuevas dependencias ni llaves; sin tocar contraseñas, cuentas, vínculos históricos (planes A, B, C), revocaciones ni cierres; SMTP existente; sesión 120 min/aviso 15 s; PDF nativo.
