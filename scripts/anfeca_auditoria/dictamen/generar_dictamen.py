#!/usr/bin/env python3
"""ANFECA · Dictamen técnico de la entrega V2 (DOCX/PDF). Uso: python3 generar_dictamen.py <dir_bateria> <salida_dir> <commit>"""
import glob, os, re, sys
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'documentos'))
sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'seguridad'))
import docgen as g
from hallazgos import HALLAZGOS

LOG, SAL, COMMIT = sys.argv[1:4]
FECHA = '29/11/2026'
grupos = []
for arch in sorted(glob.glob(os.path.join(LOG, '0[1-9]_*.txt'))):
    r = re.findall(r'Resultado: (\d+)/(\d+)', open(arch, errors='replace').read())
    nombre = os.path.basename(arch)[:-4]
    grupos.append((nombre[:2], nombre[3:].replace('_', ' '), str(sum(int(a) for a, _ in r)), str(sum(int(b) for _, b in r)) if r else 'sin resultado'))
ok = sum(int(a) for _, _, a, b in grupos); tot = sum(int(b) for _, _, a, b in grupos if b.isdigit())
total = (ok, tot) if all(b.isdigit() for *_, b in grupos) else None
sev = {s: sum(1 for h in HALLAZGOS if h['severidad'] == s) for s in ('Crítico', 'Alto', 'Medio', 'Bajo', 'Informativo')}

d = g.Documento('Dictamen Técnico', 'Entrega final V2 · OBS-025 a OBS-028, seguridad, modelo de datos y manual', '1.0', FECHA, COMMIT[:12],
                'Uso institucional restringido')
d.control([['1.0', FECHA, 'Dictamen de la entrega V2 sobre la base 3480c68.', COMMIT[:12]]])
d.indice()
d.h1('Recomendación')
d.nota('APTO CONDICIONADO. El módulo solicitante es funcionalmente apto para continuar en el ambiente institucional de pruebas con el parche V2. '
       'Su liberación a producción queda condicionada a las cuatro condiciones siguientes.', 'FCE8B2')
d.tabla(['Nº', 'Condición', 'Responsable', 'Bloquea'], [
    ['1', 'Confirmar el periodo de registro de las convocatorias de 8090 antes de aplicar OBS-027 (en la copia de laboratorio son futuras: '
          '01/01/2027 a 31/12/2027; con ellas no se podrían iniciar solicitudes nuevas).', 'ANFECA', 'Aplicación del parche'],
    ['2', 'Publicar el sistema por HTTPS con certificado institucional y cookies seguras (SEC-001, severidad Alta).', 'Infraestructura', 'Producción'],
    ['3', 'Verificar el envío por el SMTP institucional (no verificado en laboratorio) y actualizar symfony/mailer a 8.1.12 en ventana autorizada (SEC-004).',
     'Infraestructura / Desarrollo', 'Producción'],
    ['4', 'Aprobación institucional de OBS-025/026 y del manual (borrador de revisión), y ratificación de las reglas de convocatoria (SEC-012).',
     'ANFECA', 'Producción']], [1, 10, 3.5, 2.5])
d.h1('Evidencia')
d.h2('Batería integral de laboratorio (código final)')
d.tabla(['Grupo', 'Descripción', 'Resultado'], [[n, t.strip(), f'{a}/{b}'] for n, t, a, b in grupos], [1.5, 12, 3])
if total:
    d.p(f'Total: {total[0]}/{total[1]} verificaciones aprobadas. PHP 8.5.12 y PostgreSQL 18.6 de laboratorio; PHP 8.4.27 del servidor no '
        'estuvo disponible para la prueba (la sintaxis usada es compatible con 8.4).')
d.h2('Observaciones')
d.tabla(['Obs.', 'Resultado'], [
    ['OBS-025', 'Implementada. 8 casos con capturas antes/después.'],
    ['OBS-026', 'Implementada. A 1366 × 768 caben 19 de 22 pantallas (antes 1 de 22); 3 excepciones documentadas con botones visibles. A 1920 × 1080, 22 de 22.'],
    ['OBS-027', 'Implementada. 30 pruebas obligatorias y 9 de servicio aprobadas. Requiere la condición 1.'],
    ['OBS-028', 'Implementada. Normalización en Vue y Laravel; histórico intacto; 8 pruebas aprobadas.']], [3, 13])
d.h2('Parche incremental')
d.p('Ensayado sobre la réplica de 8090 en 3480c68: verificación de huellas de los predecesores, aplicación, comprobaciones, reversión, '
    'reaplicación y reversión automática ante una falla simulada. No ejecuta migraciones ni modifica la estructura o los datos de PostgreSQL.')
d.h2('Seguridad (diagnóstico, sin correcciones aplicadas)')
d.tabla(['Severidad', 'Hallazgos'], [[k, v] for k, v in sev.items()], [8, 4])
d.h2('Modelo de datos')
d.p('37 tablas. Aprovechamiento del módulo solicitante: 96.9 % de tablas y 90.9 % de columnas; 5 tablas reservadas para etapas futuras. '
    'Todas las comprobaciones de integridad del laboratorio devolvieron 0.')
d.h1('Restricciones respetadas')
d.lista(['Sin cambios de estructura de PostgreSQL, migraciones, seeders, GRANT ni catálogos.',
         'Sin modificar convocatorias institucionales, histórico (8,544 registros), solicitudes, folios ni valores NULL.',
         'Sin cambios a .env, APP_KEY, credenciales, Apache, firewall ni dependencias.',
         'Sin pruebas activas contra el servidor institucional; sin datos personales en repositorios ni paquetes.',
         'Sin merge a la rama institucional ni despliegue automático.'])
d.guardar(os.path.join(SAL, 'ANFECA_DICTAMEN_TECNICO.docx'))
g.actualizar_y_exportar(os.path.join(SAL, 'ANFECA_DICTAMEN_TECNICO.docx'), os.path.join(SAL, 'ANFECA_DICTAMEN_TECNICO.pdf'))
print('Dictamen:', len(grupos), 'grupos', total)
