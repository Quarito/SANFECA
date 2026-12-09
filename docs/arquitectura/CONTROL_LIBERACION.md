# Control permanente de liberación (desde la Fase 17)

Ninguna entrega puede considerarse concluida sin completar y registrar cada punto. Un punto no ejecutado **no se declara superado**; se registra como pendiente con su motivo.

| # | Control | Cómo se ejecuta | Evidencia mínima |
|---|---|---|---|
| 1 | Auditoría estructural | `anfeca:verificar-esquema` (por omisión `--referencia=vigente`: modelo institucional de **38 tablas**; `oficial`/36 y `fisica37`/37 solo como antecedente histórico); `anfeca:auditar-modelo --md=…` | salida y matriz de diferencias; ningún DDL |
| 2 | Auditoría semántica de los atributos afectados | revisar uso real de cada atributo tocado (diccionario auditado) | tabla de atributos y observaciones |
| 3 | Revisión de operaciones de escritura | `python3 scripts/operacion/auditoria/escanear_persistencia.py <repo> <salida.md>` | inventario de lectura/escritura actualizado |
| 4 | Validación de catálogos | `anfeca:auditar-catalogos` (solo lectura); ninguna escritura de catálogo sin autorización | informe |
| 5 | Roles y privilegios | matriz rol → privilegio y prueba de rutas × perfiles (`pruebas_f17_seguridad.php`) | `MATRIZ_RUTAS_PERFILES.md` |
| 6 | Pruebas de persistencia | suites PostgreSQL con bandera de JSON activa y apagada | resultados con versión de PHP/PostgreSQL |
| 7 | Pruebas de autenticación | acceso, sesiones, recuperación, altas por SQL/Artisan/interfaz | `pruebas_f17_acceso/recuperacion` |
| 8 | Pruebas de seguridad | IDOR, alcance por zona, perfiles, parámetros, secretos | `pruebas_f17_seguridad.php` |
| 9 | Almacenamiento privado | `anfeca:etapas diagnosticar`, `anfeca:autorizacion diagnosticar`, permisos y ubicación fuera de `public/` | diagnóstico |
| 10 | Regresión funcional | `ejecutar_regresion.sh` con las banderas en ambos valores + navegador | resultados |
| 11 | Inventario de diferencias autorizadas | `config/anfeca_8088.php` (`diferencias_documentadas`) y `docs/anfeca/AMPLIACIONES_MODELO.md` (documentar no autoriza) | inventario vigente (elementos del modelo de 38 tablas; los antecedentes de 36/37 no se tratan como ampliaciones no autorizadas) |
| 12 | Registro de hallazgos abiertos | matriz de hallazgos de la fase | `MATRIZ_HALLAZGOS.md` |
| 13 | Procedimiento de reversión | instalación/reversión de la fase, con archivos residuales | documento |
| 14 | Autorización de liberación | decisión escrita de la responsable institucional | constancia |
| 15 | Roles regionales y siete zonas (Fase 17.1) | `pruebas_f17_regionales.php`; `anfeca:coordinadores-compatibilidad` | 33/33; privilegios del rol `coordinador` (`PROPUESTA_ROLES_REGIONALES.md` §6) |
| 16 | Activación del Admin con autorización firmada (Fase 17.1 final) | `pruebas_f17_inicializacion.php`, `pruebas_f17_despliegue_sin_operaciones.sh`, `pruebas_f17_activacion_navegador.sh`, `emitir_autorizacion.php verificar` | `INICIALIZACION_ADMIN_C01.md`; ventana de 24 h, cierre persistente, catálogo solo con autorización firmada |
| 17 | Diagnóstico de acceso y exposición de enlaces (Fase 17.1) | `pruebas_f17_acceso_ampliado.php`; enmascarado en producción (`OcultarEnlacesSensibles`) | correo simulado frente a efectivo |
| 18 | Combinaciones de banderas JSON (Fase 17.1) | `ejecutar_combinaciones_json.sh` (cuatro combinaciones, configurada vs efectiva) | `evidencias/final/combinaciones_json.txt` |

Reglas complementarias: el código se adapta al modelo institucional (no al revés); no se confunde compatibilidad física con autorización; los resultados de laboratorio no se presentan como comprobaciones de producción; no se generan TAR definitivos sin autorización (los paquetes los construye la institución en su servidor).
