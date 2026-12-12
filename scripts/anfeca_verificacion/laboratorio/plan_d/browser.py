import json, subprocess, base64, os, pathlib, secrets, tempfile, mimetypes, sys
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright
path=pathlib.Path
root=sys.argv[1]
work=path(root).resolve()
app=work/'instalacion'
data=path(tempfile.mkdtemp(dir=work))

bridge=subprocess.Popen(['php',path(__file__).resolve().with_name('bridge.php'),app,data],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
def read():
 line=bridge.stdout.readline()
 if not line.startswith('{'): raise Exception('Error PHP '+line[:70])
 return json.loads(line)
secret_op=secrets.token_hex(16)
bridge.stdin.write(secret_op+'\n')
bridge.stdin.flush()
init=read()
init['password']=secret_op
print(init['version'])
origin='https://plan-d.test'
mail=[]
def send(q):
 bridge.stdin.write(json.dumps(q)+'\n')
 bridge.stdin.flush()
 return read()
def page_for(browser,i):
 ctx=browser.new_context()
 cookies={}
 def route(r):
  req=r.request
  url=urlparse(req.url)
  if url.netloc!='plan-d.test': return r.abort()
  f=app/'public'/url.path.lstrip('/')
  if f.is_file() and f.suffix!='.php':
   return r.fulfill(path=f,content_type=mimetypes.guess_type(str(f))[0] or 'application/octet-stream')
  h=req.headers
  res=send(dict(url=req.url.split('#')[0],method=req.method,ip=f'192.0.2.{i}',cookies=cookies,tipo=h.get('content-type',''),csrf=h.get('x-csrf-token',''),accept=h.get('accept',''),body=req.post_data or ''))
  cookies.update(res['cookies'])
  if res['liga']:mail.append(res['liga'])
  headers={'content-type':res['type'] or 'text/html'}
  if res['location']:
   print(req.method,url.path,res['status'],'redirect',urlparse(res['location']).path,flush=True)
   return r.fulfill(status=200,content_type='text/html',body='<script>location.replace('+json.dumps(res['location'])+');</script>')
  print(req.method,url.path,res['status'],flush=True)
  return r.fulfill(status=res['status'],headers=headers,body=base64.b64decode(res['body']))
 ctx.route('**/*',route)
 p=ctx.new_page()
 p.set_default_timeout(3500)
 p.on('pageerror',lambda e:print('JS',str(e)[:80]))
 return p
def login(p,user,pw):
 p.goto(origin+'/login')
 p.fill('[name=email]',user)
 p.fill('[name=password]',pw)
 p.click('button[type=submit]')
 p.wait_for_timeout(300)
 print('login',urlparse(p.url).path)
def fill(p,fields):
 for k,v in fields.items():p.fill(f'#plan-d [name={k}]',v)
def invite(p,i):
 p.locator('#plan-d select').select_option(index=i)
 fill(p,{'email':['primera','segunda','tercera'][i]+'@lab.invalid','password':init['password']})
 p.check('#plan-d input[type=checkbox]')
 p.click('[value=enviar]')
 p.wait_for_timeout(450)
 print(p.locator('#plan-d [role=status]').inner_text())
 assert len(mail)==i+1
def complete(p,i,pw):
 p.goto(mail[i])
 fill(p,dict(email=['primera','segunda','tercera'][i]+'@lab.invalid',curp=['BBBB900101HDFCCCA2','CCCC900101HDFDDDA3','EEEE900101HDFDDDA5'][i],rfc=['BBBB900101BB2','CCCC900101CC3','EEEE900101EE5'][i],password=pw,password_confirmation=pw))
 if i==2:fill(p,dict(nombre='Tercera',apellido='Pruebas'))
 p.click('#plan-d button')
 p.wait_for_timeout(700)
 print(p.locator('#plan-d [role=status]').inner_text(),flush=True)
def run():
 with sync_playwright() as pw:
  b=pw.chromium.launch(executable_path=os.environ.get('ANFECA_CHROMIUM'))
  print('Chromium',b.version)
  op=page_for(b,1)
  login(op,'operador',init['password'])
  op.get_by_text('Altas administrativas',exact=True).first.click()
  op.locator('#plan-d select').wait_for()
  op.screenshot(path=path(sys.argv[2])/'operador.png')
  assert op.evaluate("async () => (await fetch('/coordinacion/altas-administrativas',{method:'POST',headers:{Accept:'application/json'}})).status")==419
  assert op.evaluate("async () => (await fetch('/coordinacion/altas-administrativas',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('#plan-d').dataset.csrf},body:JSON.stringify({id:'pd-'+'0'.repeat(32),accion:'enviar'})})).status")==403
  perfiles=[]
  for i in range(3):
   invite(op,i)
   p=page_for(b,10+i)
   secret=secrets.token_hex(16)
   if i==0:primera=secret
   complete(p,i,secret)
   assert 'completada' in p.locator('#plan-d [role=status]').inner_text()
   if i==0:p.screenshot(path=path(sys.argv[2])/'confirmacion.png')
   login(p,['admin.previo','segunda.admin','tercera'][i],secret)
   assert '/admin/usuarios' in p.url and p.locator('body').inner_text().find('Usuarios')!=-1
   assert p.evaluate("async () => (await fetch('/admin/usuarios/datos')).status") == 200
   perfiles.append(p)
   if i==0:p.screenshot(path=path(sys.argv[2])/'admin.png')
   reuso=page_for(b,20+i)
   complete(reuso,i,secrets.token_hex(16))
   assert 'No se pudo completar' in reuso.locator('[role=status]').inner_text()
   if i==0:
    op.locator('form[action$="/logout"] button').first.click()
    login(op,'operador',init['password'])
    op.get_by_text('Altas administrativas',exact=True).first.click()
  for a in perfiles: assert a.goto(origin+'/admin/usuarios').status==200
  otro=page_for(b,51)
  login(otro,'nacional',init['password'])
  assert otro.get_by_text('Altas administrativas',exact=True).count()==0
  assert otro.goto(origin+'/coordinacion/altas-administrativas').status==403
  assert op.evaluate("async () => (await fetch('/admin/usuarios',{headers:{Accept:'application/json'}})).status") in [401,403]
  login(op,'admin.previo',primera)
  assert op.goto(origin+'/admin/usuarios').status==200
  print('PASS C12 Cambio de perfil tras invalidación de sesión')
  res=send({'fin':True})
  assert res['intactas'] and res['personas']==5 and len(res['cuentas'])==7 and res['cierre']['cerrada'] and res['rev']['cuentas']['99'] and res['auditoria']['ok']
  print('PASS',res)
  b.close()
try:run()
finally:
 bridge.stdin.close()
 bridge.wait(timeout=8)
