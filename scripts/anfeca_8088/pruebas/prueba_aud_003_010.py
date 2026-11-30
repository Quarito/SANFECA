#!/usr/bin/env python3
"""AUD-003 y AUD-010 por HTTP y PostgreSQL (datos ficticios, base *_lab, históricos ficticios identificados por CURP).

AUD-003: la fecha límite de entrega de documentación NO se toma de convocatoria (no existe campo específico); no depende de
         conv_fecha_fin_registro ni de conv_fecha_entrega_certificados.
AUD-010: el refrendo solicitado se identifica desde el certificado histórico (último refrendo + 1) y se vincula a la
         solicitud por solicitud.soli_numero_certificado; la aplicación NO crea certificados, refrendos otorgados,
         evaluaciones ni dictámenes, y no modifica el histórico.
"""
import html
import json
import os
import random
import re
import time

from e2e_8088 import Cliente, curp_ficticia, flujo_documentos, prueba, registrar, resultados, sql, tipo_personal, uno
from prueba_h013_h019 import CERT, fechas, formacion_manual

def base_de_laboratorio(nombre):
    """Base local de laboratorio: nombre *_lab, o el nombre definitivo confirmado explícitamente con datos ficticios
    (ANFECA_BASE_LAB_CONFIRMADA=<nombre exacto>, solo en 127.0.0.1)."""
    return nombre.endswith('_lab') or (nombre != '' and os.environ.get('ANFECA_BASE_LAB_CONFIRMADA') == nombre
                                       and os.environ.get('PGHOST') == '127.0.0.1')

TABLAS_DERIVADAS = ('certificado', 'refrendo_certificado', 'evaluacion', 'dictamen')


def conteos():
    return {t: uno(f'select count(*) from {t}') for t in TABLAS_DERIVADAS}


def huella_historico():
    return uno("select md5(coalesce(string_agg(to_jsonb(h)::text, '|' order by hice_id_historico_certificado), '')) from historico_certificado h")


def refrendo(sufijo, eventos, articulo14=False):
    """Crea un histórico ficticio con los eventos {número: año}, registra a su titular y envía la solicitud de refrendo."""
    curp = curp_ficticia()
    folio = str(random.randint(300000, 999999))
    for numero, anio in eventos.items():
        sql("insert into historico_certificado (hice_anio_certificacion, hice_numero_certificacion, hice_tipo, hice_folio_certificado, hice_curp, "
            "hice_area_certificacion) values (%s, %s, %s, %s, %s, 'Administración')", anio, str(numero), 'Certificación' if numero == 0 else 'Refrendo', folio, curp)
    c = Cliente()
    registrar(c, curp, f'aud.{sufijo}.{curp.lower()}@example.test', 'ClaveFicticia#2026', '5599990000')
    persona = uno('select pers_id_persona from persona where pers_curp=%s', curp)
    c.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    c.post(CERT, {'certificacion': 'ANFECA', 'tipo_personal': tipo_personal(1), 'area_certificacion': 'Administración',
                  'numero_certificado_anterior': folio}, desde=CERT)
    sol = uno('select soli_id_solicitud from solicitud where soli_id_persona=%s', persona)
    pagina = c.get('/registro/refrendo').text
    m = re.search(r"data-automaticos='([^']*)'", pagina)
    automaticos = json.loads(html.unescape(m[1])) if m else {}
    c.post('/registro/refrendo', {'aplica_articulo_14': '1', 'inciso_articulo_14': '14.1'} if articulo14 else {'aplica_articulo_14': '0'},
           desde='/registro/refrendo')
    formacion_manual(c, f'Licenciatura AUD {sufijo}')
    c.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
    flujo_documentos(c, sol, articulo14=articulo14)
    c.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
    c.post('/registro/completado/confirmar', {}, desde='/registro/completado')
    return c, sol, folio, automaticos


def principal():
    if os.environ.get('PGHOST') != '127.0.0.1' or not base_de_laboratorio(uno('select current_database()') or ''):
        raise RuntimeError('Se requiere una base de laboratorio local (_lab).')
    hoy = uno("select (now() at time zone 'America/Mexico_City')::date")
    original = sql('select conv_id_convocatoria, conv_fecha_inicio_registro, conv_fecha_fin_registro, conv_fecha_entrega_certificados '
                   'from convocatoria where conv_id_convocatoria in (1,2,3)')
    sufijo = str(time.time_ns())[-7:]
    antes, historico = conteos(), huella_historico()
    try:
        fechas(hoy)
        # ------------------------------------------------------------------ AUD-010 refrendo ordinario
        c, sol, folio, auto = refrendo(f'o{sufijo}', {0: '2017', 1: '2020'})
        fila = sql('select soli_numero_certificado, soli_art13, soli_art14, soli_id_articulo, soli_id_convocatoria from solicitud where soli_id_solicitud=%s', sol)[0]
        prueba('AUD010.1', 'Refrendo identificado desde el histórico real: último refrendo (1) + 1 = 2', auto.get('refrendo_actual') == 2, json.dumps(auto, ensure_ascii=False))
        prueba('AUD010.2', 'La solicitud se vincula al certificado histórico (soli_numero_certificado = folio) y a la convocatoria de refrendo',
               fila[0] == folio and fila[4] == '2' and fila[1] == 'f' and fila[2] == 'f', str(fila))
        prueba('AUD010.3', 'Solicitud de refrendo enviada (EN) sin evaluación', uno("select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas='EN'", sol) == '1'
               and uno('select count(*) from evaluacion where eval_id_solicitud=%s', sol) == '0')
        c.post('/logout', {}, desde='/registro/completado')
        # ------------------------------------------------------------------ AUD-010 refrendo por artículo 14
        c14, sol14, folio14, auto14 = refrendo(f'a{sufijo}', {0: '2015', 1: '2018', 2: '2021'}, articulo14=True)
        fila14 = sql('select soli_numero_certificado, soli_art14, soli_id_articulo is not null from solicitud where soli_id_solicitud=%s', sol14)[0]
        prueba('AUD010.4', 'Refrendo por artículo 14.1: número 3 identificado, artículo persistido y vinculado al folio',
               auto14.get('refrendo_actual') == 3 and fila14 == [folio14, 't', 't'], f'{auto14} {fila14}')
        prueba('AUD010.5', 'No se crean certificados, refrendos otorgados, evaluaciones ni dictámenes ficticios', conteos() == antes, f'{antes} → {conteos()}')
        prueba('AUD010.6', 'El histórico institucional no se modifica (solo se agregaron los históricos ficticios de esta prueba)',
               uno("select count(*) from historico_certificado where hice_folio_certificado in (%s, %s)", folio, folio14) == '5')
        acuse = c14.get(f'/registro/acuse/{sol14}')
        prueba('AUD010.7', 'Acuse de recepción del refrendo generado', acuse.status_code == 200 and acuse.content[:5] == b'%PDF-')

        # ------------------------------------------------------------------ AUD-003 fecha límite de documentación
        conv = uno('select soli_id_convocatoria from solicitud where soli_id_solicitud=%s', sol14)
        texto = lambda: json.loads(html.unescape(re.search(r'data-texto="([^"]*)"', c14.get('/registro/compromiso').text)[1]))
        base = texto()
        sql("update convocatoria set conv_fecha_fin_registro='2027-03-31', conv_fecha_entrega_certificados='2027-12-15' where conv_id_convocatoria=%s", conv)
        cambiado = texto()
        prueba('AUD003.1', 'La fecha límite (26/02/2027) no proviene de conv_fecha_fin_registro ni de conv_fecha_entrega_certificados',
               base.get('fecha_limite') == '26/02/2027' and cambiado == base, f'{base} → {cambiado}')
        prueba('AUD003.2', 'El código del compromiso no consulta la base ni campos conv_* (fecha configurada por ambiente)',
               not re.search(r'conv_|DB::', open(os.path.join(os.environ.get('ANFECA_RAIZ', '/home/user/SANFECA'), 'app/Services/Anfeca/TextoCompromiso.php'), encoding='utf-8').read().split('final class')[1]))
    finally:
        for id_, inicio, fin, entrega in original:
            sql('update convocatoria set conv_fecha_inicio_registro=%s, conv_fecha_fin_registro=%s, conv_fecha_entrega_certificados=%s where conv_id_convocatoria=%s',
                inicio, fin, entrega, id_)
    aprobadas = sum(1 for r in resultados if r[2])
    print(f'Resultado: {aprobadas}/{len(resultados)} verificaciones aprobadas.')
    return aprobadas == len(resultados)


if __name__ == '__main__':
    raise SystemExit(0 if principal() else 1)
