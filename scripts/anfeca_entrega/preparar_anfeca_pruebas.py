#!/usr/bin/env python3
"""Solo fuera del servidor. Genera archivos planos para ANFECA_PRUEBAS."""
import argparse
import hashlib
import json
import re
import shutil
from pathlib import Path

from actualizar_anfeca_pruebas import validar_ruta


def huella(archivo):
    return hashlib.sha256(archivo.read_bytes()).hexdigest()


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('paquete', type=Path, help='Raíz ya extraída de ANFECA_SISTEMA_FINAL')
    p.add_argument('base', choices=('institucional', 'claude', 'obs032', 'obs033', 'estabilizado'))
    p.add_argument('manifiesto_vite_anterior', help='Manifiesto Vite del predecesor aprobado, o «sha256:<huella>» leída en el '
                   'servidor (sha256sum public/build/manifest.json) cuando no se dispone de una copia del archivo')
    p.add_argument('salida', type=Path)
    a = p.parse_args()
    if a.salida.exists():
        p.error('Use una salida nueva, únicamente en la estación de trabajo.')
    if a.manifiesto_vite_anterior.startswith('sha256:'):
        # La huella observada en el servidor es la preimagen exacta: el actualizador se detiene si el archivo difiere.
        huella_anterior = a.manifiesto_vite_anterior[7:]
        if not re.fullmatch('[0-9a-f]{64}', huella_anterior):
            p.error('Huella SHA-256 del manifiesto anterior inválida.')
    else:
        anterior = json.loads(Path(a.manifiesto_vite_anterior).read_text())
        if not isinstance(anterior, dict) or not anterior:
            p.error('Se requiere el manifiesto Vite no vacío del predecesor aprobado.')
        huella_anterior = huella(Path(a.manifiesto_vite_anterior))
    kit = a.paquete / 'actualizacion_8090' / a.base
    filas = []
    payload = {}

    def fila(ruta, origen, antes, despues=None):
        validar_ruta(ruta)
        calculada = huella(origen)
        if despues and despues != calculada:
            raise ValueError(f'Huella distinta en el paquete: {ruta}')
        filas.append({'ruta': ruta, 'antes': antes, 'despues': calculada})
        payload[calculada] = origen

    for linea in (kit / 'archivos.tsv').read_text().splitlines():
        ruta, antes, despues = linea.split('\t')
        if ruta.startswith('resources/js/'):
            continue  # Vite ya compiló estos fuentes en la estación de trabajo.
        fila(ruta, kit / 'archivos' / ruta, None if antes == '-' else antes, despues)
    for archivo in sorted((kit / 'build' / 'assets').iterdir()):
        fila(f'public/build/assets/{archivo.name}', archivo, None)
    fila('public/build/manifest.json', kit / 'build/manifest.json', huella_anterior)
    metadatos = dict(linea.split('=', 1) for linea in (a.paquete / 'manifiesto.txt').read_text().splitlines())
    guardas = []
    if (kit / 'base.tsv').is_file():
        for linea in (kit / 'base.tsv').read_text().splitlines():
            ruta, digest = linea.split('\t')
            validar_ruta(ruta)
            guardas.append({'ruta': ruta, 'sha256': digest})
    manifiesto = {'base': a.base, 'commit': metadatos['commit'], 'composer_lock': metadatos['sha256_composer_lock'],
                  'archivos': filas, 'guardas': guardas}
    a.salida.mkdir(mode=0o700)
    for sha, origen in payload.items():
        shutil.copyfile(origen, a.salida / f'{sha}.bin')
    actualizador = Path(__file__).with_name('actualizar_anfeca_pruebas.py')
    shutil.copyfile(actualizador, a.salida / actualizador.name)
    verificador = actualizador.with_name('verificar_catalogo_y_rol.php')
    shutil.copyfile(verificador, a.salida / verificador.name)
    print('SHA-256 del verificador:', huella(verificador))
    (a.salida / 'MANIFIESTO-PRUEBAS.json').write_text(json.dumps(manifiesto, ensure_ascii=False, indent=2) + '\n')
    print('SHA-256 del actualizador:', huella(actualizador))
    print('SHA-256 del manifiesto:', huella(a.salida / 'MANIFIESTO-PRUEBAS.json'))


if __name__ == '__main__':
    main()
