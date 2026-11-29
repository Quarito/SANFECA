--
-- PostgreSQL database dump
--

\restrict EJkWMH8GIPW7UwNGm2FzKu4ADdKEh0H75imsC6hcjYAsJA4HYmze0sDA68Fhg2r

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: public; Type: SCHEMA; Schema: -; Owner: -
--

CREATE SCHEMA public;


--
-- Name: SCHEMA public; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON SCHEMA public IS 'standard public schema';


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: acta; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.acta (
    acta_id_acta integer NOT NULL,
    acta_id_solicitud integer,
    acta_coordinador character varying(1024),
    acta_secretario character varying(1024),
    acta_sede character varying(1024)
);


--
-- Name: acta_acta_id_acta_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.acta_acta_id_acta_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: acta_acta_id_acta_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.acta_acta_id_acta_seq OWNED BY public.acta.acta_id_acta;


--
-- Name: alcaldia_municipio; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.alcaldia_municipio (
    almu_id_alcaldia integer NOT NULL,
    almu_id_entidad_federativa integer NOT NULL,
    almu_nombre character varying(150) NOT NULL
);


--
-- Name: alcaldia_municipio_almu_id_alcaldia_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.alcaldia_municipio_almu_id_alcaldia_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: alcaldia_municipio_almu_id_alcaldia_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.alcaldia_municipio_almu_id_alcaldia_seq OWNED BY public.alcaldia_municipio.almu_id_alcaldia;


--
-- Name: area_certificacion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.area_certificacion (
    area_id_area_certificacion integer NOT NULL,
    area_descripcion character varying(200) NOT NULL
);


--
-- Name: area_certificacion_area_id_area_certificacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.area_certificacion_area_id_area_certificacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: area_certificacion_area_id_area_certificacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.area_certificacion_area_id_area_certificacion_seq OWNED BY public.area_certificacion.area_id_area_certificacion;


--
-- Name: articulo_subindice; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.articulo_subindice (
    arce_id_articulo integer NOT NULL,
    arce_subindice character varying(10) NOT NULL,
    arce_descripcion character varying(100) NOT NULL
);


--
-- Name: articulo_subindice_arce_id_articulo_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.articulo_subindice_arce_id_articulo_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: articulo_subindice_arce_id_articulo_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.articulo_subindice_arce_id_articulo_seq OWNED BY public.articulo_subindice.arce_id_articulo;


--
-- Name: c_estado_solicitud; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.c_estado_solicitud (
    ceso_id_c_estado_solicitud integer NOT NULL,
    ceso_estado_solicitud character varying(50) NOT NULL
);


--
-- Name: c_estado_solicitud_ceso_id_c_estado_solicitud_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.c_estado_solicitud_ceso_id_c_estado_solicitud_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: c_estado_solicitud_ceso_id_c_estado_solicitud_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.c_estado_solicitud_ceso_id_c_estado_solicitud_seq OWNED BY public.c_estado_solicitud.ceso_id_c_estado_solicitud;


--
-- Name: certificacion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.certificacion (
    certi_id_certificacion integer NOT NULL,
    certi_nombre character varying(156)
);


--
-- Name: certificacion_certi_id_certificacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.certificacion_certi_id_certificacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: certificacion_certi_id_certificacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.certificacion_certi_id_certificacion_seq OWNED BY public.certificacion.certi_id_certificacion;


--
-- Name: certificado; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.certificado (
    cert_id_certificado integer NOT NULL,
    cert_id_evaluacion integer NOT NULL,
    cert_folio character varying(100) NOT NULL,
    cert_anio character varying(15) NOT NULL,
    cert_estado character varying(5)
);


--
-- Name: certificado_cert_id_certificado_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.certificado_cert_id_certificado_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: certificado_cert_id_certificado_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.certificado_cert_id_certificado_seq OWNED BY public.certificado.cert_id_certificado;


--
-- Name: colonia; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.colonia (
    colo_id_colonia integer NOT NULL,
    colo_id_alcaldia integer NOT NULL,
    colo_nombre character varying(150) NOT NULL,
    colo_codigo_postal character varying(5) NOT NULL
);


--
-- Name: colonia_colo_id_colonia_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.colonia_colo_id_colonia_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: colonia_colo_id_colonia_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.colonia_colo_id_colonia_seq OWNED BY public.colonia.colo_id_colonia;


--
-- Name: comunicacion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.comunicacion (
    comu_id_comunicacion integer NOT NULL,
    comu_id_persona integer NOT NULL,
    comu_id_tipo_comunicacion integer NOT NULL,
    comu_valor character varying(150) NOT NULL,
    comu_visible boolean
);


--
-- Name: comunicacion_comu_id_comunicacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.comunicacion_comu_id_comunicacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: comunicacion_comu_id_comunicacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.comunicacion_comu_id_comunicacion_seq OWNED BY public.comunicacion.comu_id_comunicacion;


--
-- Name: convocatoria; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.convocatoria (
    conv_id_convocatoria integer NOT NULL,
    conv_id_tipo_convocatoria integer NOT NULL,
    conv_nombre character varying(150) NOT NULL,
    conv_monto_recuperacion money NOT NULL,
    conv_fecha_inicio_registro date NOT NULL,
    conv_fecha_fin_registro date NOT NULL,
    conv_fecha_resultado date NOT NULL,
    conv_fecha_entrega_certificados date NOT NULL,
    conv_puntuacion_max integer NOT NULL,
    conv_puntuacion_min integer NOT NULL,
    conv_lugar_entrega character varying(300),
    conv_evento_entrega character varying(300),
    conv_anio integer,
    conv_id_certificacion integer
);


--
-- Name: convocatoria_conv_id_convocatoria_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.convocatoria_conv_id_convocatoria_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: convocatoria_conv_id_convocatoria_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.convocatoria_conv_id_convocatoria_seq OWNED BY public.convocatoria.conv_id_convocatoria;


--
-- Name: dictamen; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.dictamen (
    dict_id_dictamen integer NOT NULL,
    dict_id_tipo_dictamen integer NOT NULL,
    dict_id_evaluacion integer,
    dict_encabezado character varying(9) NOT NULL,
    dict_folio_dictamen character varying(9) NOT NULL,
    dict_fecha_dictamen_creacion date NOT NULL,
    dict_hora_dictamen_creacion time without time zone NOT NULL,
    dict_fecha_dictamen_ultima_impr date
);


--
-- Name: dictamen_dict_id_dictamen_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.dictamen_dict_id_dictamen_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: dictamen_dict_id_dictamen_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.dictamen_dict_id_dictamen_seq OWNED BY public.dictamen.dict_id_dictamen;


--
-- Name: documento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.documento (
    docu_id_documento integer NOT NULL,
    docu_descripcion character varying(150) NOT NULL,
    docu_estatus character varying(3) NOT NULL
);


--
-- Name: documento_docu_id_documento_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.documento_docu_id_documento_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: documento_docu_id_documento_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.documento_docu_id_documento_seq OWNED BY public.documento.docu_id_documento;


--
-- Name: domicilio; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.domicilio (
    domi_id_domicilio integer NOT NULL,
    domi_id_persona integer NOT NULL,
    domi_id_entidad_federativa integer NOT NULL,
    domi_calle character varying(170) NOT NULL,
    domi_numero_ext character varying(6) NOT NULL,
    domi_numero_int character varying(4)
);


--
-- Name: domicilio_domi_id_domicilio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.domicilio_domi_id_domicilio_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: domicilio_domi_id_domicilio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.domicilio_domi_id_domicilio_seq OWNED BY public.domicilio.domi_id_domicilio;


--
-- Name: entidad_federativa; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.entidad_federativa (
    enfe_id_entidad_federativa integer NOT NULL,
    enfe_nombre character varying(85) NOT NULL
);


--
-- Name: entidad_federativa_enfe_id_entidad_federativa_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.entidad_federativa_enfe_id_entidad_federativa_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: entidad_federativa_enfe_id_entidad_federativa_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.entidad_federativa_enfe_id_entidad_federativa_seq OWNED BY public.entidad_federativa.enfe_id_entidad_federativa;


--
-- Name: estado_documento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.estado_documento (
    esdo_id_estado_documento integer NOT NULL,
    esdo_estado_documento character varying(250) NOT NULL,
    esdo_estado character varying(3) NOT NULL
);


--
-- Name: estado_documento_esdo_id_estado_documento_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.estado_documento_esdo_id_estado_documento_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: estado_documento_esdo_id_estado_documento_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.estado_documento_esdo_id_estado_documento_seq OWNED BY public.estado_documento.esdo_id_estado_documento;


--
-- Name: estado_solicitud; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.estado_solicitud (
    esso_id__estado_solicitud integer NOT NULL,
    esso_id_c_estado_solicitud integer,
    esso_id_solicitud integer NOT NULL,
    esso_descripcion character varying(55) NOT NULL,
    esso_siglas character varying(2) NOT NULL,
    esso_fecha date NOT NULL,
    esso_hora time without time zone NOT NULL,
    esso_motivo_rechazo character varying(300)
);


--
-- Name: estado_solicitud_documento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.estado_solicitud_documento (
    esdo_id_estado_solicitud_docume integer CONSTRAINT estado_solicitud_documento_esdo_id_estado_solicitud_do_not_null NOT NULL,
    esdo_id_documentacion integer NOT NULL,
    esdo_id_estado_documento integer NOT NULL,
    esdo_observacion character varying(300) NOT NULL,
    esdo_fecha date NOT NULL,
    esdo_hora time without time zone NOT NULL
);


--
-- Name: estado_solicitud_documento_esdo_id_estado_solicitud_docume_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.estado_solicitud_documento_esdo_id_estado_solicitud_docume_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: estado_solicitud_documento_esdo_id_estado_solicitud_docume_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.estado_solicitud_documento_esdo_id_estado_solicitud_docume_seq OWNED BY public.estado_solicitud_documento.esdo_id_estado_solicitud_docume;


--
-- Name: estado_solicitud_esso_id__estado_solicitud_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.estado_solicitud_esso_id__estado_solicitud_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: estado_solicitud_esso_id__estado_solicitud_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.estado_solicitud_esso_id__estado_solicitud_seq OWNED BY public.estado_solicitud.esso_id__estado_solicitud;


--
-- Name: estudio_profesional; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.estudio_profesional (
    espr_id_estudio_profesional integer NOT NULL,
    espr_id_nivel_profesional integer NOT NULL,
    espr_nombre character varying(150) NOT NULL,
    espr_estado character varying(3) NOT NULL,
    espr_id_area_certificacion integer
);


--
-- Name: estudio_profesional_espr_id_estudio_profesional_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: estudio_profesional_espr_id_estudio_profesional_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.estudio_profesional_espr_id_estudio_profesional_seq OWNED BY public.estudio_profesional.espr_id_estudio_profesional;


--
-- Name: evaluacion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.evaluacion (
    eval_id_evaluacion integer NOT NULL,
    eval_id_solicitud integer NOT NULL,
    eval_puntuacion integer,
    eval_fecha_evaluacion date NOT NULL,
    eval_hora_evaluacion time without time zone NOT NULL,
    eval_folio_evaluacion character varying(15)
);


--
-- Name: evaluacion_eval_id_evaluacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.evaluacion_eval_id_evaluacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: evaluacion_eval_id_evaluacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.evaluacion_eval_id_evaluacion_seq OWNED BY public.evaluacion.eval_id_evaluacion;


--
-- Name: historico_certificado; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.historico_certificado (
    hice_id_historico_certificado integer NOT NULL,
    hice_anio_certificacion character varying(4),
    hice_numero_certificacion character varying(4),
    hice_tipo character varying(15),
    hice_folio_certificado character varying(7) NOT NULL,
    hice_curp character varying(18),
    hice_area_certificacion character varying(120),
    hice_nombre character varying(250),
    hice_apaterno character varying(250),
    hice_amaterno character varying(250)
);


--
-- Name: historico_certificado_hice_id_historico_certificado_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.historico_certificado_hice_id_historico_certificado_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: historico_certificado_hice_id_historico_certificado_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.historico_certificado_hice_id_historico_certificado_seq OWNED BY public.historico_certificado.hice_id_historico_certificado;


--
-- Name: institucion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.institucion (
    inst_id_institucion integer NOT NULL,
    inst_numero_afiliacion character varying(7),
    inst_nombre character varying(300) NOT NULL,
    inst_facultad character varying(500),
    inst_zona character varying(80),
    inst_coord_regional_cert_academica character varying(200),
    inst_campus character varying(255),
    inst_sede character varying(255)
);


--
-- Name: institucion_inst_id_institucion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.institucion_inst_id_institucion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: institucion_inst_id_institucion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.institucion_inst_id_institucion_seq OWNED BY public.institucion.inst_id_institucion;


--
-- Name: nivel_profesional; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.nivel_profesional (
    nipr_id_nivel_profesional integer NOT NULL,
    nipr_nivel_profesional character varying(300) NOT NULL
);


--
-- Name: nivel_profesional_nipr_id_nivel_profesional_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.nivel_profesional_nipr_id_nivel_profesional_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: nivel_profesional_nipr_id_nivel_profesional_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.nivel_profesional_nipr_id_nivel_profesional_seq OWNED BY public.nivel_profesional.nipr_id_nivel_profesional;


--
-- Name: organismo_accede_certificacion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organismo_accede_certificacion (
    orac_id_organismo_accede_certificacion integer CONSTRAINT organismo_accede_certificac_orac_id_organismo_accede_c_not_null NOT NULL,
    orac_organismo character varying(225),
    orac_siglas character varying(7),
    orac_estado boolean
);


--
-- Name: organismo_accede_certificacio_orac_id_organismo_accede_cert_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organismo_accede_certificacio_orac_id_organismo_accede_cert_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organismo_accede_certificacio_orac_id_organismo_accede_cert_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organismo_accede_certificacio_orac_id_organismo_accede_cert_seq OWNED BY public.organismo_accede_certificacion.orac_id_organismo_accede_certificacion;


--
-- Name: pago; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pago (
    pago_id_pago integer NOT NULL,
    pago_id_solicitud integer NOT NULL,
    pago_url_comprobante character varying(255) NOT NULL
);


--
-- Name: pago_pago_id_pago_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pago_pago_id_pago_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pago_pago_id_pago_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pago_pago_id_pago_seq OWNED BY public.pago.pago_id_pago;


--
-- Name: persona; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.persona (
    pers_id_persona integer NOT NULL,
    pers_id_institucion integer,
    pers_nombre character varying(150) NOT NULL,
    pers_apellido_paterno character varying(60),
    pers_apellido_materno character varying(60),
    pers_curp character varying(18) NOT NULL,
    pers_rfc character varying(13) NOT NULL,
    pers_genero character varying(1),
    pers_num_afiliacion_institucion character varying(10),
    pers_activo boolean,
    pers_id_organismo_accede_certificacion integer
);


--
-- Name: TABLE persona; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON TABLE public.persona IS '//Entidad que definirá a una persona registrada en el SIPCA';


--
-- Name: persona_estudio_profesional; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.persona_estudio_profesional (
    pees_id_persona_estudio_profesi integer CONSTRAINT persona_estudio_profesional_pees_id_persona_estudio_pr_not_null NOT NULL,
    pees_id_estuido_profesional integer CONSTRAINT persona_estudio_profesional_pees_id_estuido_profesiona_not_null NOT NULL,
    pees_id_persona integer NOT NULL,
    pees_url_titulo character varying(300),
    pees_cedula character varying(20),
    pees_url_cedula character varying(180)
);


--
-- Name: persona_estudio_profesional_pees_id_persona_estudio_profesi_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.persona_estudio_profesional_pees_id_persona_estudio_profesi_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: persona_estudio_profesional_pees_id_persona_estudio_profesi_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.persona_estudio_profesional_pees_id_persona_estudio_profesi_seq OWNED BY public.persona_estudio_profesional.pees_id_persona_estudio_profesi;


--
-- Name: persona_pers_id_persona_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.persona_pers_id_persona_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: persona_pers_id_persona_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.persona_pers_id_persona_seq OWNED BY public.persona.pers_id_persona;


--
-- Name: privilegio; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.privilegio (
    priv_id_privilegio integer NOT NULL,
    priv_nombre character varying(150) NOT NULL,
    priv_descripcion character varying(150) NOT NULL
);


--
-- Name: privilegio_priv_id_privilegio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.privilegio_priv_id_privilegio_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: privilegio_priv_id_privilegio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.privilegio_priv_id_privilegio_seq OWNED BY public.privilegio.priv_id_privilegio;


--
-- Name: refrendo_certificado; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.refrendo_certificado (
    rece_id_refrendo_certificacion integer NOT NULL,
    rece_id_evaluacion integer,
    rece_id_certificado integer NOT NULL,
    rece_numero_refrendo integer NOT NULL,
    rece_anio_refrendo integer NOT NULL,
    rece_art14 boolean,
    rece_art13 boolean NOT NULL
);


--
-- Name: refrendo_certificado_rece_id_refrendo_certificacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.refrendo_certificado_rece_id_refrendo_certificacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: refrendo_certificado_rece_id_refrendo_certificacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.refrendo_certificado_rece_id_refrendo_certificacion_seq OWNED BY public.refrendo_certificado.rece_id_refrendo_certificacion;


--
-- Name: rol; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rol (
    rol_id_rol integer NOT NULL,
    rol_nombre character varying(150) NOT NULL
);


--
-- Name: rol_privilegio; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rol_privilegio (
    ropr_id_rol_privilegio integer NOT NULL,
    ropr_id_rol integer NOT NULL,
    ropr_id_privilegio integer NOT NULL
);


--
-- Name: rol_privilegio_ropr_id_rol_privilegio_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.rol_privilegio_ropr_id_rol_privilegio_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: rol_privilegio_ropr_id_rol_privilegio_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.rol_privilegio_ropr_id_rol_privilegio_seq OWNED BY public.rol_privilegio.ropr_id_rol_privilegio;


--
-- Name: rol_rol_id_rol_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.rol_rol_id_rol_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: rol_rol_id_rol_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.rol_rol_id_rol_seq OWNED BY public.rol.rol_id_rol;


--
-- Name: sede; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sede (
    sede_id_sede integer NOT NULL,
    inst_id_institucion integer NOT NULL,
    sede_descripcion character varying(150) NOT NULL
);


--
-- Name: sede_sede_id_sede_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.sede_sede_id_sede_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: sede_sede_id_sede_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.sede_sede_id_sede_seq OWNED BY public.sede.sede_id_sede;


--
-- Name: solicitud; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.solicitud (
    soli_id_solicitud integer NOT NULL,
    soli_id_persona integer NOT NULL,
    soli_id_area_certificacion integer NOT NULL,
    soli_id_tipo_personal_academico integer NOT NULL,
    soli_id_convocatoria integer,
    soli_id_articulo integer,
    soli_numero_certificado character varying(10),
    soli_fecha_registro_solicitud date NOT NULL,
    soli_folio_solicitud integer NOT NULL,
    soli_art13 boolean NOT NULL,
    soli_art14 boolean NOT NULL
);


--
-- Name: solicitud_documento; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.solicitud_documento (
    socu_id_documentacion integer NOT NULL,
    socu_id_solicitud integer NOT NULL,
    socu_id_documento integer NOT NULL,
    socu_fecha date NOT NULL,
    socu_hora time without time zone NOT NULL,
    sodo_url character varying(300)
);


--
-- Name: solicitud_documento_socu_id_documentacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.solicitud_documento_socu_id_documentacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: solicitud_documento_socu_id_documentacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.solicitud_documento_socu_id_documentacion_seq OWNED BY public.solicitud_documento.socu_id_documentacion;


--
-- Name: solicitud_soli_id_solicitud_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.solicitud_soli_id_solicitud_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: solicitud_soli_id_solicitud_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.solicitud_soli_id_solicitud_seq OWNED BY public.solicitud.soli_id_solicitud;


--
-- Name: tipo_comunicacion; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tipo_comunicacion (
    tico_id_tipo_comunicacion integer NOT NULL,
    tico_tipo_comunicacion character varying(50) NOT NULL,
    tico_estado character varying(3) NOT NULL
);


--
-- Name: tipo_comunicacion_tico_id_tipo_comunicacion_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tipo_comunicacion_tico_id_tipo_comunicacion_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tipo_comunicacion_tico_id_tipo_comunicacion_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tipo_comunicacion_tico_id_tipo_comunicacion_seq OWNED BY public.tipo_comunicacion.tico_id_tipo_comunicacion;


--
-- Name: tipo_convocatoria; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tipo_convocatoria (
    tico_id_tipo_convocatoria integer NOT NULL,
    tico_tipo_convocatoria character varying(150) NOT NULL,
    tico_estado character varying(3) NOT NULL,
    tico_siglas character varying(65) NOT NULL
);


--
-- Name: tipo_convocatoria_tico_id_tipo_convocatoria_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tipo_convocatoria_tico_id_tipo_convocatoria_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tipo_convocatoria_tico_id_tipo_convocatoria_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tipo_convocatoria_tico_id_tipo_convocatoria_seq OWNED BY public.tipo_convocatoria.tico_id_tipo_convocatoria;


--
-- Name: tipo_dictamen; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tipo_dictamen (
    tidi_id_tipo_dictamen integer NOT NULL,
    tidi_descripcion character varying(120) NOT NULL,
    tidi_tipo_dictamen_estado boolean NOT NULL
);


--
-- Name: tipo_dictamen_tidi_id_tipo_dictamen_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tipo_dictamen_tidi_id_tipo_dictamen_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tipo_dictamen_tidi_id_tipo_dictamen_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tipo_dictamen_tidi_id_tipo_dictamen_seq OWNED BY public.tipo_dictamen.tidi_id_tipo_dictamen;


--
-- Name: tipo_personal_academico; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tipo_personal_academico (
    tipa_id_tipo_personal_academico integer CONSTRAINT tipo_personal_academico_tipa_id_tipo_personal_academic_not_null NOT NULL,
    tipa_descripcion character varying(150) NOT NULL,
    tipa_estado boolean NOT NULL
);


--
-- Name: tipo_personal_academico_tipa_id_tipo_personal_academico_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tipo_personal_academico_tipa_id_tipo_personal_academico_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tipo_personal_academico_tipa_id_tipo_personal_academico_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tipo_personal_academico_tipa_id_tipo_personal_academico_seq OWNED BY public.tipo_personal_academico.tipa_id_tipo_personal_academico;


--
-- Name: usuario; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.usuario (
    usua_id_usuario integer NOT NULL,
    usua_id_persona integer NOT NULL,
    usua_id_rol integer NOT NULL,
    usua_nombre character varying(150) NOT NULL,
    usua_contrasenia character varying(255) NOT NULL,
    usua_estatus character varying(20) NOT NULL
);


--
-- Name: usuario_usua_id_usuario_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.usuario_usua_id_usuario_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: usuario_usua_id_usuario_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.usuario_usua_id_usuario_seq OWNED BY public.usuario.usua_id_usuario;


--
-- Name: acta acta_id_acta; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.acta ALTER COLUMN acta_id_acta SET DEFAULT nextval('public.acta_acta_id_acta_seq'::regclass);


--
-- Name: alcaldia_municipio almu_id_alcaldia; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.alcaldia_municipio ALTER COLUMN almu_id_alcaldia SET DEFAULT nextval('public.alcaldia_municipio_almu_id_alcaldia_seq'::regclass);


--
-- Name: area_certificacion area_id_area_certificacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.area_certificacion ALTER COLUMN area_id_area_certificacion SET DEFAULT nextval('public.area_certificacion_area_id_area_certificacion_seq'::regclass);


--
-- Name: articulo_subindice arce_id_articulo; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.articulo_subindice ALTER COLUMN arce_id_articulo SET DEFAULT nextval('public.articulo_subindice_arce_id_articulo_seq'::regclass);


--
-- Name: c_estado_solicitud ceso_id_c_estado_solicitud; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.c_estado_solicitud ALTER COLUMN ceso_id_c_estado_solicitud SET DEFAULT nextval('public.c_estado_solicitud_ceso_id_c_estado_solicitud_seq'::regclass);


--
-- Name: certificacion certi_id_certificacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certificacion ALTER COLUMN certi_id_certificacion SET DEFAULT nextval('public.certificacion_certi_id_certificacion_seq'::regclass);


--
-- Name: certificado cert_id_certificado; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certificado ALTER COLUMN cert_id_certificado SET DEFAULT nextval('public.certificado_cert_id_certificado_seq'::regclass);


--
-- Name: colonia colo_id_colonia; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.colonia ALTER COLUMN colo_id_colonia SET DEFAULT nextval('public.colonia_colo_id_colonia_seq'::regclass);


--
-- Name: comunicacion comu_id_comunicacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.comunicacion ALTER COLUMN comu_id_comunicacion SET DEFAULT nextval('public.comunicacion_comu_id_comunicacion_seq'::regclass);


--
-- Name: convocatoria conv_id_convocatoria; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.convocatoria ALTER COLUMN conv_id_convocatoria SET DEFAULT nextval('public.convocatoria_conv_id_convocatoria_seq'::regclass);


--
-- Name: dictamen dict_id_dictamen; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dictamen ALTER COLUMN dict_id_dictamen SET DEFAULT nextval('public.dictamen_dict_id_dictamen_seq'::regclass);


--
-- Name: documento docu_id_documento; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documento ALTER COLUMN docu_id_documento SET DEFAULT nextval('public.documento_docu_id_documento_seq'::regclass);


--
-- Name: domicilio domi_id_domicilio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domicilio ALTER COLUMN domi_id_domicilio SET DEFAULT nextval('public.domicilio_domi_id_domicilio_seq'::regclass);


--
-- Name: entidad_federativa enfe_id_entidad_federativa; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.entidad_federativa ALTER COLUMN enfe_id_entidad_federativa SET DEFAULT nextval('public.entidad_federativa_enfe_id_entidad_federativa_seq'::regclass);


--
-- Name: estado_documento esdo_id_estado_documento; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_documento ALTER COLUMN esdo_id_estado_documento SET DEFAULT nextval('public.estado_documento_esdo_id_estado_documento_seq'::regclass);


--
-- Name: estado_solicitud esso_id__estado_solicitud; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud ALTER COLUMN esso_id__estado_solicitud SET DEFAULT nextval('public.estado_solicitud_esso_id__estado_solicitud_seq'::regclass);


--
-- Name: estado_solicitud_documento esdo_id_estado_solicitud_docume; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud_documento ALTER COLUMN esdo_id_estado_solicitud_docume SET DEFAULT nextval('public.estado_solicitud_documento_esdo_id_estado_solicitud_docume_seq'::regclass);


--
-- Name: estudio_profesional espr_id_estudio_profesional; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estudio_profesional ALTER COLUMN espr_id_estudio_profesional SET DEFAULT nextval('public.estudio_profesional_espr_id_estudio_profesional_seq'::regclass);


--
-- Name: evaluacion eval_id_evaluacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.evaluacion ALTER COLUMN eval_id_evaluacion SET DEFAULT nextval('public.evaluacion_eval_id_evaluacion_seq'::regclass);


--
-- Name: historico_certificado hice_id_historico_certificado; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.historico_certificado ALTER COLUMN hice_id_historico_certificado SET DEFAULT nextval('public.historico_certificado_hice_id_historico_certificado_seq'::regclass);


--
-- Name: institucion inst_id_institucion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.institucion ALTER COLUMN inst_id_institucion SET DEFAULT nextval('public.institucion_inst_id_institucion_seq'::regclass);


--
-- Name: nivel_profesional nipr_id_nivel_profesional; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.nivel_profesional ALTER COLUMN nipr_id_nivel_profesional SET DEFAULT nextval('public.nivel_profesional_nipr_id_nivel_profesional_seq'::regclass);


--
-- Name: organismo_accede_certificacion orac_id_organismo_accede_certificacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organismo_accede_certificacion ALTER COLUMN orac_id_organismo_accede_certificacion SET DEFAULT nextval('public.organismo_accede_certificacio_orac_id_organismo_accede_cert_seq'::regclass);


--
-- Name: pago pago_id_pago; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago ALTER COLUMN pago_id_pago SET DEFAULT nextval('public.pago_pago_id_pago_seq'::regclass);


--
-- Name: persona pers_id_persona; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona ALTER COLUMN pers_id_persona SET DEFAULT nextval('public.persona_pers_id_persona_seq'::regclass);


--
-- Name: persona_estudio_profesional pees_id_persona_estudio_profesi; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona_estudio_profesional ALTER COLUMN pees_id_persona_estudio_profesi SET DEFAULT nextval('public.persona_estudio_profesional_pees_id_persona_estudio_profesi_seq'::regclass);


--
-- Name: privilegio priv_id_privilegio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.privilegio ALTER COLUMN priv_id_privilegio SET DEFAULT nextval('public.privilegio_priv_id_privilegio_seq'::regclass);


--
-- Name: refrendo_certificado rece_id_refrendo_certificacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refrendo_certificado ALTER COLUMN rece_id_refrendo_certificacion SET DEFAULT nextval('public.refrendo_certificado_rece_id_refrendo_certificacion_seq'::regclass);


--
-- Name: rol rol_id_rol; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol ALTER COLUMN rol_id_rol SET DEFAULT nextval('public.rol_rol_id_rol_seq'::regclass);


--
-- Name: rol_privilegio ropr_id_rol_privilegio; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_privilegio ALTER COLUMN ropr_id_rol_privilegio SET DEFAULT nextval('public.rol_privilegio_ropr_id_rol_privilegio_seq'::regclass);


--
-- Name: sede sede_id_sede; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sede ALTER COLUMN sede_id_sede SET DEFAULT nextval('public.sede_sede_id_sede_seq'::regclass);


--
-- Name: solicitud soli_id_solicitud; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud ALTER COLUMN soli_id_solicitud SET DEFAULT nextval('public.solicitud_soli_id_solicitud_seq'::regclass);


--
-- Name: solicitud_documento socu_id_documentacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud_documento ALTER COLUMN socu_id_documentacion SET DEFAULT nextval('public.solicitud_documento_socu_id_documentacion_seq'::regclass);


--
-- Name: tipo_comunicacion tico_id_tipo_comunicacion; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_comunicacion ALTER COLUMN tico_id_tipo_comunicacion SET DEFAULT nextval('public.tipo_comunicacion_tico_id_tipo_comunicacion_seq'::regclass);


--
-- Name: tipo_convocatoria tico_id_tipo_convocatoria; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_convocatoria ALTER COLUMN tico_id_tipo_convocatoria SET DEFAULT nextval('public.tipo_convocatoria_tico_id_tipo_convocatoria_seq'::regclass);


--
-- Name: tipo_dictamen tidi_id_tipo_dictamen; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_dictamen ALTER COLUMN tidi_id_tipo_dictamen SET DEFAULT nextval('public.tipo_dictamen_tidi_id_tipo_dictamen_seq'::regclass);


--
-- Name: tipo_personal_academico tipa_id_tipo_personal_academico; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_personal_academico ALTER COLUMN tipa_id_tipo_personal_academico SET DEFAULT nextval('public.tipo_personal_academico_tipa_id_tipo_personal_academico_seq'::regclass);


--
-- Name: usuario usua_id_usuario; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario ALTER COLUMN usua_id_usuario SET DEFAULT nextval('public.usuario_usua_id_usuario_seq'::regclass);


--
-- Name: certificacion certificacion_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certificacion
    ADD CONSTRAINT certificacion_pkey PRIMARY KEY (certi_id_certificacion);


--
-- Name: organismo_accede_certificacion organismo_accede_certificacion_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organismo_accede_certificacion
    ADD CONSTRAINT organismo_accede_certificacion_pkey PRIMARY KEY (orac_id_organismo_accede_certificacion);


--
-- Name: acta pk_acta; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.acta
    ADD CONSTRAINT pk_acta PRIMARY KEY (acta_id_acta);


--
-- Name: alcaldia_municipio pk_alcaldia_municipio; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.alcaldia_municipio
    ADD CONSTRAINT pk_alcaldia_municipio PRIMARY KEY (almu_id_alcaldia);


--
-- Name: area_certificacion pk_area_certificacion; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.area_certificacion
    ADD CONSTRAINT pk_area_certificacion PRIMARY KEY (area_id_area_certificacion);


--
-- Name: articulo_subindice pk_articulo_subindice; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.articulo_subindice
    ADD CONSTRAINT pk_articulo_subindice PRIMARY KEY (arce_id_articulo);


--
-- Name: c_estado_solicitud pk_c_estado_solicitud; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.c_estado_solicitud
    ADD CONSTRAINT pk_c_estado_solicitud PRIMARY KEY (ceso_id_c_estado_solicitud);


--
-- Name: certificado pk_certificado; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certificado
    ADD CONSTRAINT pk_certificado PRIMARY KEY (cert_id_certificado);


--
-- Name: colonia pk_colonia; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.colonia
    ADD CONSTRAINT pk_colonia PRIMARY KEY (colo_id_colonia);


--
-- Name: comunicacion pk_comunicacion; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.comunicacion
    ADD CONSTRAINT pk_comunicacion PRIMARY KEY (comu_id_comunicacion, comu_id_persona, comu_id_tipo_comunicacion);


--
-- Name: convocatoria pk_convocatoria; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.convocatoria
    ADD CONSTRAINT pk_convocatoria PRIMARY KEY (conv_id_convocatoria);


--
-- Name: dictamen pk_dictamen; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dictamen
    ADD CONSTRAINT pk_dictamen PRIMARY KEY (dict_id_dictamen);


--
-- Name: documento pk_documento; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documento
    ADD CONSTRAINT pk_documento PRIMARY KEY (docu_id_documento);


--
-- Name: domicilio pk_domicilio; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domicilio
    ADD CONSTRAINT pk_domicilio PRIMARY KEY (domi_id_domicilio);


--
-- Name: entidad_federativa pk_entidad_federativa; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.entidad_federativa
    ADD CONSTRAINT pk_entidad_federativa PRIMARY KEY (enfe_id_entidad_federativa);


--
-- Name: estado_documento pk_estado_documento; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_documento
    ADD CONSTRAINT pk_estado_documento PRIMARY KEY (esdo_id_estado_documento);


--
-- Name: estado_solicitud pk_estado_solicitud; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud
    ADD CONSTRAINT pk_estado_solicitud PRIMARY KEY (esso_id__estado_solicitud);


--
-- Name: estado_solicitud_documento pk_estado_solicitud_documento; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud_documento
    ADD CONSTRAINT pk_estado_solicitud_documento PRIMARY KEY (esdo_id_estado_solicitud_docume);


--
-- Name: estudio_profesional pk_estudio_profesional; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estudio_profesional
    ADD CONSTRAINT pk_estudio_profesional PRIMARY KEY (espr_id_estudio_profesional);


--
-- Name: evaluacion pk_evaluacion; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.evaluacion
    ADD CONSTRAINT pk_evaluacion PRIMARY KEY (eval_id_evaluacion);


--
-- Name: historico_certificado pk_historico_certificado; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.historico_certificado
    ADD CONSTRAINT pk_historico_certificado PRIMARY KEY (hice_id_historico_certificado, hice_folio_certificado);


--
-- Name: institucion pk_institucion; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.institucion
    ADD CONSTRAINT pk_institucion PRIMARY KEY (inst_id_institucion);


--
-- Name: nivel_profesional pk_nivel_profesional; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.nivel_profesional
    ADD CONSTRAINT pk_nivel_profesional PRIMARY KEY (nipr_id_nivel_profesional);


--
-- Name: pago pk_pago; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago
    ADD CONSTRAINT pk_pago PRIMARY KEY (pago_id_pago);


--
-- Name: persona pk_persona; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona
    ADD CONSTRAINT pk_persona PRIMARY KEY (pers_id_persona);


--
-- Name: persona_estudio_profesional pk_persona_estudio_profesional; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona_estudio_profesional
    ADD CONSTRAINT pk_persona_estudio_profesional PRIMARY KEY (pees_id_persona_estudio_profesi, pees_id_estuido_profesional, pees_id_persona);


--
-- Name: privilegio pk_privilegio; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.privilegio
    ADD CONSTRAINT pk_privilegio PRIMARY KEY (priv_id_privilegio);


--
-- Name: refrendo_certificado pk_refrendo_certificado; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refrendo_certificado
    ADD CONSTRAINT pk_refrendo_certificado PRIMARY KEY (rece_id_refrendo_certificacion);


--
-- Name: rol pk_rol; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol
    ADD CONSTRAINT pk_rol PRIMARY KEY (rol_id_rol);


--
-- Name: rol_privilegio pk_rol_privilegio; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_privilegio
    ADD CONSTRAINT pk_rol_privilegio PRIMARY KEY (ropr_id_rol_privilegio);


--
-- Name: sede pk_sede; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sede
    ADD CONSTRAINT pk_sede PRIMARY KEY (sede_id_sede);


--
-- Name: solicitud pk_solicitud; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT pk_solicitud PRIMARY KEY (soli_id_solicitud);


--
-- Name: solicitud_documento pk_solicitud_documento; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud_documento
    ADD CONSTRAINT pk_solicitud_documento PRIMARY KEY (socu_id_documentacion);


--
-- Name: tipo_comunicacion pk_tipo_comunicacion; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_comunicacion
    ADD CONSTRAINT pk_tipo_comunicacion PRIMARY KEY (tico_id_tipo_comunicacion);


--
-- Name: tipo_convocatoria pk_tipo_convocatoria; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_convocatoria
    ADD CONSTRAINT pk_tipo_convocatoria PRIMARY KEY (tico_id_tipo_convocatoria);


--
-- Name: tipo_dictamen pk_tipo_dictamen; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_dictamen
    ADD CONSTRAINT pk_tipo_dictamen PRIMARY KEY (tidi_id_tipo_dictamen);


--
-- Name: tipo_personal_academico pk_tipo_personal_academico; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tipo_personal_academico
    ADD CONSTRAINT pk_tipo_personal_academico PRIMARY KEY (tipa_id_tipo_personal_academico);


--
-- Name: usuario pk_usuario; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario
    ADD CONSTRAINT pk_usuario PRIMARY KEY (usua_id_usuario);


--
-- Name: acta_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX acta_pk ON public.acta USING btree (acta_id_acta);


--
-- Name: alcaldia_municipio_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX alcaldia_municipio_pk ON public.alcaldia_municipio USING btree (almu_id_alcaldia);


--
-- Name: area_certificacion_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX area_certificacion_pk ON public.area_certificacion USING btree (area_id_area_certificacion);


--
-- Name: articulo_subindice_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX articulo_subindice_pk ON public.articulo_subindice USING btree (arce_id_articulo);


--
-- Name: c_estado_solicitud_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX c_estado_solicitud_pk ON public.c_estado_solicitud USING btree (ceso_id_c_estado_solicitud);


--
-- Name: certificado_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX certificado_pk ON public.certificado USING btree (cert_id_certificado);


--
-- Name: clasificado_por_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX clasificado_por_fk ON public.comunicacion USING btree (comu_id_tipo_comunicacion);


--
-- Name: colonia_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX colonia_pk ON public.colonia USING btree (colo_id_colonia);


--
-- Name: contacto_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX contacto_pk ON public.comunicacion USING btree (comu_id_comunicacion, comu_id_persona, comu_id_tipo_comunicacion);


--
-- Name: contiene_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contiene_fk ON public.alcaldia_municipio USING btree (almu_id_entidad_federativa);


--
-- Name: convocatoria_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX convocatoria_pk ON public.convocatoria USING btree (conv_id_convocatoria);


--
-- Name: domicilio_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX domicilio_pk ON public.domicilio USING btree (domi_id_domicilio);


--
-- Name: entidad_federativa_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX entidad_federativa_pk ON public.entidad_federativa USING btree (enfe_id_entidad_federativa);


--
-- Name: esta_asociada_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX esta_asociada_fk ON public.solicitud USING btree (soli_id_tipo_personal_academico);


--
-- Name: estado_documento_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX estado_documento_pk ON public.estado_documento USING btree (esdo_id_estado_documento);


--
-- Name: estado_solicitud_documento_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX estado_solicitud_documento_pk ON public.estado_solicitud_documento USING btree (esdo_id_estado_solicitud_docume);


--
-- Name: estado_solicitud_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX estado_solicitud_pk ON public.estado_solicitud USING btree (esso_id__estado_solicitud);


--
-- Name: evaluacion_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX evaluacion_pk ON public.evaluacion USING btree (eval_id_evaluacion);


--
-- Name: grado_academico_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX grado_academico_pk ON public.estudio_profesional USING btree (espr_id_estudio_profesional);


--
-- Name: institucion_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX institucion_pk ON public.institucion USING btree (inst_id_institucion);


--
-- Name: pago_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX pago_pk ON public.pago USING btree (pago_id_pago);


--
-- Name: persona_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX persona_pk ON public.persona USING btree (pers_id_persona);


--
-- Name: pertenece_a_area_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pertenece_a_area_fk ON public.solicitud USING btree (soli_id_area_certificacion);


--
-- Name: pertenece_a_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pertenece_a_fk ON public.persona USING btree (pers_id_institucion);


--
-- Name: privilegio_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX privilegio_pk ON public.privilegio USING btree (priv_id_privilegio);


--
-- Name: proporciona_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX proporciona_fk ON public.acta USING btree (acta_id_solicitud);


--
-- Name: puede_hacer_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX puede_hacer_fk ON public.solicitud USING btree (soli_id_persona);


--
-- Name: refrendo_certificacion_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX refrendo_certificacion_pk ON public.refrendo_certificado USING btree (rece_id_refrendo_certificacion);


--
-- Name: relationship_27_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_27_fk ON public.persona_estudio_profesional USING btree (pees_id_estuido_profesional);


--
-- Name: relationship_27_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX relationship_27_pk ON public.persona_estudio_profesional USING btree (pees_id_persona_estudio_profesi, pees_id_estuido_profesional, pees_id_persona);


--
-- Name: relationship_28_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_28_fk ON public.persona_estudio_profesional USING btree (pees_id_persona);


--
-- Name: relationship_31_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_31_fk ON public.convocatoria USING btree (conv_id_tipo_convocatoria);


--
-- Name: relationship_32_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_32_fk ON public.solicitud USING btree (soli_id_convocatoria);


--
-- Name: relationship_34_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_34_fk ON public.evaluacion USING btree (eval_id_solicitud);


--
-- Name: relationship_36_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_36_fk ON public.certificado USING btree (cert_id_evaluacion);


--
-- Name: relationship_37_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_37_fk ON public.refrendo_certificado USING btree (rece_id_evaluacion);


--
-- Name: relationship_38_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_38_fk ON public.refrendo_certificado USING btree (rece_id_certificado);


--
-- Name: relationship_39_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_39_fk ON public.solicitud_documento USING btree (socu_id_documento);


--
-- Name: relationship_40_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_40_fk ON public.estado_solicitud_documento USING btree (esdo_id_documentacion);


--
-- Name: relationship_41_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_41_fk ON public.estado_solicitud_documento USING btree (esdo_id_estado_documento);


--
-- Name: relationship_42_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX relationship_42_fk ON public.estado_solicitud USING btree (esso_id_c_estado_solicitud);


--
-- Name: rol_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX rol_pk ON public.rol USING btree (rol_id_rol);


--
-- Name: rol_privilegio2_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rol_privilegio2_fk ON public.rol_privilegio USING btree (ropr_id_privilegio);


--
-- Name: rol_privilegio_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX rol_privilegio_fk ON public.rol_privilegio USING btree (ropr_id_rol);


--
-- Name: rol_privilegio_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX rol_privilegio_pk ON public.rol_privilegio USING btree (ropr_id_rol_privilegio);


--
-- Name: se_compone_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX se_compone_fk ON public.colonia USING btree (colo_id_alcaldia);


--
-- Name: se_encuentra_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX se_encuentra_fk ON public.domicilio USING btree (domi_id_entidad_federativa);


--
-- Name: sede_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX sede_pk ON public.sede USING btree (sede_id_sede);


--
-- Name: solicitud_documento_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX solicitud_documento_pk ON public.solicitud_documento USING btree (socu_id_documentacion);


--
-- Name: solicitud_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX solicitud_pk ON public.solicitud USING btree (soli_id_solicitud);


--
-- Name: tiene_as_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tiene_as_fk ON public.solicitud_documento USING btree (socu_id_solicitud);


--
-- Name: tiene_contacto_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tiene_contacto_fk ON public.comunicacion USING btree (comu_id_persona);


--
-- Name: tiene_dom_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tiene_dom_fk ON public.domicilio USING btree (domi_id_persona);


--
-- Name: tiene_rol_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tiene_rol_fk ON public.usuario USING btree (usua_id_rol);


--
-- Name: tiene_sede_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tiene_sede_fk ON public.sede USING btree (inst_id_institucion);


--
-- Name: tiene_usuario2_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tiene_usuario2_fk ON public.usuario USING btree (usua_id_persona);


--
-- Name: tipo_comunicacion_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX tipo_comunicacion_pk ON public.tipo_comunicacion USING btree (tico_id_tipo_comunicacion);


--
-- Name: tipo_convocatoria_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX tipo_convocatoria_pk ON public.tipo_convocatoria USING btree (tico_id_tipo_convocatoria);


--
-- Name: tipo_personal_academico_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX tipo_personal_academico_pk ON public.tipo_personal_academico USING btree (tipa_id_tipo_personal_academico);


--
-- Name: usuario_pk; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX usuario_pk ON public.usuario USING btree (usua_id_usuario);


--
-- Name: acta fk_acta_proporcio_solicitu; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.acta
    ADD CONSTRAINT fk_acta_proporcio_solicitu FOREIGN KEY (acta_id_solicitud) REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: alcaldia_municipio fk_alcaldia_contiene_entidad_; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.alcaldia_municipio
    ADD CONSTRAINT fk_alcaldia_contiene_entidad_ FOREIGN KEY (almu_id_entidad_federativa) REFERENCES public.entidad_federativa(enfe_id_entidad_federativa) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: certificado fk_certific_relations_evaluaci; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certificado
    ADD CONSTRAINT fk_certific_relations_evaluaci FOREIGN KEY (cert_id_evaluacion) REFERENCES public.evaluacion(eval_id_evaluacion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: colonia fk_colonia_se_compon_alcaldia; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.colonia
    ADD CONSTRAINT fk_colonia_se_compon_alcaldia FOREIGN KEY (colo_id_alcaldia) REFERENCES public.alcaldia_municipio(almu_id_alcaldia) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: comunicacion fk_comunica_clasifica_tipo_com; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.comunicacion
    ADD CONSTRAINT fk_comunica_clasifica_tipo_com FOREIGN KEY (comu_id_tipo_comunicacion) REFERENCES public.tipo_comunicacion(tico_id_tipo_comunicacion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: comunicacion fk_comunica_tiene_con_persona; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.comunicacion
    ADD CONSTRAINT fk_comunica_tiene_con_persona FOREIGN KEY (comu_id_persona) REFERENCES public.persona(pers_id_persona) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: convocatoria fk_convocat_relations_tipo_con; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.convocatoria
    ADD CONSTRAINT fk_convocat_relations_tipo_con FOREIGN KEY (conv_id_tipo_convocatoria) REFERENCES public.tipo_convocatoria(tico_id_tipo_convocatoria) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: convocatoria fk_convocatoria_certificacion; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.convocatoria
    ADD CONSTRAINT fk_convocatoria_certificacion FOREIGN KEY (conv_id_certificacion) REFERENCES public.certificacion(certi_id_certificacion);


--
-- Name: dictamen fk_dictamen_reference_evaluaci; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dictamen
    ADD CONSTRAINT fk_dictamen_reference_evaluaci FOREIGN KEY (dict_id_evaluacion) REFERENCES public.evaluacion(eval_id_evaluacion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: dictamen fk_dictamen_reference_tipo_dic; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.dictamen
    ADD CONSTRAINT fk_dictamen_reference_tipo_dic FOREIGN KEY (dict_id_tipo_dictamen) REFERENCES public.tipo_dictamen(tidi_id_tipo_dictamen) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: domicilio fk_domicili_se_encuen_entidad_; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domicilio
    ADD CONSTRAINT fk_domicili_se_encuen_entidad_ FOREIGN KEY (domi_id_entidad_federativa) REFERENCES public.entidad_federativa(enfe_id_entidad_federativa) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: domicilio fk_domicili_tiene_dom_persona; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.domicilio
    ADD CONSTRAINT fk_domicili_tiene_dom_persona FOREIGN KEY (domi_id_persona) REFERENCES public.persona(pers_id_persona) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: estado_solicitud fk_estado_s_reference_solicitu; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud
    ADD CONSTRAINT fk_estado_s_reference_solicitu FOREIGN KEY (esso_id_solicitud) REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: estado_solicitud fk_estado_s_relations_c_estado; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud
    ADD CONSTRAINT fk_estado_s_relations_c_estado FOREIGN KEY (esso_id_c_estado_solicitud) REFERENCES public.c_estado_solicitud(ceso_id_c_estado_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: estado_solicitud_documento fk_estado_s_relations_estado_d; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud_documento
    ADD CONSTRAINT fk_estado_s_relations_estado_d FOREIGN KEY (esdo_id_estado_documento) REFERENCES public.estado_documento(esdo_id_estado_documento) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: estado_solicitud_documento fk_estado_s_relations_solicitu; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estado_solicitud_documento
    ADD CONSTRAINT fk_estado_s_relations_solicitu FOREIGN KEY (esdo_id_documentacion) REFERENCES public.solicitud_documento(socu_id_documentacion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: estudio_profesional fk_estudio__reference_nivel_pr; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estudio_profesional
    ADD CONSTRAINT fk_estudio__reference_nivel_pr FOREIGN KEY (espr_id_nivel_profesional) REFERENCES public.nivel_profesional(nipr_id_nivel_profesional) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: estudio_profesional fk_estudio_area_certificacion; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.estudio_profesional
    ADD CONSTRAINT fk_estudio_area_certificacion FOREIGN KEY (espr_id_area_certificacion) REFERENCES public.area_certificacion(area_id_area_certificacion);


--
-- Name: evaluacion fk_evaluaci_relations_solicitu; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.evaluacion
    ADD CONSTRAINT fk_evaluaci_relations_solicitu FOREIGN KEY (eval_id_solicitud) REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: pago fk_pago_reference_solicitu; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pago
    ADD CONSTRAINT fk_pago_reference_solicitu FOREIGN KEY (pago_id_solicitud) REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: persona_estudio_profesional fk_persona__relations_estudio_; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona_estudio_profesional
    ADD CONSTRAINT fk_persona__relations_estudio_ FOREIGN KEY (pees_id_estuido_profesional) REFERENCES public.estudio_profesional(espr_id_estudio_profesional) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: persona_estudio_profesional fk_persona__relations_persona; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona_estudio_profesional
    ADD CONSTRAINT fk_persona__relations_persona FOREIGN KEY (pees_id_persona) REFERENCES public.persona(pers_id_persona) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: persona fk_persona_organismo_accede_certificacion; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona
    ADD CONSTRAINT fk_persona_organismo_accede_certificacion FOREIGN KEY (pers_id_organismo_accede_certificacion) REFERENCES public.organismo_accede_certificacion(orac_id_organismo_accede_certificacion);


--
-- Name: persona fk_persona_pertenece_instituc; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persona
    ADD CONSTRAINT fk_persona_pertenece_instituc FOREIGN KEY (pers_id_institucion) REFERENCES public.institucion(inst_id_institucion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: refrendo_certificado fk_refrendo_relations_certific; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refrendo_certificado
    ADD CONSTRAINT fk_refrendo_relations_certific FOREIGN KEY (rece_id_certificado) REFERENCES public.certificado(cert_id_certificado) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: refrendo_certificado fk_refrendo_relations_evaluaci; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.refrendo_certificado
    ADD CONSTRAINT fk_refrendo_relations_evaluaci FOREIGN KEY (rece_id_evaluacion) REFERENCES public.evaluacion(eval_id_evaluacion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: rol_privilegio fk_rol_priv_rol_privi_privileg; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_privilegio
    ADD CONSTRAINT fk_rol_priv_rol_privi_privileg FOREIGN KEY (ropr_id_privilegio) REFERENCES public.privilegio(priv_id_privilegio) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: rol_privilegio fk_rol_priv_rol_privi_rol; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rol_privilegio
    ADD CONSTRAINT fk_rol_priv_rol_privi_rol FOREIGN KEY (ropr_id_rol) REFERENCES public.rol(rol_id_rol) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: sede fk_sede_tiene_sed_instituc; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sede
    ADD CONSTRAINT fk_sede_tiene_sed_instituc FOREIGN KEY (inst_id_institucion) REFERENCES public.institucion(inst_id_institucion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud fk_solicitu_esta_asoc_tipo_per; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT fk_solicitu_esta_asoc_tipo_per FOREIGN KEY (soli_id_tipo_personal_academico) REFERENCES public.tipo_personal_academico(tipa_id_tipo_personal_academico) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud fk_solicitu_pertenece_area_cer; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT fk_solicitu_pertenece_area_cer FOREIGN KEY (soli_id_area_certificacion) REFERENCES public.area_certificacion(area_id_area_certificacion) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud fk_solicitu_puede_hac_persona; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT fk_solicitu_puede_hac_persona FOREIGN KEY (soli_id_persona) REFERENCES public.persona(pers_id_persona) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud fk_solicitu_relations_convocat; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT fk_solicitu_relations_convocat FOREIGN KEY (soli_id_convocatoria) REFERENCES public.convocatoria(conv_id_convocatoria) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud_documento fk_solicitu_relations_document; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud_documento
    ADD CONSTRAINT fk_solicitu_relations_document FOREIGN KEY (socu_id_documento) REFERENCES public.documento(docu_id_documento) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud fk_solicitu_tiene_art_articulo; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT fk_solicitu_tiene_art_articulo FOREIGN KEY (soli_id_articulo) REFERENCES public.articulo_subindice(arce_id_articulo) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: solicitud_documento fk_solicitu_tiene_as_solicitu; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.solicitud_documento
    ADD CONSTRAINT fk_solicitu_tiene_as_solicitu FOREIGN KEY (socu_id_solicitud) REFERENCES public.solicitud(soli_id_solicitud) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: usuario fk_usuario_tiene_rol_rol; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario
    ADD CONSTRAINT fk_usuario_tiene_rol_rol FOREIGN KEY (usua_id_rol) REFERENCES public.rol(rol_id_rol) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- Name: usuario fk_usuario_tiene_usu_persona; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.usuario
    ADD CONSTRAINT fk_usuario_tiene_usu_persona FOREIGN KEY (usua_id_persona) REFERENCES public.persona(pers_id_persona) ON UPDATE RESTRICT ON DELETE RESTRICT;


--
-- PostgreSQL database dump complete
--

\unrestrict EJkWMH8GIPW7UwNGm2FzKu4ADdKEh0H75imsC6hcjYAsJA4HYmze0sDA68Fhg2r

