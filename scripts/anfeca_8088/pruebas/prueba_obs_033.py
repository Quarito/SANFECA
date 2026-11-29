#!/usr/bin/env python3
"""OBS-033 por HTTP. Usa exclusivamente el laboratorio desechable OBS-033."""
import html
import json
import os
import re

from e2e_8088 import Cliente, curp_ficticia, prueba, registrar, resultados, sql, tipo_personal, uno

RUTA = '/registro/certificacion'


def solicitante():
    cliente = Cliente()
    curp = curp_ficticia()
    alta = registrar(cliente, curp, f'obs033.{curp.lower()}@example.test', 'ClaveFicticia#2026',
                     nombres='Lucía Catálogo Ensayo')
    persona = uno('select pers_id_persona from persona where pers_curp=%s', curp)
    if alta.status_code != 302 or persona is None:
        raise RuntimeError('No se preparó la persona ficticia.')
    cliente.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
    return cliente, persona, curp


def iniciar(cliente, personal, previo=None):
    return cliente.post(RUTA, {
        'certificacion': 'ANFECA', 'tipo_personal': personal, 'area_certificacion': 'Administración',
        'numero_certificado_anterior': previo or '',
    }, desde=RUTA, json_=True)


def principal():
    if os.environ.get('PGHOST') != '127.0.0.1' or uno('select current_database()') != 'anfeca_obs_033_lab':
        raise RuntimeError('Se requiere la base aislada anfeca_obs_033_lab.')

    c, persona, _ = solicitante()
    def listado():
        pagina = c.get(RUTA).text
        return json.loads(html.unescape(re.search(r'data-tipos-personal="([^"]+)"', pagina)[1]))

    esperado = [tipo_personal(i) for i in (1, 2, 3)]
    prueba(1, 'La pantalla devuelve las tres descripciones de PostgreSQL, con horas y sin «mínimo»',
           listado() == esperado and '8 a 19 horas' in esperado[2] and 'mínimo' not in ' '.join(esperado).lower())
    sql("insert into tipo_personal_academico (tipa_id_tipo_personal_academico, tipa_descripcion, tipa_estado) values (4, 'Categoría histórica de ensayo', true)")
    try:
        prueba(2, 'Una categoría ajena al alcance se omite incluso si aparece activa en PostgreSQL', listado() == esperado)
        r = iniciar(c, tipo_personal(4))
        prueba(3, 'POST manipulado con categoría ajena se rechaza sin crear solicitud',
               r.status_code == 422 and 'tipo_personal' in r.json().get('errors', {})
               and uno('select count(*) from solicitud where soli_id_persona=%s', persona) == '0')
    finally:
        sql('delete from tipo_personal_academico where tipa_id_tipo_personal_academico=4')

    sql('update tipo_personal_academico set tipa_estado=false where tipa_id_tipo_personal_academico=3')
    try:
        r = iniciar(c, esperado[2])
        prueba(4, 'Una categoría inactiva se omite y el servidor rechaza el POST',
               listado() == esperado[:2] and r.status_code == 422 and 'tipo_personal' in r.json().get('errors', {}))
    finally:
        sql('update tipo_personal_academico set tipa_estado=true where tipa_id_tipo_personal_academico=3')
    for tipo, convocatoria in ((1, 1), (2, 1), (3, 3)):
        c, persona, _ = solicitante()
        r = iniciar(c, esperado[tipo - 1])
        prueba(4 + tipo, f'Primera vez personal {tipo} se vincula a convocatoria {convocatoria}',
               r.status_code == 302 and sql('select soli_id_tipo_personal_academico,soli_id_convocatoria from solicitud where soli_id_persona=%s',
                                            persona) == [[str(tipo), str(convocatoria)]])

    c, persona, curp = solicitante()
    previo = '9903033'
    sql("insert into historico_certificado(hice_folio_certificado,hice_curp,hice_tipo,hice_numero_certificacion,hice_anio_certificacion,hice_area_certificacion) values (%s,%s,'Certificación','0','2012','Administración')", previo, curp)
    r = iniciar(c, esperado[2], previo)
    prueba(8, 'PAES no tiene convocatoria de refrendo',
           r.status_code in (302, 422) and uno('select count(*) from solicitud where soli_id_persona=%s', persona) == '0')
    r = iniciar(c, esperado[1], previo)
    prueba(9, 'Medio Tiempo de refrendo se vincula a convocatoria 2 y conserva el folio histórico',
           r.status_code == 302 and sql('select soli_id_tipo_personal_academico,soli_id_convocatoria,soli_numero_certificado from solicitud where soli_id_persona=%s',
                                         persona) == [['2', '2', previo]])
    print(f'Resultado: {sum(fila[2] for fila in resultados)}/{len(resultados)} verificaciones aprobadas.')
    return 0 if all(fila[2] for fila in resultados) else 1


if __name__ == '__main__':
    raise SystemExit(principal())
