import tarfile,hashlib,json,sys,pathlib,tempfile
from pathlib import Path
if not __debug__: raise RuntimeError("Desactivar optimización")
with tarfile.open(sys.argv[1],'r:gz') as tar, tempfile.TemporaryDirectory() as work:
    hashes={}
    root=Path(work)
    previos=['.env','storage/app/private/operativo','storage/app/private/admin_inicializacion/cierre.json','vendor/previo']
    for rel in previos:
        p=root/rel
        p.parent.mkdir(exist_ok=True,parents=True)
        p.write_bytes(b'test')
    vistos=set()
    for m in tar:
        p=pathlib.PurePosixPath(m.name)
        assert not p.is_absolute() and '..' not in p.parts and p not in vistos and (m.isfile() or m.isdir()),p
        vistos.add(p)
        assert not set(p.parts)&{'storage','vendor','node_modules','scripts','tests','.git'}
        assert not p.name.startswith('.env') and p.suffix.lower() not in {'.dump','.log','.sql','.pem','.key'}
        assert m.mode==((0o755 if m.isdir() else 0o644) if p.parts[0]=='public' else (0o750 if m.isdir() else 0o640)),p
        if m.isfile():
            b=tar.extractfile(m).read()
            assert b'-----BEGIN PRIVATE KEY-----' not in b and b'-----BEGIN RSA PRIVATE KEY-----' not in b
            if p.name=='VERSION_CANDIDATO.json': manifest=json.loads(b)
            else: hashes[str(p)]=hashlib.sha256(b).hexdigest()
    assert len(manifest["huellas_archivos"])==386 and all(hashes[k]==v for k,v in manifest["huellas_archivos"].items())
    hashes["VERSION_CANDIDATO.json"]=hashlib.sha256(tar.extractfile("VERSION_CANDIDATO.json").read()).hexdigest()
    assert len(hashes)==453
    if len(sys.argv)>2: Path(sys.argv[2]).write_text("".join(f"{v}  {k}\n" for k,v in sorted(hashes.items())))
    assert hashes['database/referencia_institucional/catalogos_referencia.json']=='4547de8f1aad6a56fa1bbd3c311981f1c0ed8bc671cd1710e534f3c6ac79b405'
    tar.extractall(root)
    assert all((root/r).read_bytes()==b'test' for r in previos)
    print('PASS',len(hashes),'archivos, 386 huellas internas, permisos, exclusiones y superposición con cuatro testigos sintéticos')
