#!/usr/bin/env python3
"""Aplicación y reversión del parche de código ANFECA 8090."""
import argparse
import hashlib
import json
import os
import re
import shutil
import stat
import subprocess
import tempfile
from pathlib import Path

APP = Path('/var/www/ANFECA_8090')
BACKUPS = Path('/var/backups/anfeca8090')
CODIGO = re.compile(
    r'app/(?:Http/Controllers|Services|Models)/[\w/-]+\.php|resources/(?:views|js|css)/[\w/.-]+'
    r'|public/css/[\w.-]+\.css|public/build/(?:assets/[\w.-]+|manifest\.json)'
)

def huella(p):
    return hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None

def destino(rel):
    f = APP / rel
    if not CODIGO.fullmatch(rel) or '..' in Path(rel).parts or f.resolve() != f:
        raise ValueError(f'Ruta de código no autorizada: {rel}')
    if not f.parent.is_dir() or (f.exists() and not f.is_file()):
        raise ValueError(f'Tipo de ruta no autorizado: {rel}')
    return f

def escribir(origen, f, atributos=None):
    vecino = atributos or (f if f.exists() else f.parent)
    info = vecino.stat()
    descriptor, ruta = tempfile.mkstemp(prefix='.anfeca-obs025-031-', dir=f.parent)
    os.close(descriptor)
    tmp = Path(ruta)
    try:
        shutil.copyfile(origen, tmp)
        os.chown(tmp, info.st_uid, info.st_gid)
        tmp.chmod(stat.S_IMODE(info.st_mode) if vecino.is_file() else 0o644)
        if vecino.is_file():
            for nombre in os.listxattr(vecino):
                os.setxattr(tmp, nombre, os.getxattr(vecino, nombre))
        with tmp.open('rb') as archivo:
            os.fsync(archivo.fileno())
        os.replace(tmp, f)
    finally:
        tmp.unlink(missing_ok=True)

def validar(filas, esperado):
    for fila in filas:
        f = destino(fila['ruta'])
        if huella(f) != fila[esperado]:
            raise ValueError(f'{fila["ruta"]} cambió respecto de la huella {esperado}. Aplicación detenida.')

def devolver(filas, respaldo, comprobar=True):
    if comprobar:
        validar(filas, 'despues')
    for fila in filas:
        if fila['antes'] is not None:
            original = respaldo / 'archivos' / fila['ruta']
            if huella(original) != fila['antes']:
                raise ValueError(f'Respaldo incompleto o modificado: {fila["ruta"]}')
    for fila in filas:
        f = destino(fila['ruta'])
        if fila['antes'] is None:
            f.unlink(missing_ok=True)
        else:
            original = respaldo / 'archivos' / fila['ruta']
            escribir(original, f, original)

def aplicar(paquete, simular):
    filas = json.loads((paquete / 'MANIFIESTO.json').read_text())
    validar(filas, 'antes')
    for fila in filas:
        archivo = paquete / 'archivos' / fila['ruta']
        if huella(archivo) != fila['despues']:
            raise ValueError(f'Huella incorrecta del archivo nuevo: {fila["ruta"]}')
        if archivo.suffix == '.php':
            subprocess.run(['php', '-l', str(archivo)], check=True, stdout=subprocess.DEVNULL)
    if simular:
        print(f'Prevalidación correcta para {len(filas)} archivos. No se escribió en 8090.')
        return

    BACKUPS.mkdir(mode=0o700, parents=True, exist_ok=True)
    respaldo = Path(tempfile.mkdtemp(prefix='obs025-031-', dir=BACKUPS))
    (respaldo / 'MANIFIESTO.json').write_text(json.dumps(filas, ensure_ascii=False, indent=2) + '\n')
    shutil.copy2(paquete / 'aplicar.py', respaldo / 'aplicar.py')
    for fila in filas:
        if fila['antes'] is not None:
            f = destino(fila['ruta'])
            copia = respaldo / 'archivos' / fila['ruta']
            copia.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(f, copia)
            info = f.stat()
            os.chown(copia, info.st_uid, info.st_gid)
            if huella(copia) != fila['antes']:
                raise ValueError(f'El respaldo no verificó {fila["ruta"]}')
    validar(filas, 'antes')
    aplicadas = []
    try:
        for fila in filas:
            f = destino(fila['ruta'])
            if huella(f) != fila['antes']:
                raise ValueError(f'El archivo se modificó durante la aplicación: {fila["ruta"]}')
            escribir(paquete / 'archivos' / fila['ruta'], f)
            aplicadas.append(fila)
        validar(filas, 'despues')
        codigo = subprocess.check_output([
            'curl', '-fsS', '--max-time', '15', '-o', '/dev/null', '-w', '%{http_code}', 'http://127.0.0.1:8090/login',
        ], text=True)
        if codigo != '200':
            raise ValueError(f'El acceso devolvió HTTP {codigo}; se esperaba HTTP 200.')
    except Exception:
        devolver(list(reversed(aplicadas)), respaldo)
        print(f'Se revirtieron los archivos aplicados. Respaldo en {respaldo}')
        raise
    print(f'Parche aplicado y acceso HTTP verificado. Respaldo: {respaldo}')
    print(f'Reversión: sudo python3 {respaldo}/aplicar.py --revertir')

def main():
    p = argparse.ArgumentParser()
    acciones = p.add_mutually_exclusive_group(required=True)
    acciones.add_argument('--aplicar', action='store_true')
    acciones.add_argument('--simular', action='store_true')
    acciones.add_argument('--revertir', action='store_true')
    args = p.parse_args()
    if os.geteuid() != 0 or not (APP / 'artisan').is_file() or APP.resolve() != APP:
        raise ValueError('Se requiere sudo y la aplicación instalada de 8090.')
    aqui = Path(__file__).resolve().parent
    if args.revertir:
        if aqui.parent != BACKUPS or not aqui.name.startswith('obs025-031-'):
            raise ValueError('Ejecute la reversión desde el respaldo registrado.')
        filas = json.loads((aqui / 'MANIFIESTO.json').read_text())
        devolver(list(reversed(filas)), aqui)
        print('Reversión completada. El respaldo se conserva.')
    else:
        aplicar(aqui, args.simular)

if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, subprocess.CalledProcessError) as e:
        raise SystemExit(str(e))
