#!/usr/bin/env python3
"""H-020 · Persistencia y protección de solicitudes enviadas (HTTP + PostgreSQL, datos ficticios, base *_lab)."""
import json
import os
import random
import re
import time

from e2e_8088 import Cliente, curp_ficticia, flujo_documentos, prueba, registrar, resultados, sql, tipo_personal, uno
from prueba_h013_h019 import CERT, estudios_de, fechas, formacion_manual, solicitante

def base_de_laboratorio(nombre):
    """Base local de laboratorio: nombre *_lab, o el nombre definitivo confirmado explícitamente con datos ficticios
    (ANFECA_BASE_LAB_CONFIRMADA=<nombre exacto>, solo en 127.0.0.1)."""
    return nombre.endswith('_lab') or (nombre != '' and os.environ.get('ANFECA_BASE_LAB_CONFIRMADA') == nombre
                                       and os.environ.get('PGHOST') == '127.0.0.1')

ETAPAS = ['/mis-datos', CERT, '/registro/formacion-academica', '/registro/documentos-probatorios', '/registro/compromiso', '/registro/completado']


def login(correo):
    c = Cliente()
    r = c.post('/login', {'email': correo, 'password': 'ClaveFicticia#2026'}, desde='/login')
    return c, r


def enviar(c, sol):
    c.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
    flujo_documentos(c, sol)
    c.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
    c.post('/registro/completado/confirmar', {}, desde='/registro/completado')
    return uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='EN'", sol) == '1'


def instantanea(persona):
    return (sql('select * from solicitud where soli_id_persona=%s order by 1', persona),
            sql('select count(*) from estado_solicitud e join solicitud s on s.soli_id_solicitud=e.esso_id_solicitud where s.soli_id_persona=%s', persona),
            sql('select count(*) from solicitud_documento d join solicitud s on s.soli_id_solicitud=d.socu_id_solicitud where s.soli_id_persona=%s', persona),
            estudios_de(persona))


def principal():
    if os.environ.get('PGHOST') != '127.0.0.1' or not base_de_laboratorio(uno('select current_database()') or ''):
        raise RuntimeError('Se requiere una base de laboratorio local (_lab).')
    hoy = uno("select (now() at time zone 'America/Mexico_City')::date")
    original = sql('select conv_id_convocatoria, conv_fecha_inicio_registro, conv_fecha_fin_registro from convocatoria where conv_id_convocatoria in (1,2,3)')
    sufijo = str(time.time_ns())[-7:]
    try:
        fechas(hoy)
        # ---------------------------------------------------------------- primera vez: completar, enviar, salir y volver
        c, persona, sol, _ = solicitante(f'h20{sufijo}', personal=1)
        correo = uno("select c.comu_valor from comunicacion c join tipo_comunicacion t on t.tico_id_tipo_comunicacion=c.comu_id_tipo_comunicacion "
                     "where c.comu_id_persona=%s and t.tico_tipo_comunicacion='Correo electrónico'", persona)
        formacion_manual(c, f'Licenciatura en Pruebas H020 {sufijo}')
        prueba('H020.1', 'Primera vez completa y enviada (EN)', enviar(c, sol))
        folios_antes = uno('select max(soli_id_solicitud) from solicitud')
        antes = instantanea(persona)
        c.post('/logout', {}, desde='/registro/completado')
        c2, r = login(correo)
        pagina = __import__('html').unescape(c2.get(CERT).text).replace('\\/', '/')
        prueba('H020.2', 'Tras cerrar sesión e ingresar, Certificación conserva el diseño original con la selección de PostgreSQL',
               'id="vue-seleccion-certificacion"' in pagina and json.loads(re.search(r'data-seleccion="([^"]*)"', c2.get(CERT).text)[1]
               .replace('&quot;', '"')) == {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(1), 'area_certificacion': 'Administración'})
        prueba('H020.3', 'Controles bloqueados (fieldset deshabilitado), sin botón de envío; Siguiente solo navega; sin ficha resumen',
               re.search(r'<fieldset class="seleccion-certificacion-consulta" disabled', pagina) is not None
               and not re.search(r'<button type="submit" class="boton">\s*Siguiente', pagina)
               and 'href="http://127.0.0.1' in pagina and 'Solo consulta' not in pagina and 'ficha-consulta-solicitud' not in pagina)
        codigos = {ruta: c2.get(ruta).status_code for ruta in ETAPAS}
        prueba('H020.4', 'Las seis etapas se consultan (HTTP 200)', all(v == 200 for v in codigos.values()), str(codigos))
        completado = c2.get('/registro/completado').text
        acuse = c2.get(f'/registro/acuse/{sol}')
        prueba('H020.5', 'Finalización conserva el folio y el acuse', str(sol) in completado and 'Su solicitud fue registrada correctamente.' in completado
               and acuse.status_code == 200)
        formacion = c2.get('/registro/formacion-academica').text
        prueba('H020.6', 'Formación académica conserva estudios, institución y queda bloqueada', f'Licenciatura en Pruebas H020 {sufijo}' in formacion
               and 'LAB0001' in formacion)
        # ---------------------------------------------------------------- intentos de modificación por petición directa
        intentos = {
            'certificacion': c2.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(2), 'area_certificacion': 'Contaduría Pública'},
                                     desde=CERT, json_=True).status_code,
            'consulta_certificado': c2.post('/registro/certificacion/consultar', {'numero_certificado': '1001'}, desde=CERT, json_=True).status_code,
            'formacion': c2.post('/registro/formacion-academica', {'nivel_origen': 'Licenciatura', 'numero_afiliacion': 'LAB0002'},
                                 desde='/registro/formacion-academica').status_code,
            'documentos': flujo_documentos(c2, sol).status_code,
            'compromiso': c2.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso').status_code,
            'envio': c2.post('/registro/completado/confirmar', {}, desde='/registro/completado').status_code,
        }
        prueba('H020.7', 'Petición directa: cambiar certificación o consultar otro certificado se rechaza (409)',
               intentos['certificacion'] == 409 and intentos['consulta_certificado'] == 409, str(intentos))
        prueba('H020.8', 'Ningún intento modifica la solicitud, eventos, documentos ni estudios; sin folios nuevos',
               instantanea(persona) == antes and uno('select max(soli_id_solicitud) from solicitud') == folios_antes, str(intentos))
        # ---------------------------------------------------------------- refrendo enviado
        curp_r = curp_ficticia()
        folio = str(random.randint(200000, 999999))
        sql("insert into historico_certificado (hice_anio_certificacion, hice_numero_certificacion, hice_tipo, hice_folio_certificado, hice_curp, hice_area_certificacion) "
            "values ('2020', '0', 'Certificación', %s, %s, 'Administración')", folio, curp_r)
        cr = Cliente()
        correo_r = f'h20.ref.{sufijo}@example.test'
        registrar(cr, curp_r, correo_r, 'ClaveFicticia#2026', '5599990000')
        persona_r = uno('select pers_id_persona from persona where pers_curp=%s', curp_r)
        cr.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
        cr.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(2), 'area_certificacion': 'Administración',
                       'numero_certificado_anterior': folio}, desde=CERT)
        sol_r = uno('select soli_id_solicitud from solicitud where soli_id_persona=%s', persona_r)
        cr.post('/registro/refrendo', {'aplica_articulo_14': '0'}, desde='/registro/refrendo')
        formacion_manual(cr, f'Licenciatura Refrendo H020 {sufijo}')
        enviado_r = enviar(cr, sol_r)
        cr2, _ = login(correo_r)
        pr = cr2.get(CERT).text
        consulta_ok = cr2.post('/registro/certificacion/consultar', {'numero_certificado': folio}, desde=CERT, json_=True)
        prueba('H020.9', 'Refrendo enviado: diseño original bloqueado con el certificado histórico vinculado (consultable en lectura)',
               enviado_r and f'data-numero-certificado-anterior="{folio}"' in pr and 'seleccion-certificacion-consulta" disabled' in pr
               and consulta_ok.status_code == 200 and consulta_ok.json().get('encontrado') is True, f'enviado={enviado_r} consulta={consulta_ok.status_code}')
        # ---------------------------------------------------------------- borrador parcial
        cb, persona_b, sol_b, _ = solicitante(f'h20b{sufijo}', personal=2)
        correo_b = uno("select c.comu_valor from comunicacion c join tipo_comunicacion t on t.tico_id_tipo_comunicacion=c.comu_id_tipo_comunicacion "
                       "where c.comu_id_persona=%s and t.tico_tipo_comunicacion='Correo electrónico'", persona_b)
        cb2, _ = login(correo_b)
        pb = __import__('html').unescape(cb2.get(CERT).text)
        prueba('H020.10', 'Borrador: al volver a ingresar se recuperan certificación, personal y área, y se puede continuar',
               'id="vue-seleccion-certificacion"' in pb and f'"tipo_personal":"{tipo_personal(2)}"' in pb.replace('\\/', '/')
               and '"certificacion":"ANFECA"' in pb and 'seleccion-certificacion-consulta" disabled' not in pb)
        r = cb2.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(2), 'area_certificacion': 'Administración'}, desde=CERT)
        prueba('H020.11', 'Borrador: continuar no crea otra solicitud', r.status_code == 302
               and uno('select count(*) from solicitud where soli_id_persona=%s', persona_b) == '1')
    finally:
        for id_, inicio, fin in original:
            sql('update convocatoria set conv_fecha_inicio_registro=%s, conv_fecha_fin_registro=%s where conv_id_convocatoria=%s', inicio, fin, id_)
    aprobadas = sum(1 for r in resultados if r[2])
    print(f'Resultado: {aprobadas}/{len(resultados)} verificaciones aprobadas.')
    return aprobadas == len(resultados)


if __name__ == '__main__':
    raise SystemExit(0 if principal() else 1)
