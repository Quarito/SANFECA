# autorizacion_admin/

Directorio de la **autorización inicial firmada del Admin técnico**. En el repositorio solo existe este README: los archivos reales los produce **la institución al empaquetar** (no contienen secretos: la llave privada nunca sale de la institución) y se incluyen en el TAR:

| Archivo | Contenido |
|---|---|
| `llave_publica.pem` | Llave **pública** RSA de la institución (ancla de confianza del paquete). |
| `autorizacion.json` | Autorización **firmada**: id, ambiente (`pruebas-8097` / `produccion`), origen (puerto/host de `APP_URL`), identidad como PBKDF2-SHA256 (el correo **no** está en claro), ventana ≤ 24 h, límite absoluto opcional y autorización expresa (o no) de las cinco filas de catálogo. |

Quien despliega **no** ejecuta comandos, SQL ni edita el `.env`. Emisión, verificación y empaquetado: `docs/fase17/INICIALIZACION_ADMIN_C01.md` y `scripts/operacion/autorizacion_admin/emitir_autorizacion.php`.
