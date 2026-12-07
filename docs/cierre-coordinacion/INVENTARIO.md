# Inventario

## Referencias recuperadas (docs/reconstruccion-8097) y su destino
| Referencia | Resultado |
|---|---|
| Services/Anfeca/ConsultaRefrendo | Parches 1–2 aplicados + `huellaAntecedentes()` |
| Services/Anfeca/TransferenciaAntecedentes | Integrada + parches 3–4 (`prepararIndividual`, `paraCertificacion`) |
| Services/Anfeca/VigenciaCertificadoOperativo, ConsultaAntecedentesVigentes | Integradas sin cambios de lógica |
| Services/Anfeca/PersistenciaAntecedentes | **Reescrita**: transferencia individual, sin condiciones del entorno de pruebas |
| Services/Anfeca/ProcedenciaCertificados | **Refactorizada** sobre `AlmacenPrivado` (evidencia pendiente/confirmada) |
| Services/Anfeca/SolicitudActiva | Integrada |
| Services/Anfeca/CertificadosOperativos, Services/Coordinacion/SeguimientoRegistros | Idénticas a la raíz |
| Services/Coordinacion/CorreccionCertificados | Integrada sobre el almacén privado, con recuperación de pendientes |
| Services/Coordinacion/RecepcionDocumental | Integrada (ajuste de estado de cuenta alineado con el middleware) |
| Controllers/DatoRefrendoController | Referencia + reconstrucción manual de la consulta de refrendo enviado (parches 6–7) |
| Controllers/RegistroCompletadoController | Parches de envío V1+V2 + confirmación de antecedentes |
| Controllers/SeleccionCertificacionController | Referencia + incidencias |
| components/SeleccionCertificacion.vue | Parche 5 + notificación a Coordinación y bloqueo |
| views/registro/refrendo.blade.php | Parche 6 (vista de consulta) |
| views/coordinacion/layout.blade.php | **No integrado**: enlaza `public/js/coordinacion-validaciones.js`, que no fue recuperado |
| components/DatosRefrendo.vue, views/registro/certificacion.blade.php | Idénticos a la raíz salvo espacios |

Los archivos `.txt` de referencia **no** se copiaron a ciegas ni se ejecutaron scripts recuperados; los parches se aplicaron con comprobación de anclas.

## Archivos nuevos y modificados
Ver `evidencias/cambios_vs_reconstruccion.txt` (git diff --name-status contra `de6a2232`).
