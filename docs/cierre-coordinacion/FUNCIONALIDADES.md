# Funcionalidades: terminadas (en laboratorio) y pendientes

| Área | Estado |
|---|---|
| Reconstrucción y conciliación de referencias (bloque 1) | Terminada salvo `coordinacion-validaciones.js` (no recuperado) |
| Antecedentes operativos y transferencia individual (2) | Terminada y probada; **la transferencia solo se ejecuta si la estructura admite certificados sin evaluación** (ver bloqueadores) |
| Vigencia / número de refrendo (próximo, solicitado, otorgado) | Integrada; consulta, guardado y envío usan los mismos criterios y revalidan bajo bloqueo |
| Confirmación Sí/No, incidencias y avisos internos (3) | Terminada y probada; bandera `confirmacion_antecedentes` **apagada** por omisión |
| Estabilización de Solicitantes (4) | Un ajuste (consulta de enviada sin datos de refrendo); resto sin cambios |
| Edición administrativa y documentos (5) | Conservada de R04 (66 + 63 pruebas de regresión); observaciones 004/005 **pendientes** |
| Certificados y refrendos: correcciones (6) | Terminada y probada (solo superusuario) |
| Recepción documental física (7) | Terminada y probada; requiere catálogo institucional (docs 6/7 y estado 9) |
| Dashboard (8) | Seis indicadores sin cifras fijas; menú reordenado |
| Coordinadores regionales: liga de 24 h (9) | Terminada y probada con correo simulado |
| Evaluaciones, dictámenes, emisión de certificados/actas | **Fuera de alcance** hasta que el superusuario defina reglas |
| Notificar certificado inexistente desde la UI | Pendiente (el endpoint lo admite; la UI solo reporta desde antecedentes consultados) |
| Conciliación automática programada (`conciliarPendientes`) | Sin comando programado: se invoca por código; falta decidir su operación |
| Homologación Vue adicional / depuración (P5) | Sin reescritura; solo el componente de confirmación |
