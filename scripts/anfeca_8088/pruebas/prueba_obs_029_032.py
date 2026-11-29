#!/usr/bin/env python3
"""Regresión HTTP de OBS-029 a OBS-032, exclusivamente con datos ficticios."""
import json
import os
import re
import time
import subprocess
from pathlib import Path

from e2e_8088 import URL, Cliente, pdf, prueba, resultados, sql, uno
from e2e_catalogos_8088 import formacion_pantalla, preparar

FORMACION = '/registro/formacion-academica'


def principal():
    if os.environ.get('PGHOST') != '127.0.0.1' or uno('select current_database()') not in ('anfeca_obs_029_032_lab', 'anfeca_obs_033_lab'):
        raise RuntimeError('Se requiere la base aislada anfeca_obs_029_032_lab.')

    invitado = Cliente()
    usuarios = uno('select count(*) from usuario')
    pagina = invitado.get('/registro/datos-personales')
    enlace = re.search(r'<a href="([^"]+)"[^>]*>Cancelar</a>', pagina.text)
    prueba(1, 'Cancelar vuelve al inicio de sesión y conserva el conteo de usuarios',
           enlace and enlace[1].endswith('/login') and invitado.s.get(enlace[1]).status_code == 200
           and usuarios == uno('select count(*) from usuario'))

    cliente = Cliente()
    sufijo = str(time.time_ns())
    # OBS-028 deja un histórico sin CURP para Ana Prueba Ficticia Ocho en la misma batería.
    # Usar otro nombre evita que la regla OBS-015 vincule esa identidad al iniciar una primera vez.
    persona, solicitud = preparar(cliente, 'obs29' + sufijo, 'Administración', nombres='Beatriz Control Académico')
    if not persona or not solicitud:
        raise RuntimeError('No se pudo preparar el trámite de primera vez para OBS-029 a 032.')
    pagina = cliente.get(FORMACION).text
    prueba(2, 'Cancelar se limita al registro de cuenta',
           not re.search(r'<a[^>]*>Cancelar</a>', cliente.get('/registro/datos-personales', seguir=True).text))
    prueba(3, 'El formulario identifica el botón Guardar', bool(re.search(r'<button type="submit" class="boton">\s*Guardar\s*</button>', pagina)))

    def navegador(etapa):
        capturas = os.environ.get('ANFECA_CAPTURAS_OBS')
        if capturas:
            cookies = [{'name': c.name, 'value': c.value} for c in cliente.s.cookies]
            subprocess.run(['node', str(Path(__file__).with_name('prueba_obs_029_032_navegador.cjs')),
                            URL, capturas, etapa], input=json.dumps(cookies), text=True, check=True)

    navegador('borrador')
    nombre = 'Licenciatura ficticia de regresión ' + sufijo
    maestria = 'Maestría ficticia de regresión ' + sufijo
    captura = {
        'nivel_origen': 'Licenciatura',
        'modo_titulo_origen': 'manual',
        'titulo_origen_manual': nombre,
        'area_titulo_origen_manual': 'Administración',
        'cuenta_con_posgrado': '1',
        'nivel_ultimo_grado': 'Maestría',
        'titulo_ultimo_grado': 'Administración',
        'modo_titulo_ultimo_grado': 'manual',
        'titulo_ultimo_grado_manual': maestria,
        'numero_afiliacion': 'LAB0001',
    }
    archivos = {campo: pdf(campo) for campo in (
        'titulo_origen_archivo', 'cedula_origen_archivo', 'titulo_ultimo_grado_archivo', 'cedula_ultimo_grado_archivo'
    )}

    def programas():
        return sql('select espr_id_estudio_profesional, espr_nombre, espr_id_area_certificacion, espr_estado '
                   'from estudio_profesional where espr_nombre in (%s, %s) order by espr_id_estudio_profesional', nombre, maestria)

    def etapa(siglas):
        return uno('select count(*) from estado_solicitud where esso_id_solicitud=%s and esso_siglas=%s', solicitud, siglas)

    mala = cliente.post(FORMACION, dict(captura, area_titulo_origen_manual='Contaduría Pública'),
                         archivos, desde=FORMACION, json_=True)
    prueba(4, 'Área incompatible se rechaza sin crear títulos', mala.status_code == 422 and not programas())
    doble = cliente.post(FORMACION, dict(captura, clave_licenciatura_catalogo='EP-1'),
                          archivos, desde=FORMACION, json_=True)
    prueba(5, 'Selección y captura manual simultáneas se rechazan', doble.status_code == 422 and not programas())
    guardado = cliente.post(FORMACION, captura, archivos, desde=FORMACION)
    altas = programas()
    vista = formacion_pantalla(cliente)
    indices = [fila[0] for fila in altas]
    prueba(6, 'Guarda licenciatura y maestría con ID y estado ACT',
           guardado.status_code == 302 and len(altas) == 2 and all(fila[3] == 'ACT' for fila in altas)
           and vista.get('clave_licenciatura_catalogo') in ['EP-' + i for i in indices]
           and vista.get('clave_posgrado_catalogo') in ['EP-' + i for i in indices])
    prueba(7, 'Guardar no marca la etapa FA', etapa('FA') == '0')
    cliente.post(FORMACION, captura, desde=FORMACION)
    prueba(8, 'Guardar el mismo título vuelve a usar su ID', len(altas) == 2 and altas == programas())
    sin_confirmar = cliente.post(FORMACION + '/autorizar', {}, desde=FORMACION, json_=True)
    prueba(9, 'La confirmación explícita es obligatoria', sin_confirmar.status_code == 422 and etapa('FA') == '0')
    autorizado = cliente.post(FORMACION + '/autorizar', {'confirmacion_formacion': '1'}, desde=FORMACION)
    prueba(10, 'Autorizar y continuar marca FA y abre Documentos probatorios',
           etapa('FA') == '1' and '/registro/documentos-probatorios' in autorizado.headers.get('Location', ''))
    navegador('documentos')
    prohibido = cliente.post(FORMACION, dict(captura, titulo_origen_manual=nombre + ' cambio'), desde=FORMACION)
    prueba(11, 'Formación autorizada rechaza un guardado y conserva el catálogo',
           prohibido.status_code in (302, 403) and altas == programas()
           and uno('select count(*) from estudio_profesional where espr_nombre=%s', nombre + ' cambio') == '0')
    print(f'Resultado: {sum(fila[2] for fila in resultados)}/{len(resultados)} verificaciones aprobadas.')
    return 0 if all(fila[2] for fila in resultados) else 1


if __name__ == '__main__':
    raise SystemExit(principal())
