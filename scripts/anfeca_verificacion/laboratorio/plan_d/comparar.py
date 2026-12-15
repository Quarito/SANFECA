#!/usr/bin/env python3
# ANFECA 1.1.1 · Plan D · compara dos snapshots de una base poblada y distingue ALTAS NUEVAS AUTORIZADAS de ALTERACIONES INDEBIDAS.
# uso: comparar.py <antes> <despues> [--permitidas usuario:ID,...] [--crecen persona,usuario,comunicacion]  (salida 0 = sin alteraciones indebidas)
import sys, os, re
from collections import Counter
a, d = sys.argv[1], sys.argv[2]
perm = set(); crecen = {'persona', 'usuario', 'comunicacion'}
for i, x in enumerate(sys.argv[3:]):
    if x == '--permitidas': perm = set(sys.argv[4 + i].split(','))
    if x == '--crecen': crecen = set(sys.argv[4 + i].split(','))
def rd(r, f):
    p = os.path.join(r, f)
    if not os.path.isfile(p):
        raise SystemExit('FALLA: evidencia ausente: ' + p)
    with open(p, encoding='utf-8') as fh:
        return [l.rstrip('\n') for l in fh]
for r in (a,d):
    for f in ('filas.txt','nucleo.txt','conteos.txt','estructura.sql','permisos.txt','secuencias.txt','config.txt','almacen.txt'):
        lines = rd(r,f)
        if not lines:
            raise SystemExit('FALLA: evidencia vacía: ' + f)
    if len(rd(r,'config.txt')) != 3:
        raise SystemExit('FALLA: configuración incompleta')
mal = []; info = []
def nucleo(r):
    m = {}
    for l in rd(r, 'nucleo.txt'):
        t, k, h = l.split('|')
        if (t,k) in m: raise SystemExit('FALLA: clave duplicada en núcleo')
        m[(t,k)] = h
    return m
A, D = nucleo(a), nucleo(d)
borradas = [k for k in A if k not in D]
alteradas = [k for k in A if k in D and A[k] != D[k] and f'{k[0]}:{k[1]}' not in perm]
autorizadas = [k for k in A if k in D and A[k] != D[k] and f'{k[0]}:{k[1]}' in perm]
nuevas = {}
for k in D:
    if k not in A: nuevas.setdefault(k[0], []).append(k[1])
indebidas_nuevas = {t: v for t, v in nuevas.items() if t not in crecen}
if borradas: mal.append(f'filas BORRADAS del núcleo: {borradas[:10]}')
if alteradas: mal.append(f'filas preexistentes ALTERADAS sin autorización: {alteradas[:10]}')
if indebidas_nuevas: mal.append(f'filas nuevas en tablas que no deben crecer: { {t: len(v) for t, v in indebidas_nuevas.items()} }')
info.append(f'altas nuevas autorizadas: { {t: len(v) for t, v in nuevas.items()} }; alteraciones autorizadas: {[f"{t}:{k}" for t, k in autorizadas]}')
# conteos de TODAS las tablas: solo pueden crecer las permitidas
ca = dict(l.split('|') for l in rd(a, 'conteos.txt')); cd = dict(l.split('|') for l in rd(d, 'conteos.txt'))
if set(ca) != set(cd) or len(ca) != 38:
    mal.append('inventario de 38 tablas incompleto o distinto')
# Comprobar todas las filas fuera del núcleo, incluso si los conteos coinciden.
# El núcleo se valida por clave y admite únicamente las excepciones explícitas.
nombres_nucleo = {'persona','usuario','comunicacion','rol','privilegio','rol_privilegio','solicitud'}
for r, conteos in ((a,ca),(d,cd)):
    filas = rd(r,'filas.txt')
    inventario = Counter(l.split('|',1)[0] for l in filas)
    if set(inventario) - set(conteos) or any(inventario[t] != int(n) for t,n in conteos.items()):
        mal.append('huellas de filas incompletas o incongruentes: ' + r)
    for t in nombres_nucleo:
        if sum(1 for l in rd(r,'nucleo.txt') if l.startswith(t+'|')) != int(conteos.get(t,-1)):
            mal.append('huellas del núcleo incompletas: '+t)
def fuera_nucleo(r):
    return Counter(l for l in rd(r,'filas.txt') if l.split('|',1)[0] not in nombres_nucleo)
if fuera_nucleo(a) != fuera_nucleo(d):
    mal.append('contenido de tablas fuera del núcleo alterado')
for t, n in ca.items():
    if cd.get(t) != n and t not in crecen: mal.append(f'conteo de {t} cambió {n}->{cd.get(t)}')
# estructura, permisos
if rd(a, 'estructura.sql') != rd(d, 'estructura.sql'): mal.append('la ESTRUCTURA de la base cambió')
if rd(a, 'permisos.txt') != rd(d, 'permisos.txt'): mal.append('los PERMISOS PostgreSQL cambiaron')
# secuencias: solo persona/usuario/comunicacion pueden avanzar
sa = dict(l.split('|') for l in rd(a, 'secuencias.txt')); sd = dict(l.split('|') for l in rd(d, 'secuencias.txt'))
for s, v in sa.items():
    if sd.get(s) != v and not re.match(r'(persona|usuario|comunicacion)_', s): mal.append(f'secuencia {s} cambió {v}->{sd.get(s)}')
# almacén privado: los archivos preexistentes no cambian (la auditoría solo crece por anexión)
fa = {l.split('  ', 1)[1]: l.split('  ', 1)[0] for l in rd(a, 'almacen.txt')}; fd = {l.split('  ', 1)[1]: l.split('  ', 1)[0] for l in rd(d, 'almacen.txt')}
for f, h in fa.items():
    if f not in fd: mal.append(f'archivo privado BORRADO: {f}')
    elif fd[f] != h and not f.startswith('./auditoria_admin/'): mal.append(f'archivo privado preexistente ALTERADO: {f}')
info.append(f'archivos privados nuevos: {len([f for f in fd if f not in fa])}')
if rd(a, 'config.txt') != rd(d, 'config.txt'): mal.append('la CONFIGURACIÓN (.env / APP_KEY / SMTP / base) cambió')
for i in info: print('INFO', i)
for m in mal: print('ALTERACIÓN INDEBIDA', m)
print('RESULTADO PRESERVACIÓN:', 'FALLA' if mal else 'PASS')
sys.exit(1 if mal else 0)
