# Matriz de pruebas OBS-E01 (resultados reales de laboratorio)

Laboratorio: PHP 8.3.6 · PostgreSQL 16.15 · base poblada · datos `@lab.invalid`. **No** ejecutado: PHP 8.3.37/8.5.12, PostgreSQL 18.6, SMTP institucional, `despliega-app`, 060 (pendientes de la validación institucional del candidato corregido). Evidencias en `evidencias/`.

## Requisitos del hallazgo
| Req. | Resultado | Prueba |
|---|---|---|
| 1 Retirar invalida enlaces pendientes | PASS | E04b, E08a, E02, E03 |
| 2 Rehabilitar no reactiva enlaces anteriores | PASS | E04c, E08b, E03 |
| 3 Renovación autorizada genera token nuevo | PASS | E05, E08b, E11d; navegador W15d |
| 4 Tokens anteriores inutilizables | PASS | E05, E03, E11c; W15b |
| 5 Invitaciones revocadas permanecen cerradas | PASS | E06 |
| 6 Consumidas y altas concluidas se conservan | PASS | E07a, E07b, E07c, E11f |
| 7 Controles en validación del enlace Y en la conclusión del alta | PASS | E04b/E04c (ambas rutas), E11b |
| 8 Renuncia voluntaria y retiro por administrador facultado | PASS | E08a/E08b (renuncia), E04 (administrador) |
| 9 Consistencia concurrente emisión/retiro/renovación/conclusión | PASS | E01, E02, E03, E09, E11e |
| 10 Sin firmas externas | PASS | el banco corre sin llaves; sin cambios en criptografía |
| Cuenta emisora deshabilitada/rehabilitada (revisión) | PASS desde la aplicación (E11a–f); **limitación documentada** por SQL externo (E13a) con procedimiento preventivo efectivo (E13b) | `00_INFORME_TECNICO.md` §3 |

## Pruebas concurrentes obligatorias (procesos independientes, conexión PostgreSQL propia)
| Prueba | Resultado |
|---|---|
| Dos intentos simultáneos de consumir una invitación | PASS (E01: uno concluye, otro `consumida`) |
| Retiro concurrente con la conclusión del alta (6 rondas) | PASS (E02): resultado atómico; en la corrida de 6 rondas la conclusión ganó siempre; en corridas previas se observaron ambos órdenes (2/2); el orden «retiro primero» además se prueba de forma determinista (E04b) |
| Retiro concurrente con emisión y renovación | PASS (E03) |
| Rehabilitación sin reactivación | PASS (E04c, E08b) |
| Renovación deliberada con invalidación del anterior | PASS (E05) |
| Revocación definitiva y rechazo posterior | PASS (E06) |
| Conservación de administradores previamente autorizados | PASS (E07a, E07c, E11f) |
| Tormenta de 7 procesos mezclados sin interbloqueos (plazo 90 s por proceso) | PASS (E09) |
| Deshabilitación de la cuenta emisora concurrente con la conclusión | PASS (E11e) |
Total banco: **25/25** (`banco_concurrente_6_rondas.txt`). **Control negativo**: con el comportamiento anterior el banco falla E02, E03, E04c y E08b (`control_negativo_comportamiento_anterior.txt`) y, sin avanzar la generación al deshabilitar, falla E11b/E11c (`control_negativo_deshabilitacion_sin_generacion.txt`).

## Regresión (`regresion_completa_laboratorio.txt`)
Regresión completa de laboratorio: **55 suites con resumen, 0 fallas** (incluye planes A, B y C: F18-ACTIVACION 43/43, F181 22/22, F111-ALTA-AUTONOMA 20/20, F111-RECUPERACION 39/39, F111-COEXISTENCIA 24/24; banco Plan D 74/74; sin llaves 2/2; concurrencia 25/25). Banco de navegador sobre un TAR interno de QA (no entregado): **25/25**, preservación **PASS**, redespliegue **6/6** (`validacion_navegador_preservacion_redespliegue.txt`).
