# Auditoría del repositorio (R04)

Método: `git ls-files`, búsquedas con `git grep` (se informan solo ubicaciones, nunca valores) y comparación con el paquete `ANFECA_BASE_106_R04.tar.gz` (SHA-256 `4f1156311a3d26b336da605a31bd8c3e6d98e72fa8b93750fb6a9b5d578ae706`; 232 huellas internas verificadas sin diferencias; el paquete trae `public/build/` compilado, que Git ignora).

**Base R04 frente a GitHub.** La base contiene el código de `mejora/solicitante-cedula-profesional` (los 4 archivos de Formación académica son idénticos byte a byte) más 43 archivos nuevos y 30 modificados de coordinación, acuses nativos, edición administrativa y seguimiento de certificados que **no estaban en ninguna rama de GitHub**: se incorporaron en el commit `c5bbb3c` («baseline»). Mientras no se haga push de esta rama, GitHub no contiene el candidato 1.0.6.

| Hallazgo | Detalle | Acción |
|---|---|---|
| Respaldos dentro del código | 17 archivos `*.antes_*`, `*.respaldo*`, `*.bak2` y `_respaldo_composer/` en la aplicación + 65 en `respaldos_interfaz/`; ninguno referenciado | **Retirados** del árbol de la rama (siguen en el historial) y añadidos al `.gitignore` |
| Paquetes TAR dentro del repositorio | `entregas/*.tar.gz` (4 parches 8095, `ANFECA_SISTEMA_FINAL`, paquetes preliminares y 1.0.4.1) | Se conservan (documentos de entrega); se propone moverlos a Releases cuando existan permisos |
| SQL | `database/sql/oficial/*.sql`, `database/modelo_actual_8088/*.sql` y ~20 SQL en `scripts/` | Se conservan (modelo institucional y diagnósticos); **no se empaquetan** scripts de prueba ni SQL de diagnóstico |
| Scripts temporales / diagnóstico | `scripts/anfeca*/` (213 archivos) | Fuera del alcance de la aplicación; se propone depurar en una actividad aparte |
| Secretos | Sin `.env` versionado salvo `.env.example`; los patrones de contraseña/clave/llave privada solo coinciden con scripts que *buscan* esos patrones y con nombres de campo («clave») | Sin hallazgos de secretos reales con estos patrones; **no** equivale a un análisis forense del historial: se recomienda ejecutar `gitleaks` sobre todo el historial antes de abrir el repositorio |
| Dependencias | `vendor/` y `node_modules/` no versionados; `composer.lock` y `package-lock.json` conservados | Sin cambio |
| Recursos compilados | `public/build/` ignorado por Git (correcto); se distribuye solo dentro del paquete | Sin cambio |
| Documentos/manuales binarios | `.docx`, `.pdf`, `.xlsx` en `docs/`, `entregas/`, `public/manuales/` | Informado |
