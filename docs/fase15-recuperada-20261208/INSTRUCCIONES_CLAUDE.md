# ANFECA — Instrucción vigente para Claude: iniciar H-20

**Autorización de la responsable del proyecto, 8 de diciembre de 2026:** proceder con la implementación y las pruebas de H-20, utilizando el TAR institucional auténtico 1.0.7 junto con las referencias recuperadas de Fase 15. No esperar acceso SSH para comenzar. No desplegar automáticamente ni modificar el modelo de datos. No crear tablas ni campos.

## Material disponible

- `paquete-institucional/certificacion_anfeca-1.0.7.tar.gz`: archivo original de 3 086 809 bytes y 364 archivos regulares. SHA256: `89a4ef26f066a9d5fc3382456232c3b9be9fa94dd29ba776010dc3538e3888fc`.
- `paquete-institucional/certificacion_anfeca-1.0.7.tar.gz.sha256`: comprobación del archivo original.
- `../fuentes-8097/` (ruta correcta desde esta carpeta: `../fuentes-8097/`): referencia original de 280 fuentes del 7 de diciembre, con procedimiento de extracción y huella propios.
- `fuentes/`, `INVENTARIO.json`, `SHA256SUMS.txt`, `LEEME.md`: once fuentes posteriores recuperadas, comparación puntual, evidencia y límites de conciliación.

## Procedimiento de trabajo

1. Obtener la rama `referencia/anfeca-8097-20261207` y verificar el archivo original mediante sha256sum antes de extraerlo. Desde la raíz del repositorio:
   ```bash
   git fetch origin referencia/anfeca-8097-20261207
   REF=origin/referencia/anfeca-8097-20261207
   TMP=$(mktemp -d)
   for N in certificacion_anfeca-1.0.7.tar.gz certificacion_anfeca-1.0.7.tar.gz.sha256; do
       git show "$REF:docs/fase15-recuperada-20261208/paquete-institucional/$N" > "$TMP/$N"
   done
   (cd "$TMP" && sha256sum -c "certificacion_anfeca-1.0.7.tar.gz.sha256")
   mkdir "$TMP/institucional-107"
   tar --no-same-owner -xzf "$TMP/certificacion_anfeca-1.0.7.tar.gz" -C "$TMP/institucional-107"
   printf 'Base institucional: %s\n' "$TMP/institucional-107"
   ```
2. Conciliar el TAR 1.0.7 con Fase 14, la referencia 8097 del 7 de diciembre y las once fuentes del 8 de diciembre, conservando las correcciones institucionales. No copiar masivamente ni hacer merge global de la rama de referencia. Las dependencias y los diez archivos de la liga de evidencias deben confrontarse con la base auténtica.
3. Trabajar en la rama de integración propia `integracion/anfeca-h20-1.0.8` (si ya existe, inspeccionar su HEAD y conservar cambios). Publicar código, pruebas y commits identificables. La referencia contiene material de conciliación, no un candidato Fase 15 completo. Vue final OBS04, manifiesto final y otros cambios exclusivamente locales aún requieren cotejo con el servidor antes de desplegar.
4. Implementar H-20 con las restricciones del LEEME. PostgreSQL mantiene los estados generales 7, 8, 9. Las etapas RF/FA/DP/CA requieren evidencia JSON privada con fechas originales y lectura histórica; no eliminar eventos existentes ni inventar autorizaciones. Resolver la consistencia entre transacciones y archivos, incluyendo FA y CA cuando no haya cambios relacionales que permitan distinguir commit de rollback. Si no se demuestra recuperación inequívoca, mantener desactivada la nueva persistencia. No crear tablas, campos, llaves, índices, secuencias o catálogos. No reutilizar campos para fines ajenos.
5. Preservar Solicitantes, Coordinación, Vue, acuses, expedientes y reglas de evaluación (primera vez y refrendo normal con puntuación; artículos 13/14 con evaluación y puntuación NULL). No implementar Evaluadores, Dictamen, Actas o nueva emisión en esta tarea. PHP 8.3.37 y 8.5.12. Probar en laboratorio aislado con datos sintéticos.
6. Entregar diferencias, pruebas efectivamente ejecutadas, matriz de fallos, respaldo y reversión. No publicar en 8097 ni producción, no generar un TAR institucional definitivo, hasta cotejar los cambios locales faltantes y verificar que el procedimiento institucional preserva el almacenamiento privado.

**Empezar la implementación ahora con el material disponible.** No repetir una auditoría general. La responsable ya autorizó trabajar con la referencia parcial, pero no declarar una equivalencia que no se haya probado. Este archivo sustituye la instrucción anterior que requería esperar el TAR 1.0.7.
