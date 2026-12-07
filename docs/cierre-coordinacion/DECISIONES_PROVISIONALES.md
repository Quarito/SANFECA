# Decisiones provisionales (requieren validación institucional)

1. **Almacenamiento privado auxiliar** (`storage/app/private/anfeca`, configurable con `ANFECA_ALMACEN_PRIVADO`): guarda evidencia de procedencia, auditoría de correcciones, incidencias y confirmaciones. Es **provisional**, no una segunda base de datos general; está detrás de `AlmacenPrivado` y `RepositorioIncidencias` (sustituibles). Debe respaldarse junto con PostgreSQL; sin él, los certificados transferidos quedan «requiere conciliación».
2. **Transferencia sin evaluación**: solo si `certificado.cert_id_evaluacion` y `refrendo_certificado.rece_id_evaluacion` admiten NULL; en la estructura estricta se detiene con `impedimento_estructural`. No se inventan evaluaciones.
3. **Artículos 13/14 históricos**: `rece_art13=false` y `rece_art14=NULL` significan «no acreditado», no «no aplica»; no se atribuyen sin evidencia.
4. **Correo** solo para contraseñas y acceso de coordinación; los avisos de antecedentes son internos.
5. **Liga de activación**: token firmado sin almacenamiento, atado al hash de contraseña; solicitar otra liga invalida las anteriores porque rota el hash.
6. **Banderas** `ANFECA_CONSULTA_OPERATIVA_REFRENDO` y `ANFECA_CONFIRMACION_ANTECEDENTES`: apagadas hasta validar.
7. Catálogo institucional: estado `Completado` = ID 9 y documentos 6/7 se esperan en la base; la aplicación no los crea.
