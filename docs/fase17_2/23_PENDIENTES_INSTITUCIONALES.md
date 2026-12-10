# Fase 17.2 · Relación explícita de pendientes institucionales (cierre definitivo)

| # | Pendiente | Responsable | Nota |
|---|---|---|---|
| 1 | **Integrar `CATALOGOS_CONSOLIDADOS_06c8b43.json`** (10 catálogos, 37 registros, `REFERENCIA_HISTORICA`) en `database/referencia_institucional/` o con `--referencia=` | Equipo institucional | No reconstruido aquí; hasta entonces el control queda NO_VERIFICABLE para esos 10 catálogos |
| 2 | Aprobación institucional **definitiva** de los catálogos (la coincidencia histórica no la constituye) | Responsable técnico | |
| 3 | Privilegio 5 `admin_usuarios`, relación adicional y organismos duplicados 4–6: **conciliación** (no se eliminan automáticamente) | Responsable técnico | Propuesta independiente: `04_PROPUESTA_CONCILIACION_8097.md` |
| 4 | Asignación del participante (solicitante) en `rol_privilegio` | Responsable técnico | No se inventa; el solicitante no depende de privilegios |
| 5 | Futuro de los 5 solicitantes con `DATOS_AUTORIZADOS`: la transición del valor histórico requiere aprobación formal (hoy se conserva y se presenta como ACTIVO + antecedente) | Responsable técnico | Si se aprueba: propuesta controlada sin modificar el modelo (p. ej. emitir evidencia JSON institucional con fecha real aprobada); no se hace aquí |
| 6 | Trasladar el almacén privado a un volumen persistente (doc. 20), confirmar SELinux/propietarios | Infraestructura | No ejecutado por este desarrollo |
| 7 | Validar **entrega real de correo** del enlace de activación a un buzón institucional | Infraestructura | Las pruebas usan correo simulado |
| 8 | Firmar la autorización inicial de **producción** y su llave pública (doc. 21) | Institución | La llave privada no se entrega |
| 9 | Los 4 certificados históricos sin evaluación: regularización (si procede) | Responsable técnico | No se modifican ni se les crean evaluaciones ficticias |
| 10 | Pruebas de aceptación institucional del TAR 1.0.9 en 8097 (PHP 8.5.12 / PostgreSQL 18.6); PHP 8.3.37 pendiente | Institución | No probado en esas versiones por este desarrollo |
| 11 | Catálogo documental real (docs 6/7) y `espr_estado` (clasificación interna) | Responsable técnico | Doc. 18 |
| 12 | Causa real del incidente histórico del superusuario: no confirmada | Institución | |
| 13 | H-20 permanece desactivado deliberadamente; su activación es decisión institucional | Institución | No se habilita automáticamente |
