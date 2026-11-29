#!/usr/bin/env python3
"""Comprueba rutas, MIME y contenido de los recursos publicados por Vite."""
import argparse
import hashlib
import json
from pathlib import Path
from urllib.request import urlopen


def principal():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('publico', type=Path)
    parser.add_argument('url')
    args = parser.parse_args()
    base = (args.publico / 'build').resolve()
    manifiesto = json.loads((base / 'manifest.json').read_text())
    rutas = {p.relative_to(base).as_posix() for p in (base / 'assets').rglob('*') if p.is_file()}
    for entrada in manifiesto.values():
        for clave in ('imports', 'dynamicImports'):
            for dependencia in entrada.get(clave, []):
                if dependencia not in manifiesto:
                    raise ValueError(f'Dependencia ausente: {dependencia}')
        rutas.add(entrada['file'])
        rutas.update(entrada.get('css', []))
        rutas.update(entrada.get('assets', []))
    if not any('pdf.worker' in ruta for ruta in rutas):
        raise ValueError('No se encontró el trabajador PDF.')
    for ruta in sorted(rutas):
        archivo = base / ruta
        if not archivo.resolve().is_relative_to(base) or not archivo.is_file():
            raise ValueError(f'Ruta Vite no válida: {ruta}')
        with urlopen(f'{args.url.rstrip("/")}/build/{ruta}', timeout=15) as respuesta:
            tipo = respuesta.headers.get_content_type()
            if archivo.suffix == '.css' and tipo != 'text/css':
                raise ValueError(f'Content-Type CSS incorrecto: {ruta} ({tipo})')
            if archivo.suffix in ('.js', '.mjs') and tipo not in ('text/javascript', 'application/javascript', 'application/x-javascript'):
                raise ValueError(f'Content-Type JavaScript incorrecto: {ruta} ({tipo})')
            if respuesta.status != 200 or hashlib.sha256(respuesta.read()).digest() != hashlib.sha256(archivo.read_bytes()).digest():
                raise ValueError(f'Respuesta o contenido inesperado: {ruta}')
        print(f'Verificado {ruta} ({tipo})')


if __name__ == '__main__':
    principal()
