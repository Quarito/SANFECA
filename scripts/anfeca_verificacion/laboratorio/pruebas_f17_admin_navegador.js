// ANFECA · F17-02 · Fase 17.2 · Navegador (Chromium/Playwright, laboratorio, datos ficticios): módulo técnico independiente sobre la INTERFAZ incorporada desde el commit institucional 501fe0d
// (modales de permisos/diagnóstico, alta, edición, restablecimiento, desactivación/activación, reautenticación). Cubre validaciones, mensajes de error, cierre de modales, restricciones
// por perfil (técnico con una sola facultad, superusuario nacional, regional, solicitante), revocación efectiva y que NINGUNA operación altere los 15 catálogos protegidos.
// Requiere: servidor de laboratorio en :8099 con ANFECA_LLAVE_PUBLICA_LAB (ver prep_f17_admin_navegador.php), ANFECA_ALMACEN_PRIVADO=ALM y la base preparada.
const { chromium } = require('playwright'); const { execSync } = require('child_process');
const BASE = 'http://127.0.0.1:8099'; const APP = process.env.APP_DIR || '/tmp/claude-0/labc5'; const OUT = process.env.OUT || '/tmp/claude-0/f17/shots'; const DB = process.env.DB || 'certificacion_anfeca_lab_c5';
const ALM = process.env.ALM || '/tmp/claude-0/alm_admin'; const LLAVE = process.env.ANFECA_LLAVE_PUBLICA_LAB || '/tmp/anfeca_lab_llaves_0/publica.pem';
const CLAVE = 'Secreta#2026-Lab';
const q = (sql) => execSync(`psql -h 127.0.0.1 -p 54329 -U postgres -d ${DB} -Atc "${sql.replace(/"/g, '\\"')}"`).toString().trim();
const PROT = ['rol', 'privilegio', 'rol_privilegio', 'organismo_accede_certificacion', 'c_estado_solicitud', 'documento', 'estado_documento', 'nivel_profesional', 'area_certificacion', 'articulo_subindice', 'tipo_convocatoria', 'tipo_comunicacion', 'tipo_dictamen', 'tipo_personal_academico', 'convocatoria'];
const huellaCatalogos = () => PROT.map((t) => q(`select '${t}:'||count(*)||':'||coalesce(md5(string_agg(x::text, '|' order by x::text)),'') from ${t} x`)).join(';');
const res = []; const ok = (id, n, c, d = '') => { res.push(c); console.log(`${c ? 'OK   ' : 'FALLA'} | ${id.padEnd(8)} | ${n}${d ? ' | ' + String(d).slice(0, 170) : ''}`); };
(async () => {
  execSync('mkdir -p ' + OUT); execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore' });
  const catAntes = huellaCatalogos();
  const b = await chromium.launch(); const errores = []; const recursos = []; const otros = [];
  const abrir = async (correo) => {   // contexto y página nuevos por perfil (se limpia la caché del laboratorio: el límite de 5 accesos/minuto por IP es una defensa real y aquí se inician 6 sesiones)
    execSync('php artisan cache:clear', { cwd: APP, stdio: 'ignore', env: { ...process.env, ANFECA_ALMACEN_PRIVADO: ALM, APP_ENV: 'local' } });
    const ctx = await b.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-MX' }); const p = await ctx.newPage();
    p.on('console', (m) => { if (m.type() === 'error') errores.push(m.text()); }); p.on('pageerror', (e) => errores.push('pageerror: ' + e.message));
    p.on('response', (r) => { if (r.status() >= 400 && /\/build\//.test(r.url())) recursos.push(r.status() + ' ' + r.url()); else if (r.status() === 404) otros.push(r.url()); });
    await p.goto(BASE + '/login'); await p.fill('input[name=email]', correo); await p.fill('input[name=password]', CLAVE);
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    return p;
  };
  const fila = (p, correo) => p.locator('.adm .coord-tabla tbody tr', { hasText: correo });
  const d = 'dialog[open] ';
  const cerrarTodo = async (p) => { for (let i = 0; i < 3; i++) { if (await p.locator('dialog[open]').count()) { await p.keyboard.press('Escape'); await p.waitForTimeout(150); } } };
  const aviso = (p, txt) => p.waitForFunction((t) => [...document.querySelectorAll('.adm-aviso.exito')].some((x) => x.textContent.includes(t)), txt, { timeout: 12000 });
  const filtrar = async (p, texto) => { await p.fill('.adm-filtros input[type=search]', texto); await p.waitForTimeout(900); };

  // ---------------------------------------------------------------- acceso y estructura general (técnico completo)
  const anon = await (await b.newContext()).newPage(); await anon.goto(BASE + '/admin'); ok('F17N-01', 'Sin sesión, /admin redirige al acceso', /login/.test(anon.url()), anon.url());
  const p = await abrir('f17nav.admin@lab.invalid');
  ok('F17N-02', 'El admin inicia sesión y llega a su módulo (Usuarios; sin dashboard propio; no a Coordinación ni a Solicitantes)', /\/admin\/usuarios$/.test(p.url()), p.url());
  await p.waitForSelector('.adm .coord-tabla tbody tr');
  const menu = await p.$$eval('.coord-menu-item span:last-child', (n) => n.map((x) => x.textContent.trim()));
  ok('F17N-03', 'Menú propio con EXACTAMENTE cuatro secciones: Usuarios, Seguimiento, Diagnóstico y Auditoría', menu.join('|') === 'Usuarios|Seguimiento|Diagnóstico|Auditoría', menu.join('|'));
  await p.screenshot({ path: OUT + '/01_usuarios_inicio.png' });
  await p.waitForFunction(() => document.querySelectorAll('.adm .coord-tabla tbody tr').length >= 2, null, { timeout: 15000 }).catch(() => null);
  ok('F17N-05', 'Usuarios: tabla de cuentas con filtros y acción «Nueva cuenta»', (await p.$$('.adm .coord-tabla tbody tr')).length >= 2 && await p.$('[data-accion="alta"]') !== null);
  await p.screenshot({ path: OUT + '/02_usuarios.png' });

  // ---------------------------------------------------------------- permisos y facultades (modal de la interfaz 8097)
  await filtrar(p, 'f17nav.nac@lab');
  await fila(p, 'f17nav.nac@lab.invalid').locator('button:has-text("Permisos y diagnóstico")').click(); await p.waitForSelector(d + '.adm-detalle-modal [data-seccion="permisos"]');
  const t1 = await p.innerText(d + '.adm-detalle-modal'); await p.screenshot({ path: OUT + '/03_permisos_nacional.png' });
  ok('F17N-06', 'Superusuario nacional: «Permisos y facultades efectivas» (no «Privilegios efectivos») con rol institucional, estado de cuenta/persona, alcance NACIONAL y facultad técnica NO concedida (sin escalamiento)',
    t1.includes('Permisos y facultades efectivas') && !t1.includes('Privilegios efectivos') && t1.includes('Rol institucional') && t1.includes('Estado de cuenta') && t1.includes('Estado de persona') && /Alcance\s*Nacional/.test(t1)
    && /No concedida:\s*Módulo técnico/.test(t1) && /Concedida:\s*Acciones administrativas nacionales/.test(t1), t1.replace(/\s+/g, ' ').slice(0, 150));
  ok('F17N-07', 'El modal distingue facultades funcionales, causas de bloqueo y diagnóstico de acceso, y aclara que NO son registros del catálogo PRIVILEGIO', ['Facultades funcionales', 'Causas de bloqueo', 'Diagnóstico de acceso'].every((k) => t1.includes(k)) && t1.includes('No son registros del catálogo PRIVILEGIO'));
  await p.click(d + 'button:has-text("Cerrar")'); await p.waitForFunction(() => !document.querySelector('dialog[open]'));
  ok('F17N-08', 'El botón «Cerrar» cierra el modal de permisos', (await p.locator('dialog[open]').count()) === 0);
  await fila(p, 'f17nav.nac@lab.invalid').locator('button:has-text("Permisos y diagnóstico")').click(); await p.waitForSelector(d + '.adm-detalle-modal'); await p.keyboard.press('Escape'); await p.waitForTimeout(300);
  ok('F17N-09', 'La tecla Esc también cierra el modal', (await p.locator('dialog[open]').count()) === 0);
  await filtrar(p, 'f17nav.admin@lab');
  await fila(p, 'f17nav.admin@lab.invalid').locator('button:has-text("Permisos y diagnóstico")').click(); await p.waitForSelector(d + '.adm-detalle-modal [data-seccion="permisos"]');
  const t2 = await p.innerText(d + '.adm-detalle-modal'); await p.screenshot({ path: OUT + '/04_permisos_tecnico.png' });
  ok('F17N-10', 'Cuenta técnica: autorización técnica VIGENTE con sus facultades, facultades técnicas concedidas y NINGUNA facultad académica (sin escalamiento)',
    /Autorización técnica\s*Vigente/.test(t2) && /Concedida:\s*Módulo técnico/.test(t2) && /Concedida:\s*Gestión de cuentas/.test(t2) && /No concedida:\s*Consultar solicitudes/.test(t2) && /No concedida:\s*Acciones administrativas nacionales/.test(t2) && t2.includes('Sin alcance académico'), t2.replace(/\s+/g, ' ').slice(0, 160));
  await p.click(d + 'button:has-text("Cerrar")');
  ok('F17N-11', 'Autoasignación imposible: en la fila de la propia cuenta técnica no hay Editar, Desactivar ni Restablecer', (await fila(p, 'f17nav.admin@lab.invalid').locator('button:has-text("Editar"), button:has-text("Desactivar"), button:has-text("Restablecer")').count()) === 0);

  // ---------------------------------------------------------------- alta: validaciones, reautenticación, errores y creación
  await filtrar(p, ''); const antesCuentas = q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'");
  await p.click('[data-accion="alta"]'); await p.waitForSelector(d + 'form');
  await p.click(d + 'button:has-text("Crear cuenta")'); await p.waitForTimeout(400);
  ok('F17N-12', 'Alta vacía: el navegador bloquea el envío (campos obligatorios) y el modal sigue abierto sin ninguna petición', (await p.locator('dialog[open]').count()) === 1 && q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'") === antesCuentas);
  const llenar = async (corr, pass1, pass2) => {
    await p.fill(d + 'label:has-text("Nombre(s)") input', 'Prueba'); await p.fill(d + 'label:has-text("Apellido paterno") input', 'Navegador');
    await p.fill(d + 'label:has-text("CURP") input', 'PNAV900101HDFRRN01'); await p.fill(d + 'label:has-text("RFC") input', 'PNAV900101AB1');
    await p.fill(d + 'label:has-text("Correo electrónico") input', corr); await p.fill(d + 'label:has-text("Contraseña (mínimo") input', pass1); await p.fill(d + 'label:has-text("Confirmación de la contraseña") input', pass2);
  };
  await llenar('f17nav.nuevo@lab.invalid', 'abc', 'abc'); await p.screenshot({ path: OUT + '/05_alta.png' });
  await p.click(d + 'button:has-text("Crear cuenta")'); await p.waitForSelector(d + '[data-reauth]');
  ok('F17N-13', 'La operación sensible pide reautenticación (contraseña propia) antes de ejecutarse y no crea nada', q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'") === antesCuentas);
  await p.screenshot({ path: OUT + '/06_reautenticacion.png' });
  await p.fill(d + '[data-reauth]', 'incorrecta'); await p.click(d + 'button:has-text("Continuar")'); await p.waitForSelector(d + 'p.error');
  ok('F17N-14', 'Contraseña de reautenticación incorrecta: mensaje visible y la operación NO se ejecuta', (await p.innerText(d + 'p.error')).length > 5 && q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'") === antesCuentas);
  await p.click('dialog[open]:has([data-reauth]) button:has-text("Cancelar")'); await p.waitForTimeout(300);
  ok('F17N-15', 'Cancelar la reautenticación cierra el diálogo sin ejecutar ni crear cuentas', q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'") === antesCuentas);
  await p.click(d + 'button:has-text("Crear cuenta")'); await p.waitForSelector(d + '[data-reauth]'); await p.fill(d + '[data-reauth]', CLAVE); await p.click(d + 'button:has-text("Continuar")');
  await p.waitForFunction(() => [...document.querySelectorAll('dialog[open] small.error')].some((x) => x.textContent.trim().length > 0), null, { timeout: 10000 });
  const errPass = await p.innerText(d + 'label:has-text("Contraseña (mínimo") small.error'); await p.screenshot({ path: OUT + '/07_alta_error_password.png' });
  ok('F17N-16', 'Contraseña débil: el servidor responde 422 con el mensaje bajo el campo; el modal sigue abierto y no se crea la cuenta', errPass.length > 5 && (await p.locator('dialog[open]').count()) >= 1 && q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'") === antesCuentas, errPass);
  await llenar('f17nav.nuevo@lab.invalid', 'Nueva#Clave2026x', 'Distinta#Clave2026x'); await p.click(d + 'button:has-text("Crear cuenta")'); await p.waitForTimeout(1200);
  ok('F17N-17', 'Confirmación de contraseña distinta: se informa el error y no se crea la cuenta', q("select count(*) from usuario where usua_nombre like 'f17nav.nuevo%'") === antesCuentas && (await p.locator('dialog[open]').count()) >= 1);
  await llenar('f17nav.sol@lab.invalid', 'Nueva#Clave2026x', 'Nueva#Clave2026x'); await p.click(d + 'button:has-text("Crear cuenta")'); await p.waitForTimeout(1200);
  ok('F17N-18', 'Correo ya usado por otra cuenta (solicitante): se rechaza sin duplicar identificador ni persona', q("select count(*) from usuario where lower(usua_nombre)='f17nav.sol@lab.invalid'") === '1' && (await p.locator('dialog[open]').count()) >= 1);
  await llenar('f17nav.nuevo@lab.invalid', 'Nueva#Clave2026x', 'Nueva#Clave2026x'); await p.screenshot({ path: OUT + '/08_alta_lista.png' }); await p.click(d + 'button:has-text("Crear cuenta")');
  await p.waitForSelector('.adm-aviso.exito'); ok('F17N-19', 'Cuenta válida: se crea (rol institucional superusuario) y se informa el resultado', q("select count(*) from usuario u join rol r on r.rol_id_rol=u.usua_id_rol where u.usua_nombre='f17nav.nuevo@lab.invalid' and r.rol_nombre='superusuario'") === '1' && (await p.innerText('.adm-aviso.exito')).includes('Cuenta creada'));
  await p.screenshot({ path: OUT + '/09_cuenta_creada.png' });
  ok('F17N-20', 'La cuenta recién creada NO adquiere facultades técnicas automáticamente (superusuario sin autorización firmada)', !require('fs').existsSync(`${ALM}/admin_tecnico/cuenta_${q("select usua_id_usuario from usuario where usua_nombre='f17nav.nuevo@lab.invalid'")}.json`));

  // ---------------------------------------------------------------- edición, restablecimiento, desactivación y reactivación
  await filtrar(p, 'f17nav.nuevo@lab');
  await fila(p, 'f17nav.nuevo@lab.invalid').locator('button:has-text("Editar")').click(); await p.waitForSelector(d + 'form'); await p.fill(d + 'label:has-text("Nombre(s)") input', ''); await p.click(d + 'button:has-text("Guardar")'); await p.waitForTimeout(300);
  ok('F17N-21', 'Edición con el nombre vacío: el navegador bloquea el guardado (campo obligatorio)', (await p.locator('dialog[open]').count()) === 1);
  await p.fill(d + 'label:has-text("Nombre(s)") input', 'Editada'); await p.screenshot({ path: OUT + '/10_editar.png' }); await p.click(d + 'button:has-text("Guardar")'); await aviso(p, 'Datos administrativos actualizados');
  ok('F17N-22', 'Edición válida: datos administrativos actualizados y modal cerrado', q("select pers_nombre from persona where pers_id_persona=(select usua_id_persona from usuario where usua_nombre='f17nav.nuevo@lab.invalid')") === 'Editada' && (await p.locator('dialog[open]').count()) === 0);
  await filtrar(p, 'f17nav.nuevo@lab'); const hash0 = q("select usua_contrasenia from usuario where usua_nombre='f17nav.nuevo@lab.invalid'");
  await fila(p, 'f17nav.nuevo@lab.invalid').locator('button:has-text("Restablecer contraseña")').click(); await p.waitForSelector(d + 'form');
  await p.fill(d + 'label:has-text("Nueva contraseña") input', 'Otra#Clave2026xx'); await p.fill(d + 'label:has-text("Confirmación") input', 'Diferente#Clave2026'); await p.click(d + 'button:has-text("Confirmar")'); await p.waitForTimeout(1000);
  ok('F17N-23', 'Restablecer con confirmación distinta: error visible y la contraseña NO cambia', q("select usua_contrasenia from usuario where usua_nombre='f17nav.nuevo@lab.invalid'") === hash0 && (await p.locator('dialog[open]').count()) === 1);
  await p.fill(d + 'label:has-text("Confirmación") input', 'Otra#Clave2026xx'); await p.screenshot({ path: OUT + '/11_restablecer.png' }); await p.click(d + 'button:has-text("Confirmar")'); await aviso(p, 'Contraseña restablecida');
  const hash1 = q("select usua_contrasenia from usuario where usua_nombre='f17nav.nuevo@lab.invalid'");
  ok('F17N-24', 'Restablecimiento válido: contraseña distinta (bcrypt $2y$) y se informa que las sesiones abiertas dejan de ser válidas', hash1 !== hash0 && hash1.startsWith('$2y$') && (await p.innerText('.adm-aviso.exito')).includes('Contraseña restablecida'));
  await filtrar(p, 'f17nav.nuevo@lab'); await fila(p, 'f17nav.nuevo@lab.invalid').locator('button:has-text("Desactivar")').click(); await p.waitForSelector(d + 'button:has-text("Confirmar")'); await p.click(d + 'button:has-text("Cancelar")'); await p.waitForTimeout(300);
  ok('F17N-25', 'Cancelar la desactivación cierra el modal y la cuenta sigue ACTIVA', q("select usua_estatus from usuario where usua_nombre='f17nav.nuevo@lab.invalid'") === 'ACTIVO' && (await p.locator('dialog[open]').count()) === 0);
  await fila(p, 'f17nav.nuevo@lab.invalid').locator('button:has-text("Desactivar")').click(); await p.waitForSelector(d + 'button:has-text("Confirmar")'); await p.screenshot({ path: OUT + '/12_desactivar.png' }); await p.click(d + 'button:has-text("Confirmar")'); await aviso(p, 'Cuenta desactivada');
  await p.waitForTimeout(600);
  ok('F17N-26', 'Desactivación: la cuenta queda INACTIVA y la fila ofrece «Activar»', q("select usua_estatus from usuario where usua_nombre='f17nav.nuevo@lab.invalid'") === 'INACTIVO' && await fila(p, 'f17nav.nuevo@lab.invalid').locator('button:has-text("Activar")').count() === 1);
  await filtrar(p, 'f17nav.nuevo@lab'); await fila(p, 'f17nav.nuevo@lab.invalid').locator('button:has-text("Activar")').click(); await p.waitForSelector(d + 'form');
  await p.fill(d + 'label:has-text("Nueva contraseña") input', 'Reactiva#Clave2026x'); await p.fill(d + 'label:has-text("Confirmación") input', 'Reactiva#Clave2026x'); await p.click(d + 'button:has-text("Confirmar")'); await aviso(p, 'Cuenta activada');
  ok('F17N-27', 'Reactivación (con nueva contraseña): la cuenta vuelve a ACTIVO', q("select usua_estatus from usuario where usua_nombre='f17nav.nuevo@lab.invalid'") === 'ACTIVO');
  await filtrar(p, 'f17nav.reg@lab'); console.log('# fila reg:', (await p.locator('.adm .coord-tabla tbody').innerText()).replace(/\s+/g, ' ').slice(0, 200)); await fila(p, 'f17nav.reg@lab.invalid').locator('button:has-text("Nueva liga")').click(); await p.waitForSelector(d + 'button:has-text("Confirmar")'); await p.click(d + 'button:has-text("Confirmar")');
  await p.waitForFunction(() => document.querySelector('.adm-aviso') || document.querySelector('dialog[open] p.error'), null, { timeout: 10000 }); ok('F17N-28', 'Coordinador regional: «Nueva liga» responde con aviso visible (éxito o error claro), sin cerrar sesión', (await p.locator('.adm-aviso, dialog[open] p.error').count()) >= 1 && /usuarios/.test(p.url()));
  await cerrarTodo(p); await filtrar(p, '');

  // ---------------------------------------------------------------- Seguimiento / Diagnóstico / Auditoría (solo lectura)
  await p.click('.coord-menu-item:has-text("Seguimiento")'); await p.waitForSelector('[data-seg="BO"]');
  ok('F17N-29', 'Seguimiento: estados BO/EN/CO, zonas, once etapas e incidencias operativas (solo lectura)', (await p.$$('.adm-panel .coord-tabla')).length >= 4 && (await p.innerText('body')).includes('Las once etapas') && await p.$('[data-bloque="incidencias"]') !== null);
  await p.screenshot({ path: OUT + '/13_seguimiento.png' });
  await p.click('.coord-menu-item:has-text("Diagnóstico")'); await p.waitForSelector('.adm-grupo');
  const dg = await p.innerText('body'); ok('F17N-30', 'Diagnóstico: aplicación, autenticación, sesiones, PostgreSQL, Vue/Vite, almacenamiento privado, documentos y acuses', ['Aplicación', 'Autenticación', 'Sesiones', 'PostgreSQL', 'Recursos Vue/Vite', 'Almacenamiento privado', 'Documentos y acuses'].every((k) => dg.includes(k)));
  await p.screenshot({ path: OUT + '/14_diagnostico.png' });
  await p.click('.coord-menu-item:has-text("Auditoría")'); await p.waitForSelector('.adm-grupo');
  const au = await p.innerText('body'); ok('F17N-31', 'Auditoría: modelo, integridad, estados, H-20, autorización de datos y evidencias', ['Correspondencia con el modelo', 'Integridad de datos', 'Estados de usuario', 'Estados de solicitud', 'H-20', 'Autorización de datos personales', 'Evidencias'].every((k) => au.includes(k)));
  await p.screenshot({ path: OUT + '/15_auditoria.png' });
  ok('F17N-32', 'No hay botones de escritura en Diagnóstico ni Auditoría (solo lectura)', (await p.$$('.adm button')).length === 0);
  await p.goto(BASE + '/coordinacion'); ok('F17N-33', 'El técnico no accede a Coordinación por URL directa (sin facultades académicas)', !/\/coordinacion$/.test(p.url()) || /login/.test(p.url()), p.url());
  const sol1 = await p.goto(BASE + '/solicitante/inicio'); ok('F17N-34', 'El técnico no accede al módulo de Solicitantes', !/\/solicitante\/inicio$/.test(p.url()) || sol1.status() >= 300, p.url());

  // ---------------------------------------------------------------- restricciones por perfil y autorización técnica diferenciada
  const pt = await abrir('f17nav.tec@lab.invalid'); await pt.waitForSelector('.adm .coord-tabla tbody tr');
  ok('F17N-35', 'Técnico con SOLO la facultad «tecnico»: ve Usuarios en consulta, sin «Nueva cuenta» ni acciones de gestión', /\/admin\/usuarios$/.test(pt.url()) && await pt.locator('[data-accion="alta"]').count() === 0 && await pt.locator('button:has-text("Editar"), button:has-text("Desactivar"), button:has-text("Restablecer")').count() === 0);
  await pt.screenshot({ path: OUT + '/16_tecnico_solo_consulta.png' });
  const post = await pt.evaluate(async () => { const t = document.querySelector('meta[name="csrf-token"]')?.content || ''; const r = await fetch('/admin/usuarios', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': t }, body: JSON.stringify({}) }); return r.status; });
  ok('F17N-36', 'Autorización diferenciada validada en el BACKEND: el técnico sin «usuarios» recibe 403/423 al intentar crear cuentas por la API', [403, 423].includes(post), String(post));
  const pn = await abrir('f17nav.nac@lab.invalid'); await pn.goto(BASE + '/coordinacion'); const coordOk = /\/coordinacion/.test(pn.url()); await pn.goto(BASE + '/admin/usuarios');
  ok('F17N-37', 'Superusuario nacional (sin autorización técnica) NO accede al módulo Admin', !/\/admin\/usuarios$/.test(pn.url()) || (await pn.innerText('body')).includes('no dispone de acceso'), pn.url());
  ok('F17N-38', 'El superusuario nacional conserva Coordinación (facultades académicas) y, al intentar /admin, la denegación cierra su sesión técnica de forma segura', coordOk && /login/.test(pn.url()), pn.url());
  const pr = await abrir('f17nav.reg@lab.invalid'); await pr.goto(BASE + '/admin/usuarios'); ok('F17N-39', 'Coordinador regional NO accede al módulo Admin', !/\/admin\/usuarios$/.test(pr.url()), pr.url());
  const ps = await abrir('f17nav.sol@lab.invalid'); await ps.goto(BASE + '/admin/usuarios'); ok('F17N-40', 'Solicitante NO accede al módulo Admin', !/\/admin\/usuarios$/.test(ps.url()), ps.url());
  const rev = await abrir('f17nav.revocable@lab.invalid'); await rev.waitForSelector('.adm .coord-tabla tbody tr'); const idRev = q("select usua_id_usuario from usuario where usua_nombre='f17nav.revocable@lab.invalid'");
  const rc = (() => { try { execSync(`php artisan anfeca:admin-revocar ${idRev} --motivo="Revocación de prueba de navegador"`, { cwd: APP, env: { ...process.env, ANFECA_ALMACEN_PRIVADO: ALM, ANFECA_LLAVE_PUBLICA_LAB: LLAVE, APP_ENV: 'local' }, stdio: 'pipe' }); return 0; } catch (e) { return String(e.stderr || e.message).slice(0, 120); } })();
  await rev.goto(BASE + '/admin/usuarios'); ok('F17N-41', 'Revocación efectiva: tras anfeca:admin-revocar la sesión ya abierta pierde el acceso al módulo Admin de inmediato', rc === 0 && !/\/admin\/usuarios$/.test(rev.url()), String(rc) + ' ' + rev.url());
  await rev.goto(BASE + '/coordinacion'); ok('F17N-42', 'La cuenta con autorización revocada NO adquiere facultades académicas', !/\/coordinacion$/.test(rev.url()) || /login|admin/.test(rev.url()), rev.url());

  // ---------------------------------------------------------------- OBS-17.2-06/07 · estado de cuenta ACTIVO/INACTIVO, autorización de datos aparte y presentación de la tabla
  const pa = await abrir('f17nav.admin@lab.invalid'); await pa.goto(BASE + '/admin/usuarios'); await pa.waitForSelector('.adm .coord-tabla tbody tr'); await filtrar(pa, 'f17nav.hist');
  const tablaH = await pa.innerText('.adm .coord-tabla'); const filaHs = await pa.locator('.adm .coord-tabla tbody tr', { hasText: '(solicitante)' }).filter({ hasText: 'antecedente histórico' }).first().innerText(); const filaHc = await fila(pa, 'f17nav.histcoord').innerText();
  ok('F17N-60', 'Usuarios: la cuenta con antecedente DATOS_AUTORIZADOS se muestra ACTIVO y, en columna aparte, «Datos autorizados (antecedente histórico)»; el texto DATOS_AUTORIZADOS no aparece', /ACTIVO/.test(filaHs) && /Datos autorizados \(antecedente histórico\)/.test(filaHs) && !/DATOS_AUTORIZADOS/.test(tablaH) && /Estado de la cuenta/.test(tablaH) && /Datos personales/.test(tablaH), filaHs.replace(/\s+/g, ' ').slice(0, 140));
  const optsEstado = await pa.$$eval('.adm-filtros select', (n) => n.map((s) => [...s.options].map((o) => o.textContent.trim())));
  ok('F17N-61', 'Filtros: «Estado de la cuenta» solo ofrece ACTIVO / INACTIVO y «Datos personales» ofrece el antecedente histórico; ninguna opción DATOS_AUTORIZADOS', optsEstado.some((o) => o.join() === 'Todos,ACTIVO,INACTIVO') && !optsEstado.flat().some((t) => /DATOS_AUTORIZADOS/.test(t)) && optsEstado.flat().some((t) => /antecedente histórico/.test(t)), JSON.stringify(optsEstado));
  await pa.fill('.adm-filtros input[type=search]', 'f17nav.'); await pa.selectOption('.adm-filtros select >> nth=1', 'ACTIVO'); await pa.waitForTimeout(1000);
  const act = await pa.innerText('.adm .coord-tabla tbody'); ok('F17N-62', 'Filtro por estado efectivo ACTIVO: incluye las cuentas históricas y excluye la inactiva', /antecedente histórico/.test(act) && /\(solicitante\)/.test(act) && /f17nav\.histcoord/.test(act) && !/f17nav\.inactivo/.test(act));
  await pa.selectOption('.adm-filtros select >> nth=1', 'INACTIVO'); await pa.waitForTimeout(1000); const ina = await pa.innerText('.adm .coord-tabla tbody');
  ok('F17N-63', 'Filtro INACTIVO: solo la cuenta inactiva (las históricas no se consideran inactivas)', /f17nav\.inactivo/.test(ina) && !/antecedente histórico/.test(ina) && !/f17nav\.histcoord/.test(ina));
  await pa.selectOption('.adm-filtros select >> nth=1', ''); await pa.selectOption('.adm-filtros select >> nth=2', 'historica'); await pa.waitForTimeout(1000); const his = await pa.innerText('.adm .coord-tabla tbody');
  ok('F17N-64', 'Filtro «Datos personales: antecedente histórico»: solo las cuentas con ese antecedente', /\(solicitante\)/.test(his) && /f17nav\.histcoord/.test(his) && !/f17nav\.inactivo/.test(his) && !/f17nav\.nac/.test(his));
  await pa.selectOption('.adm-filtros select >> nth=2', ''); await filtrar(pa, 'f17nav.histcoord');
  await fila(pa, 'f17nav.histcoord').locator('button:has-text("Permisos y diagnóstico")').click(); await pa.waitForSelector(d + '.adm-detalle-modal [data-seccion="permisos"]');
  const tH = await pa.innerText(d + '.adm-detalle-modal'); await pa.screenshot({ path: OUT + '/04_permisos_historica.png' });
  ok('F17N-65', 'Permisos y diagnóstico de la cuenta histórica: Estado de la cuenta ACTIVO + «Datos personales» (antecedente histórico) y NINGUNA mención a DATOS_AUTORIZADOS como estatus', /Estado de la cuenta\s*ACTIVO/.test(tH) && /antecedente histórico/.test(tH) && !/DATOS_AUTORIZADOS/.test(tH), tH.replace(/\s+/g, ' ').slice(0, 160));
  await pa.click(d + 'button:has-text("Cerrar")'); await pa.waitForFunction(() => !document.querySelector('dialog[open]'));
  await filtrar(pa, 'f17nav.inactivo'); await fila(pa, 'f17nav.inactivo').locator('button:has-text("Permisos y diagnóstico")').click(); await pa.waitForSelector(d + '.adm-detalle-modal [data-seccion="permisos"]');
  const tI = await pa.innerText(d + '.adm-detalle-modal');
  ok('F17N-66', 'Coordinador inactivo por decisión: se presenta INACTIVO y, si su zona no se resuelve, como información (no como error técnico); sin «ALCANCE_DE_ZONA_NO_RESUELTO»', /Estado de la cuenta\s*INACTIVO/.test(tI) && !/ALCANCE_DE_ZONA_NO_RESUELTO/.test(tI), tI.replace(/\s+/g, ' ').slice(0, 160));
  await pa.click(d + 'button:has-text("Cerrar")'); await pa.waitForFunction(() => !document.querySelector('dialog[open]'));
  await filtrar(pa, 'f17nav.nac'); await pa.waitForTimeout(500);
  const g = await pa.evaluate(() => { const t = document.querySelector('.adm .coord-tabla'), r = t.getBoundingClientRect(), w = document.querySelector('.adm-scroll'); const acc = t.querySelector('tbody tr .adm-acciones'); return { ancho: r.width, scroll: w.scrollWidth, cliente: w.clientWidth, doc: document.documentElement.scrollWidth, vw: innerWidth, botones: acc ? [...acc.querySelectorAll('button')].every((b) => b.getBoundingClientRect().width > 40 && b.getBoundingClientRect().height < 60) : false }; });
  ok('F17N-67', 'Tabla de Usuarios: sin desbordar la ventana (1366 px), acciones ordenadas en cuadrícula y legibles', g.doc <= g.vw + 2 && g.botones, JSON.stringify(g));
  await pa.setViewportSize({ width: 900, height: 900 }); await pa.waitForTimeout(300);
  const g2 = await pa.evaluate(() => ({ doc: document.documentElement.scrollWidth, vw: innerWidth, scrollable: document.querySelector('.adm-scroll').scrollWidth >= document.querySelector('.adm-scroll').clientWidth }));
  await pa.screenshot({ path: OUT + '/05_usuarios_900.png' }); await pa.setViewportSize({ width: 1366, height: 900 });
  ok('F17N-68', 'Adaptabilidad: a 900 px la página no se desborda (la tabla se desplaza dentro de su contenedor)', g2.doc <= g2.vw + 2 && g2.scrollable, JSON.stringify(g2));
  ok('F17N-69', 'PostgreSQL conserva el valor histórico de las cuentas (sin UPDATE masivo): histsol/histcoord = DATOS_AUTORIZADOS', q("select count(*) from usuario where usua_nombre in ('f17nav.histsol@lab.invalid','f17nav.histcoord@lab.invalid') and usua_estatus='DATOS_AUTORIZADOS'") === '2');

  // ---------------------------------------------------------------- catálogos y consola
  const catDespues = huellaCatalogos();
  ok('F17N-43', 'NINGUNA operación del navegador (alta, edición, restablecimiento, desactivación, reactivación, revocación) alteró los 15 catálogos protegidos (conteos y huella idénticos antes y después)', catAntes === catDespues, catAntes === catDespues ? 'rol/privilegio/rol_privilegio: ' + q("select (select count(*) from rol)||'/'||(select count(*) from privilegio)||'/'||(select count(*) from rol_privilegio)") : 'DIFIERE');
  ok('F17N-90', 'Recursos de /build sin respuestas ≥ 400', recursos.length === 0, recursos.join('|'));
  let esperados404 = otros.filter((u) => /\/solicitante\/inicio$/.test(u)).length;   // el 404 deliberado del módulo de solicitantes para el perfil técnico (F17N-34)
  const ruido = errores.filter((t) => { if (/status of 404/.test(t) && esperados404 > 0) { esperados404--; return false; } return !/status of (401|403|419|422|423)/.test(t); }); ok('F17N-91', 'Sin errores de consola ni excepciones de página (salvo las respuestas HTTP de rechazo esperadas)', ruido.length === 0, ruido.join(' | ') + ' ' + otros.join(','));
  await b.close(); const fl = res.filter((x) => !x).length; console.log(`\nTOTAL ${res.length} · FALLAS ${fl}`); process.exit(fl ? 1 : 0);
})();
