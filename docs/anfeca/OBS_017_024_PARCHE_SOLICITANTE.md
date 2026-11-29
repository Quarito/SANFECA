# Parche incremental OBS-017 a OBS-024 (solicitante, 8090)

Base: parche de Work OBS-001 a OBS-016, commit `397772e`. El parche también consolida la corrección local de `HistoricoCertificados.php` hecha en el servidor. Es un parche de archivos: el servidor no necesita Git, Composer, npm ni Internet. Herramientas: `scripts/anfeca_8090/parche_obs_017_024/`.

No modifica la estructura de PostgreSQL, las 37 tablas, los catálogos, el histórico, SEPOMEX, `.env`, `APP_KEY`, los permisos ni otros ambientes. No ejecuta migraciones, seeders, `ALTER TABLE`, `GRANT` ni `anfeca:catalogos`. Solo reconstruye la caché de configuración (si existía) y la de vistas, y recarga `php-fpm-anfeca8090`.

## OBS-023 · Documentos del artículo 13 o 14 (causa y corrección)

**Causa.** Al guardar Datos de refrendo, `Catalogo::articulo()` buscaba el inciso («14.1») por igualdad exacta en `articulo_subindice.arce_subindice`. Si el catálogo institucional lo registra con otra grafía, la búsqueda devolvía `NULL` y se guardaba `soli_id_articulo = NULL` sin avisar. Al reconstruir la solicitud el inciso quedaba vacío. Documentos probatorios exige el inciso para reconocer el artículo 14, así que solo mostraba Constancia, Comprobante y Link. Finalización y el acuse usaban la misma condición.

El diagnóstico de solo lectura `diagnostico_articulo_subindice.sql` muestra la grafía real del catálogo y los expedientes marcados por artículo sin inciso. Ejecútelo en 8090 antes y después de aplicar el parche.

**Corrección, recorrido completo.**

| Punto | Cambio |
|---|---|
| 1 Captura Vue | `DatosRefrendo.vue` ofrece la lista del servidor: incisos aprobados presentes en `articulo_subindice`. Si el catálogo no tiene ninguno, lo informa. |
| 2 Validación | `DatoRefrendoController` valida contra la misma lista, con mensajes explícitos. |
| 3–4 Persistencia | `Tramites::guardarRefrendo`: 13.1 → `soli_art13`; 14, 14.1, 14.2 y 14.3 → `soli_art14`. `soli_id_articulo` lleva el id del catálogo. Nunca se guarda el supuesto sin su inciso: un inciso no resuelto produce un error de validación. |
| — Catálogo | `Catalogo::articulo/incisoPorId/incisosDisponibles`: reconoce «14.1», «Art. 14.1», «14-1», «14,1» y «14 inciso 1», o la descripción («Artículo 14, inciso 14.1»). Un inciso ambiguo (dos filas) no se elige. Nunca inserta ni modifica el catálogo. |
| 5 Reconstrucción | El supuesto sale de `soli_art13`, `soli_art14` o `soli_id_articulo`; el inciso se expresa con la clave aprobada. |
| 6 Documentos obligatorios | `RequisitosArticulo` es la regla única por inciso, usada por Documentos probatorios, Finalización, el acuse y la consulta de Coordinación (ver la tabla siguiente). |
| 7 Vue y Blade | `DocumentosProbatorios.vue` toma la lista y el orden del servidor. Los nombres son las descripciones de `documento`. |
| 8 Guardado | `solicitud_documento` con su `documento` real y estado inicial «Entregado» en `estado_solicitud_documento`. No se ejecuta `UPDATE` sobre `solicitud_documento`. |
| 9 Finalización | Exige los documentos académicos, los ordinarios y los del inciso. Sin ellos no hay envío. |
| 10 Acuse | Lista los documentos del inciso con el nombre del catálogo, solo si el archivo existe. |
| Expediente previo | Un refrendo marcado por artículo sin inciso reconocible vuelve a Datos de refrendo («Seleccione nuevamente el inciso…»). La solicitud, la formación y sus archivos se conservan, y se retoma al elegir el inciso. |

**Documentos adicionales por inciso** (`config/anfeca_8088.php`, `documentos_articulo`). La regla aprobada es ART-07, D07 y D18: en todos los supuestos se presentan la solicitud (formato oficial con el inciso marcado) y un documento probatorio. El probatorio usa el documento del catálogo que corresponde al supuesto:

| Inciso | Documentos (catálogo `documento`) | Formato Word |
|---|---|---|
| 13.1 | 2 Carta solicitud de refrendo por Art. 14 · 3 Constancia de refrendo por Art. 14 | No (D18 no incluye 13.1) |
| 14 | 2 Carta solicitud · 4 Documento probatorio por Art. 14 (nombramiento de emérito u honoris causa) | Sí |
| 14.1 | 2 Carta solicitud · 3 Constancia de refrendo por Art. 14 (constancia con aval de la Secretaría Académica, ART-03) | Sí |
| 14.2 | 2 Carta solicitud · 4 Documento probatorio por Art. 14 (PRODEP vigente, ART-04) | Sí |
| 14.3 | 2 Carta solicitud · 4 Documento probatorio por Art. 14 (SNII vigente, ART-05) | Sí |

> **Decisión que debe confirmar la CNCA.** Antes, 8086 pedía «Solicitud» y «Constancia» para todo inciso. El catálogo real de 8090 separa «Constancia de refrendo» (3) y «Documento probatorio» (4). La asignación anterior se deriva de la normativa citada; no agrega requisitos, porque siguen siendo dos documentos por inciso. Si la CNCA decide otra asignación, se cambia solo `documentos_articulo`. El inciso «14» se ofrece únicamente si existe en `articulo_subindice`. 13.1 sigue en discusión normativa (H06).

Los documentos académicos (títulos y cédulas) siguen siendo obligatorios en todo refrendo, incluido el artículo 14.

## OBS-024 · Link solo en primera vez

`RequisitosArticulo::pideLink`: solo `tipo_tramite = inicial`.

- En todo refrendo, incluidos los artículos 13 y 14, el campo no se muestra, no se valida y lo que llegue se descarta (`exclude`). `sodo_url` queda `NULL` y la consulta del expediente y el acuse no lo muestran.
- Sin el campo, los documentos se distribuyen en dos columnas, una en móvil.
- En primera vez el comportamiento no cambia: el Link es obligatorio y se guarda en `sodo_url` de la constancia durante el INSERT.

## OBS-017 · Histórico

`hice_tipo` es la naturaleza del evento («Certificación» o «Refrendo»), no el nombre de la certificación. Las tres consultas de `HistoricoCertificados` usan `whereIn('hice_tipo', $certificacion === 'ANFECA' ? ['Certificación', 'Refrendo'] : [])`, y el certificado reconstruido devuelve `certificacion = ANFECA`. Se conservan la validación por CURP y, sin CURP, el folio más el nombre completo autorizado.

El sembrado de laboratorio y `10_4_perfiles_ficticios.sh` ya usan la naturaleza real del evento. El instalador acepta en el servidor la versión de Work o la corrección local (reconocida por contenido), la respalda y la sustituye por la versión consolidada.

## OBS-018 · Área del certificado histórico

- `Catalogo::areaHistorica` resuelve `hice_area_certificacion` a `area_certificacion`: primero la descripción exacta o una equivalente (sin acentos, mayúsculas ni signos), y si no hay, la única área que empieza con las mismas palabras («Contaduría» → «Contaduría Pública»).
- Equivalencias agregadas: «Otras Profesiones» y «Otras Disciplinas» → «Otras Disciplinas Vinculadas al Ámbito Económico Administrativo».
- Sin equivalencia, o con más de una posible, la consulta muestra un error claro y no valida el certificado.
- Al validar el certificado, el área se llena y se bloquea, y viaja en un campo oculto. El backend contrasta el área enviada con la del folio seleccionado (un envío manipulado se rechaza) y guarda su id real en `soli_id_area_certificacion`.
- ANFECA queda bloqueada, el tipo de personal sigue editable y primera vez conserva la selección manual. Con dos certificados se usa el área del folio elegido.

## OBS-019, OBS-020, OBS-021, OBS-022

- **OBS-019.** Se retiran las confirmaciones verdes al pasar de etapa: «Datos de refrendo guardados correctamente.» al entrar a Formación y «Documentos guardados correctamente…» al entrar a Compromiso. Se conservan las bandas de autorización, los errores, la confirmación del envío y los indicadores de la barra lateral.
- **OBS-020.** Institución de procedencia en bloque compacto: captura de 150–180 px (texto con ceros iniciales) a la izquierda y ficha a la derecha. Etiqueta y valor van en la misma línea, en azul institucional, y solo se muestran los campos con dato. En móvil el bloque se apila. La búsqueda no cambió.
- **OBS-021.** Botón guinda «Registrarse» debajo de «¡Bienvenido al nuevo sistema ANFECA!» y antes de usuario y contraseña. Se retiró el enlace anterior; Recuperar contraseña, la Guía, Iniciar sesión, la imagen, el encabezado y el favicon siguen igual.
- **OBS-022.** «Si su título no aparece, consulte a Coordinación.» se ve igual en licenciatura y en posgrado: alineada a la izquierda, 11.5 px, azul grisáceo, con icono informativo discreto. La lógica no cambió.

## Instalación en 8090 (comando único, sin Internet)

Copie `ANFECA_8090_parche_OBS-017-024_<id>.tar` y su `.sha256` al servidor y, desde esa carpeta, ejecute:

```bash
P=ANFECA_8090_parche_OBS-017-024_<id>; sha256sum -c $P.tar.sha256 && tar -xf $P.tar && cd $P && sudo bash aplicar_parche.sh && sudo bash aplicar_parche.sh --ejecutar
```

La primera llamada simula. Si un archivo no coincide con la base de Work ni con la corrección local reconocida, se detiene sin cambiar nada. La segunda llamada:

- respalda en `/var/backups/anfeca8090/parche_obs_017_024_<fecha>` (archivos previos, `manifest.json`, lista de creados y SHA-256);
- copia los archivos y agrega los assets de Vite sin borrar los anteriores;
- reconstruye las cachés y recarga PHP-FPM;
- comprueba `/login` (200 y botón Registrarse), `/registro/certificacion` (302), `/.env` (403/404), el esquema físico (código 0), los incisos reconocidos, los documentos del catálogo y los conteos de `hice_tipo`;
- si algo falla, revierte solo.

Reversión:

```bash
sudo bash "$(cat /var/backups/anfeca8090/ultimo_parche_obs_017_024.txt)/revertir_parche.sh" --ejecutar
```

Diagnóstico de solo lectura:

```bash
psql -h /run/anfeca-pg8088 -p 5488 -d certificacion_anfeca_8090 -f diagnostico_articulo_subindice.sql
```

El expediente de prueba del artículo 14 se conserva. Al entrar a Documentos probatorios, el parche lo devuelve a Datos de refrendo para elegir el inciso y después muestra sus documentos.

## Para el siguiente servidor

1. Instale el paquete completo según `PROCEDIMIENTO_DESPLIEGUE_8090.md`.
2. Cargue SEPOMEX (sección «Domicilio y SEPOMEX») y el histórico (`OBS_016_HISTORICO_INSTITUCIONAL.md`).
3. Aplique el parche de Work y después este parche, con el comando único.
4. Ejecute el diagnóstico de solo lectura y confirme:
   - que `articulo_subindice` contiene los incisos aprobados;
   - que `documento` tiene los 7 registros y `estado_documento` incluye «Entregado»;
   - que `hice_tipo` solo contiene «Certificación» y «Refrendo».

## Validación

Las pruebas se hicieron en el laboratorio con PostgreSQL 18.6 y PHP 8.5.12. PHP 8.4.27 no está disponible en el laboratorio: php.net está bloqueado y no se obtuvieron sus fuentes. El código no usa funciones exclusivas de 8.5. La compatibilidad con PHP-FPM 8.4.27 se comprueba con el paso 6 del instalador en 8090.

Los catálogos de prueba son los del laboratorio. La grafía real de `articulo_subindice` en 8090 no se conocía; `prueba_articulo_subindice.php` cubre grafías distintas y casos ambiguos. Resultados en `RESULTADOS_OBS_017_024.md`.
