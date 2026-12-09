# F17-06 · Matriz EMPÍRICA de rutas × perfiles (generada por `pruebas_f17_seguridad.php`)

Laboratorio (datos ficticios; PHP 8.3.6, PostgreSQL PostgreSQL 16.15). Cada celda es el código HTTP real devuelto por la aplicación al ejecutar la ruta con ese perfil. Las rutas con parámetros usan el folio de un expediente de la **zona 7** (para comprobar alcance e IDOR). Las rutas `/admin` de escritura solo se ejercen con un identificador inexistente.

**Lectura:** `200` = accede · `302 → /login` = redirige al acceso · `302 → /admin|/coordinacion` = redirige a su propio módulo · `403/404/419/423` = denegado.

Perfiles: solicitante A = zona 5; solicitante B = zona 7; regional = coordinador de la zona 5 (privilegios asignados solo en la copia de laboratorio); admin técnico = rol `admin` de laboratorio.

| Método | Ruta | Middleware | invitado | solicitante A (zona 5) | solicitante B (zona 7) | regional (zona 5) | superusuario | admin técnico |
|---|---|---|---|---|---|---|---|---|
| GET | `/` |  | 302 → /login | 302 → /registro/completado | 302 → /registro/completado | 302 → /coordinacion | 302 → /coordinacion | 302 → /mis-datos |
| GET | `/login` | guest | 200 | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| POST | `/login` | guest, throttle:login | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| GET | `/panel` | auth, solo.solicitantes | 302 → /login | 302 → /registro/completado | 302 → /registro/completado | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/mis-datos` | auth, solo.solicitantes | 302 → /login | 200 | 200 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| PUT | `/mis-datos` | auth, solo.solicitantes | 302 → /login | 302 → /mis-datos | 302 → /mis-datos | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/mis-datos/autorizar` | auth, solo.solicitantes | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/datos-personales` | solo.solicitantes | 200 | 302 → /mis-datos | 302 → /mis-datos | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/datos-personales` | solo.solicitantes | 302 →  | 302 → /mis-datos | 302 → /mis-datos | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/recuperar` | guest | 200 | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| POST | `/recuperar` | guest, throttle:recuperacion | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| GET | `/recuperacion-enviada` | guest | 200 | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| GET | `/restablecer` | guest | 200 | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| POST | `/restablecer/validar` | guest, throttle:restablecer | 200 | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| POST | `/restablecer` | guest, throttle:restablecer | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| GET | `/sesion/estado` | throttle:30,1 | 200 | 200 | 200 | 200 | 200 | 200 |
| POST | `/sesion/continuar` | throttle:30,1 | 200 | 200 | 200 | 200 | 200 | 200 |
| GET | `/sesion-finalizada` |  | 200 | 302 →  | 302 →  | 302 →  | 302 →  | 302 →  |
| GET | `/catalogos/codigo-postal/{codigoPostal}` | throttle:60,1 | 404 | 404 | 404 | 404 | 404 | 404 |
| GET | `/guia` |  | 200 | 200 | 200 | 200 | 200 | 200 |
| GET | `/registro/certificacion` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 200 | 200 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/certificacion` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/certificacion/consultar` | auth, solo.solicitantes, datos.autorizados, datos.autorizados | 302 → /login | 302 →  | 302 →  | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/certificacion/antecedentes/incidencia` | auth, solo.solicitantes, datos.autorizados, throttle:6,1 | 302 → /login | 404 | 404 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/refrendo` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/refrendo` | auth, solo.solicitantes, datos.autorizados, App\Http\Middleware\ConvocatoriaOperativa | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/catalogos/posgrados` | auth, solo.solicitantes, datos.autorizados, throttle:60,1 | 302 → /login | 302 →  | 302 →  | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/catalogos/licenciaturas` | auth, solo.solicitantes, datos.autorizados, throttle:120,1 | 302 → /login | 302 →  | 302 →  | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/formacion-academica` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 200 | 200 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/formacion-academica/institucion` | auth, solo.solicitantes, datos.autorizados, throttle:60,1 | 302 → /login | 403 | 403 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/formacion-academica` | auth, solo.solicitantes, datos.autorizados, App\Http\Middleware\ConvocatoriaOperativa | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/formacion-academica/autorizar` | auth, solo.solicitantes, datos.autorizados, App\Http\Middleware\ConvocatoriaOperativa | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/documentos-probatorios` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 200 | 200 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/documentos-probatorios` | auth, solo.solicitantes, datos.autorizados, App\Http\Middleware\ConvocatoriaOperativa | 302 → /login | 302 → /registro/certificacion | 302 → /registro/certificacion | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/documentos-probatorios/complementar-liga` | auth, solo.solicitantes, datos.autorizados, throttle:10,1 | 302 → /login | 409 | 409 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/documentos-probatorios/formato-articulo-14` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 404 | 404 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/documentos-probatorios/ver/{campo}` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 200 | 404 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/compromiso` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 200 | 200 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/compromiso/guardar` | auth, solo.solicitantes, datos.autorizados, App\Http\Middleware\ConvocatoriaOperativa | 302 → /login | 302 →  | 302 →  | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/completado` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 200 | 200 | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| POST | `/registro/completado/confirmar` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 302 → /registro/completado | 302 → /registro/completado | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/registro/acuse/{solicitudId}` | auth, solo.solicitantes, datos.autorizados | 302 → /login | 404 | 503 [Symfony\Component\HttpKernel\Exception\HttpException: El acuse no está disponible tempora] | 302 → /coordinacion | 302 → /coordinacion | 302 → /admin |
| GET | `/coordinacion` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 200 | 200 | 302 → /login |
| GET | `/coordinacion/api/instituciones/afiliacion` | auth, coordinacion, throttle:60,1 | 302 → /login | 302 → /login | 302 → /login | 302 →  | 302 →  | 302 → /login |
| GET | `/coordinacion/api/indicadores` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 200 | 200 | 302 → /login |
| GET | `/coordinacion/solicitudes` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 200 | 200 | 302 → /login |
| GET | `/coordinacion/coordinadores` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 200 | 302 → /login |
| POST | `/coordinacion/coordinadores` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/certificado-anterior` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/modalidad` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/coordinadores/{coordinador}/administrar` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| GET | `/coordinacion/evaluaciones` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 409 | 409 | 302 → /login |
| POST | `/coordinacion/evaluaciones/{solicitud}` | auth, coordinacion, throttle:30,1 | 302 → /login | 302 → /login | 302 → /login | 302 →  | 302 →  | 302 → /login |
| GET | `/coordinacion/certificados` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 200 | 302 → /login |
| POST | `/coordinacion/certificados/{certificado}/corregir` | auth, coordinacion, throttle:10,1 | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| GET | `/coordinacion/api/solicitudes` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 200 | 200 | 302 → /login |
| GET | `/coordinacion/prototipos/revision-documental` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 404 | 302 → /login |
| GET | `/coordinacion/seguimiento` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 200 | 200 | 302 → /login |
| GET | `/coordinacion/api/seguimiento` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 200 | 200 | 302 → /login |
| GET | `/coordinacion/seguimiento/antecedentes-pendientes` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 404 | 302 → /login |
| POST | `/coordinacion/seguimiento/antecedentes-pendientes/{incidencia}/atender` | auth, coordinacion, throttle:30,1 | 404 | 404 | 404 | 404 | 404 | 404 |
| POST | `/coordinacion/seguimiento/antecedentes-pendientes/{incidencia}/resolver` | auth, coordinacion, throttle:30,1 | 404 | 404 | 404 | 404 | 404 | 404 |
| GET | `/coordinacion/seguimiento/{usuario}/json` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 200 | 302 → /login |
| GET | `/coordinacion/seguimiento/{usuario}` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 200 | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 200 | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}/documentos/{campo}` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 404 | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/recepcion` | auth, coordinacion, throttle:15,1 | 302 → /login | 302 → /login | 302 → /login | 404 | 302 →  | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}/acuse` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 503 [Symfony\Component\HttpKernel\Exception\HttpException: Acuse temporalmente no disponible.] | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}/acuse/historial` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 503 [Symfony\Component\HttpKernel\Exception\HttpException: Historial temporalmente no disponibl] | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}/acuse/version/{version}` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 503 [Symfony\Component\HttpKernel\Exception\HttpException: Versión temporalmente no disponible] | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}/revision` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 200 | 302 → /login |
| GET | `/coordinacion/solicitudes/{solicitud}/documentos/{campo}/revisiones` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 403 | 404 | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/documentos/{campo}/revisiones` | auth, coordinacion, throttle:30,1 | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/formacion` | auth, coordinacion, throttle:15,1 | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/certificacion` | auth, coordinacion, throttle:15,1 | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/datos-personales` | auth, coordinacion, throttle:15,1 | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| POST | `/coordinacion/solicitudes/{solicitud}/documentos/{campo}/sustituir` | auth, coordinacion, throttle:15,1 | 302 → /login | 302 → /login | 302 → /login | 403 | 302 →  | 302 → /login |
| GET | `/coordinacion/dictamenes-demo` | auth, coordinacion | 302 → /login | 302 → /login | 302 → /login | 404 | 404 | 302 → /login |
| GET | `/coordinacion/dictamenes-demo/{formato}/pdf` | auth, coordinacion, throttle:30,1 | 302 → /login | 302 → /login | 302 → /login | 404 | 404 | 302 → /login |
| GET | `/admin` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| GET | `/admin/usuarios` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| GET | `/admin/usuarios/datos` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| GET | `/admin/usuarios/{id}/detalle` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 404 |
| GET | `/admin/seguimiento` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| GET | `/admin/diagnostico` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| GET | `/admin/sistema` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| GET | `/admin/incidencias` | auth, admin | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 200 |
| POST | `/admin/reautenticar` | auth, admin, throttle:reautenticacion | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 →  |
| POST | `/admin/usuarios` | auth, admin, admin.reauth, throttle:30,1 | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 423 |
| POST | `/admin/usuarios/{id}/{op}` | auth, admin, admin.reauth, throttle:30,1 | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 302 → /login | 423 |
