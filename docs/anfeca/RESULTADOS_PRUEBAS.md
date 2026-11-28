# Resultados de pruebas · Fase 10 (arquitectura directa sobre la estructura real de 8088)

Entorno: laboratorio aislado de esta sesión. PostgreSQL 18.6 y PHP 8.5.12 nativos (no institucionales), Chromium con
Playwright. Bases **nuevas y desechables**, creadas desde `database/modelo_actual_8088/esquema.sql` + `catalogos.sql`.
Solo datos **sintéticos**; ningún dato real exportado. Nada se ejecutó en 8086, 8088, 8008, 8090 ni producción.
Evidencias: `docs/anfeca/evidencias_fase10/`.

| Grupo | Resultado | Clasificación | Qué cubre |
|---|---|---|---|
| Restauración estructural | Sin errores; 37/185/37/37; 97 índices; 37 secuencias | Ejecutada (estructura real) | `esquema.sql` → `catalogos.sql` |
| Verificación del esquema | Código 0 contra la referencia física; 17 diferencias contra el PDM | Ejecutada | `anfeca:verificar-esquema` |
| Clasificación de la verificación | 11/11 | Ejecutada | Códigos 0/2/3/4/5, detención y lista autorizada |
| E2E solicitantes y coordinación | 33/33 | Ejecutada con datos sintéticos | Registro, autenticación, **recuperación sin broker** (token alterado/reutilizado, CURP ajena, sesión anterior cerrada), datos personales y bloqueo, primera vez, refrendo, formación, documentos, compromiso, envío, folio, acuse, coordinación nacional y regional, 404 fuera de zona, pantallas, 37 FK sin huérfanos, solo las 37 tablas físicas |
| Catálogos de programas | 11/11 | Ejecutada con datos sintéticos | Búsqueda por área (incluye sin área), posgrados, claves manipuladas, persistencia por ID, catálogo intacto, envío y acuse |
| Domicilio y CP (navegador) | 12/12 | Ejecutada con datos sintéticos | CP, colonias, validación, Mis datos, modificación, autorización, bloqueo |
| Sesión (servidor) | 22/22 | Ejecutada | Inactividad, 401/419, invitado y autenticado |
| Sesión (navegador) | 13/13 | Ejecutada | Aviso, cuenta regresiva, continuar, cierre, sesión perdida |
| **Batería completa** | **91/91** | Ejecutada | Las 5 baterías anteriores, en una corrida (`07_pruebas.sh` parte B) |
| Teléfono particular / de casa | 54/54 | Ejecutada | 4 escenarios de catálogo |
| Áreas de certificación | 24/24 | Ejecutada | IDs reales; «Otras Disciplinas…»; sin duplicados |
| Programas `estudio_profesional` | 9/9 | Ejecutada con datos sintéticos | Búsqueda, niveles, área, sin área, validación, catálogo intacto |
| Encabezado y responsividad | 3/3 anchos | Ejecutada | 1366, 768 y 390 px, sin desplazamiento horizontal |

Sin pruebas fallidas en la corrida final. Hubo fallas intermedias, todas corregidas y vueltas a probar:
- Expectativas fijas de 36 tablas y 35 FK.
- Patrón de clave del posgrado.
- Sesión invalidada tras la recuperación.
- Nombres de programas en la prueba.

## No ejecutadas o bloqueadas

| Prueba | Estado | Motivo |
|---|---|---|
| Conteos reales de catálogos y de `estudio_profesional` | No ejecutada | Requiere el servidor (scripts de solo lectura listos) |
| Permisos reales de `anfeca_8088` | No ejecutada | La exportación no incluye privilegios |
| Domicilio completo (CP, colonia y municipio persistidos) | **Bloqueada** | Requiere autorizar `domicilio.domi_id_colonia` |
| `certificacion` / `conv_id_certificacion` en la selección | No ejecutada | Catálogo no exportado |
| Homologación visual completa contra 8086 (todas las pantallas) | Parcial | Solo encabezado y Mis datos. El resto requiere comparar con 8086 en el servidor |
| Revisión documental, evaluación, dictaminación | No aplica | Fuera de alcance (no autorizado) |
| Conciliación (`prueba_conciliacion.sh`) | No se repitió | La propuesta de eliminación ya no se aplica (histórica) |
