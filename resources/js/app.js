import EncabezadoProceso from './components/EncabezadoProceso.vue';
import DatosRefrendo from './components/DatosRefrendo.vue';

import { createApp } from 'vue';
import { montarVisorSolicitante } from './visor-solicitante';

import DatosPersonales from './components/DatosPersonales.vue';
import SeleccionCertificacion from './components/SeleccionCertificacion.vue';
import FormacionAcademica from './components/FormacionAcademica.vue';
import DocumentosProbatorios from './components/DocumentosProbatorios.vue';
import RecuperarPassword from './components/RecuperarPassword.vue';
import NuevaPassword from './components/NuevaPassword.vue';
import AdminActivacion from './components/admin/AdminActivacion.vue';

// PANTALLA 1: DATOS PERSONALES
const contenedorDatos = document.getElementById('vue-datos-personales');

if (contenedorDatos) {
    const datos = JSON.parse(
        contenedorDatos.dataset.datos || '{}'
    );

    const autenticado =
        contenedorDatos.dataset.autenticado === '1';

    createApp(DatosPersonales, {
        datos,
        autenticado
    }).mount(contenedorDatos);
}

// PANTALLA 2: SELECCIÓN DE CERTIFICACIÓN
const contenedorCertificacion = document.getElementById(
    'vue-seleccion-certificacion'
);

if (contenedorCertificacion) {
    const seleccion = JSON.parse(
        contenedorCertificacion.dataset.seleccion || '{}'
    );

    const antecedentes = JSON.parse(
        contenedorCertificacion.dataset.antecedentes || '{}'
    );

    createApp(SeleccionCertificacion, {
    tiposPersonalReales: JSON.parse(contenedorCertificacion.dataset.tiposPersonal || '[]'),
    // OBS-027: certificaciones y convocatorias vigentes determinadas por el servidor desde PostgreSQL.
    convocatorias: JSON.parse(contenedorCertificacion.dataset.convocatorias || '{}'),
    tiposPersonalIds: JSON.parse(contenedorCertificacion.dataset.tiposPersonalIds || '{}'),
    organismos: JSON.parse(contenedorCertificacion.dataset.organismos || '[]'),
    organismoInicial: contenedorCertificacion.dataset.organismo || '',
    areasReales: JSON.parse(contenedorCertificacion.dataset.areasCertificacion || '[]'),
    seleccion,
    antecedentes,
    numeroCertificadoInicial:
        contenedorCertificacion.dataset.numeroCertificadoAnterior || ''
}).mount(contenedorCertificacion);
}

// PANTALLA 4: FORMACIÓN ACADÉMICA
const contenedorFormacion = document.getElementById('vue-formacion-academica');

if (contenedorFormacion) {
    const formacion = JSON.parse(
        contenedorFormacion.dataset.formacion || '{}'
    );
const areaCertificacion =
    contenedorFormacion.dataset.areaCertificacion || '';

const titulosPermitidos = JSON.parse(
    contenedorFormacion.dataset.titulosPermitidos || '[]'
);

const esRefrendo =
    contenedorFormacion.dataset.esRefrendo === 'true';
const formacionBloqueada =
    contenedorFormacion.dataset.formacionBloqueada === 'true';
const catalogo = JSON.parse(
    contenedorFormacion.dataset.catalogoPosgrados || '{"estado":"desactivado"}'
);
const catalogoLicenciaturas = JSON.parse(
    contenedorFormacion.dataset.catalogoLicenciaturas || '{"estado":"desactivado"}'
);
const declaracionPosgrado =
    contenedorFormacion.dataset.declaracionPosgrado === 'true';
const posgradoObligatorio =
    contenedorFormacion.dataset.posgradoObligatorio === 'true';

     createApp(FormacionAcademica, {
        etiquetasAreas: JSON.parse(contenedorFormacion.dataset.etiquetasAreas || '{}'),
        institucionGuardada: JSON.parse(contenedorFormacion.dataset.institucionGuardada || 'null'),
        numeroAfiliacion: contenedorFormacion.dataset.numeroAfiliacion || '',
        urlInstitucion: contenedorFormacion.dataset.urlInstitucion || '',
        formacion,
        areaCertificacion,
        titulosPermitidos,
        esRefrendo,
        formacionBloqueada,
        catalogo,
        catalogoLicenciaturas,
        declaracionPosgrado,
        posgradoObligatorio
    }).mount(contenedorFormacion);
}
// PANTALLA 5: DOCUMENTOS PROBATORIOS
const contenedorDocumentos = document.getElementById(
    'vue-documentos-probatorios'
);

if (contenedorDocumentos) {
    const academicos = JSON.parse(
        contenedorDocumentos.dataset.academicos || '{}'
    );

    const nuevos = JSON.parse(
        contenedorDocumentos.dataset.nuevos || '{}'
    );

    const linkInicial = contenedorDocumentos.dataset.link || '';
    const esArticulo14 =
        contenedorDocumentos.dataset.esArticulo14 === '1';

    createApp(DocumentosProbatorios, {
        academicos,
        nuevos,
        linkInicial,
        esArticulo14,
        documentosBloqueados:
            contenedorDocumentos.dataset.documentosBloqueados === '1',
        formatoArticulo14Url:
            contenedorDocumentos.dataset.formatoArticulo14Url || '',
        soloLigaPendiente: contenedorDocumentos.dataset.soloLigaPendiente === '1',
        pideLink: contenedorDocumentos.dataset.pideLink === '1'
    }).mount(contenedorDocumentos);
}
// Recuperación de contraseña
const contenedorRecuperacion = document.getElementById(
    'vue-recuperar-password'
);

if (contenedorRecuperacion) {
    createApp(RecuperarPassword, {
        curpInicial: contenedorRecuperacion.dataset.curp || '',
        emailInicial: contenedorRecuperacion.dataset.email || ''
    }).mount(contenedorRecuperacion);
}

// Establecer nueva contraseña
const contenedorNuevaPassword = document.getElementById(
    'vue-nueva-password'
);

if (contenedorNuevaPassword) {
    createApp(NuevaPassword, {
        urlValidar: contenedorNuevaPassword.dataset.urlValidar || '',
        urlActualizar: contenedorNuevaPassword.dataset.urlActualizar || '',
        urlSolicitar: contenedorNuevaPassword.dataset.urlSolicitar || '',
        urlLogin: contenedorNuevaPassword.dataset.urlLogin || '',
        csrf: contenedorNuevaPassword.dataset.csrf || ''
    }).mount(contenedorNuevaPassword);
}
// ACTUALIZACIÓN DE DATOS PERSONALES
import ActualizarDatos from './components/ActualizarDatos.vue';

const contenedorActualizar = document.getElementById(
    'vue-actualizar-datos'
);

if (contenedorActualizar) {
    const datos = JSON.parse(
        contenedorActualizar.dataset.datos || '{}'
    );

    createApp(ActualizarDatos, {
    datos: JSON.parse(contenedorActualizar.dataset.datos),
    accion: contenedorActualizar.dataset.accion,
    csrf: contenedorActualizar.dataset.csrf,
    editarInicialmente: contenedorActualizar.dataset.editar === '1',
    accionAutorizar: contenedorActualizar.dataset.accionAutorizar,
    urlSiguiente: contenedorActualizar.dataset.urlSiguiente,
    autorizadoInicialmente: contenedorActualizar.dataset.autorizado === '1',



}).mount(contenedorActualizar);
}


// PANTALLA 3: DATOS DE REFRENDO
const contenedorRefrendo = document.getElementById(
    'vue-datos-refrendo'
);

if (contenedorRefrendo) {
    const datos = JSON.parse(
        contenedorRefrendo.dataset.datos || '{}'
    );

    const automaticos = JSON.parse(
        contenedorRefrendo.dataset.automaticos || '{}'
    );

    createApp(DatosRefrendo, {
        datos,
        automaticos,
        // OBS-023: incisos aprobados presentes en ARTICULO_SUBINDICE (los decide el servidor).
        incisos: JSON.parse(contenedorRefrendo.dataset.incisos || '[]')
    }).mount(contenedorRefrendo);
}


// ENCABEZADOS INSTITUCIONALES DEL REGISTRO
document.querySelectorAll('[data-vue-encabezado]').forEach(
    contenedor => {
        createApp(EncabezadoProceso, {
            titulo: contenedor.dataset.titulo || '',
            descripcion: contenedor.dataset.descripcion || ''
        }).mount(contenedor);
    }
);


// PANTALLA 7: ACEPTACION Y COMPROMISO
import AceptacionCompromiso from './components/AceptacionCompromiso.vue';

const contenedorCompromiso = document.getElementById(
    'vue-aceptacion-compromiso'
);

if (contenedorCompromiso) {
    createApp(AceptacionCompromiso, {
        accion: contenedorCompromiso.dataset.accion,
        csrf: contenedorCompromiso.dataset.csrf,
        urlRegresar: contenedorCompromiso.dataset.urlRegresar,
        urlContinuar: contenedorCompromiso.dataset.urlContinuar || '',
        aceptadoInicialmente: contenedorCompromiso.dataset.aceptado === '1',
        aceptadoEn: contenedorCompromiso.dataset.aceptadoEn || '',
        soloConsulta: contenedorCompromiso.dataset.soloConsulta === '1',
        texto: JSON.parse(contenedorCompromiso.dataset.texto || 'null')
    }).mount(contenedorCompromiso);
}


// MÓDULO DE COORDINACIÓN: DASHBOARD
import CoordinacionInicio from './components/CoordinacionInicio.vue';

const contenedorCoordinacionInicio = document.getElementById('vue-coordinacion-inicio');

if (contenedorCoordinacionInicio) {
    createApp(CoordinacionInicio, {
        urlIndicadores: contenedorCoordinacionInicio.dataset.urlIndicadores,
        urlBandeja: contenedorCoordinacionInicio.dataset.urlBandeja,
        urlExpediente: contenedorCoordinacionInicio.dataset.urlExpediente
    }).mount(contenedorCoordinacionInicio);
}


// MÓDULO DE COORDINACIÓN: BANDEJA DE SOLICITUDES
import BandejaSolicitudes from './components/BandejaSolicitudes.vue';

const contenedorBandeja = document.getElementById('vue-coordinacion-bandeja');

if (contenedorBandeja) {
    createApp(BandejaSolicitudes, {
        urlApi: contenedorBandeja.dataset.urlApi,
        urlExpediente: contenedorBandeja.dataset.urlExpediente,
        opciones: JSON.parse(contenedorBandeja.dataset.opciones || '{}')
    }).mount(contenedorBandeja);
}


// MÓDULO DE COORDINACIÓN: PROTOTIPO AISLADO DE REVISIÓN DOCUMENTAL (sin red ni persistencia)
import RevisionDocumentalPrototipo from './components/RevisionDocumentalPrototipo.vue';

const contenedorPrototipoRevision = document.getElementById('vue-prototipo-revision');

if (contenedorPrototipoRevision) {
    createApp(RevisionDocumentalPrototipo).mount(contenedorPrototipoRevision);
}

// Documentos del expediente (bloque C): visor PDF modal para «Ver» (siempre) y visor + panel de
// revisión para «Revisar» (solo con la revisión documental activa).
import ExpedienteDocumentos from './components/ExpedienteDocumentos.vue';

const contenedorExpedienteDocumentos = document.getElementById('vue-expediente-documentos');

if (contenedorExpedienteDocumentos) {
    createApp(ExpedienteDocumentos, {
        folio: contenedorExpedienteDocumentos.dataset.folio,
        urlBase: contenedorExpedienteDocumentos.dataset.urlBase,
        revisionActiva: contenedorExpedienteDocumentos.dataset.revisionActiva === '1'
    }).mount(contenedorExpedienteDocumentos);
}

// Seguimiento de registros y borradores (bloque D): solo lectura.
import SeguimientoRegistros from './components/SeguimientoRegistros.vue';

const contenedorSeguimiento = document.getElementById('vue-coordinacion-seguimiento');

if (contenedorSeguimiento) {
    createApp(SeguimientoRegistros, {
        urlApi: contenedorSeguimiento.dataset.urlApi,
        urlDetalle: contenedorSeguimiento.dataset.urlDetalle,
        opciones: JSON.parse(contenedorSeguimiento.dataset.opciones || '{}'),
        filtrosIniciales: JSON.parse(contenedorSeguimiento.dataset.filtros || '{}')
    }).mount(contenedorSeguimiento);
}

if (contenedorFormacion || document.getElementById('vue-documentos-probatorios')) {
    montarVisorSolicitante();
}

// ---------------------------------------------------------------------------------------------------------------
// Coordinación: montaje declarativo de componentes Vue por dominio (Blade solo entrega puntos de montaje y datos).
// ---------------------------------------------------------------------------------------------------------------
import './components/coordinacion/estilos.css';
import { montarComponentes } from './coordinacion/montaje';
import RecepcionFisica from './components/coordinacion/RecepcionFisica.vue';
import CertificadosCorreccion from './components/coordinacion/CertificadosCorreccion.vue';
import BandejaAntecedentes from './components/coordinacion/BandejaAntecedentes.vue';
import CampanaAntecedentes from './components/coordinacion/CampanaAntecedentes.vue';
import CoordinadoresAdmin from './components/coordinacion/CoordinadoresAdmin.vue';
import ExpedienteFichaSolicitud from './components/coordinacion/ExpedienteFichaSolicitud.vue';
import ExpedienteFichaFormacion from './components/coordinacion/ExpedienteFichaFormacion.vue';
import ExpedienteFichaSolicitante from './components/coordinacion/ExpedienteFichaSolicitante.vue';
import HistorialAcuses from './components/coordinacion/HistorialAcuses.vue';
import SustitucionAcademica from './components/coordinacion/SustitucionAcademica.vue';

import ExpedienteLigasEvidencias from './components/coordinacion/ExpedienteLigasEvidencias.vue';
import EvaluacionesTabla from './components/coordinacion/EvaluacionesTabla.vue';
import ReportesCoordinacion from './components/coordinacion/ReportesCoordinacion.vue';
import EvaluacionesIndicadores from './components/coordinacion/EvaluacionesIndicadores.vue';

// F17-02: módulo técnico independiente.
import AdminUsuarios from './components/admin/AdminUsuarios.vue';
import AdminSeguimiento from './components/admin/AdminSeguimiento.vue';
import AdminPanelDiagnostico from './components/admin/AdminPanelDiagnostico.vue';

montarComponentes({ ReportesCoordinacion, AdminUsuarios, AdminSeguimiento, AdminPanelDiagnostico, EvaluacionesTabla, EvaluacionesIndicadores, ExpedienteLigasEvidencias, RecepcionFisica, CertificadosCorreccion, BandejaAntecedentes, CampanaAntecedentes, CoordinadoresAdmin,
    ExpedienteFichaSolicitud, ExpedienteFichaFormacion, ExpedienteFichaSolicitante, HistorialAcuses, SustitucionAcademica });

// Dictámenes: montaje exclusivo del prototipo.
import DictamenesDemo from './components/coordinacion/DictamenesDemo.vue';
const contenedorDictamenesDemo = document.getElementById('vue-dictamenes-demo');
if (contenedorDictamenesDemo) {
    createApp(DictamenesDemo, { filas: JSON.parse(contenedorDictamenesDemo.dataset.filas) }).mount(contenedorDictamenesDemo);
}

// C01 · Activación inicial del perfil técnico
const contenedorActivacionAdmin = document.getElementById('vue-admin-activacion');

if (contenedorActivacionAdmin) {
    const d = contenedorActivacionAdmin.dataset;
    createApp(AdminActivacion, {
        flujo: d.flujo || 'activacion', modo: d.modo || 'solicitud', abierta: d.abierta !== '0', motivo: d.motivo || '', vence: d.vence || '', urlSolicitar: d.urlSolicitar || '', urlSolicitarJson: d.urlSolicitarJson || '', urlValidar: d.urlValidar || '',
        urlGuardar: d.urlGuardar || '', urlLogin: d.urlLogin || '', csrf: d.csrf || ''
    }).mount(contenedorActivacionAdmin);
}

import InvitacionDestinatario from './components/admin/InvitacionDestinatario.vue';
import InvitacionesOperador from './components/admin/InvitacionesOperador.vue';
import AdminEmisores from './components/admin/AdminEmisores.vue';
montarComponentes({ InvitacionesOperador, AdminEmisores });
const invitacion = document.getElementById('plan-d');
if (invitacion) {
    createApp(InvitacionDestinatario, { csrf: invitacion.dataset.csrf }).mount(invitacion);
}
