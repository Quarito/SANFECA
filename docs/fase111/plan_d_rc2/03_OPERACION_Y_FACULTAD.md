# Operación (todo desde el navegador)

## Emisor (superusuario con la facultad de emisión)
1. Inicia sesión → **Coordinación → Altas administrativas**.
2. **Nueva invitación**: operación **Alta** (nuevo administrador) o **Recuperación** (cuenta `admin` existente sin vínculo técnico; se elige de la lista), correo del destinatario, alias (opcional; por omisión la parte local del correo), vigencia (horas) y facultades; confirma con **su** contraseña.
3. La lista permite **Reenviar** (nuevo enlace, el anterior queda inválido; espera de 1 min), **Renovar** (nueva vigencia; también para vencidas) y **Revocar** (con su contraseña). **Renunciar** a la facultad.
4. Si el correo no sale, la invitación queda «creada, sin enlace»: use **Reenviar**.

## Destinatario
Abre el enlace del correo (un solo uso; vence en la fecha indicada) → confirma el **mismo correo**, su CURP y RFC (y nombre si es persona nueva) → establece su contraseña (≥ 12 caracteres) → entra con su **identificador** (alias) a Administración técnica. Una persona que ya es solicitante conserva esa cuenta y su expediente; la cuenta administrativa es otra (otro identificador y contraseña).

## Quién concede la facultad
* **Inicial**: la institución designa al armar el TAR (`--emisor-inicial=<identificador de acceso del superusuario>`; hasta 5; solo se guarda su huella).
* **Después**: un administrador técnico con la facultad `usuarios` (persona distinta) en **Administración técnica → Emisores de invitaciones** (otorgar/retirar con su contraseña). El superusuario **no** puede otorgársela a sí mismo; un retiro/renuncia prevalece sobre la designación inicial.

## Límites de seguridad
Máximo 10 operaciones/min por operador, 10 intentos/min y 40/h por IP en la pantalla pública, 30/min en la validación del enlace; tokens aleatorios de 256 bits; sin contraseñas ni tokens en archivos/registros; auditoría con operador, destinatario (huella), operación y resultado.
