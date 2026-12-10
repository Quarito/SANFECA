#!/usr/bin/env python3
"""Verifica el TAR sin autorización y simula superponerlo en una instalación efímera."""
import hashlib
import json
import pathlib
import sys
import tarfile
import tempfile

def huella(datos):
    return hashlib.sha256(datos).hexdigest()

with tempfile.TemporaryDirectory(prefix="anfeca-despliegue-simulado-") as ruta:
    instalacion = pathlib.Path(ruta)
    datos = {
        ".env": b"ANFECA_SIMULACION=1\n",
        "storage/app/private/admin_tecnico/cuenta_11.json": b'{"simulada":true}',
        "storage/app/private/admin_tecnico/revocaciones.json": b'{"cuentas":{"77":true}}',
        "storage/app/private/admin_inicial/cierre.json": b'{"cerrada":true}',
    }
    for nombre, contenido in datos.items():
        destino = instalacion / nombre
        destino.parent.mkdir(parents=True, exist_ok=True)
        destino.write_bytes(contenido)
    with tarfile.open(sys.argv[1], "r:gz") as tar:
        miembros = tar.getmembers()
        archivos = {}
        for m in miembros:
            p = pathlib.PurePosixPath(m.name)
            assert not p.is_absolute() and ".." not in p.parts and (m.isfile() or m.isdir()), m.name
            assert p.parts[0] not in {"storage", "scripts", "tests", "vendor", "node_modules"}, m.name
            assert not any(seg.startswith(".env") for seg in p.parts), m.name
            assert p.suffix.lower() not in {".pem", ".key", ".dump", ".sql", ".log"}, m.name
            assert (m.uid, m.gid) == (0, 0), m.name
            publico = p.parts[0] == "public"
            assert m.mode == ((0o755 if publico else 0o750) if m.isdir() else (0o644 if publico else 0o640)), m.name
            if m.isfile():
                assert m.name not in archivos, m.name
                archivos[m.name] = tar.extractfile(m).read()
                assert b"-----BEGIN PRIVATE KEY-----" not in archivos[m.name]
                assert b"-----BEGIN RSA PRIVATE KEY-----" not in archivos[m.name]
        manifiesto = json.loads(archivos.pop("VERSION_CANDIDATO.json"))
        raices = ("app/", "config/", "routes/", "resources/", "lang/", "public/build/")
        archivos_raiz = {"bootstrap/app.php", "composer.json", "composer.lock", "package.json", "package-lock.json"}
        esperadas = {
            n: huella(d) for n, d in archivos.items() if
            (n.startswith(raices) or n in archivos_raiz)
            and not any(p.startswith(".") for p in pathlib.PurePosixPath(n).parts)
        }
        assert manifiesto["huellas_archivos"] == esperadas
        assert manifiesto["archivos"] == len(esperadas)
        assert manifiesto["huella_codigo"] == huella(
            "\n".join(f"{n} {esperadas[n]}" for n in sorted(esperadas)).encode()
        )
        print("PASS manifiesto, huellas, rutas, permisos y exclusiones del TAR")
        configuracion = archivos["config/anfeca_institucional.php"]
        assert all(f"'{k}' => ''".encode() in configuracion for k in (
            "politica_alta_b64", "autorizacion_inicial_b64", "llave_publica_b64",
        ))
        assert huella(archivos["database/referencia_institucional/catalogos_referencia.json"]) == (
            "4547de8f1aad6a56fa1bbd3c311981f1c0ed8bc671cd1710e534f3c6ac79b405"
        )
        print("PASS candidato sin habilitación y catálogo consolidado")
        tar.extractall(instalacion, filter="data")
    assert all((instalacion / n).read_bytes() == d for n, d in datos.items())
    assert (instalacion / "app/Services/Admin/PoliticaAltaAdmin.php").is_file()
    print("PASS superposición simulada conserva .env, cuenta 11, revocaciones y cierre")
