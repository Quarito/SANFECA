#!/usr/bin/env python3
"""Sustitución controlada de archivos en la instalación compartida ANFECA_PRUEBAS."""
import argparse
import fcntl
import hashlib
import io
import json
import os
import re
import stat
import tarfile
import tempfile
from datetime import datetime, timezone
from pathlib import Path

APP = Path('/var/www/ANFECA_PRUEBAS')
PATRON = re.compile(
    r'app/(?:Http/Controllers|Http/Middleware|Providers|Services)/[\w/-]+\.php|config/anfeca_8088\.php'
    r'|app/Console/Commands/(?:CargarCatalogosAnfeca|VerificarEsquemaOficial)\.php|database/sql/oficial/anfeca_modelo_38_tablas_vigente\.sql'
    r'|routes/web\.php|resources/views/[\w/.-]+|public/css/[\w.-]+\.css'
    r'|public/build/(?:assets/[\w.-]+|manifest\.json)'
)


def validar_ruta(ruta):
    if not PATRON.fullmatch(ruta) or '..' in Path(ruta).parts:
        raise ValueError(f'Ruta no autorizada: {ruta}')


def sha(datos):
    return hashlib.sha256(datos).hexdigest()


def archivo_seguro(ruta):
    if ruta.resolve() != ruta or ruta.is_symlink() or not ruta.is_file():
        raise ValueError(f'Archivo ausente o no regular: {ruta}')
    return ruta


def caja_privada(ruta):
    if ruta.resolve() != ruta or not ruta.is_dir():
        raise ValueError(f'Directorio inexistente o enlazado: {ruta}')
    datos = ruta.stat()
    if datos.st_uid != os.geteuid() or stat.S_IMODE(datos.st_mode) != 0o700:
        raise ValueError(f'Se requiere directorio existente y privado (0700): {ruta}')
    if ruta == APP or APP in ruta.parents or ruta in APP.parents:
        raise ValueError('La ubicación de operación debe quedar fuera de la aplicación.')
    return ruta


def destino(relativa):
    validar_ruta(relativa)
    ruta = APP / relativa
    if ruta.resolve() != ruta or ruta.is_symlink() or not ruta.parent.is_dir():
        raise ValueError(f'Ruta enlazada o directorio inexistente: {ruta}')
    if ruta.exists():
        archivo_seguro(ruta)
    return ruta


def validar_dependencias(manifiesto):
    lock = archivo_seguro(APP / 'composer.lock').read_bytes()
    if sha(lock) != manifiesto['composer_lock']:
        raise ValueError('composer.lock difiere del candidato.')
    versiones = json.loads(archivo_seguro(APP / 'vendor/composer/installed.json').read_bytes())
    instaladas = {p['name']: (p['version'], p.get('source', {}).get('reference')) for p in versiones['packages']}
    for paquete in json.loads(lock)['packages']:
        if instaladas.get(paquete['name']) != (paquete['version'], paquete.get('source', {}).get('reference')):
            raise ValueError(f'Dependencia de producción ausente o distinta: {paquete["name"]}.')


def plan(origen, huella):
    datos = archivo_seguro(origen / 'MANIFIESTO-PRUEBAS.json').read_bytes()
    if sha(datos) != huella:
        raise ValueError('La huella del manifiesto de actualización no coincide.')
    manifiesto = json.loads(datos)
    validar_dependencias(manifiesto)
    for guarda in manifiesto.get('guardas', []):
        ruta = archivo_seguro(destino(guarda['ruta']))
        if sha(ruta.read_bytes()) != guarda['sha256']:
            raise ValueError(f'No se pudo confirmar el origen aprobado: {ruta}')
    cambios = []
    archivos = manifiesto['archivos']
    rutas = [fila['ruta'] for fila in archivos]
    if not rutas or rutas[-1] != 'public/build/manifest.json' or len(rutas) != len(set(rutas)):
        raise ValueError('Manifiesto de archivos incompleto o repetido.')
    for fila in archivos:
        ruta = destino(fila['ruta'])
        nueva = fila['despues']
        if not re.fullmatch('[0-9a-f]{64}', nueva):
            raise ValueError('Huella de contenido inválida.')
        contenido = archivo_seguro(origen / f'{nueva}.bin').read_bytes()
        if sha(contenido) != nueva:
            raise ValueError(f'Archivo de actualización alterado: {ruta}')
        antes = ruta.read_bytes() if ruta.exists() else None
        if antes is not None and sha(antes) == nueva:
            continue
        if (sha(antes) if antes is not None else None) != fila['antes']:
            raise ValueError(f'Diferencia local inesperada: {ruta}')
        if not os.access(ruta.parent, os.W_OK | os.X_OK) or (antes is not None and not os.access(ruta, os.W_OK)):
            raise PermissionError(ruta)
        info = ruta.stat() if antes is not None else ruta.parent.stat()
        if os.geteuid() not in (0, info.st_uid) or (os.geteuid() != 0 and info.st_gid not in [os.getegid(), *os.getgroups()]):
            raise PermissionError(f'El operador no puede preservar el propietario o grupo de {ruta}')
        cambios.append((fila, antes, contenido, (info.st_uid, info.st_gid, stat.S_IMODE(info.st_mode) if antes is not None else 0o644)))
    if any(f['ruta'].startswith('config/') for f, *_ in cambios) and os.path.lexists(APP / 'bootstrap/cache/config.php'):
        raise ValueError('La configuración está cacheada y hay cambios en config/. Se requiere un procedimiento de caché aprobado.')
    if any(f['ruta'] == 'routes/web.php' for f, *_ in cambios) and any((APP / 'bootstrap/cache').glob('routes*.php')):
        raise ValueError('Hay rutas Laravel cacheadas. Se requiere un procedimiento autorizado para invalidarlas.')
    return cambios


def sustituir(ruta, contenido, atributos):
    if contenido is None:
        ruta.unlink(missing_ok=True)
        return
    fd, provisional = tempfile.mkstemp(prefix='.anfeca-archivo-', dir=ruta.parent)
    try:
        with os.fdopen(fd, 'wb') as salida:
            os.fchown(salida.fileno(), atributos[0], atributos[1])
            os.fchmod(salida.fileno(), atributos[2])
            # Los archivos nuevos heredan el contexto de su carpeta. Los existentes conservan sus atributos.
            if ruta.exists():
                for nombre in os.listxattr(ruta):
                    os.setxattr(salida.fileno(), nombre, os.getxattr(ruta, nombre))
            salida.write(contenido)
            salida.flush()
            os.fsync(salida.fileno())
        os.replace(provisional, ruta)
    finally:
        Path(provisional).unlink(missing_ok=True)


def agregar(archivo, nombre, contenido):
    elemento = tarfile.TarInfo(nombre)
    elemento.size = len(contenido)
    elemento.mode = 0o600
    archivo.addfile(elemento, io.BytesIO(contenido))


def respaldar(ruta, cambios):
    indice = []
    with ruta.open('xb') as salida, tarfile.open(fileobj=salida, mode='w:gz') as archivo:
        for n, (fila, anterior, _, atributos) in enumerate(cambios):
            miembro = str(n) if anterior is not None else None
            if miembro is not None:
                agregar(archivo, miembro, anterior)
            indice.append({**fila, 'miembro': miembro, 'atributos': atributos})
        agregar(archivo, 'indice.json', json.dumps(indice).encode())
    return leer_respaldo(ruta)


def leer_respaldo(ruta):
    resultado = []
    with tarfile.open(archivo_seguro(ruta), 'r:gz') as respaldo:
        for fila in json.load(respaldo.extractfile('indice.json')):
            validar_ruta(fila['ruta'])
            miembro = fila['miembro']
            contenido = respaldo.extractfile(miembro).read() if miembro is not None else None
            if (sha(contenido) if contenido is not None else None) != fila['antes']:
                raise ValueError(f'Respaldo incorrecto: {fila["ruta"]}')
            resultado.append((fila, contenido))
    return resultado


def aplicar(origen, caja, huella):
    cambios = plan(origen, huella)
    if not cambios:
        print('La actualización ya coincide con los archivos del destino.')
        return
    fecha = datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')
    ruta = caja / f'ANFECA_PRUEBAS-{fecha}.tar.gz'
    anteriores = respaldar(ruta, cambios)
    digest = sha(ruta.read_bytes())
    ruta.with_suffix('.gz.sha256').write_text(f'{digest}  {ruta.name}\n')
    # Tras sellar el respaldo se vuelve a validar toda la lista antes de la primera sustitución.
    if cambios != plan(origen, huella):
        raise ValueError('Los archivos cambiaron durante la preparación del respaldo.')
    aplicadas = []
    try:
        for (fila, _, contenido, atributos), anterior in zip(cambios, anteriores):
            actual = destino(fila['ruta'])
            actual_digest = sha(actual.read_bytes()) if actual.exists() else None
            if actual_digest != fila['antes']:
                raise ValueError(f'El archivo cambió durante la operación: {actual}')
            sustituir(actual, contenido, (*atributos[:2], 0o644))
            aplicadas.append(anterior)
            if sha(actual.read_bytes()) != fila['despues']:
                raise ValueError(f'La escritura no coincide: {actual}')
    except Exception:
        fallas = []
        for fila, contenido in reversed(aplicadas):
            try:
                sustituir(destino(fila['ruta']), contenido, fila['atributos'])
            except OSError:
                fallas.append(fila['ruta'])
        if fallas:
            print(f'Reversión incompleta. Respaldo verificado: {ruta}. Revisar {", ".join(fallas)}.')
        else:
            print('Se restauraron los archivos de esta operación.')
        raise
    print(f'Actualización de archivos verificada. Respaldo: {ruta}')
    print(f'SHA-256 del respaldo para reversión: {digest}')


def revertir(caja, nombre, digest):
    if not re.fullmatch(r'ANFECA_PRUEBAS-\d{8}T\d{12}Z\.tar\.gz', nombre):
        raise ValueError('Indique el nombre del respaldo generado.')
    respaldo = archivo_seguro(caja / nombre)
    if sha(respaldo.read_bytes()) != digest:
        raise ValueError('El respaldo no coincide con su SHA-256.')
    filas = leer_respaldo(respaldo)
    pendientes = []
    for fila, contenido in filas:
        ruta = destino(fila['ruta'])
        huella = sha(ruta.read_bytes()) if ruta.exists() else None
        if huella == fila['antes']:
            continue
        if huella != fila['despues'] or not os.access(ruta.parent, os.W_OK | os.X_OK):
            raise ValueError(f'La reversión detectó una diferencia o falta de acceso: {ruta}')
        pendientes.append((fila, contenido))
    for fila, contenido in reversed(pendientes):
        ruta = destino(fila['ruta'])
        sustituir(ruta, contenido, fila['atributos'])
        if (sha(ruta.read_bytes()) if ruta.exists() else None) != fila['antes']:
            raise ValueError(f'La restauración no coincide: {ruta}')
    print('Reversión de archivos verificada. El respaldo se conserva.')


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('accion', choices=('simular', 'aplicar', 'revertir'))
    p.add_argument('--origen', type=Path)
    p.add_argument('--respaldos', required=True, type=Path)
    p.add_argument('--sha256', required=True)
    p.add_argument('--archivo')
    a = p.parse_args()
    if not re.fullmatch('[0-9a-f]{64}', a.sha256):
        p.error('Huella SHA-256 inválida.')
    caja = caja_privada(a.respaldos)
    if not os.access(caja, os.W_OK | os.X_OK):
        raise PermissionError(caja)
    archivo_seguro(APP / 'artisan')
    if (a.accion == 'revertir' and not a.archivo) or (a.accion != 'revertir' and a.origen is None):
        p.error('Indique --archivo para revertir o --origen para simular/aplicar.')
    fd = os.open(caja, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    os.umask(0o077)
    try:
        bloqueo = fcntl.LOCK_SH if a.accion == 'simular' else fcntl.LOCK_EX
        fcntl.flock(fd, bloqueo | fcntl.LOCK_NB)
        if a.accion == 'revertir':
            revertir(caja, a.archivo, a.sha256)
        else:
            origen = caja_privada(a.origen)
            if a.accion == 'simular':
                cambios = plan(origen, a.sha256)
                print(f'Simulación correcta: {len(cambios)} archivos por sustituir. Sin escrituras.')
            else:
                aplicar(origen, caja, a.sha256)
    finally:
        os.close(fd)


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, KeyError, tarfile.TarError) as error:
        raise SystemExit(f'DETENIDO: {error}')
