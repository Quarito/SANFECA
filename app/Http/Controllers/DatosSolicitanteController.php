<?php

namespace App\Http\Controllers;

use App\Services\Anfeca\ExpedienteSolicitante;
use App\Services\Anfeca\Sepomex\ValidacionDomicilio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Datos personales sobre PERSONA, USUARIO, DOMICILIO y COMUNICACION (36 tablas oficiales).
 * Las longitudes de validación corresponden a las columnas del modelo (p. ej. calle 170, número exterior 6,
 * número interior 4, apellidos 60, correo 150).
 */
class DatosSolicitanteController extends Controller
{
    private const MENSAJES = [
        'telefono_particular.required_without' => 'Debes proporcionar al menos un teléfono: particular o celular.',
        'telefono_celular.required_without' => 'Debes proporcionar al menos un teléfono: particular o celular.',
        'telefono_particular.digits' => 'El teléfono particular debe contener exactamente 10 dígitos.',
        'telefono_celular.digits' => 'El teléfono celular debe contener exactamente 10 dígitos.',
        'calle.regex' => 'La calle solo admite letras (con acentos y Ñ), números, espacios y los signos . , ; : - / # ( ) ° \' y comillas.',
    ];

    /** H-016: espacios de la calle normalizados antes de validar; el formato (Avenida Universidad) se aplica después. */
    private function prepararCalle(Request $request): void
    {
        if ($request->has('calle')) {
            $request->merge(['calle' => \App\Services\Anfeca\NombrePropio::espaciosCaptura($request->input('calle'))]);
        }
    }

    public function __construct(
        private readonly ExpedienteSolicitante $expediente,
        private readonly ValidacionDomicilio $validacionDomicilio,
    ) {
    }

    /**
     * Validación de CAPTURA del domicilio contra SEPOMEX: el código postal existe y la colonia, la alcaldía o municipio
     * y la entidad le corresponden. Devuelve los datos con la entidad que se GUARDA en DOMICILIO (derivada del CP).
     */
    private function validarDomicilioCapturado(array $datos): array
    {
        $datos['calle'] = \App\Services\Anfeca\NombrePropio::normalizarCaptura($datos['calle']);
        $domicilio = $this->validacionDomicilio->validar($datos);

        return $datos + ['entidad_federativa_id' => $domicilio['entidad_id']];
    }

    /** Reglas del domicilio y teléfonos (únicos campos editables antes de autorizar). */
    private function reglasDomicilio(): array
    {
        return [
            'calle' => ['required', 'string', 'max:170', 'regex:'.\App\Services\Anfeca\NombrePropio::PATRON_CAPTURA],
            'numero_exterior' => ['required', 'string', 'max:6'],
            'numero_interior' => ['nullable', 'string', 'max:4'],
            'codigo_postal' => ['required', 'digits:5'],
            'entidad_federativa' => ['required', 'string', 'max:85'],
            'colonia' => ['required', 'string', 'max:150'],
            'municipio' => ['required', 'string', 'max:150'],
            'telefono_particular' => ['nullable', 'required_without:telefono_celular', 'digits:10'],
            'telefono_celular' => ['nullable', 'required_without:telefono_particular', 'digits:10'],
        ];
    }

    public function create(Request $request)
    {
        // Una cuenta con datos personales no vuelve al alta.
        if ($request->user()) {
            return redirect()->route('mis-datos.edit');
        }

        return view('registro.datos-personales', ['datos' => null]);
    }

    public function store(Request $request)
    {
        if ($request->user()) {
            return redirect()->route('mis-datos.edit')->with('error', 'Ya existe un registro de datos personales para esta cuenta.');
        }

        $this->prepararCalle($request);
        $request->merge([
            'curp' => strtoupper(trim($request->input('curp', ''))),
            'rfc' => strtoupper(trim($request->input('rfc', ''))),
            'correo_electronico' => mb_strtolower(trim((string) $request->input('correo_electronico', ''))),
            // OBS-028: espacios normalizados antes de validar; la capitalización se aplica después de validar.
            'nombres' => \App\Services\Anfeca\NombrePropio::espacios($request->input('nombres')),
            'apellido_paterno' => \App\Services\Anfeca\NombrePropio::espacios($request->input('apellido_paterno')),
            'apellido_materno' => \App\Services\Anfeca\NombrePropio::espacios($request->input('apellido_materno')) ?: null,
        ]);

        $datos = $request->validate([
            'curp' => ['required', 'string', 'size:18', 'regex:/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/'],
            'rfc' => ['required', 'string', 'min:12', 'max:13'],
            'cedula_profesional' => ['nullable', 'string', 'max:20'],
            'nombres' => ['required', 'string', 'max:150', 'regex:'.\App\Services\Anfeca\NombrePropio::PATRON],
            'apellido_paterno' => ['required', 'string', 'max:60', 'regex:'.\App\Services\Anfeca\NombrePropio::PATRON],
            'apellido_materno' => ['nullable', 'string', 'max:60', 'regex:'.\App\Services\Anfeca\NombrePropio::PATRON],
            'genero' => ['required', 'string', Rule::in(['Femenino', 'Masculino'])],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'correo_electronico' => ['required', 'email', 'max:150'],
        ] + $this->reglasDomicilio(), self::MENSAJES + [
            'nombres.regex' => 'El nombre solo admite letras (con acentos y Ñ), espacios, guion y apóstrofo.',
            'apellido_paterno.regex' => 'El primer apellido solo admite letras (con acentos y Ñ), espacios, guion y apóstrofo.',
            'apellido_materno.regex' => 'El segundo apellido solo admite letras (con acentos y Ñ), espacios, guion y apóstrofo.',
        ]);
        // OBS-028: formato de nombre propio (María Fernanda, De la Cruz, Muñoz). Cada campo conserva su contenido.
        foreach (['nombres', 'apellido_paterno', 'apellido_materno'] as $campo) {
            if (filled($datos[$campo] ?? null)) {
                $datos[$campo] = \App\Services\Anfeca\NombrePropio::normalizar($datos[$campo]);
            }
        }

        // Unicidad verificada contra PERSONA, USUARIO y COMUNICACION (el SQL oficial no la impone).
        $errores = [];
        if ($this->expediente->curpRegistrada($datos['curp'])) {
            $errores['curp'] = 'La CURP ya está registrada.';
        }
        if ($this->expediente->rfcRegistrado($datos['rfc'])) {
            $errores['rfc'] = 'El RFC ya está registrado.';
        }
        if ($this->expediente->correoRegistrado($datos['correo_electronico'])) {
            $errores['correo_electronico'] = 'El correo electrónico ya está registrado.';
        }
        if ($errores) {
            return back()->withErrors($errores)->withInput($request->except(['password', 'password_confirmation']));
        }

        $datos = $this->validarDomicilioCapturado($datos);
        $password = $datos['password'];
        unset($datos['password']);
        $cuenta = $this->expediente->registrar($datos, $password);

        Auth::login($cuenta);
        $request->session()->regenerate();

        return redirect()->route('registro.certificacion');
    }

    public function edit(Request $request)
    {
        $datos = $this->expediente->datos($request->user());
        if (!$datos) {
            return redirect()->route('registro.datos');
        }

        return view('solicitante.mis-datos', ['datos' => $datos]);
    }

    /** Antes de autorizar solo se modifican domicilio completo y teléfonos; identidad y correo permanecen bloqueados. */
    public function update(Request $request)
    {
        $cuenta = $request->user();
        if ($cuenta->datosAutorizados()) {
            return redirect()->route('mis-datos.edit')->with('error', 'Los datos personales ya fueron autorizados y no pueden modificarse.');
        }

        $this->prepararCalle($request);
        $datos = $this->validarDomicilioCapturado($request->validate($this->reglasDomicilio(), self::MENSAJES));
        $this->expediente->actualizarDomicilioYTelefonos($cuenta, $datos);

        return redirect()->route('mis-datos.edit')->with('success', 'Datos actualizados correctamente.');
    }

    public function autorizar(Request $request)
    {
        $cuenta = $request->user();
        if ($cuenta->datosAutorizados()) {
            return redirect()->route('registro.certificacion');
        }

        $request->validate([
            'confirmacion_datos' => ['required', 'accepted'],
        ], [
            'confirmacion_datos.required' => 'Debes confirmar que tus datos son correctos.',
            'confirmacion_datos.accepted' => 'Debes aceptar la confirmación de tus datos.',
        ]);

        // Validación de AUTORIZACIÓN (regla de la Fase 9): se exigen los atributos que el modelo vigente guarda y permite
        // recuperar. Código postal, colonia y municipio son OBLIGATORIOS y se validan contra SEPOMEX en el servidor al
        // capturar o modificar el domicilio (ValidacionDomicilio: la entidad guardada es la que corresponde al CP); el
        // modelo no los conserva, por lo que no pueden volver a exigirse aquí. No depende de APP_ENV.
        $datos = $this->expediente->datos($cuenta);
        $validador = Validator::make($datos?->toArray() ?? [], [
            'curp' => ['required', 'string', 'size:18', 'regex:/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/'],
            'rfc' => ['required', 'string', 'min:12', 'max:13'],
            'nombres' => ['required', 'string'],
            'apellido_paterno' => ['required', 'string'],
            'calle' => ['required', 'string'],
            'numero_exterior' => ['required', 'string'],
            'entidad_federativa' => ['required', 'string'],
            'correo_electronico' => ['required', 'email'],
            'telefono_particular' => ['nullable', 'required_without:telefono_celular', 'digits:10'],
            'telefono_celular' => ['nullable', 'required_without:telefono_particular', 'digits:10'],
        ], self::MENSAJES + ['curp.required' => 'Debes registrar tu CURP antes de autorizar tus datos.']);

        if ($validador->fails()) {
            return redirect()->route('mis-datos.edit')->withErrors($validador)
                ->with('error', 'Completa los datos personales obligatorios antes de autorizar.');
        }

        $this->expediente->autorizar($cuenta);

        return redirect()->route('registro.certificacion');
    }
}
