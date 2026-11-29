# ANFECA Entrega V2

Base institucional `3480c68f077adafc324065119ebde6c7b8351238`. Las modalidades son independientes. Los datos, el catálogo SEPOMEX institucional y los certificados se trasladan por el canal institucional definido en la entrega anterior.

## Actualizar solamente el código de 8090

Extraiga el paquete verificado en un directorio privado. En la raíz extraída ejecute:

```bash
sha256sum --strict -c SHA256SUMS
cd actualizacion_8090
sudo python3 aplicar.py --simular
sudo python3 aplicar.py --aplicar
```

Se comprueba cada archivo anterior, se respalda, se copian primero los recursos nuevos de Vite y se verifica el acceso por HTTP. Un cambio local no identificado detiene la aplicación. El comando de reversión aparece después de aplicar. El respaldo queda bajo `/var/backups/anfeca8090/`. La reversión de archivos conserva los datos existentes, incluidos títulos que se hayan dado de alta. El parche no invoca Git, npm, Composer, PostgreSQL ni la carga histórica.

## Servidor nuevo y dependencias offline

Use el diagnóstico e instalador incluidos en `scripts/` con una configuración separada. Prepare `REFERENCIA` con el exportador de la entrega institucional, una copia íntegra y verificada del esquema y sus catálogos. Si la referencia incluye SEPOMEX, no se necesita otro volcado postal. Conserve el histórico y sus huellas en su paquete cifrado independiente. Verifique manualmente PHP y PHP-FPM 8.5.12 antes de ejecutar la instalación. Ejecute el diagnóstico y la simulación antes de decidir la aplicación. Cierre solo al verificar que el histórico autorizado está presente y coincide, según OBS-016.

## Alta de títulos

La escritura se realiza solo al guardar la formación y en su misma transacción. PostgreSQL debe dar al rol de la aplicación `SELECT` sobre la tabla como en la versión institucional, `INSERT` únicamente en las cuatro columnas de la cláusula siguiente y `USAGE` en la secuencia. No hay autorización para editar o eliminar programas. La administración aplica los permisos después de verificar el rol y la base en el servidor aislado. Esta entrega no intenta obtener permisos por sí misma.

```sql
GRANT INSERT (espr_id_nivel_profesional, espr_nombre, espr_estado, espr_id_area_certificacion)
ON public.estudio_profesional TO rol_operativo_verificado;
GRANT USAGE ON SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq
TO rol_operativo_verificado;
```

El alta reutiliza una coincidencia única activa del mismo nivel y área y rechaza coincidencias ambiguas o incompatibles. El bloqueo transaccional coordina altas desde el portal. La lista de origen no se reemplaza durante un refrendo cuando ya existe un estudio. Ante falta de permiso el guardado se detiene con un mensaje específico. No se debe retirar un permiso de secuencia que ya existía al revertir el parche.

## Convocatorias y nombres

El registro y el envío consultan las fechas inclusivas en horario de Ciudad de México. Una convocatoria cancelada, futura, cerrada o ambigua no admite operaciones nuevas. El esquema tiene relación de certificación y tipo, pero no relaciones explícitas de convocatoria con modalidad ni personal. Se mantiene el mapa aprobado para las convocatorias 1, 2 y 3 de ANFECA 2027. Para otras convocatorias se exige que las descripciones identifiquen sin ambigüedad la modalidad y el personal. Si los datos reales no utilizan esas descripciones, la activación queda pendiente de una clasificación institucional.

Los nombres se homologan en la presentación del solicitante sin cambiar el registro fuente ni la regla histórica OBS-015.
