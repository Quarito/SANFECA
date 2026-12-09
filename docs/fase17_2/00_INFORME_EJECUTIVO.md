# ANFECA · Fase 17.2 integral · Informe ejecutivo de cumplimiento (cierre de validación)

Rama `integracion/anfeca-fase17-2-integral` · partida `fe0d31495c311f6456e8eb5549bcd75499688577` + incorporación de `501fe0d02d876cd76e4a1c278097f311a6da869d`. **Sin TAR, sin PR, sin merge, sin tocar 8097 ni producción.** Código validado: `028b6b36d3ee4de56b21b5e9a36a4143d543f880`.

## Regla principal
El desarrollo se adaptó al modelo y a los catálogos institucionales. La aplicación **no escribe** en los 15 catálogos protegidos (matriz de las 38 tablas; control de liberación; pruebas preventivas con rol de solo lectura → `42501`; huella de catálogos idéntica antes/después de la regresión y de cada suite de navegador). No se crearon tablas, atributos, llaves, índices, secuencias, roles, privilegios ni asignaciones; no se ejecutaron migraciones ni seeders; no se modificaron permisos PostgreSQL.

## Cierre de validación
1. **Navegador:** módulo Admin sobre la interfaz de 8097 44/44; F14, F16, H-20, S2 (variante 48/48), solicitantes, autorización de datos (×2) y activación en verde, con huella de catálogos por suite.
2. **Semántica del Admin:** «Permisos y facultades efectivas» (rol institucional, estado de cuenta y persona, alcance, autorización técnica, facultades, causas de bloqueo). Nueva huella de `AdminUsuarios.vue`: `94b2f87644f6816638aae8ea0636cd52b4eefc0f` (+45/−11 respecto de `91f07eeb…`; documento 08).
3. **Seguridad final:** 24/24 — superusuario nacional sin facultades técnicas automáticas; técnico sin facultades académicas; sin escalamiento ni autoasignación; revocación efectiva; llave inexistente/inválida/sustituida y firmas ajenas no habilitan; paquete sin llaves privadas, secretos ni autorizaciones de laboratorio; coexistencia no destructiva; altas concurrentes sin duplicados.
4. **Conciliación 8097:** propuesta revisada por origen (histórico / incorporado por desarrollo / pendiente) y ampliada a los **privilegios 1–5** (documento 04). No se ejecutó ninguna corrección de datos.
5. **Verificación final:** `php -l` 354/0; Vite correcto; regresión A y B rc=0; esquema 38/38 sin diferencias; despliegue simulado 13/13.

## Hallazgos del cierre (véase 01)
- Las suites de laboratorio relajaban `certificado.cert_id_evaluacion`: ahora es una **variante opcional etiquetada**; la corrida estricta marca 25 pruebas «NA» (el camino de transferencia no existe con la estructura institucional).
- Fixtures de laboratorio escriben documentos 6/7 y estado 9 **en la base desechable**; `RecepcionDocumental` depende de esas descripciones → **pendiente institucional** confirmar el catálogo documental real.
- Defectos corregidos: `F17P-04` intermitente, `rc` de la regresión.

## Clasificación
| Clase | Elementos |
|---|---|
| CORREGIDO Y VALIDADO (laboratorio) | B, C, E, F, G (código), H; navegador Admin y suites; seguridad final; control de catálogos; semántica del Admin |
| CORREGIDO, PENDIENTE DE VALIDACIÓN INSTITUCIONAL | A (la **causa real del incidente del superusuario NO está confirmada**); PHP 8.5.12 / 8.3.37 y PostgreSQL 18.6; instalación sobre 8097 |
| PENDIENTE | Conciliación de datos de 8097 (propuesta 04); confirmación del catálogo documental real (docs 6/7); decisión sobre estructura de certificados históricos |
| NO VERIFICABLE | Evidencias AUD005 del servidor; respaldo completo del 29/11; 4 certificados históricos sin evaluación |

Procedimientos (instalación, reversión, llave pública, diagnóstico de solo lectura): `16_ENTREGA_FINAL_PROCEDIMIENTOS.md`. Resultados: `15_RESULTADOS_PRUEBAS.md`. Evidencias: `evidencia_final/`.
