# autorizacion_admin/

Directorio de la **autorización inicial firmada del Admin técnico** (Fase 17.2). En el repositorio solo existe este README: el archivo real lo produce **la institución al empaquetar**. No contiene secretos: la llave privada nunca sale de la institución.

| Archivo | Contenido |
|---|---|
| `autorizacion.json` | Autorización **firmada** (payload v2): id, ambiente (`pruebas-8097` / `produccion`), origen (puerto/host de `APP_URL`), identidad como PBKDF2-SHA256 (el correo **no** está en claro), **facultades explícitas** (`tecnico`, `usuarios`), ventana ≤ 24 h y límite absoluto opcional. |

## Qué cambió respecto a la Fase 17.1

- La **llave pública ya NO viaja junto a la autorización**. La ancla de confianza es `config/institucional/llave_publica_admin.pem`, versionada con el código: reemplazar la autorización no basta para sustituir la confianza.
- **Ya no existe autorización de catálogo.** La activación no inserta roles, privilegios ni asignaciones: usa el rol institucional `admin` (ID 4, Administración técnica) que ya existe. Si el rol no existe, la activación se niega (`rol_superusuario_no_existe`).
- El Admin técnico es una cuenta con el **rol institucional `admin` y autorización técnica explícita y firmada**, vinculada a su cuenta (`admin_tecnico/cuenta_<id>.json` en el almacén privado) y validada en el backend en cada operación.

Quien despliega **no** ejecuta comandos, SQL ni edita el `.env`. Emisión y verificación: `scripts/operacion/autorizacion_admin/emitir_autorizacion.php` (órdenes `claves`, `firmar`, `autorizar-cuenta`, `verificar`).
