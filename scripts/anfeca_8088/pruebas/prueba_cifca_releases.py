#!/usr/bin/env python3
"""ANFECA · persistencia de documentos privados entre releases (despliegue institucional releases/shared/current).

Fases (laboratorio, datos ficticios, base *_lab):
  antes     elige una cuenta ficticia con documentos probatorios y académicos, los consulta por el visor (con sesión) y
            guarda sus SHA-256 en ANFECA_ESTADO;
  despues   tras publicar otra release o revertir, vuelve a consultarlos con la MISMA sesión y con una sesión nueva,
            comprueba que son idénticos, que sin sesión se redirige al acceso, que otra cuenta no los ve y que los
            archivos siguen en el almacenamiento compartido privado.
Variables: ANFECA_URL, PG*, ANFECA_ALMACEN (storage/app/private compartido), ANFECA_ESTADO (JSON), ANFECA_FASE.
"""
import hashlib
import json
import os
import pickle
import sys

import e2e_8088 as e2e
from e2e_8088 import Cliente, prueba, resultados, sql, uno

CLAVE = 'ClaveFicticia#2026'
VISOR = '/registro/documentos-probatorios/ver/'
CAMPOS = ['constancia_antiguedad_archivo', 'comprobante_pago_archivo', 'titulo_origen_archivo', 'cedula_origen_archivo']
ESTADO = os.environ['ANFECA_ESTADO']
ALMACEN = os.environ['ANFECA_ALMACEN']


def entrar(correo):
    c = Cliente()
    c.post('/login', {'email': correo, 'password': CLAVE}, desde='/login')
    return c


def consultar(c):
    salida = {}
    for campo in CAMPOS:
        r = c.get(VISOR + campo)
        salida[campo] = [r.status_code, r.headers.get('Content-Type', ''), hashlib.sha256(r.content).hexdigest() if r.content[:5] == b'%PDF-' else None]
    return salida


def archivos(persona, solicitud):
    filas = sql('select pees_url_titulo, pees_url_cedula from persona_estudio_profesional where pees_id_persona=%s', persona)
    rutas = [r for f in filas for r in f if r]
    socus = [f[0] for f in sql('select socu_id_documentacion from solicitud_documento where socu_id_solicitud=%s', solicitud)]
    carpeta = os.path.join(ALMACEN, 'anfeca/expedientes', str(solicitud))
    fisicos = [n for n in (os.listdir(carpeta) if os.path.isdir(carpeta) else []) if n.split('.')[0] in map(str, socus)]
    return {'academicos': {r: os.path.isfile(os.path.join(ALMACEN, r)) for r in rutas}, 'tramite': sorted(fisicos), 'socus': len(socus)}


def main():
    fase = os.environ.get('ANFECA_FASE', 'antes')
    if not uno('select current_database()').endswith('_lab'):
        raise RuntimeError('Solo en una base de laboratorio *_lab.')
    if fase == 'antes':
        fila = sql("""select u.usua_nombre, p.pers_id_persona, s.soli_id_solicitud from usuario u join persona p on p.pers_id_persona=u.usua_id_persona
                      join solicitud s on s.soli_id_persona=p.pers_id_persona
                      where u.usua_nombre like 'h23.%%' and exists (select 1 from solicitud_documento d where d.socu_id_solicitud=s.soli_id_solicitud)
                        and exists (select 1 from persona_estudio_profesional e where e.pees_id_persona=p.pers_id_persona and e.pees_url_titulo is not null)
                      order by s.soli_id_solicitud desc limit 1""")
        if not fila:
            raise RuntimeError('No hay una cuenta ficticia con documentos (ejecute antes prueba_h023_h027.py).')
        correo, persona, solicitud = fila[0]
        c = entrar(correo)
        vistos = consultar(c)
        ajena = entrar(sql("select usua_nombre from usuario where usua_nombre like 'h23.%%' and usua_nombre <> %s order by usua_id_usuario desc limit 1", correo)[0][0])
        estado = {'correo': correo, 'persona': persona, 'solicitud': solicitud, 'vistos': vistos, 'archivos': archivos(persona, solicitud),
                  'ajena': {k: v[0] for k, v in consultar(ajena).items()}}
        json.dump(estado, open(ESTADO, 'w'), indent=1)
        pickle.dump(c.s.cookies, open(ESTADO + '.cookies', 'wb'))
        prueba('REL.0', 'Antes del cambio de release: el propietario consulta sus 4 documentos (2 del trámite y 2 académicos) en PDF',
               all(v[0] == 200 and v[2] for v in vistos.values()), json.dumps({k: v[:2] for k, v in vistos.items()}))
    else:
        estado = json.load(open(ESTADO))
        c = Cliente(); c.s.cookies.update(pickle.load(open(ESTADO + '.cookies', 'rb')))
        misma = consultar(c)
        nueva = consultar(entrar(estado['correo']))
        anonimo = {campo: Cliente().get(VISOR + campo).status_code for campo in CAMPOS}
        prueba(f'REL.{fase}.1', 'Misma sesión: documentos idénticos (SHA-256) tras el cambio de release', misma == estado['vistos'])
        prueba(f'REL.{fase}.2', 'Sesión nueva del propietario: documentos idénticos', nueva == estado['vistos'])
        prueba(f'REL.{fase}.3', 'Sin sesión: el visor redirige al acceso (302), sin URL pública directa', set(anonimo.values()) == {302}, str(anonimo))
        prueba(f'REL.{fase}.4', 'Archivos académicos (pees_url_*) y del trámite (solicitud_documento) siguen en el almacenamiento privado compartido',
               archivos(estado['persona'], estado['solicitud']) == estado['archivos'] and all(estado['archivos']['academicos'].values()))
        prueba(f'REL.{fase}.5', 'Otra cuenta no obtiene los documentos del propietario (solo los suyos o ninguno)',
               all(v[2] is None or v[2] != estado['vistos'][k][2] for k, v in consultar(entrar(sql(
                   "select usua_nombre from usuario where usua_nombre like 'h23.%%' and usua_nombre <> %s order by usua_id_usuario desc limit 1",
                   estado['correo'])[0][0])).items()))
    total = sum(1 for r in resultados if r[2])
    print(f'Resultado: {total}/{len(resultados)} verificaciones aprobadas.')
    return 0 if total == len(resultados) else 1


if __name__ == '__main__':
    sys.exit(main())
