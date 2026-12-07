# Parches locales recuperados — referencia de reconstrucción

No ejecutar a ciegas. Son fragmentos de comandos que se aplicaron durante las pruebas, recuperados de la salida de terminal. Validar diferencias y adaptar a la base actual. No forman parte del código ejecutable ni del TAR. Los snapshots pueden corresponder a distintos momentos; aplicar únicamente las diferencias faltantes. No activar la confirmación hasta cerrar la notificación interna.

## ConsultaRefrendo: validarCertificadoVigente y compatibilidad

```python
from pathlib import Path

p = Path("app/Services/Anfeca/ConsultaRefrendo.php")

s = p.read_text()

if "validarCertificadoVigente(" in s:
    raise RuntimeError("El ajuste ya esta incorporado")

def cambiar(a, b):
    global s

    if s.count(a) != 1:
        raise RuntimeError(
            "No se identifica el bloque: " + a[:100]
        )

    s = s.replace(a, b, 1)

# Incorporar la consulta vigente sin sustituir
# todavia la validacion historica existente.

marca = """    /** Antecedentes de la persona en la certificación (pantalla de selección). */"""

cambiar(
    marca,
    """    /**
     * Certificado operativo acreditado.
     *
     * Los años y folios vigentes proceden de PostgreSQL.
     * El histórico se conserva como fuente de identidad
     * y antecedentes originales.
     *
     * No genera registros ni modifica solicitudes.
     */
    public function validarCertificadoVigente(
        int $usuario,
        string $certificacion,
        string $numero
    ): ?Fluent {
        $datos = app(
            ConsultaAntecedentesVigentes::class
        )->consultar(
            $usuario,
            $certificacion,
            $numero
        );

        if (!$datos) {
            return null;
        }

        return new Fluent([
            'id' => $datos['certificado_id'],
            'certificado_operativo_id' =>
                $datos['certificado_id'],
            'numero_certificado' =>
                $datos['folio_vigente'],
            'folio_historico' =>
                $datos['folio_original'],
            'certificacion' =>
                $datos['certificacion'],
            'area_certificacion' =>
                $datos['area_certificacion'],
            'primera_vez' =>
                $datos['primera_vez'],
            'refrendos_operativos' =>
                $datos['refrendos'],
            'vigencia_operativa' =>
                $datos['vigencia'],
            'origen' => 'operativo'
        ]);
    }

""" + marca
)

# Conservar compatibilidad con certificados historicos.
# Los operativos no quedan limitados artificialmente
# al numero de refrendos historicos configurado.

cambiar(
    """    public function refrendos(Fluent $certificado): array
    {
        $lista = [];""",
    """    public function refrendos(Fluent $certificado): array
    {
        if ($certificado->origen === 'operativo') {
            return $certificado->refrendos_operativos ?? [];
        }

        $lista = [];"""
)

# Reutilizar el calculo operativo ya validado.

cambiar(
    """    public function verificarVigenciaRefrendo(Fluent $certificado): array
    {
        $ultimoAnio""",
    """    public function verificarVigenciaRefrendo(Fluent $certificado): array
    {
        if ($certificado->origen === 'operativo') {
            return $certificado->vigencia_operativa;
        }

        $ultimoAnio"""
)

p.write_text(s)

print("OK: CONSULTA OPERATIVA INCORPORADA")
print("OK: COMPATIBILIDAD HISTORICA CONSERVADA")
print("OK: CALCULO DE VIGENCIA CENTRALIZADO")
```

## ConsultaRefrendo: resolverParaTramite

```python
from pathlib import Path

p = Path("app/Services/Anfeca/ConsultaRefrendo.php")
s = p.read_text()

if "resolverParaTramite(" in s:
    raise RuntimeError("El ajuste ya esta incorporado")

marca = """    /** Antecedentes de la persona en la certificación (pantalla de selección). */"""

if s.count(marca) != 1:
    raise RuntimeError("Punto de integracion no localizado")

nuevo = """    /**
     * Resuelve antecedentes para un tramite de refrendo.
     *
     * Prioridad: informacion operativa acreditada.
     * El historico no sustituye correcciones existentes.
     * No realiza escrituras ni crea solicitudes.
     */
    public function resolverParaTramite(
        int $usuario,
        string $certificacion,
        string $folio
    ): array {

        $folio = trim($folio);

        $resultado = [
            'estado' => 'no_verificado',
            'certificado' => null,
            'origen' => null
        ];

        if (
            !preg_match('/^[0-9]{1,7}$/D', $folio)
            || ltrim($folio, '0') === ''
        ) {
            return $resultado;
        }

        $cuenta = Cuenta::find($usuario);

        if (
            !$cuenta
            || $cuenta->rol !== Cuenta::ROL_SOLICITANTE
            || !$cuenta->datosAutorizados()
        ) {
            return $resultado;
        }

        $vigente = $this->validarCertificadoVigente(
            $usuario,
            $certificacion,
            $folio
        );

        if ($vigente) {

            return [
                'estado' => 'verificado',
                'certificado' => $vigente,
                'origen' => 'operativo'
            ];
        }

        $historico = $this->validarCertificadoAnterior(
            $usuario,
            $certificacion,
            $folio
        );

        if (!$historico) {
            return $resultado;
        }

        $procedencia = app(
            ProcedenciaCertificados::class
        );

        $relacion = $procedencia->resolverFolio($folio);

        $claves = array_unique([
            ltrim($folio, '0'),
            ltrim($relacion['operativo'], '0')
        ]);

        $existeOperativo = DB::table('certificado')
            ->whereIn(
                DB::raw("ltrim(cert_folio, '0')"),
                $claves
            )->exists();

        // No regresar al historico si existe un
        // certificado operativo que requiere conciliacion.

        if (
            $existeOperativo
            || $relacion['operativo'] !== $folio
        ) {
            return [
                'estado' => 'requiere_conciliacion',
                'certificado' => null,
                'origen' => null
            ];
        }

        // Si existen antecedentes operativos sin
        // procedencia acreditada, no asumir que el
        // folio historico nunca fue transferido.

        $sinEvaluacion = DB::table('certificado')
            ->whereNull('cert_id_evaluacion')
            ->pluck('cert_id_certificado');

        foreach ($sinEvaluacion as $id) {

            if (!$procedencia->consultar((int) $id)) {

                return [
                    'estado' => 'requiere_conciliacion',
                    'certificado' => null,
                    'origen' => null
                ];
            }
        }

        // Antecedente valido pendiente de transferencia.
        // No constituye autorizacion de un nuevo refrendo.

        return [
            'estado' => 'pendiente_transferencia',
            'certificado' => $historico,
            'origen' => 'historico'
        ];
    }

"""

s = s.replace(marca, nuevo + marca, 1)

p.write_text(s)

print("OK: RESOLUCION CENTRALIZADA INCORPORADA")
```

## TransferenciaAntecedentes: prepararIndividual

```python
from pathlib import Path

p = Path("app/Services/Anfeca/TransferenciaAntecedentes.php")
s = p.read_text()

if "PREPARACION_INDIVIDUAL_V1" in s:
    raise RuntimeError("Ajuste ya incorporado")

posicion = s.rfind("}")

metodo = r"""
    /**
     * PREPARACION_INDIVIDUAL_V1
     *
     * Examina exclusivamente los antecedentes del
     * solicitante autorizado.
     *
     * No modifica PostgreSQL ni genera archivos.
     */
    public function prepararIndividual(int $usuario): array
    {
        $cuenta = Cuenta::find($usuario);

        if (
            !$cuenta
            || $cuenta->rol !== Cuenta::ROL_SOLICITANTE
            || !$cuenta->datosAutorizados()
        ) {
            return [
                'estado' => 'no_autorizado',
                'antecedentes' => []
            ];
        }

        $persona = DB::table('persona')
            ->where(
                'pers_id_persona',
                $cuenta->usua_id_persona
            )
            ->where('pers_activo', true)
            ->first();

        if (!$persona) {
            return [
                'estado' => 'no_autorizado',
                'antecedentes' => []
            ];
        }

        $registros = $this->preparar($usuario);

        if ($registros === []) {
            return [
                'estado' => 'sin_antecedentes',
                'antecedentes' => []
            ];
        }

        $consulta = app(ConsultaRefrendo::class);

        $resultado = [];
        $folios = [];

        foreach ($registros as $registro) {

            $folio = (string) $registro['folio'];

            if (
                (int) $registro['persona_id']
                    !== (int) $persona->pers_id_persona
                || !preg_match('/^[0-9]{1,7}$/D', $folio)
                || ltrim($folio, '0') === ''
            ) {
                throw new \RuntimeException(
                    'ANTECEDENTE INCONSISTENTE'
                );
            }

            $clave = ltrim($folio, '0');

            if (isset($folios[$clave])) {
                throw new \RuntimeException(
                    'FOLIO DUPLICADO'
                );
            }

            $folios[$clave] = true;

            $resolucion = $consulta->resolverParaTramite(
                $usuario,
                'ANFECA',
                $folio
            );

            $certificado = $resolucion['certificado'];

            $estado = $resolucion['estado'];

            if (
                $estado === 'pendiente_transferencia'
                && !$registro['apto_preliminar']
            ) {
                $estado = 'requiere_revision';
            }

            $resultado[] = [
                'folio' => $folio,
                'estado' => $estado,
                'persona_id' =>
                    (int) $persona->pers_id_persona,

                'certificado_id' =>
                    $resolucion['origen'] === 'operativo'
                    ? $certificado->certificado_operativo_id
                    : null,

                'folio_vigente' =>
                    $certificado?->numero_certificado,

                'origen' => $resolucion['origen'],

                'vigencia' =>
                    $resolucion['origen'] === 'operativo'
                    ? $consulta->verificarVigenciaRefrendo(
                        $certificado
                    )
                    : $registro['vigencia'],

                'observaciones' =>
                    $registro['observaciones']
            ];
        }

        return [
            'estado' => 'procesado',
            'antecedentes' => $resultado
        ];
    }

"""

s = s[:posicion] + metodo + s[posicion:]

p.write_text(s)

print("OK: PREPARACION INDIVIDUAL INCORPORADA")
```

## TransferenciaAntecedentes: paraCertificacion

```python
from pathlib import Path

p = Path("app/Services/Anfeca/TransferenciaAntecedentes.php")
s = p.read_text()

if "ANTECEDENTES_CERTIFICACION_V1" in s:
    raise RuntimeError("Ajuste ya incorporado")

posicion = s.rfind("}")

metodo = r"""
    /**
     * ANTECEDENTES_CERTIFICACION_V1
     *
     * Informacion disponible para la pantalla
     * de certificacion del solicitante.
     *
     * No autoriza refrendos ni genera solicitudes.
     * No modifica los antecedentes originales.
     */
    public function paraCertificacion(int $usuario): array
    {
        $resultado = $this->prepararIndividual($usuario);

        $respuesta = [
            'estado' => $resultado['estado'],
            'antecedentes' => [],
            'requiere_revision' => false
        ];

        foreach ($resultado['antecedentes'] as $registro) {

            $verificado =
                $registro['estado'] === 'verificado'
                && $registro['origen'] === 'operativo';

            if (!$verificado) {
                $respuesta['requiere_revision'] = true;
            }

            $respuesta['antecedentes'][] = [
                'folio' => $registro['folio_vigente']
                    ?? $registro['folio'],

                'estado' => $registro['estado'],

                'verificado' => $verificado,

                'elegible' => $verificado
                    && ($registro['vigencia']['elegible']
                        ?? false),

                'proximo_anio' => $verificado
                    ? $registro['vigencia']['proximo_anio']
                    : null,

                'refrendo_correspondiente' => $verificado
                    ? $registro['vigencia']['refrendo_correspondiente']
                    : null
            ];
        }

        return $respuesta;
    }

"""

s = s[:posicion] + metodo + s[posicion:]

p.write_text(s)

print("OK: DATOS PARA CERTIFICACION PREPARADOS")
```

## SeleccionCertificacion.vue: confirmación centrada

```python
from pathlib import Path

p = Path("resources/js/components/SeleccionCertificacion.vue")
s = p.read_text()

if "ANFECA_CONFIRMACION_CENTRADA_V1" in s:
    raise RuntimeError("Ajuste ya incorporado")

def cambiar(a, b):
    global s
    if s.count(a) != 1:
        raise RuntimeError("Punto no localizado: " + a[:100])
    s = s.replace(a, b, 1)

marca = "const historialConsultado = ref(null);"

cambiar(marca, marca + """

// ANFECA_CONFIRMACION_CENTRADA_V1
const confirmacionAntecedentes = ref('');
const observacionAntecedentes = ref('');

const mostrarConfirmacionAntecedentes = computed(() => {
    return historialConsultado.value !== null
        && historialConsultado.value.certificacion === formulario.certificacion
        && historialConsultado.value.confirmacion_habilitada === true;
});

watch(historialConsultado, () => {
    confirmacionAntecedentes.value = '';
    observacionAntecedentes.value = '';
}, { flush: 'sync' });

watch(confirmacionAntecedentes, (valor) => {
    if (valor !== 'no') {
        observacionAntecedentes.value = '';
    }
});
""")

marca = """        </section>
    </div>
</template>"""

nuevo = """        </section>

        <!-- Confirmacion centrada exclusivamente para refrendo -->
        <section
            v-if="mostrarConfirmacionAntecedentes"
            class="anfeca-confirmacion-antecedentes"
            aria-labelledby="pregunta-confirmacion-antecedentes"
        >
            <p id="pregunta-confirmacion-antecedentes">
                ¿La información de certificación que se presenta es correcta?
            </p>

            <div
                class="anfeca-confirmacion-opciones"
                role="radiogroup"
                aria-labelledby="pregunta-confirmacion-antecedentes"
            >
                <label>
                    <input
                        v-model="confirmacionAntecedentes"
                        type="radio"
                        name="confirmacion_antecedentes"
                        value="si"
                        required
                    >
                    Sí
                </label>

                <label>
                    <input
                        v-model="confirmacionAntecedentes"
                        type="radio"
                        name="confirmacion_antecedentes"
                        value="no"
                        required
                    >
                    No
                </label>
            </div>

            <div
                v-if="confirmacionAntecedentes === 'no'"
                class="anfeca-confirmacion-observacion"
            >
                <label for="observacion_antecedentes">
                    Indique la información que requiere corrección.
                </label>

                <textarea
                    id="observacion_antecedentes"
                    name="observacion_antecedentes"
                    v-model="observacionAntecedentes"
                    maxlength="300"
                    rows="3"
                    required
                    placeholder="Escriba su observación..."
                ></textarea>

                <small class="anfeca-confirmacion-contador">
                    {{ observacionAntecedentes.length }}/300
                </small>
            </div>

            <p
                v-if="confirmacionAntecedentes === 'si'"
                class="anfeca-confirmacion-correcta"
                role="status"
            >
                Información confirmada.
            </p>
        </section>

    </div>
</template>"""

cambiar(marca, nuevo)

marca = "<style scoped>"

cambiar(marca, marca + """

.anfeca-confirmacion-antecedentes {
    grid-column: 1 / -1;
    box-sizing: border-box;
    width: min(100%, 620px);
    margin: 18px auto 12px;
    padding: 12px 18px;
    border: 1px solid #d9d9d9;
    border-radius: 6px;
    background: #f8f8f8;
    text-align: center;
    font-size: 13px;
    justify-self: center;
}

.anfeca-confirmacion-antecedentes > p {
    margin: 0 0 8px;
    font-weight: 600;
}

.anfeca-confirmacion-opciones {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 32px;
}

.anfeca-confirmacion-opciones label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}

.anfeca-confirmacion-opciones input {
    width: auto;
    margin: 0;
    accent-color: #a90000;
}

.anfeca-confirmacion-observacion {
    width: 100%;
    margin: 12px auto 0;
}

.anfeca-confirmacion-observacion label {
    display: block;
    margin-bottom: 6px;
}

.anfeca-confirmacion-observacion textarea {
    box-sizing: border-box;
    width: 100%;
    min-height: 65px;
    padding: 8px;
    border: 1px solid #bbb;
    border-radius: 5px;
    font: inherit;
    resize: vertical;
}

.anfeca-confirmacion-contador {
    display: block;
    text-align: right;
    color: #666;
    font-size: 11px;
}

.anfeca-confirmacion-antecedentes
.anfeca-confirmacion-correcta {
    margin: 8px 0 0;
    color: #166534;
    font-size: 12px;
}

""")

p.write_text(s)

print("OK: COMPONENTE VUE PREPARADO")
print("OK: CONFIRMACION CENTRADA")
print("OK: ESTILOS LOCALES")
print("OK: SIN CAMBIOS EN CSS GLOBAL")
```

## DatoRefrendoController y vista: modo consulta

```python
from pathlib import Path

p = Path("app/Http/Controllers/DatoRefrendoController.php")
s = p.read_text()

if "REFRENDO_SOLO_CONSULTA_V1" in s:
    raise RuntimeError("Ajuste ya incorporado")

original = """                return redirect()->route('registro.completado');"""

nuevo = r"""                // REFRENDO_SOLO_CONSULTA_V1
                // El envio bloquea la edicion, no la consulta.

                $numeros = DB::table('refrendo_certificado as r')
                    ->join(
                        'evaluacion as e',
                        'e.eval_id_evaluacion',
                        '=',
                        'r.rece_id_evaluacion'
                    )
                    ->where(
                        'e.eval_id_solicitud',
                        $enviada->id
                    )
                    ->pluck('r.rece_numero_refrendo');

                $numero = $numeros->count() === 1
                    ? (int) $numeros->first()
                    : null;

                $datos = $enviada->refrendoRegistrado
                    ? [
                        'aplica_articulo_14' =>
                            $enviada->articulo14,

                        'inciso_articulo_14' =>
                            $enviada->articulo14
                                ? $enviada->inciso
                                : null
                    ]
                    : [];

                $incisos = \App\Services\Anfeca\Catalogo
                    ::incisosDisponibles();

                // Conservar la opcion autorizada incluso
                // si posteriormente cambio el catalogo.

                if (
                    $enviada->inciso
                    && !in_array(
                        $enviada->inciso,
                        $incisos,
                        true
                    )
                ) {
                    $incisos[] = $enviada->inciso;
                }

                return view('registro.refrendo', [
                    'incisos' => $incisos,

                    'solicitud' => $enviada,

                    'datosRefrendo' => $datos,

                    'datosAutomaticos' => [
                        'refrendo_actual' =>
                            $numero ?? 'Pendiente de acreditar',

                        'numero_refrendo_asignado' =>
                            $numero
                    ],

                    'consulta' => true
                ]);"""

if s.count(original) != 1:
    raise RuntimeError("Redireccion anterior no localizada")

s = s.replace(original, nuevo, 1)

p.write_text(s)

v = Path("resources/views/registro/refrendo.blade.php")
t = v.read_text()

def cambiar(a, b):
    global t
    if t.count(a) != 1:
        raise RuntimeError(
            "Bloque de vista no localizado: " + a[:90]
        )
    t = t.replace(a, b, 1)

cambiar(
    'data-descripcion="Complete la información correspondiente a su solicitud de refrendo de certificación."',
    """data-descripcion="{{ ($consulta ?? false)
                    ? 'Consulte la información de refrendo de su solicitud enviada.'
                    : 'Complete la información correspondiente a su solicitud de refrendo de certificación.' }}" """
)

marca = """                <div id="vue-datos-refrendo" """

# Localizar apertura independientemente de espacios.
marca = '<div id="vue-datos-refrendo"'

cambiar(
    marca,
    """<fieldset
                    @disabled($consulta ?? false)
                    style="border:0;margin:0;padding:0;min-width:0;width:100%"
                >
                """ + marca
)

marca = """                <div class="botones">"""

cambiar(
    marca,
    """                </fieldset>

""" + marca
)

original = """                    @else
                        <button type="submit" class="boton">
                            Siguiente
                        </button>
                    @endif"""

nuevo = """                    @elseif($consulta ?? false)
                        <a href="{{ route('registro.formacion') }}"
                           class="boton">
                            Siguiente
                        </a>
                    @else
                        <button type="submit" class="boton">
                            Siguiente
                        </button>
                    @endif"""

cambiar(original, nuevo)

original = """                  @if(request()->is('preview/*'))
                      onsubmit="return false;"
                  @endif>"""

nuevo = """                  @if(request()->is('preview/*') || ($consulta ?? false))
                      onsubmit="return false;"
                  @endif>"""

cambiar(original, nuevo)

v.write_text(t)

print("OK: MODO CONSULTA INCORPORADO")
print("OK: CAMPOS BLOQUEADOS EN SOLICITUD ENVIADA")
print("OK: NAVEGACION ORIGINAL CONSERVADA")
print("OK: COMPONENTES VUE SIN CAMBIOS")
```

## DatoRefrendoController: número solicitado

```python
from pathlib import Path

p = Path("app/Http/Controllers/DatoRefrendoController.php")
s = p.read_text()

if "NUMERO_REFRENDO_SOLICITADO_V1" in s:
    raise RuntimeError("Ajuste ya incorporado")

original = """                $numero = $numeros->count() === 1
                    ? (int) $numeros->first()
                    : null;"""

nuevo = r"""                // NUMERO_REFRENDO_SOLICITADO_V1
                // Distinguir el numero solicitado del otorgado.

                $numeroAsignado = $numeros->count() === 1
                    ? (int) $numeros->first()
                    : null;

                $numero = $numeroAsignado;

                $origenNumero = $numeroAsignado !== null
                    ? 'asignado'
                    : 'requiere_revision';

                if ($numeros->isEmpty()) {

                    $usuario = (int) $request->user()->id;

                    $certificacion =
                        (string) $enviada->certificacion;

                    $folio =
                        (string) $enviada->numero_certificado;

                    $historico = $this->refrendo
                        ->validarCertificadoAnterior(
                            $usuario,
                            $certificacion,
                            $folio
                        );

                    $resolucion = $this->refrendo
                        ->resolverParaTramite(
                            $usuario,
                            $certificacion,
                            $folio
                        );

                    if (
                        $historico
                        && $resolucion['estado'] === 'verificado'
                        && $resolucion['certificado']
                    ) {

                        $datosHistoricos = $this->refrendo
                            ->obtenerDatosRefrendo($historico);

                        $datosOperativos = $this->refrendo
                            ->obtenerDatosRefrendo(
                                $resolucion['certificado']
                            );

                        $numeroHistorico = (int)
                            $datosHistoricos['refrendo_actual'];

                        $numeroOperativo = (int)
                            $datosOperativos['refrendo_actual'];

                        if (
                            $numeroHistorico > 0
                            && $numeroHistorico === $numeroOperativo
                        ) {
                            $numero = $numeroOperativo;

                            $origenNumero =
                                'solicitado_calculado';
                        }
                    }
                }"""

if s.count(original) != 1:
    raise RuntimeError("Bloque de numeracion no localizado")

s = s.replace(original, nuevo, 1)

original = """                        'refrendo_actual' =>
                            $numero ?? 'Pendiente de acreditar',

                        'numero_refrendo_asignado' =>
                            $numero"""

nuevo = """                        'refrendo_actual' =>
                            $numero ?? 'Requiere revisión',

                        'numero_refrendo_asignado' =>
                            $numeroAsignado,

                        'origen_numero_refrendo' =>
                            $origenNumero"""

if s.count(original) != 1:
    raise RuntimeError("Datos automaticos no localizados")

s = s.replace(original, nuevo, 1)

p.write_text(s)

print("OK: NUMERO SOLICITADO Y ASIGNADO DIFERENCIADOS")
print("OK: CONSULTA SIN EXIGIR EVALUACION")
print("OK: SIN MODIFICAR SOLICITUDES")
```

