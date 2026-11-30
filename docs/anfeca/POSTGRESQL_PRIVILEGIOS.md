# PostgreSQL · configuración y privilegios del rol operativo (certificacion_anfeca)

## Principios

- La base `certificacion_anfeca` (en minúsculas) la **restaura y administra por separado** el administrador de PostgreSQL.
- Ni la aplicación ni el instalador ejecutan SQL de estructura, `GRANT`, migraciones, seeders ni restauraciones.
- **Roles:**
  - **Propietario** de las tablas: un rol institucional, preferentemente `NOLOGIN`.
  - **Operativo** de Laravel (p. ej. `anfeca_app`): `LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE`. No puede ser `postgres` ni el propietario, y no debe heredar del propietario.
- **Conexión:** `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` en `.env`; la contraseña viene de un archivo 0600. `DB_SSLMODE=require` si PostgreSQL está en otro equipo.

## Modelo esperado

- Firma: **38 tablas, 190 atributos, 38 PK, 38 FK, 38 secuencias, 98 índices** (`38|190|38|38|38|98`).
- Referencia: `referencia/anfeca_modelo_38_tablas_vigente.sql` (SHA-256 en `.sha256`).
- Comprobación: `php artisan anfeca:verificar-esquema --referencia=fisica` compara tablas, columnas, tipos, nulabilidad (solo `certificado.cert_id_evaluacion` admite NULL o NOT NULL, H-INST-002), PK, FK e índices. No escribe.

## Privilegios mínimos

Archivo: `instalacion_nueva/sql/permisos_minimos_rol_operativo.sql`. Lo ejecuta manualmente el administrador; con `-v simular=1` se revierte.

| Privilegio | Objetos |
|---|---|
| `CONNECT`, `USAGE` del esquema | `certificacion_anfeca`, `public` |
| `SELECT` | Todas las tablas (catálogos, histórico y solicitudes) |
| `INSERT` | `persona`, `usuario`, `domicilio`, `comunicacion`, `solicitud`, `estado_solicitud`, `solicitud_documento`, `estado_solicitud_documento`, `pago`, `persona_estudio_profesional` |
| `UPDATE` | `persona`, `usuario`, `domicilio`, `comunicacion`, `solicitud`, `persona_estudio_profesional` |
| `DELETE` | `comunicacion`, `persona_estudio_profesional` (reemplazo de teléfonos y formación) |
| `INSERT` por columna | `estudio_profesional` (`espr_id_nivel_profesional`, `espr_nombre`, `espr_estado`, `espr_id_area_certificacion`): registro de título no catalogado |
| `USAGE` de secuencias | Las de las tablas anteriores con `INSERT` |

**No se otorga:**
- escritura en catálogos institucionales ni en `historico_certificado`;
- escritura en `certificado`, `refrendo_certificado`, `evaluacion` ni `dictamen`;
- `CREATE` en `public`, `TRUNCATE`, `REFERENCES` ni `TRIGGER`.

## Verificación de privilegios efectivos (bloquea la puesta en marcha)

```bash
sudo -u apache php instalacion_nueva/verificar_instalacion.php /var/www/anfeca certificacion_anfeca
```

Usa `has_table_privilege`, `has_column_privilege` y `has_sequence_privilege` con el **rol de la conexión de Laravel**:
- Cualquier privilegio faltante es BLOQUEA (salida 1) y el instalador se detiene.
- Un privilegio de más (escritura en catálogos o histórico, o `CREATE` en `public`) se reporta como AVISO.

## Estado validado en laboratorio

Base `certificacion_anfeca` con datos ficticios y rol `anfeca_app` sin privilegios previos.
- La simulación del SQL no otorga nada.
- La aplicación otorga lo mínimo.
- El verificador reporta «privilegios mínimos completos» y «sin escritura general en catálogos/histórico».
- Con ese rol pasaron las suites funcionales (`RESULTADOS_PRUEBAS_FINAL.md`).
