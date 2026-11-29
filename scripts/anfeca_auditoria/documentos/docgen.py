"""ANFECA · Generación de documentos Word institucionales (python-docx) y conversión a PDF con índice actualizado (UNO)."""
import os, subprocess, time
from docx import Document
from docx.enum.section import WD_ORIENT
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

AZUL = RGBColor(0x16, 0x3B, 0x61)
GUINDA = RGBColor(0x98, 0x0D, 0x22)
GRIS = RGBColor(0x55, 0x5F, 0x6B)


def _campo(parrafo, instruccion, texto=''):
    r = parrafo.add_run()
    a = OxmlElement('w:fldChar'); a.set(qn('w:fldCharType'), 'begin'); r._r.append(a)
    i = OxmlElement('w:instrText'); i.set(qn('xml:space'), 'preserve'); i.text = instruccion; r._r.append(i)
    s = OxmlElement('w:fldChar'); s.set(qn('w:fldCharType'), 'separate'); r._r.append(s)
    t = OxmlElement('w:t'); t.text = texto; r._r.append(t)
    e = OxmlElement('w:fldChar'); e.set(qn('w:fldCharType'), 'end'); r._r.append(e)


def _sombrear(celda, color):
    tc = celda._tc.get_or_add_tcPr(); sh = OxmlElement('w:shd')
    sh.set(qn('w:val'), 'clear'); sh.set(qn('w:color'), 'auto'); sh.set(qn('w:fill'), color); tc.append(sh)


class Documento:
    def __init__(self, titulo, subtitulo, version, fecha, commit, clasificacion='Uso institucional', horizontal=False):
        self.d = Document()
        self.titulo, self.version, self.fecha = titulo, version, fecha
        sec = self.d.sections[0]
        if horizontal:
            sec.orientation = WD_ORIENT.LANDSCAPE; sec.page_width, sec.page_height = sec.page_height, sec.page_width
        for m in ('left_margin', 'right_margin'):
            setattr(sec, m, Cm(2.2))
        sec.top_margin, sec.bottom_margin = Cm(2.2), Cm(2.0)
        estilos = self.d.styles
        estilos['Normal'].font.name = 'Calibri'; estilos['Normal'].font.size = Pt(10.5)
        estilos['Normal'].paragraph_format.space_after = Pt(4)
        for n, tam, color in [('Heading 1', 16, AZUL), ('Heading 2', 13, GUINDA), ('Heading 3', 11.5, AZUL)]:
            e = estilos[n]; e.font.name = 'Calibri'; e.font.size = Pt(tam); e.font.color.rgb = color; e.font.bold = True
            e.paragraph_format.space_before = Pt(10 if n != 'Heading 1' else 14); e.paragraph_format.space_after = Pt(4)
        # Portada
        p = self.d.add_paragraph(); p.paragraph_format.space_before = Pt(110)
        r = p.add_run('ASOCIACIÓN NACIONAL DE FACULTADES Y ESCUELAS DE CONTADURÍA Y ADMINISTRACIÓN'); r.font.size = Pt(10); r.font.color.rgb = GRIS; r.bold = True
        p = self.d.add_paragraph(); r = p.add_run('Sistema de Certificación ANFECA'); r.font.size = Pt(15); r.font.color.rgb = GUINDA; r.bold = True
        p = self.d.add_paragraph(); r = p.add_run(titulo); r.font.size = Pt(26); r.font.color.rgb = AZUL; r.bold = True
        p = self.d.add_paragraph(); r = p.add_run(subtitulo); r.font.size = Pt(13); r.font.color.rgb = GRIS
        p = self.d.add_paragraph(); p.paragraph_format.space_before = Pt(40)
        for et, v in [('Versión', version), ('Fecha', fecha), ('Commit documentado', commit), ('Clasificación', clasificacion)]:
            q = self.d.add_paragraph(); a = q.add_run(f'{et}: '); a.bold = True; a.font.color.rgb = AZUL; q.add_run(v)
        self.salto()
        # Encabezado y pie con numeración
        enc = sec.header.paragraphs[0]; enc.text = f'Sistema de Certificación ANFECA · {titulo}'
        enc.runs[0].font.size = Pt(8.5); enc.runs[0].font.color.rgb = GRIS
        pie = sec.footer.paragraphs[0]; pie.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        pie.add_run(f'Versión {version} · {fecha} · Página ').font.size = Pt(8.5)
        _campo(pie, 'PAGE', '1')

    def salto(self):
        self.d.add_paragraph().add_run().add_break(WD_BREAK.PAGE)

    def control(self, filas):
        self.h1('Control documental')
        self.tabla(['Versión', 'Fecha', 'Descripción de cambios', 'Commit'], filas, [2.0, 2.5, 9.0, 3.0])

    def indice(self):
        self.h1('Índice')
        p = self.d.add_paragraph(); _campo(p, 'TOC \\o "1-3" \\h \\z \\u', 'Actualice el índice (F9) si no aparece.')
        self.salto()

    def h1(self, t): return self.d.add_heading(t, level=1)
    def h2(self, t): return self.d.add_heading(t, level=2)
    def h3(self, t): return self.d.add_heading(t, level=3)

    def p(self, texto, negritas=None, cursiva=False):
        par = self.d.add_paragraph()
        if negritas:
            r = par.add_run(negritas + ' '); r.bold = True; r.font.color.rgb = AZUL
        r = par.add_run(texto); r.italic = cursiva
        return par

    def lista(self, elementos, numerada=False):
        for i, e in enumerate(elementos, 1):
            if numerada:   # numeración explícita: cada lista reinicia en 1
                par = self.d.add_paragraph(); par.paragraph_format.left_indent = Cm(0.9); par.paragraph_format.first_line_indent = Cm(-0.6)
                r = par.add_run(f'{i}.\t'); r.bold = True; r.font.color.rgb = AZUL; par.add_run(e)
                par.paragraph_format.tab_stops.add_tab_stop(Cm(0.9))
            else:
                self.d.add_paragraph(e, style='List Bullet')

    def nota(self, texto, color='EDF4FB'):
        t = self.d.add_table(rows=1, cols=1); t.alignment = WD_TABLE_ALIGNMENT.CENTER
        c = t.cell(0, 0); c.text = texto; _sombrear(c, color)
        for r in c.paragraphs[0].runs:
            r.font.size = Pt(10)
        self.d.add_paragraph()

    def tabla(self, encabezados, filas, anchos=None, tam=9):
        t = self.d.add_table(rows=1, cols=len(encabezados)); t.style = 'Table Grid'; t.alignment = WD_TABLE_ALIGNMENT.CENTER
        for i, h in enumerate(encabezados):
            c = t.rows[0].cells[i]; c.text = ''; r = c.paragraphs[0].add_run(str(h)); r.bold = True; r.font.size = Pt(tam)
            r.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF); _sombrear(c, '163B61')
        for f in filas:
            celdas = t.add_row().cells
            for i, v in enumerate(f):
                celdas[i].text = ''; r = celdas[i].paragraphs[0].add_run('' if v is None else str(v)); r.font.size = Pt(tam)
        if anchos:   # ancho fijo: LibreOffice y Word respetan la rejilla solo con autofit desactivado
            t.autofit = False
            grid = t._tbl.tblGrid
            for i, w in enumerate(anchos):
                t.columns[i].width = Cm(w)
                if i < len(grid.gridCol_lst):
                    grid.gridCol_lst[i].w = Cm(w)
            for fila in t.rows:
                for i, w in enumerate(anchos):
                    fila.cells[i].width = Cm(w)
        trPr = t.rows[0]._tr.get_or_add_trPr(); th = OxmlElement('w:tblHeader'); th.set(qn('w:val'), 'true'); trPr.append(th)
        self.d.add_paragraph()
        return t

    def figura(self, ruta, pie, ancho_cm=16):
        if not os.path.exists(ruta):
            self.p(f'[Captura no disponible: {os.path.basename(ruta)}]', cursiva=True); return
        self.d.add_picture(ruta, width=Cm(ancho_cm))
        self.d.paragraphs[-1].alignment = WD_ALIGN_PARAGRAPH.CENTER
        c = self.d.add_paragraph(); c.alignment = WD_ALIGN_PARAGRAPH.CENTER
        r = c.add_run(pie); r.italic = True; r.font.size = Pt(9); r.font.color.rgb = GRIS

    def guardar(self, ruta):
        s = self.d.settings.element; u = OxmlElement('w:updateFields'); u.set(qn('w:val'), 'true'); s.append(u)
        self.d.save(ruta)
        return ruta


def actualizar_y_exportar(docx, pdf):
    """Abre el DOCX en LibreOffice (UNO), actualiza el índice y los campos, guarda el DOCX y exporta el PDF."""
    import uno
    from com.sun.star.beans import PropertyValue
    puerto = 2002 + (os.getpid() % 500)
    proc = subprocess.Popen(['soffice', '--headless', '--invisible', '--nologo', '--norestore',
                             f'--accept=socket,host=127.0.0.1,port={puerto};urp;', f'-env:UserInstallation=file:///tmp/lo_{puerto}'],
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        ctx = None
        for _ in range(240):
            try:
                local = uno.getComponentContext()
                res = local.ServiceManager.createInstanceWithContext('com.sun.star.bridge.UnoUrlResolver', local)
                ctx = res.resolve(f'uno:socket,host=127.0.0.1,port={puerto};urp;StarOffice.ComponentContext'); break
            except Exception:
                time.sleep(0.5)
        escritorio = ctx.ServiceManager.createInstanceWithContext('com.sun.star.frame.Desktop', ctx)
        prop = lambda n, v: PropertyValue(Name=n, Value=v)
        doc = escritorio.loadComponentFromURL(uno.systemPathToFileUrl(os.path.abspath(docx)), '_blank', 0, (prop('Hidden', True),))
        for _ in range(2):
            idx = doc.getDocumentIndexes()
            for i in range(idx.getCount()):
                idx.getByIndex(i).update()
            doc.getTextFields().refresh(); doc.refresh()
        doc.storeToURL(uno.systemPathToFileUrl(os.path.abspath(docx)), (prop('FilterName', 'MS Word 2007 XML'),))
        doc.storeToURL(uno.systemPathToFileUrl(os.path.abspath(pdf)), (prop('FilterName', 'writer_pdf_Export'),))
        doc.close(True)
    finally:
        proc.terminate(); proc.wait(timeout=20)
    return pdf
