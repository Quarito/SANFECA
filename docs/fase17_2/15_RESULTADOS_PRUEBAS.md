# Fase 17.2 · Resultados de pruebas — adecuación por autorización institucional del rol `admin` (ID 4)

**Código validado:** `813686415bef9e6788d550b79c3ea56475885129` (`evidencia_final/sha.txt`). Después solo cambió la prueba `pruebas_f172_rol_admin.php` (expectativa de F172R-22, ver §4) y la documentación; la suite corregida se re-ejecutó en ambas plantillas (22/22).
**Entorno real (laboratorio aislado):** PHP 8.3.6 · PostgreSQL 16.15 · Node 22 · Laravel 13.42. **No** probado en PHP 8.5.12, 8.3.37 ni PostgreSQL 18.6 (validación institucional pendiente).

## 1. Plantillas de laboratorio (cuatro roles autorizados, sin privilegios artificiales)
| Plantilla | Contenido |
|---|---|
| **A · `certificacion_anfeca_lab_inst4`** | Catálogo institucional con **ROL 1 solicitante, 2 coordinador, 3 superusuario, 4 admin**; 0 privilegios, 0 asignaciones. El rol 4 se registra en la plantilla como lo haría la institución (operación **externa a la aplicación**). |
| **B · `certificacion_anfeca_lab4`** | Valores históricos de laboratorio (roles `coordinador_zona_N`, organismos y estados históricos) **más** el rol 4 admin. |

## 2. Resumen
| Verificación | Resultado |
|---|---|
| `php -l` | **355 archivos, 0 errores** |
| Vite (`ANFECA_SIN_FUENTES_REMOTAS=1`) | correcto |
| Regresión PHP · A | **rc=0, 0 fallas reales** · 1777 verificaciones sumadas · 25 «NA» |
| Regresión PHP · B | 0 fallas reales salvo F172R-22 (expectativa de la prueba; corregida y re-ejecutada 22/22) · 1744 verificaciones · 25 «NA» |
| Esquema (`anfeca:verificar-esquema`) | 38/38 tablas, 190/190 atributos, 38/38 FK — sin diferencias en A y B |
| Control de liberación antes/después (contenido completo y huellas) | `cambios_frente_a_exportacion_previa = []` en A y B tras regresión y navegadores; huella de los 15 catálogos idéntica antes/después de cada suite de navegador |
| Rol admin y denegaciones (`pruebas_f172_rol_admin`) | **22/22** en A y en B |
| Seguridad final (`pruebas_f172_seguridad_final`) | 24/24 |
| Protección de catálogos (`pruebas_f172_proteccion_catalogos.sh`) | verde en A y B (31 + P2 de rol no autorizado/duplicado/zona + P4 sin rol admin) |
| Navegador (Admin 44, F14 22, F16 14, H-20 6, S2 variante 48 [estricta: NAV-01…23], solicitantes 15, autorización de datos 16+16, activación 17) | **todo verde**; catálogos `SIN_CAMBIOS` en cada suite |

## 3. Escenarios obligatorios del rol admin (`pruebas_f172_rol_admin`)
Autorización válida (F172R-01/02) · sin autorización (03) · revocada (04) · archivo eliminado (05) · archivo alterado (06) · archivo corrupto (07) · sin llave pública (08) · llave inválida (09) · restablecida la llave vuelve (10) · almacén privado no disponible (11/12) — **en todos los casos negados: sin acceso técnico, sin Coordinación/API, sin alcance, sin facultades académicas y sin convertirse en superusuario**. Superusuario nacional con alcance nacional y sin acceso técnico, aun copiándole una autorización firmada de un admin (13/14) · coordinador regional (15) · solicitante (16) · admin fuera del flujo de solicitantes (17) · coexistencia admin ↔ solicitante por persona (18/19) · recuperación de contraseña (20) · auditoría operativa (21) · sin escrituras en catálogos (22).

## 4. Hallazgos de esta adecuación
- `SoloSolicitantes` dejaba pasar a un admin sin autorización al flujo de solicitantes → **corregido** (403).
- La plantilla B original no tenía el rol 4: se creó `…lab4` (B + rol 4) para reflejar 8097.
- F172R-22 asumía que el conjunto de roles es exactamente los cuatro; en B existen además los históricos → la prueba ahora verifica que el conjunto **no cambia** y que los cuatro existen.

## 5. Limitaciones que se conservan (declaradas)
- **25 pruebas «NA»** bajo la estructura institucional (`certificado.cert_id_evaluacion` NOT NULL, no se altera); se ejercen solo en la etapa «VARIANTE DE LABORATORIO (no es el modelo institucional)». La corrida **estricta** de S2 en navegador es parcial (NAV-01…23).
- Los fixtures de laboratorio escriben documentos 6/7 y estado 9 en la base desechable (dependencia de `RecepcionDocumental`): pendiente de confirmar el catálogo documental real.
- Los 4 certificados históricos sin evaluación y las evidencias AUD005 siguen **no verificables**; PHP 8.5.12/8.3.37 y PostgreSQL 18.6 no probados; la **causa real del incidente del superusuario no está confirmada**.
