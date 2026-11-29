#!/usr/bin/env python3
"""
ANFECA · OBS-017 a OBS-024 de extremo a extremo por HTTP (solo copia y base de PRUEBA, datos ficticios).

Cubre: histórico con HICE_TIPO «Certificación»/«Refrendo» (OBS-017); área del certificado histórico obligatoria y
bloqueada (OBS-018); confirmaciones transitorias (OBS-019); botón Registrarse (OBS-021); documentos del artículo 13
o 14 por inciso, Word, finalización, acuse y visor (OBS-023); Link solo en primera vez (OBS-024); CURP ausente con
nombre completo, identidad contradictoria, área manipulada, dos certificados, refrendo duplicado, certificado
vigente y el expediente marcado por artículo 14 sin inciso (se conserva y se retoma).

Uso: mismas variables que e2e_8088.py (ANFECA_URL, PGHOST, PGPORT, PGDATABASE, PGUSER, PGPASSWORD).
"""
import os, re, sys, subprocess, tempfile, time, random

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import e2e_8088 as e  # noqa: E402

sql, uno, Cliente, pdf, png = e.sql, e.uno, e.Cliente, e.pdf, e.png
resultados = []
CLAVE = 'ClaveFicticia#2026'
BASE = os.environ.get('PGDATABASE', '')
if BASE in ('certificacion_anfeca',) or BASE.startswith('bd_') or BASE.endswith('_8090'):
    sys.exit(f'DETENIDO: use una base de PRUEBA desechable, no {BASE}.')


def prueba(nombre, condicion, detalle=''):
    resultados.append((nombre, bool(condicion)))
    print(('APROBADA ' if condicion else 'FALLIDA  ') + nombre + (f' — {detalle}' if detalle and not condicion else ''))


def curp():
    return f'OBST{random.randint(70, 99):02d}{random.randint(1, 12):02d}{random.randint(1, 28):02d}HDFCTA{random.randint(10, 99)}'


def folio():
    while True:
        f = str(random.randint(7300000, 7399999))
        if uno('select count(*) from historico_certificado where hice_folio_certificado = %s', f) == '0':
            return f


def historico(f, curp_h, area, eventos, nombre=('ANA PRUEBA', 'FICTICIA', 'OCHO')):
    for numero, anio in eventos:
        sql("insert into historico_certificado (hice_anio_certificacion, hice_numero_certificacion, hice_tipo, "
            "hice_folio_certificado, hice_curp, hice_area_certificacion, hice_nombre, hice_apaterno, hice_amaterno) "
            "values (%s, %s, %s, %s, " + ('%s' if curp_h else 'null') + ", %s, %s, %s, %s)",
            *([anio, str(numero), 'Certificación' if numero == 0 else 'Refrendo', f] + ([curp_h] if curp_h else [])
              + [area, *nombre]))


def persona_autorizada():
    c, cu = Cliente(), curp()
    correo = f'obs.{cu.lower()}@example.test'
    e.registrar(c, cu, correo, CLAVE)   # el registro deja la sesión iniciada (sin consumir el límite de inicio de sesión)
    c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    persona = uno('select pers_id_persona from persona where pers_curp = %s', cu)
    return c, cu, persona


TIPO_REFRENDO = uno('select tipa_descripcion from tipo_personal_academico where tipa_id_tipo_personal_academico = 1 and tipa_estado')
INST = uno("select inst_id_institucion from institucion where inst_numero_afiliacion = 'LAB0002'")
AREA = lambda i: uno('select area_descripcion from area_certificacion where area_id_area_certificacion = %s', i)


def seleccionar(c, area, numero=''):
    return c.post('/registro/certificacion', {'certificacion': 'ANFECA', 'tipo_personal': TIPO_REFRENDO,
                                              'area_certificacion': area, 'numero_certificado_anterior': numero},
                  desde='/registro/certificacion')


def consultar(c, numero):
    return c.post('/registro/certificacion/consultar', {'numero_certificado': numero}, desde='/registro/certificacion', json_=True).json()


def solicitud_de(persona):
    return uno('select max(soli_id_solicitud) from solicitud where soli_id_persona = %s', persona)


def datos_vue(html, atributo):
    m = re.search(atributo + r'="([^"]*)"', html)
    return m.group(1).replace('&quot;', '"').replace('&amp;', '&') if m else None


def acuse_texto(c, solicitud):
    r = c.get(f'/registro/acuse/{solicitud}')
    if r.status_code != 200 or not r.content.startswith(b'%PDF'):
        return r.status_code, ''
    with tempfile.NamedTemporaryFile(suffix='.pdf') as t:
        t.write(r.content); t.flush()
        salida = subprocess.run(['pdftotext', '-layout', t.name, '-'], capture_output=True, text=True)
    return 200, salida.stdout


def enviar(c):
    c.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
    return c.post('/registro/completado/confirmar', {}, desde='/registro/completado')


def refrendo_articulo(inciso, documentos, formato):
    c, cu, persona = persona_autorizada()
    f = folio()
    historico(f, cu, 'Administración', [(0, '2012'), (1, '2023')])
    seleccionar(c, AREA(2), f)
    solicitud = solicitud_de(persona)
    r = c.post('/registro/refrendo', {'aplica_articulo_14': '1', 'inciso_articulo_14': inciso}, desde='/registro/refrendo')
    fila = sql('select s.soli_art13, s.soli_art14, a.arce_subindice from solicitud s left join articulo_subindice a '
               'on a.arce_id_articulo = s.soli_id_articulo where s.soli_id_solicitud = %s', solicitud)
    art13 = 't' if inciso == '13.1' else 'f'
    prueba(f'OBS-023 [{inciso}] Persistencia: SOLI_ART13={art13}, SOLI_ART14, SOLI_ID_ARTICULO del catálogo',
           r.status_code == 302 and fila and fila[0][0] == art13 and fila[0][1] == ('f' if inciso == '13.1' else 't')
           and fila[0][2] is not None and fila[0][2] != '', str(fila))
    formacion = c.get('/registro/formacion-academica')
    prueba(f'OBS-019 [{inciso}] Formación no arrastra «Datos de refrendo guardados correctamente.»',
           formacion.status_code == 200 and 'Datos de refrendo guardados' not in formacion.text)
    e.flujo_formacion(c, persona, INST, solicitud, 'obs' + inciso.replace('.', ''))
    pagina = c.get('/registro/documentos-probatorios').text
    nuevos = datos_vue(pagina, 'data-nuevos') or ''
    campos = re.findall(r'"([a-z0-9_]+_archivo)":', nuevos)
    esperados = ['constancia_antiguedad_archivo', 'comprobante_pago_archivo'] + documentos
    prueba(f'OBS-023 [{inciso}] Documentos probatorios muestra los del inciso: {", ".join(documentos)}',
           campos == esperados, str(campos))
    prueba(f'OBS-024 [{inciso}] Sin Link en refrendo por artículo', 'data-pide-link="0"' in pagina)
    url_formato = datos_vue(pagina, 'data-formato-articulo14-url') or ''
    prueba(f'OBS-023 [{inciso}] Formato Word {"disponible" if formato else "no aplica"}', bool(url_formato) == formato)
    if formato:
        w = c.get('/registro/documentos-probatorios/formato-articulo-14')
        prueba(f'OBS-023 [{inciso}] Descarga del formato Word', w.status_code == 200 and w.content[:2] == b'PK')
    base = {'constancia_antiguedad_archivo': pdf('constancia'), 'comprobante_pago_archivo': png('pago')}
    faltante = c.post('/registro/documentos-probatorios', {'link': 'https://ficticio.example/x'}, base, desde='/registro/documentos-probatorios')
    prueba(f'OBS-023 [{inciso}] Sin los documentos del inciso no se guarda nada',
           faltante.status_code == 302 and '/registro/documentos-probatorios' in faltante.headers.get('Location', '')
           and uno('select count(*) from solicitud_documento where socu_id_solicitud = %s', solicitud) == '0')
    bloqueo = c.post('/registro/completado/confirmar', {}, desde='/registro/completado')
    prueba(f'OBS-023 [{inciso}] La finalización se bloquea sin documentación obligatoria',
           uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'EN'", solicitud) == '0',
           str(bloqueo.status_code))
    archivos = dict(base, **{d: pdf(d) for d in documentos})
    g = c.post('/registro/documentos-probatorios', {'link': 'https://ficticio.example/no-debe-guardarse'}, archivos,
               desde='/registro/documentos-probatorios')
    filas = sql('select d.docu_descripcion, coalesce(s.sodo_url, \'NULL\'), (select ed.esdo_estado_documento from '
                'estado_solicitud_documento e join estado_documento ed on ed.esdo_id_estado_documento = e.esdo_id_estado_documento '
                'where e.esdo_id_documentacion = s.socu_id_documentacion order by e.esdo_id_estado_solicitud_docume limit 1) '
                'from solicitud_documento s join documento d on d.docu_id_documento = s.socu_id_documento '
                'where s.socu_id_solicitud = %s order by s.socu_id_documentacion', solicitud)
    nombres = {'solicitud_articulo_14_archivo': 'Carta solicitud de refrendo por Art. 14',
               'constancia_articulo_14_archivo': 'Constancia de refrendo por Art. 14',
               'probatorio_articulo_14_archivo': 'Documento probatorio por Art. 14'}
    prueba(f'OBS-023/024 [{inciso}] SOLICITUD_DOCUMENTO con el catálogo real, estado «Entregado» y SODO_URL NULL',
           g.status_code == 302 and '/registro/compromiso' in g.headers.get('Location', '')
           and [x[0] for x in filas] == ['Constancia de antigüedad', 'Comprobante de pago'] + [nombres[d] for d in documentos]
           and all(x[1] == 'NULL' and x[2] == 'Entregado' for x in filas), str(filas))
    visor = c.get('/registro/documentos-probatorios/ver/' + documentos[-1])
    prueba(f'OBS-023 [{inciso}] Visor documental del documento adicional',
           visor.status_code == 200 and visor.headers.get('Content-Type', '').startswith('application/pdf')
           and 'inline' in visor.headers.get('Content-Disposition', ''))
    consulta = c.get('/registro/documentos-probatorios').text
    prueba(f'OBS-024 [{inciso}] La consulta del expediente no muestra Link', 'data-pide-link="0"' in consulta and 'data-link=""' in consulta)
    enviada = enviar(c)
    en = uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'EN'", solicitud)
    estado, texto = acuse_texto(c, solicitud)
    prueba(f'OBS-023 [{inciso}] Envío y acuse con los documentos adjuntados del inciso, sin Link',
           en == '1' and estado == 200 and all(nombres[d] in texto for d in documentos) and 'Refrendo por artículo ' + inciso in texto
           and 'Link' not in texto and 'ficticio.example' not in texto, f'en={en} estado={estado}')
    return solicitud


def principal():
    disponibles = [x[0] for x in sql('select arce_subindice from articulo_subindice order by arce_id_articulo')]
    print('ARTICULO_SUBINDICE de la base de prueba:', disponibles)

    # ------------------------------------------------------------------ OBS-021 login
    login = Cliente().get('/login').text
    i_boton, i_email = login.find('boton-registrarse'), login.find('id="email"')
    prueba('OBS-021 «Registrarse» visible bajo el aviso de bienvenida y antes de usuario y contraseña',
           0 < login.find('¡Bienvenido al nuevo sistema ANFECA!') < i_boton < i_email and 'enlace-registro' not in login
           and 'Recuperar contraseña' in login and 'Guía paso a paso' in login and 'Iniciar sesión' in login)

    # ------------------------------------------------------------------ OBS-023/024 por inciso
    reglas = {'13.1': (['solicitud_articulo_14_archivo', 'constancia_articulo_14_archivo'], False),
              '14': (['solicitud_articulo_14_archivo', 'probatorio_articulo_14_archivo'], True),
              '14.1': (['solicitud_articulo_14_archivo', 'constancia_articulo_14_archivo'], True),
              '14.2': (['solicitud_articulo_14_archivo', 'probatorio_articulo_14_archivo'], True),
              '14.3': (['solicitud_articulo_14_archivo', 'probatorio_articulo_14_archivo'], True)}
    for inciso, (documentos, formato) in reglas.items():
        refrendo_articulo(inciso, documentos, formato)

    # ------------------------------------------------------------------ Primera vez: Link obligatorio y en SODO_URL
    c, cu, persona = persona_autorizada()
    seleccionar(c, AREA(2))   # título ficticio de Administración: área compatible
    solicitud = solicitud_de(persona)
    e.flujo_formacion(c, persona, INST, solicitud, 'obspv')
    pagina = c.get('/registro/documentos-probatorios').text
    base = {'constancia_antiguedad_archivo': pdf('constancia'), 'comprobante_pago_archivo': png('pago')}
    sin_link = c.post('/registro/documentos-probatorios', {}, base, desde='/registro/documentos-probatorios')
    enlace = 'https://evidencias.example/anfeca/' + str(solicitud)
    con_link = c.post('/registro/documentos-probatorios', {'link': enlace}, base, desde='/registro/documentos-probatorios')
    urls = sql('select d.docu_descripcion, s.sodo_url from solicitud_documento s join documento d on d.docu_id_documento = '
               's.socu_id_documento where s.socu_id_solicitud = %s order by 1', solicitud)
    prueba('OBS-024 Primera vez conserva el Link: visible, obligatorio y en SODO_URL de la constancia',
           'data-pide-link="1"' in pagina and sin_link.status_code == 302
           and '/registro/documentos-probatorios' in sin_link.headers.get('Location', '')
           and con_link.status_code == 302 and ['Constancia de antigüedad', enlace] in urls and ['Comprobante de pago', ''] in urls, str(urls))
    enviar(c)
    prueba('Primera vez: envío completo', uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'EN'", solicitud) == '1')

    # ------------------------------------------------------------------ Refrendo normal, histórico con CURP (OBS-017/018/024)
    c, cu, persona = persona_autorizada()
    f = folio()
    historico(f, cu, 'Administración', [(0, '2012'), (1, '2023')])
    j = consultar(c, f)
    prueba('OBS-017 Histórico «Certificación»/«Refrendo» reconocido como ANFECA (primera 2012, refrendo 1 2023)',
           j.get('encontrado') and j['historial']['certificacion'] == 'ANFECA' and j['historial']['primera_vez'] == '2012'
           and j['historial']['refrendos'] and str(j['historial']['refrendos'][0].get('anio')) == '2023', str(j))
    prueba('OBS-018 El área del certificado viene del histórico', j.get('historial', {}).get('area') == AREA(2), str(j.get('historial')))
    manipulada = seleccionar(c, AREA(1), f)
    prueba('OBS-018 Área manipulada en el envío: se rechaza y no se crea solicitud',
           manipulada.status_code == 302 and solicitud_de(persona) is None)
    r = seleccionar(c, AREA(2), f)
    solicitud = solicitud_de(persona)
    prueba('OBS-018 Refrendo guarda el ID real del área histórica en SOLI_ID_AREA_CERTIFICACION',
           r.status_code == 302 and uno('select soli_id_area_certificacion from solicitud where soli_id_solicitud = %s', solicitud) == '2')
    c.post('/registro/refrendo', {'aplica_articulo_14': '0'}, desde='/registro/refrendo')
    prueba('OBS-018 Refrendo correspondiente = 2', 'Refrendo número: 2' in c.get('/registro/refrendo').text
           or '"refrendo_actual":2' in c.get('/registro/refrendo').text)
    e.flujo_formacion(c, persona, INST, solicitud, 'obsrn')
    pagina = c.get('/registro/documentos-probatorios').text
    g = c.post('/registro/documentos-probatorios', {'link': 'https://ficticio.example/no'}, base, desde='/registro/documentos-probatorios')
    urls = sql('select coalesce(sodo_url, \'NULL\') from solicitud_documento where socu_id_solicitud = %s', solicitud)
    prueba('OBS-024 Refrendo normal: sin Link en pantalla, avance sin enlace y SODO_URL NULL',
           'data-pide-link="0"' in pagina and g.status_code == 302 and '/registro/compromiso' in g.headers.get('Location', '')
           and len(urls) == 2 and all(u == ['NULL'] for u in urls), str(urls))
    enviar(c)
    estado, texto = acuse_texto(c, solicitud)
    prueba('Refrendo normal: envío y acuse PDF', estado == 200 and 'Refrendo' in texto and 'Constancia de antigüedad' in texto)
    duplicado = seleccionar(c, AREA(2), f)
    prueba('Refrendo duplicado del mismo certificado en el periodo: rechazado',
           duplicado.status_code == 302 and uno('select count(*) from solicitud where soli_id_persona = %s', persona) == '1')

    # ------------------------------------------------------------------ Sin CURP: nombre completo; identidad contradictoria
    c, cu, persona = persona_autorizada()
    f = folio()
    historico(f, None, 'Otras Profesiones', [(0, '2012'), (1, '2023')])
    j = consultar(c, f)
    esperado = uno("select area_descripcion from area_certificacion where area_id_area_certificacion = 5")
    prueba('OBS-017 Sin CURP histórica: coincide por folio y nombre completo autorizado', j.get('encontrado'), str(j))
    prueba('OBS-018 Equivalencia «Otras Profesiones» → área 5 del catálogo', j.get('historial', {}).get('area') == esperado, str(j))
    f2 = folio()
    historico(f2, None, 'Administración', [(0, '2012'), (1, '2023')], nombre=('OTRA', 'PERSONA', 'DISTINTA'))
    f3 = folio()
    historico(f3, curp(), 'Administración', [(0, '2012'), (1, '2023')])
    prueba('OBS-017 Identidad contradictoria (otro nombre o CURP ajena): no se revela ni valida',
           not consultar(c, f2).get('encontrado') and not consultar(c, f3).get('encontrado'))
    f4 = folio()
    historico(f4, cu, 'Área Inexistente', [(0, '2012'), (1, '2023')])
    j4 = consultar(c, f4)
    prueba('OBS-018 Área histórica sin equivalencia: error claro', not j4.get('encontrado') and 'equivalencia' in j4.get('mensaje', ''), str(j4))

    # ------------------------------------------------------------------ Dos certificados y vigente
    c, cu, persona = persona_autorizada()
    fa, fb, fv = folio(), folio(), folio()
    historico(fa, cu, 'Administración', [(0, '2012'), (1, '2023')])
    historico(fb, cu, 'Contaduría Pública', [(0, '2016'), (1, '2023')])
    historico(fv, cu, 'Negocios Internacionales', [(0, '2025')])
    ja, jb = consultar(c, fa), consultar(c, fb)
    prueba('OBS-018 Dos certificados: cada folio devuelve su propia área',
           ja.get('historial', {}).get('area') == AREA(2) and jb.get('historial', {}).get('area') == AREA(1), f'{ja} {jb}')
    vigente = seleccionar(c, AREA(4), fv)
    prueba('Certificado vigente: no inicia refrendo', vigente.status_code == 302 and solicitud_de(persona) is None)
    r = seleccionar(c, AREA(1), fb)
    prueba('OBS-018 Con dos certificados se usa el área del folio seleccionado',
           r.status_code == 302 and uno('select soli_id_area_certificacion from solicitud where soli_id_solicitud = %s', solicitud_de(persona)) == '1')

    # ------------------------------------------------------------------ Expediente artículo 14 sin inciso (guardado antes)
    c, cu, persona = persona_autorizada()
    f = folio()
    historico(f, cu, 'Administración', [(0, '2012'), (1, '2023')])
    seleccionar(c, AREA(2), f)
    solicitud = solicitud_de(persona)
    c.post('/registro/refrendo', {'aplica_articulo_14': '0'}, desde='/registro/refrendo')
    e.flujo_formacion(c, persona, INST, solicitud, 'obsatr')
    # Reproduce el estado del expediente de prueba de 8090: SOLI_ART14 marcado y SOLI_ID_ARTICULO nulo.
    sql('update solicitud set soli_art14 = true, soli_id_articulo = null where soli_id_solicitud = %s', solicitud)
    r = c.get('/registro/documentos-probatorios')
    prueba('OBS-023 Expediente con artículo 14 sin inciso: vuelve a Datos de refrendo (no ofrece solo los ordinarios)',
           r.status_code == 302 and '/registro/refrendo' in r.headers.get('Location', ''))
    c.post('/registro/refrendo', {'aplica_articulo_14': '1', 'inciso_articulo_14': '14.2'}, desde='/registro/refrendo')
    pagina = c.get('/registro/documentos-probatorios').text
    prueba('OBS-023 El mismo expediente se retoma: inciso guardado y documentos del artículo visibles, formación conservada',
           'probatorio_articulo_14_archivo' in (datos_vue(pagina, 'data-nuevos') or '')
           and uno("select count(*) from estado_solicitud where esso_id_solicitud = %s and esso_siglas = 'FA'", solicitud) == '1')

    aprobadas = sum(1 for _, ok in resultados if ok)
    print(f'Resultado: {aprobadas}/{len(resultados)} verificaciones aprobadas.')
    return 0 if aprobadas == len(resultados) else 1


if __name__ == '__main__':
    sys.exit(principal())
