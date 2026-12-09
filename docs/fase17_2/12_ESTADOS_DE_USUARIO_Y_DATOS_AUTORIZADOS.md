# Fase 17.2 · E · Estados de usuario y DATOS_AUTORIZADOS

Se **diferencian** cinco conceptos que el modelo físico no separa y que no se normalizan masivamente:

| Concepto | Dónde vive | Quién lo decide | Efecto |
|---|---|---|---|
| Habilitación de la cuenta | `usuario.usua_estatus` (`ACTIVO` / `INACTIVO`) | Administración de cuentas | Permite o impide el acceso. Una cuenta administrativa `INACTIVA` es una decisión deliberada, **no** un error técnico (el diagnóstico la marca `info`). |
| Autorización de datos personales | Valor histórico `DATOS_AUTORIZADOS` en `usua_estatus` (bandera `ANFECA_AUTORIZACION_JSON=false`) **o** evidencia JSON por persona (bandera `true`) | Solicitante | Bloquea la edición de datos personales; con la bandera activa **no** altera el estatus de la cuenta. |
| Bloqueo | Derivado de la autorización de datos y de las etapas | Aplicación | Solo bloquea datos, no el acceso. |
| Estado de la solicitud | `estado_solicitud` + `c_estado_solicitud` (BO/EN/CO; estados históricos 1–6 en lectura) | Flujo del trámite | No modifica el estatus de la cuenta. |
| Etapas (H-20) | JSON privado `EtapasSolicitud` (bandera `ANFECA_ETAPAS_JSON`) | Flujo del trámite | Consolida H-20 sin crear estados en el catálogo. |

## Estados históricos (AUD005-01)
Los estados 1–6 del catálogo histórico se leen de forma **compatible**; no se crean estados ni se reescriben. La consolidación de H-20 se hace en el JSON privado. El control de liberación falla ante un estado no autorizado nuevo (`pruebas_f172_proteccion_catalogos` P2-est).

## Banderas
Las cuatro combinaciones `ANFECA_ETAPAS_JSON × ANFECA_AUTORIZACION_JSON` se prueban con `ejecutar_combinaciones_json.sh` (apagada/encendida), y la activación **configurada frente a efectiva** (con testigo de commit) con `pruebas_f17_json_efectivo`.

## Qué NO se hace
No se normalizan estatus existentes (`activo` en minúsculas, valores fuera de catálogo): se **detectan** y se informan.
