#!/usr/bin/env python3
"""H-023 a H-027 en Chromium (clics reales, 100 % de zoom): prepara sesiones ficticias y ejecuta prueba_h023_h027_navegador.cjs."""
import json
import os
import subprocess
import time
from pathlib import Path

import e2e_8088
from e2e_8088 import URL, Cliente, flujo_documentos, prueba, resultados, sql, uno
from prueba_h013_h019 import fechas, formacion_manual, solicitante


def base_de_laboratorio(nombre):
    """Base local de laboratorio: nombre *_lab, o el nombre definitivo confirmado explícitamente con datos ficticios
    (ANFECA_BASE_LAB_CONFIRMADA=<nombre exacto>, solo en 127.0.0.1)."""
    return nombre.endswith('_lab') or (nombre != '' and os.environ.get('ANFECA_BASE_LAB_CONFIRMADA') == nombre
                                       and os.environ.get('PGHOST') == '127.0.0.1')

def cookies(c):
    return [{'name': k.name, 'value': k.value} for k in c.s.cookies]


def principal():
    if not base_de_laboratorio(uno('select current_database()') or ''):
        raise RuntimeError('Solo en laboratorio.')
    hoy = uno("select (now() at time zone 'America/Mexico_City')::date")
    original = sql('select conv_id_convocatoria, conv_fecha_inicio_registro, conv_fecha_fin_registro from convocatoria where conv_id_convocatoria in (1,2,3)')
    sufijo = str(time.time_ns())[-6:]
    try:
        fechas(hoy)
        # Captura: sin solicitud (Certificación), borrador en Formación, en Documentos y en Compromiso; consulta: enviada.
        e2e_8088.ORGANISMO_POR_DEFECTO = None
        a = Cliente()
        from e2e_8088 import curp_ficticia, registrar
        registrar(a, curp_ficticia(), f'nav.a{sufijo}@example.test', 'ClaveFicticia#2026')
        a.post('/mis-datos/autorizar', {'confirmacion_datos': '1'}, desde='/mis-datos')
        e2e_8088.ORGANISMO_POR_DEFECTO = 'ANFECA'
        b, _, _, _ = solicitante(f'navb{sufijo}')
        d, _, sol_d, _ = solicitante(f'navd{sufijo}')
        formacion_manual(d, f'Licenciatura Visual {sufijo}')
        d.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
        k, _, sol_k, _ = solicitante(f'navk{sufijo}')
        formacion_manual(k, f'Licenciatura Compromiso {sufijo}')
        k.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
        flujo_documentos(k, sol_k)
        e, _, sol_e, _ = solicitante(f'nave{sufijo}', personal=2)
        formacion_manual(e, f'Licenciatura Enviada {sufijo}')
        e.post('/registro/formacion-academica/autorizar', {'confirmacion_formacion': '1'}, desde='/registro/formacion-academica')
        flujo_documentos(e, sol_e)
        e.post('/registro/compromiso/guardar', {'compromiso_aceptado': '1'}, desde='/registro/compromiso')
        e.post('/registro/completado/confirmar', {}, desde='/registro/completado')
        # PAES sin convocatoria vigente (solo laboratorio) para comprobar la opción visible e inhabilitada.
        sql("update convocatoria set conv_fecha_inicio_registro='2027-01-15' where conv_id_convocatoria=3")
        sesiones = {'certificacion': cookies(a), 'formacion': cookies(b), 'documentos': cookies(d), 'compromiso': cookies(k), 'enviada': cookies(e)}
        r = subprocess.run(['node', str(Path(__file__).with_name('prueba_h023_h027_navegador.cjs')), URL, os.environ.get('ANFECA_CAPTURAS', '/tmp/capturas_h023')],
                           input=json.dumps(sesiones), capture_output=True, text=True, timeout=600)
        print(r.stdout, r.stderr[-800:])
        for linea in r.stdout.splitlines():
            if linea.startswith(('APROBADA', 'FALLIDA')):
                estado, resto = linea.split(' ', 1)
                prueba(resto.split(']')[0].strip(' ['), resto.split(']', 1)[1].strip(), estado == 'APROBADA')
    finally:
        for id_, inicio, fin in original:
            sql('update convocatoria set conv_fecha_inicio_registro=%s, conv_fecha_fin_registro=%s where conv_id_convocatoria=%s', inicio, fin, id_)
    aprobadas = sum(1 for x in resultados if x[2])
    print(f'Resultado: {aprobadas}/{len(resultados)} verificaciones aprobadas.')
    return aprobadas == len(resultados)


if __name__ == '__main__':
    raise SystemExit(0 if principal() else 1)
