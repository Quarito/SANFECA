# Validación final del envío: parches recuperados

Referencias de reconstrucción, no ejecutar sin revisar. Aplicar V1 y V2 sobre el snapshot de RegistroCompletadoController, en ese orden.

## V1

```python
from pathlib import Path

p = Path("app/Http/Controllers/RegistroCompletadoController.php")
s = p.read_text()

if "ENVIO_REFRENDO_OPERATIVO_V1" in s:
    raise RuntimeError("Ajuste ya incorporado")

def cambiar(a, b):
    global s
    if s.count(a) != 1:
        raise RuntimeError(
            "Bloque original no localizado: " + a[:90]
        )
    s = s.replace(a, b, 1)

marca = """    private function dentroDePlazo(int $solicitud): bool"""

metodo = r"""    /**
     * ENVIO_REFRENDO_OPERATIVO_V1
     *
     * Validacion de antecedentes vigentes.
     * No modifica solicitudes ni certificados.
     */
    private function antecedentesVigentesParaEnvio(
        int $usuario,
        string $tipo,
        string $certificacion,
        string $folio,
        string $area
    ): bool {

        if ($tipo === 'inicial') {
            return true;
        }

        if ($tipo !== 'refrendo') {
            return false;
        }

        $consulta = app(
            \App\Services\Anfeca\ConsultaRefrendo::class
        );

        $resultado = $consulta->resolverParaTramite(
            $usuario,
            $certificacion,
            $folio
        );

        $certificado = $resultado['certificado'];

        if (
            $resultado['estado'] !== 'verificado'
            || !$certificado
        ) {
            return false;
        }

        if (
            (string) $certificado->numero_certificado
            !== $folio
        ) {
            return false;
        }

        $areaHistorica =
            \App\Services\Anfeca\Catalogo::areaHistorica(
                $certificado->area_certificacion
            );

        if (
            !$areaHistorica
            || (string) $areaHistorica !== $area
        ) {
            return false;
        }

        $vigencia = $consulta
            ->verificarVigenciaRefrendo($certificado);

        return ($vigencia['valido'] ?? false)
            && ($vigencia['elegible'] ?? false);
    }

"""

cambiar(marca, metodo + marca)

marca = """        return $resultado;
    }

"""

nuevo = r"""        if (
            config(
                'anfeca_8088.consulta_operativa_refrendo',
                false
            )
            && $solicitud->estado === 'borrador'
            && $solicitud->tipo_tramite === 'refrendo'
        ) {
            $resultado['refrendo'] =
                $resultado['refrendo']
                && $this->antecedentesVigentesParaEnvio(
                    (int) $solicitud->user_id,
                    (string) $solicitud->tipo_tramite,
                    (string) $solicitud->certificacion,
                    (string) $solicitud->numero_certificado,
                    (string) $solicitud->area_certificacion
                );
        }


""" + marca

cambiar(marca, nuevo)

original = """        $envioRealizado = DB::transaction(function () use ($solicitud) {
            $actual = $this->tramites->bloquear($solicitud->id);"""

nuevo = r"""        $operativo = config(
            'anfeca_8088.consulta_operativa_refrendo',
            false
        ) && $solicitud->tipo_tramite === 'refrendo';

        $usuario = (int) $request->user()->id;
        $persona = (int) $request->user()->usua_id_persona;

        $envioRealizado = DB::transaction(function () use (
            $solicitud,
            $operativo,
            $usuario,
            $persona
        ) {

            if ($operativo) {

                DB::selectOne(
                    'SELECT pg_advisory_xact_lock(1062027, -13)'
                );

                $titular = DB::table('persona')
                    ->where('pers_id_persona', $persona)
                    ->where('pers_activo', true)
                    ->lockForUpdate()
                    ->first();

                abort_unless($titular, 403);
            }

            $actual = $this->tramites->bloquear($solicitud->id);"""

cambiar(original, nuevo)

marca = """            if (in_array(false, $this->requisitos($actual), true)) {"""

nuevo = r"""            if ($operativo) {

                abort_unless(
                    (int) $actual->user_id === $usuario,
                    403
                );

                if (
                    !$this->antecedentesVigentesParaEnvio(
                        $usuario,
                        (string) $actual->tipo_tramite,
                        (string) $actual->certificacion,
                        (string) $actual->numero_certificado,
                        (string) $actual->area_certificacion
                    )
                ) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'solicitud' =>
                            'Los antecedentes de certificación requieren revisión antes de autorizar el envío.'
                    ]);
                }
            }

""" + marca

cambiar(marca, nuevo)

p.write_text(s)

print("OK: VALIDACION FINAL INCORPORADA")
print("OK: REVALIDACION DENTRO DE TRANSACCION")
print("OK: SOLICITUDES ENVIADAS SIN CAMBIOS")
```

## V2

```python
from pathlib import Path

p = Path("app/Http/Controllers/RegistroCompletadoController.php")
s = p.read_text()

if s.count("ENVIO_REFRENDO_OPERATIVO_V1") != 1:
    raise RuntimeError("Version anterior no localizada")

original = r"""        if (
            !$areaHistorica
            || (string) $areaHistorica !== $area
        ) {
            return false;
        }"""

nuevo = r"""        if (
            !$areaHistorica
            || \App\Services\Anfeca\Catalogo::area($area)
                !== $areaHistorica->id
        ) {
            return false;
        }"""

if s.count(original) != 1:
    raise RuntimeError("Validacion de area no localizada")

s = s.replace(original, nuevo, 1)

s = s.replace(
    "ENVIO_REFRENDO_OPERATIVO_V1",
    "ENVIO_REFRENDO_OPERATIVO_V2",
    1
)

p.write_text(s)

print("OK: COMPARACION POR IDENTIFICADOR REAL")
print("OK: CATALOGO EXISTENTE REUTILIZADO")
```

