#!/usr/bin/env python3
"""
ANFECA · OBS-027 (convocatorias desde PostgreSQL) y OBS-028 (nombres propios), de extremo a extremo por HTTP.
SOLO base y copia de PRUEBA con datos ficticios. Las fechas y estados de las convocatorias FICTICIAS se cambian aquí
(simulación de fecha por datos: el reloj del servidor no se toca) y se restauran al terminar.
Variables: las de e2e_8088.py (ANFECA_URL, PGHOST, PGPORT, PGDATABASE, PGUSER, PGPASSWORD).
"""
import os, re, sys, threading
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import e2e_8088 as e  # noqa: E402
import prueba_obs_017_024 as o  # noqa: E402

sql, uno, Cliente = e.sql, e.uno, e.Cliente
resultados = []
MSJ = {
    'sin': 'Actualmente no existe una convocatoria vigente para iniciar su solicitud de certificación.',
    'futura': 'El periodo de registro de esta convocatoria aún no ha iniciado.',
    'vencida': 'El periodo de registro de esta convocatoria ha concluido.',
    'no_aplica': 'No existe una convocatoria vigente aplicable',
    'plazo': 'no es posible enviarla fuera del plazo',
}


def prueba(n, nombre, ok, detalle=''):
    resultados.append(bool(ok))
    print(('APROBADA ' if ok else 'FALLIDA  ') + f'[{n:02d}] {nombre}' + (f' — {detalle}' if detalle and not ok else ''))


HOY = "(now() at time zone 'America/Mexico_City')::date"
ORIGINAL = sql('select c.conv_id_convocatoria, c.conv_fecha_inicio_registro, c.conv_fecha_fin_registro, t.tico_id_tipo_convocatoria, t.tico_estado '
               'from convocatoria c join tipo_convocatoria t on t.tico_id_tipo_convocatoria = c.conv_id_tipo_convocatoria order by 1')


def periodo(ids, inicio, fin):
    # Fecha institucional (America/Mexico_City), la misma que usa la aplicación; no la del servidor PostgreSQL.
    sql(f"update convocatoria set conv_fecha_inicio_registro = {HOY} + ({inicio}), conv_fecha_fin_registro = {HOY} + ({fin}) "
        f"where conv_id_convocatoria in ({','.join(map(str, ids))})")


def vigentes(ids=(1, 2, 3)):
    periodo([1, 2, 3], -60, -1)          # cerradas
    if ids:
        periodo(list(ids), -5, 30)       # abiertas


def restaurar():
    for cid, ini, fin, tipo, estado in ORIGINAL:
        sql('update convocatoria set conv_fecha_inicio_registro = %s, conv_fecha_fin_registro = %s where conv_id_convocatoria = %s', ini, fin, cid)
        sql('update tipo_convocatoria set tico_estado = %s where tico_id_tipo_convocatoria = %s', estado, tipo)


def pagina(c):
    return c.get('/registro/certificacion').text


def iniciar(c, tipo=None, numero='', extra=None):
    datos = {'certificacion': 'ANFECA', 'tipo_personal': tipo or o.TIPO_REFRENDO, 'area_certificacion': o.AREA(2), 'numero_certificado_anterior': numero}
    datos.update(extra or {})
    return c.post('/registro/certificacion', datos, desde='/registro/certificacion')


def errores(c):
    t = c.get('/registro/certificacion').text
    return ' '.join(re.findall(r'<li>(.*?)</li>', t)) + ' ' + ' '.join(re.findall(r'id="aviso-convocatoria"[\s\S]*?</div>', t))


def secuencia():
    return uno('select last_value from ' + uno("select pg_get_serial_sequence('solicitud', 'soli_id_solicitud')"))


TIPO_PAES = uno('select tipa_descripcion from tipo_personal_academico where tipa_id_tipo_personal_academico = 3')


def principal():
    try:
        # ------------------------------------------------------------- 1 · vigente ANFECA y correspondencia (27)
        vigentes()
        c, cu, p = o.persona_autorizada()
        t = pagina(c)
        prueba(1, 'Convocatoria vigente: la pantalla ofrece ANFECA desde PostgreSQL (data-convocatorias) y no muestra aviso',
               '&quot;certificaciones&quot;:[&quot;ANFECA&quot;]' in t and 'id="aviso-convocatoria"' not in t)
        r = iniciar(c)
        s = sql('select soli_id_convocatoria, soli_id_tipo_personal_academico, soli_numero_certificado from solicitud where soli_id_persona = %s', p)
        prueba(27, 'Solicitud de primera vez PTC guarda la convocatoria aplicable (1) y su tipo de personal',
               r.status_code == 302 and s == [['1', '1', '']], str(s))

        # ------------------------------------------------------------- 2 · sin convocatoria (deshabilitadas) y 29 mensajes
        sql("update tipo_convocatoria set tico_estado = 'INA' where tico_id_tipo_convocatoria in (select conv_id_tipo_convocatoria from convocatoria)")
        c, cu, p = o.persona_autorizada()
        t = pagina(c)
        antes = secuencia()
        r = iniciar(c)
        prueba(2, 'Sin convocatoria habilitada: mensaje institucional, sin formulario ni botón, sin solicitud ni folio',
               MSJ['sin'] in t and 'id="vue-seleccion-certificacion"' not in t and not re.search(r'<button type="submit" class="boton">\s*Siguiente', t)
               and r.status_code == 302 and o.solicitud_de(p) is None and secuencia() == antes)
        prueba(11, 'Convocatoria deshabilitada (tipo_convocatoria.tico_estado) no se ofrece', MSJ['sin'] in t)
        prueba(29, 'Mensaje funcional visible sin detalles técnicos', MSJ['sin'] in t and 'SQLSTATE' not in t and 'Exception' not in t)
        restaurar(); vigentes()

        # ------------------------------------------------------------- 3 · futura (fechas de PostgreSQL)
        periodo([1, 2, 3], 10, 40)
        c, cu, p = o.persona_autorizada()
        t = pagina(c)
        ini = uno("select to_char(conv_fecha_inicio_registro, 'DD/MM/YYYY') from convocatoria where conv_id_convocatoria = 1")
        antes = secuencia(); r = iniciar(c)
        prueba(3, 'Convocatoria futura: aviso con las fechas de PostgreSQL; no inicia ni consume folio',
               MSJ['futura'] in t and ini in t and o.solicitud_de(p) is None and secuencia() == antes, ini)

        # ------------------------------------------------------------- 4 · vencida
        periodo([1, 2, 3], -40, -1)
        c, cu, p = o.persona_autorizada()
        t = pagina(c); r = iniciar(c)
        prueba(4, 'Convocatoria vencida: aviso de cierre; no inicia ni usa la convocatoria vencida', MSJ['vencida'] in t and o.solicitud_de(p) is None)

        # ------------------------------------------------------------- 5/6 · día exacto de inicio y de cierre (fechas DATE inclusivas)
        periodo([1, 2, 3], 0, 10)
        c, cu, p = o.persona_autorizada(); iniciar(c)
        prueba(5, 'Día exacto de inicio del registro: permitido', o.solicitud_de(p) is not None)
        periodo([1, 2, 3], -10, 0)
        c, cu, p = o.persona_autorizada(); iniciar(c)
        prueba(6, 'Día exacto de cierre del registro: permitido (día completo, zona America/Mexico_City)', o.solicitud_de(p) is not None)

        # ------------------------------------------------------------- 7 · solo primera vez vigente
        vigentes([1, 3])
        c, cu, p = o.persona_autorizada(); iniciar(c)
        pv = o.solicitud_de(p)
        c2, cu2, p2 = o.persona_autorizada(); f = o.folio(); o.historico(f, cu2, 'Administración', [(0, '2012'), (1, '2023')])
        iniciar(c2, numero=f)
        prueba(7, 'Solo primera vez vigente: primera vez procede y el refrendo se rechaza', pv is not None and o.solicitud_de(p2) is None
               and MSJ['vencida'] in errores(c2), errores(c2)[:160])

        # ------------------------------------------------------------- 8/24 · solo refrendo vigente
        vigentes([2])
        c, cu, p = o.persona_autorizada(); iniciar(c)
        c2, cu2, p2 = o.persona_autorizada(); f = o.folio(); o.historico(f, cu2, 'Administración', [(0, '2012'), (1, '2023')])
        iniciar(c2, numero=f)
        conv2 = uno('select soli_id_convocatoria from solicitud where soli_id_persona = %s', p2)
        prueba(8, 'Solo refrendo vigente: primera vez rechazada, refrendo procede', o.solicitud_de(p) is None and conv2 == '2')
        prueba(24, 'Certificado elegible con convocatoria de refrendo vigente: refrendo con convocatoria 2', conv2 == '2')

        # ------------------------------------------------------------- 9 · tipo de personal incompatible
        vigentes([1, 2])
        c, cu, p = o.persona_autorizada(); iniciar(c, tipo=TIPO_PAES)
        prueba(9, 'Tipo de personal sin convocatoria vigente aplicable (PAES con solo la 1 y la 2 abiertas): rechazado',
               o.solicitud_de(p) is None and MSJ['vencida'] in errores(c), errores(c)[:160])
        vigentes()
        c, cu, p = o.persona_autorizada(); f = o.folio(); o.historico(f, cu, 'Administración', [(0, '2012'), (1, '2023')])
        iniciar(c, tipo=TIPO_PAES, numero=f)
        prueba(9, 'Refrendo PAES: ninguna convocatoria lo contempla, mensaje «no aplica»', o.solicitud_de(p) is None and MSJ['no_aplica'] in errores(c))

        # ------------------------------------------------------------- 10/15 · otra certificación y manipulación HTTP
        c, cu, p = o.persona_autorizada()
        r = iniciar(c, extra={'certificacion': 'CACECA'})
        r2 = iniciar(c, extra={'certificacion': 'CACSLA'})
        prueba(10, 'Otra certificación sin soporte funcional no se ofrece ni se acepta', 'CACECA' not in pagina(c).split('data-convocatorias')[1][:400]
               and o.solicitud_de(p) is None)
        prueba(15, 'Certificación manipulada por HTTP (CACECA/CACSLA): rechazada sin crear solicitud', r.status_code == 302 and r2.status_code == 302 and o.solicitud_de(p) is None)

        # ------------------------------------------------------------- 14 · identificador de convocatoria manipulado
        c, cu, p = o.persona_autorizada()
        iniciar(c, extra={'convocatoria': '3', 'soli_id_convocatoria': '3', 'conv_id_convocatoria': '3'})
        prueba(14, 'Identificadores de convocatoria enviados por el navegador se ignoran: el servidor asigna la 1',
               uno('select soli_id_convocatoria from solicitud where soli_id_persona = %s', p) == '1')

        # ------------------------------------------------------------- 13 · fechas inconsistentes (inicio > fin)
        sql(f'update convocatoria set conv_fecha_inicio_registro = {HOY} + 5, conv_fecha_fin_registro = {HOY} - 5 where conv_id_convocatoria in (1,2,3)')
        c, cu, p = o.persona_autorizada(); t = pagina(c); iniciar(c)
        prueba(13, 'Periodo inconsistente (inicio posterior al cierre): no se considera vigente ni se inicia', o.solicitud_de(p) is None and MSJ['sin'] in t)
        vigentes()

        # ------------------------------------------------------------- 16 · rutas posteriores sin solicitud
        c, cu, p = o.persona_autorizada()
        rutas = ['/registro/refrendo', '/registro/formacion-academica', '/registro/documentos-probatorios', '/registro/compromiso', '/registro/completado']
        codigos = {r: c.get(r) for r in rutas}
        prueba(16, 'Acceso directo a etapas posteriores sin solicitud: redirige a Certificación sin crear nada',
               all(x.status_code == 302 for x in codigos.values()) and o.solicitud_de(p) is None,
               str({k: (v.status_code, v.headers.get('Location', '')[-30:]) for k, v in codigos.items()}))

        # ------------------------------------------------------------- 17 · cierre después de cargar la pantalla
        c, cu, p = o.persona_autorizada(); t = pagina(c)
        periodo([1, 2, 3], -40, -1)
        iniciar(c)
        prueba(17, 'La vigencia se revalida al enviar: cerrada después de cargar la pantalla, no inicia', 'ANFECA' in t and o.solicitud_de(p) is None)
        vigentes()

        # ------------------------------------------------------------- 18/19/20 · enviada y borrador al cierre
        c, cu, p = o.persona_autorizada(); iniciar(c); s = o.solicitud_de(p)
        e.flujo_formacion(c, p, o.INST, s, 'c27')
        c.post('/registro/documentos-probatorios', {'link': 'https://evidencias.example/' + str(s)},
               {'constancia_antiguedad_archivo': e.pdf('c'), 'comprobante_pago_archivo': e.png('p')}, desde='/registro/documentos-probatorios')
        o.enviar(c)
        cb, cub, pb = o.persona_autorizada(); iniciar(cb); sb = o.solicitud_de(pb)
        e.flujo_formacion(cb, pb, o.INST, sb, 'b27')
        cb.post('/registro/documentos-probatorios', {'link': 'https://evidencias.example/' + str(sb)},
                {'constancia_antiguedad_archivo': e.pdf('c'), 'comprobante_pago_archivo': e.png('p')}, desde='/registro/documentos-probatorios')
        cb.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
        periodo([1, 2, 3], -40, -1)
        fin_c = c.get('/registro/completado'); doc_c = c.get('/registro/documentos-probatorios'); acuse = c.get(f'/registro/acuse/{s}')
        prueba(18, 'Solicitud enviada consultable después del cierre (finalización y documentos)', fin_c.status_code == 200
               and 'Su solicitud fue registrada correctamente.' in fin_c.text and doc_c.status_code == 200)
        prueba(19, 'Acuse descargable después del cierre', acuse.status_code == 200 and acuse.content.startswith(b'%PDF'))
        pag_b = cb.get('/registro/completado').text
        cb.post('/registro/completado/confirmar', {}, desde='/registro/completado')
        en_b = uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'EN'", sb)
        conserva = uno('select count(*) from solicitud_documento where socu_id_solicitud = %s', sb)
        prueba(20, 'Borrador al cerrar la convocatoria: se conserva (documentos y avances), aviso visible y envío extemporáneo bloqueado',
               MSJ['plazo'] in pag_b and en_b == '0' and conserva == '2'
               and uno('select soli_id_convocatoria from solicitud where soli_id_solicitud = %s', sb) == '1')

        # ------------------------------------------------------------- 21/22/23 · refrendos y vigencias
        c, cu, p = o.persona_autorizada(); f = o.folio(); o.historico(f, cu, 'Administración', [(0, '2012'), (1, '2023')])
        iniciar(c, numero=f)
        prueba(21, 'Nuevo refrendo después del cierre: rechazado', o.solicitud_de(p) is None)
        prueba(23, 'Certificado elegible sin convocatoria vigente: rechazado con mensaje de cierre', MSJ['vencida'] in errores(c))
        vigentes()
        c, cu, p = o.persona_autorizada(); f = o.folio(); o.historico(f, cu, 'Administración', [(0, '2025')])
        iniciar(c, numero=f)
        prueba(22, 'Certificado vigente con convocatoria vigente: se conserva la regla de vigencia (no inicia)',
               o.solicitud_de(p) is None and 'vigente' in errores(c))

        # ------------------------------------------------------------- 25/26 · duplicadas y simultáneas
        c, cu, p = o.persona_autorizada(); iniciar(c); iniciar(c)
        prueba(25, 'Inicio repetido: una sola solicitud por persona en curso', uno('select count(*) from solicitud where soli_id_persona = %s', p) == '1')
        c, cu, p = o.persona_autorizada(); tok = c.token('/registro/certificacion')
        datos = {'_token': tok, 'certificacion': 'ANFECA', 'tipo_personal': o.TIPO_REFRENDO, 'area_certificacion': o.AREA(2), 'numero_certificado_anterior': ''}
        hilos = [threading.Thread(target=lambda: c.s.post(e.URL + '/registro/certificacion', data=datos, allow_redirects=False)) for _ in range(4)]
        [h.start() for h in hilos]; [h.join() for h in hilos]
        prueba(26, 'Cuatro inicios simultáneos de la misma persona: exactamente una solicitud', uno('select count(*) from solicitud where soli_id_persona = %s', p) == '1')

        # ------------------------------------------------------------- 30 · regresión primera vez + art. 14.1 (rápida)
        c, cu, p = o.persona_autorizada(); f = o.folio(); o.historico(f, cu, 'Administración', [(0, '2012'), (1, '2023')])
        iniciar(c, numero=f); s = o.solicitud_de(p)
        c.post('/registro/refrendo', {'aplica_articulo_14': '1', 'inciso_articulo_14': '14.1'}, desde='/registro/refrendo')
        e.flujo_formacion(c, p, o.INST, s, 'r30')
        c.post('/registro/documentos-probatorios', {}, {'constancia_antiguedad_archivo': e.pdf('c'), 'comprobante_pago_archivo': e.png('p'),
               'solicitud_articulo_14_archivo': e.pdf('s'), 'constancia_articulo_14_archivo': e.pdf('k')}, desde='/registro/documentos-probatorios')
        o.enviar(c)
        prueba(30, 'Regresión: refrendo art. 14.1 completo con convocatoria 2 vigente y enviado',
               uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'EN'", s) == '1'
               and uno('select soli_id_convocatoria from solicitud where soli_id_solicitud = %s', s) == '2')

        # ------------------------------------------------------------- OBS-028 · nombres propios
        casos = [('MARÍA FERNANDA', 'DE LA CRUZ', 'MUÑOZ', 'María Fernanda', 'De la Cruz', 'Muñoz'),
                 ('mArÍa fErNaNdA', 'del río', '', 'María Fernanda', 'Del Río', None),
                 ('  josé   luis  ', 'PÉREZ-GARCÍA', "O'BRIEN", 'José Luis', 'Pérez-García', "O'Brien"),
                 ('JEAN-PIERRE', 'VAN DER BERG', 'ÑUÑEZ', 'Jean-Pierre', 'van der Berg' if False else 'Van der Berg', 'Ñuñez')]
        for nom, ap, am, en, eap, eam in casos:
            cx, cux = Cliente(), o.curp()
            correo = f'n28.{cux.lower()}@example.test'
            cx.post('/registro/datos-personales', {
                'curp': cux, 'rfc': cux[:10] + 'AB1', 'nombres': nom, 'apellido_paterno': ap, 'apellido_materno': am, 'genero': 'Femenino',
                'password': o.CLAVE, 'password_confirmation': o.CLAVE, 'calle': 'Calle Ficticia', 'numero_exterior': '12', 'codigo_postal': '04510',
                'entidad_federativa': 'Ciudad de México', 'colonia': 'Universidad Nacional Autónoma de México', 'municipio': 'Coyoacán',
                'correo_electronico': correo, 'telefono_celular': '5512345678'}, desde='/registro/datos-personales')
            fila = sql('select pers_nombre, pers_apellido_paterno, coalesce(pers_apellido_materno, \'NULL\') from persona where pers_curp = %s', cux)
            esperado = [[en, eap, eam if eam is not None else 'NULL']]
            vista = cx.get('/mis-datos').text
            prueba(28, f'Nombre «{nom.strip()} {ap} {am}» → «{en} {eap} {eam or ""}» en PostgreSQL y en Mis datos',
                   fila == esperado and en in vista and eap in vista, f'{fila} vs {esperado}')
        for campo, valor in [('nombres', 'Juan2'), ('apellido_paterno', 'Pérez@'), ('apellido_materno', 'Gómez_'), ('nombres', '--')]:
            cx, cux = Cliente(), o.curp()
            datos = {'curp': cux, 'rfc': cux[:10] + 'AB1', 'nombres': 'Ana', 'apellido_paterno': 'Prueba', 'apellido_materno': 'Ocho', 'genero': 'Femenino',
                     'password': o.CLAVE, 'password_confirmation': o.CLAVE, 'calle': 'Calle', 'numero_exterior': '1', 'codigo_postal': '04510',
                     'entidad_federativa': 'Ciudad de México', 'colonia': 'Universidad Nacional Autónoma de México', 'municipio': 'Coyoacán',
                     'correo_electronico': f'n28x.{cux.lower()}@example.test', 'telefono_celular': '5512345678'}
            datos[campo] = valor
            cx.post('/registro/datos-personales', datos, desde='/registro/datos-personales')
            prueba(28, f'Carácter inválido en {campo} («{valor}»): rechazado sin crear la cuenta', uno('select count(*) from persona where pers_curp = %s', cux) == '0')
        # Histórico en mayúsculas sin CURP frente a un nombre normalizado: la coincidencia no distingue mayúsculas.
        c, cu, p = o.persona_autorizada(); f = o.folio()
        o.historico(f, None, 'Administración', [(0, '2012'), (1, '2023')], nombre=('ANA PRUEBA', 'FICTICIA', 'OCHO'))
        prueba(28, 'Histórico sin CURP en mayúsculas coincide con el nombre registrado (sin modificar el histórico)',
               o.consultar(c, f).get('encontrado') is True
               and uno("select count(*) from historico_certificado where hice_folio_certificado = %s and hice_nombre = 'ANA PRUEBA'", f) == '2')
    finally:
        restaurar()
    ok = sum(resultados)
    print(f'Resultado: {ok}/{len(resultados)} verificaciones aprobadas.')
    return 0 if ok == len(resultados) else 1


if __name__ == '__main__':
    sys.exit(principal())
