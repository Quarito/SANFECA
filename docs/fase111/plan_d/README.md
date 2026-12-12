# ANFECA 1.1.1 · Plan D · RC1 de QA

**NO APTO para producción.** TAR exclusivo del banco aislado. No instalarlo en 8097 ni en producción. Los mandatos sintéticos vencen el 26 de diciembre de 2026 a las 04:47:37 UTC. Tras esa fecha se deben volver a emitir y firmar con otra llave de laboratorio y validar el nuevo candidato. Nunca atrasar el reloj institucional.

## Base y diagnóstico

Se preservó el RC1 de 1aacb038937628f8548c90814831900b55de6d96 (SHA-256 225bd1f300875a1bd8a23626eb4fa8f9b0ebe1b059a27f22c2fe108a313da066). Los dos avances posteriores de la referencia añadieron bancos y documentación con evidencias. La rama parte de 7234574005674fd4c3e10cb969918449f0a50d1f. Código en c5ab366e09da92243a24f76a412408bdfe22e2e8. Ver archivos.txt para las 17 rutas y matriz.csv para los resultados. Los bancos y este informe se publican por separado del código de aplicación.

Una cuenta activa con rol admin puede carecer del vínculo técnico exigido por el backend. Restablecer únicamente la clave no resuelve esa condición. No se inspeccionó la cuenta productiva ni se atribuye una causa a su fallo. D1 restablece la credencial de la cuenta inequívoca y puede crear el vínculo faltante. Un vínculo existente inválido, una revocación, una persona inactiva, datos dispares o cuentas ambiguas bloquean la operación. Se requiere aclaración institucional en esos casos. El cierre del Plan A no autoriza ni impide D. Se mantienen los flujos A, B y C, la resolución común de identificadores y la recuperación por cuenta.

## Qué se probó

Se ejecutó el TAR extraído con PHP 8.5.12, Laravel 13.42.0 y Chromium 151 en Linux de laboratorio. El vendor local difiere del lock en 20 versiones. Playwright atendió peticiones del navegador mediante el kernel HTTP en proceso y cookies separadas por contexto. El puente entrega las redirecciones por navegación y captura los correos de Laravel en memoria. No se abrió ningún puerto. Esto deja fuera TLS, transporte SMTP, cookies de Apache y reglas de producción. El socket local no estaba disponible. PostgreSQL 18.7 ejecutó SQL, bloqueos y transacciones reales en modo monousuario de laboratorio con transporte por entrada y salida estándar. Se usaron proyecciones TEMP y datos inventados. No se reprodujeron todas las restricciones institucionales ni el controlador PDO de 060.

* http.txt y capturas documentan el menú, reautenticación, D1, D2, D3, tres sesiones, cierre y nuevo ingreso, alias, acceso a Usuarios y su API, CSRF 419, denegaciones 403 y 401 y reutilización 422. El primer ensayo intentó Usuarios como nacional antes de emitir y perdió la sesión. Se movió esa comprobación al final y se volvió a ingresar después. El operador no adquiere facultades técnicas.
* servicios.txt incluye el rechazo del COMMIT con restricción diferida temporal, transacción abortada, reintento, interrupción inyectada al retornar del COMMIT antes del sellado, conciliación y recuperación de contraseña. La conservación del expediente se comprobó por comparación de filas y un testigo privado. Las pruebas negativas del servicio verifican rechazo, varias capturan cualquier excepción. La indisponibilidad del correo se indujo seleccionando un transporte inexistente. No se midió entrega SMTP.
* paquete.txt cubre la integridad y los rechazos del ensamblador. Se compiló Vite con fuentes locales. El manifiesto registra 386 huellas de código. TODOS.sha256 cubre los 453 archivos incluidos. El manifiesto declara correspondencia exacta falsa porque se ensambló desde un directorio con recursos compilados, llave pública y mandatos sintéticos. Permisos verificados 750/640 y public 755/644. Se simuló la extracción sobre cuatro testigos de configuración, vendor y almacenamiento. No se ejecutó despliega-app.
* La matriz agrupa criterios de aceptación. Varias filas comparten una misma prueba. B11, S20 y S28 quedan NO EJECUTADO. Se preservó el primer acceso D durante las otras altas. Falta hacerlo con un administrador previamente habilitado por un plan anterior y comprobar su vínculo byte a byte. Falta enfrentar dos emisores y dos consumidores con conexiones PostgreSQL independientes y estado compartido en QA. Exigir un solo resultado efectivo, una cuenta y una sola liga utilizable. No usar TEMP de sesiones distintas como prueba de concurrencia.
* Se consultaron los antecedentes en docs/fase111/evidencias (39, 24, 20 y 10). Los bancos originales y la regresión completa de registro, formación, certificación, documentos, compromiso, envío, acuse, zonas, Seguimiento, Evaluaciones, Reportes, sesiones y catálogos quedan NO EJECUTADO en este candidato. El banco nuevo cubre las dependencias indicadas en la matriz. PHP 8.3.37, PostgreSQL 18.6, AlmaLinux, Apache, correo institucional y despliegue en 060 quedan NO EJECUTADO. Actas, Dictámenes y su visibilidad quedan pendientes sin cambios.

## Validar en 060

Colocar este ZIP de herramientas y el TAR de QA en /root/CERTIFICACION_ANFECA/RECEPCION/FINAL_111. Requiere Bash, PHP CLI con pdo_pgsql, Python 3 con Playwright y Chromium disponible, vendor de referencia legible sin enlaces y credenciales QA preexistentes por libpq. Usar PGHOST, PGPORT y PGUSER del ambiente aislado existente y autenticación ya configurada. No introducir contraseñas en el DSN. Se exige una base vacía certificacion_anfeca_alta_qa en PostgreSQL 18.6 con permiso TEMP y PL/pgSQL. No apuntar a datos operativos. Para un Chromium existente fuera de Playwright definir ANFECA_CHROMIUM con su ruta absoluta.

```bash
set -euo pipefail
umask 077
B=/root/CERTIFICACION_ANFECA
cd "$B/RECEPCION/FINAL_111"
Q=$(mktemp -d "$B/DESARROLLO/PLAN_D_XXXXXX")
unzip -q ANFECA_Plan_D_validacion.zip -d "$Q"
F=certificacion_anfeca-1.1.1-plan-d-rc1-qa.tar.gz
sha256sum -c "$Q/$F.sha256"
export ANFECA_QA_PG_DSN='pgsql:dbname=certificacion_anfeca_alta_qa'
bash "$Q/scripts/anfeca_verificacion/laboratorio/plan_d/validar060.sh" "$PWD/$F" /var/www/ANFECA_8097/vendor
```

Se copia únicamente vendor para el banco, se comparan las dependencias del lock y se elimina el directorio de trabajo al salir. El banco ignora el .env activo. Las evidencias se guardan bajo EVIDENCIAS/PLAN_D_*. Repetir con el CLI 8.3.37 en PATH cuando esté disponible. No declarar éxito ante cualquier salida distinta de cero o si falta PASS Banco integrado QA. Este banco no cubre por sí solo los tres criterios pendientes.

## Uso y recuperación

1. El operador entra con su propia cuenta nacional a Coordinación → Altas administrativas, /coordinacion/altas-administrativas. Selecciona la referencia otorgada por el firmante y su operación, escribe el correo autorizado, confirma y proporciona su propia contraseña en cada acción. El backend contrasta mandato, vigencia, cuenta, persona, alias, rol, alcance nacional, privilegio técnico del rol de destino y revocaciones. No se comparte cuenta ni se atribuye la acción a otra persona.
2. El titular abre el enlace recibido en una sesión sin autenticar. En /invitacion-administrativa confirma correo, CURP, RFC y contraseña de al menos 12 caracteres con confirmación. Para una persona nueva añade nombre y apellido. La liga lleva un secreto en fragmento que la interfaz retira del historial. No reenviar ni registrar la URL. El operador nunca recibe la contraseña ni el secreto.
3. Conservar el identificador devuelto e iniciar sesión en /login. Los alias históricos se respetan. Para una cuenta nueva se intenta la parte local, luego la base truncada a 58 caracteres seguida de .admin. Si sigue ocupada se rechaza. Solicitud y coordinación mantienen sus identificadores y contraseñas.
4. Volver al panel para consultar el estado. Una liga dura hasta 30 minutos, acotada por el mandato. Reenviar después de un minuto invalida la anterior. Cancelar inutiliza la liga pendiente. Si falla el correo o el guardado, consultar el estado antes de reenviar. Si falla la captura, reintentar dentro de vigencia. No cambia la sesión general de 120 minutos ni su aviso de 15 segundos.
5. Tras una interrupción comprobar la cuenta antes de repetir. El testigo privado con HMAC vincula el XID de PostgreSQL. Una transacción confirmada impide un segundo consumo. Ante aborto verificable se resguarda el vínculo generado por esa operación al conciliar. Un XID no verificable requiere revisión institucional. Preservar el registro, los cierres y la auditoría. Nunca borrar JSON ni reabrir cierres manualmente. Para revertir una instalación conservar la versión anterior y respaldos coordinados de base y almacenamiento. Detener nuevas invitaciones y conciliar altas confirmadas antes de volver a código que no reconoce vínculos D. No restaurar aisladamente la base o los archivos.

## Condiciones previas a una única instalación institucional

Se propone que la autoridad competente de ANFECA emita resolución expresa y designe a un firmante independiente de operador y destinatario. No se acreditó esa autorización. Debe aprobar las identidades, buzones, operación por persona, vigencia que cubra la segunda alta, facultades, retención de auditoría y procedimiento de revocación. El firmante conserva la resolución y asocia su SHA-256 al mandato. La firma no comprueba por sí sola la competencia jurídica del firmante. Para un operador que también sea destinatario se exige aval independiente explícito y propia_aprobada. No puede otorgárselo desde su sesión.

El operador puede renunciar en el panel con reautenticación mientras haya una opción disponible sin concluir. El registro privado bloquea las nuevas emisiones y consumos de ese operador. La institución puede deshabilitar la cuenta operadora por el procedimiento vigente. Una retirada selectiva por terceros sin desactivar esa cuenta requiere el procedimiento de revocación institucional o retirar los mandatos en una versión autorizada. La caducidad del mandato impide nuevas operaciones. No caduca el vínculo técnico ya confirmado. La baja de acceso es distinta y corresponde a la autoridad técnica mediante la revocación existente de la cuenta (AutorizacionTecnica::revocar). No se habilita el borrado de revocaciones.

El firmante trabaja fuera de línea antes del ensamblado, con PHP, OpenSSL, mbstring y el árbol de herramientas. Entrada JSON privada por mandato con email, curp, rfc, alias_operador, alias_objetivo, operador y persona_operadora (IDs enteros), usuario y persona (IDs del destino), operacion (recuperar o alta), base exacta, resolucion (SHA-256 hexadecimal), facultades (arreglo tecnico o tecnico y usuarios), desde y hasta (época Unix), propia_aprobada (booleano) y catalogo_ratificado (SHA-256). Para D1 indicar ambos IDs y alias histórico. Para D2 usuario cero, persona existente y alias_objetivo vacío. Para D3 ambos cero y alias vacío. Conservar la referencia que imprime el generador para el operador. No incluir entradas, claves privadas ni credenciales en Git ni en el TAR. No generar documentos reales durante QA.

```bash
php scripts/operacion/seguridad/emitir_mandato_admin.php institucional "$ENTRADA" "$PRIVADA" "$MANDATO" 3<"$CANAL_PRIVADO"
```

Usar el descriptor 3 para la frase de paso custodiada, o /dev/null si no procede. Repetir por operación. La raíz RSA de producción queda fijada en PoliticaAltaAdmin. Se exigen origen HTTPS institucional, APP_ENV production, APP_URL exacta, base coincidente, cuenta activa y datos vigentes. Confirmar antes de armar que la clave pública corresponde a la raíz actual y que no quedarán fuera documentos vigentes de A, B o C. El ensamblador sustituye la configuración pública. Incorporar explícitamente los documentos vigentes mediante --autorizacion, --politica y --recuperacion repetible según inventario. Si falta alguno, detener la entrega.

El catálogo de QA es el histórico 4547de8f1aad6a56fa1bbd3c311981f1c0ed8bc671cd1710e534f3c6ac79b405. Solicitar ratificación de procedencia y contenido del consolidado. Conciliar en lectura mediante sha256sum /var/www/ANFECA_8097/database/referencia_institucional/catalogos_referencia.json. El valor autorizado debe coincidir exactamente con el SHA de la siguiente orden, la firma y el archivo del 8097. Nunca copiar el histórico al activo.

Ejemplo para el ensamblador autorizado, únicamente después de cerrar las pruebas. Requiere una base limpia de versión 1.1.1 sin material de laboratorio, coincidencia byte a byte del código y recursos con el 8097 ya validado por la institución y el arreglo HISTORICOS con los documentos vigentes. La ruta activa no fue intervenida. Si sigue con otra versión la comprobación debe detenerse. El TAR QA no es el original de producción.

```bash
bash scripts/operacion/paquete/incorporar_en_paquete.sh "$BASE_LIMPIA" \
  --instalado=/var/www/ANFECA_8097 --llave="$PUBLICA" --plan-d \
  --mandato="$RECUPERAR" --mandato="$ALTA" "${HISTORICOS[@]}" \
  --catalogo-ratificado=b0853998896d6f745bcfed565e36d05deadcfff9760c120d288d96b907891fca \
  --salida=certificacion_anfeca-1.1.1.tar.gz
```

Antes de entregar verificar versión, manifiesto, permisos, contenido público y huella de salida. Validar con una copia aislada del procedimiento real despliega-app que se preservan APP_KEY, configuración, base, almacenamiento, auditoría, SELinux, grupos y permisos efectivos de Apache y PHP-FPM. Confirmar arranque de Laravel sin caché obsoleta, respuesta HTTP y MIME de Vite y entrega SMTP controlada. No se conoce aquí la implementación de esa herramienta. Cualquier necesidad de ajuste posterior impide liberar. Solo al concluir todo, el responsable instalaría un único TAR con despliega-app. Ninguna orden de este informe es para ejecutar en producción.
