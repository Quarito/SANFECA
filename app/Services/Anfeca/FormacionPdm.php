<?php

namespace App\Services\Anfeca;

use App\Services\Catalogos\CatalogoLicenciaturas;
use App\Services\Catalogos\CatalogoPosgrados;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;
use Illuminate\Validation\ValidationException;
use App\Services\Catalogos\ProgramasAnuiesPostgres;

/**
 * Formación académica sobre NIVEL_PROFESIONAL, ESTUDIO_PROFESIONAL y PERSONA_ESTUDIO_PROFESIONAL.
 *
 * Cada persona tiene a lo sumo dos estudios vigentes: la licenciatura de ORIGEN y el ÚLTIMO grado.
 * Las filas importadas ACT conservan su estado. El nivel determina el papel de un estudio ACT.
 * Se siguen leyendo las filas Laravel anteriores cuyo código de tres caracteres representa:
 *   1.º origen del nombre: G categoría general · C catálogo ANUIES · M captura manual · O «Otro» (texto libre)
 *   2.º categoría del título: A Administración · C Contaduría · I Informática · N Negocios Internacionales · O Otro
 *   3.º papel del estudio: L licenciatura de origen · U último grado
 * La institución de afiliación es PERSONA.PERS_ID_INSTITUCION. La autorización es el evento «Formación académica
 * autorizada» (ESTADO_SOLICITUD) de la solicitud. Títulos y cédulas: PEES_URL_TITULO / PEES_URL_CEDULA. Cada
 * carga usa una ruta única. PEES conserva la referencia vigente, sin historial documental por solicitud.
 */
final class FormacionPdm
{
    public function __construct(private readonly DocumentosPdm $documentos)
    {
    }

    private const ROLES = ['origen' => 'L', 'ultimo' => 'U'];

    /** Fila PEES vigente del papel indicado (origen o último) de la persona. */
    private function estudio(int $persona, string $papel): ?object
    {
        return DB::table('persona_estudio_profesional as p')
            ->join('estudio_profesional as e', 'e.espr_id_estudio_profesional', '=', 'p.pees_id_estuido_profesional')
            ->join('nivel_profesional as n', 'n.nipr_id_nivel_profesional', '=', 'e.espr_id_nivel_profesional')
            ->where('p.pees_id_persona', $persona)
            ->where(function ($q) use ($papel) {
                $q->whereRaw("e.espr_estado ~ '^[GCMO][ACINO][LU]$' and substr(e.espr_estado, 3, 1) = ?", [self::ROLES[$papel]])
                    ->orWhere(fn ($activo) => $activo->where('e.espr_estado', 'ACT')
                        ->whereIn(DB::raw(ProgramasAnuiesPostgres::normalizarSql('n.nipr_nivel_profesional')), $papel === 'origen'
                            ? ['licenciatura'] : array_map(ProgramasAnuiesPostgres::normalizar(...), CatalogoPosgrados::NIVELES)));
            })
            ->orderByDesc('p.pees_id_persona_estudio_profesi')
            ->first();
    }

    /**
     * Formación con los nombres de campo de las pantallas (formaciones_academicas_solicitud), o null si la persona
     * aún no la registra.
     */
    public function cargar(int $persona, ?int $solicitud): ?Fluent
    {
        $origen = $this->estudio($persona, 'origen');
        $ultimo = $this->estudio($persona, 'ultimo');
        if (!$origen && !$ultimo) {
            return null;
        }
        $datos = ['solicitud_id' => $solicitud, 'persona_id' => $persona];
        $datos += $this->decodificar($origen, 'origen');
        $datos += $this->decodificar($ultimo, 'ultimo_grado');
        $datos['area_real_origen'] = $origen?->espr_id_area_certificacion === null ? null
            : DB::table('area_certificacion')->where('area_id_area_certificacion', $origen->espr_id_area_certificacion)->value('area_descripcion');
        $datos['nivel_origen'] = $origen ? ProgramasAnuiesPostgres::nivelCanonico($origen->nipr_nivel_profesional) : null;
        $datos['institucion_afiliada_id'] = DB::table('persona')->where('pers_id_persona', $persona)->value('pers_id_institucion');
        $datos['titulo_origen_archivo'] = $origen?->pees_url_titulo;
        $datos['cedula_origen_archivo'] = $origen?->pees_url_cedula;
        $datos['titulo_ultimo_grado_archivo'] = $ultimo?->pees_url_titulo;
        $datos['cedula_ultimo_grado_archivo'] = $ultimo?->pees_url_cedula;
        // Número de cédula profesional: PERSONA_ESTUDIO_PROFESIONAL.PEES_CEDULA (VARCHAR 20) de la fila de cada estudio.
        // Se entrega como texto tal cual está en PostgreSQL (conserva ceros iniciales); null si no hay número.
        $datos['cedula_origen_numero'] = filled($origen?->pees_cedula) ? (string) $origen->pees_cedula : null;
        $datos['cedula_ultimo_grado_numero'] = filled($ultimo?->pees_cedula) ? (string) $ultimo->pees_cedula : null;
        $datos['cedula_origen_protegida'] = $this->cedulaProtegida($persona, $solicitud, $origen);
        $datos['cedula_ultimo_grado_protegida'] = $this->cedulaProtegida($persona, $solicitud, $ultimo);
        // Declaración de posgrado: con licenciatura registrada, hay posgrado vigente o no.
        $datos['cuenta_con_posgrado'] = $origen
            ? ($ultimo !== null && in_array($datos['nivel_ultimo_grado'], CatalogoPosgrados::NIVELES, true))
            : null;
        if (!config('anfeca_catalogos.declaracion_posgrado.activo')) {
            // Formulario anterior (sin casilla): la declaración no se registró explícitamente.
            $datos['cuenta_con_posgrado'] = null;
        }
        $datos['formacion_completada_at'] = $solicitud ? app(Tramites::class)->momentoEvento($solicitud, 'FA') : null;

        return new Fluent($datos);
    }

    /** @return array<string, mixed> columnas de un papel */
    private function decodificar(?object $fila, string $sufijo): array
    {
        $vacio = ["titulo_{$sufijo}" => null, "titulo_{$sufijo}_otro" => null, "titulo_{$sufijo}_especifico" => null, "origen_titulo_{$sufijo}" => null];
        $vacio[$sufijo === 'origen' ? 'clave_licenciatura_catalogo' : 'clave_posgrado_catalogo'] = null;
        if ($sufijo === 'ultimo_grado') {
            $vacio['nivel_ultimo_grado'] = null;
        }
        if (!$fila) {
            return $vacio;
        }
        $categoria = config('anfeca_8088.categorias_titulo.'.substr($fila->espr_estado, 1, 1));
        $nombre = NombreParaMostrar::de($fila->espr_nombre);
        $datos = $vacio;
        if ($sufijo === 'ultimo_grado') {
            $datos['nivel_ultimo_grado'] = ProgramasAnuiesPostgres::nivelCanonico($fila->nipr_nivel_profesional);
        }
        if ($fila->espr_estado === 'ACT') {
            // El registro vinculado se identifica por su ID real (no por el nombre): resuelve homónimos.
            $coincidencia = $this->tituloPorId((int) $fila->espr_id_estudio_profesional, $sufijo);
            $datos["titulo_{$sufijo}_especifico"] = $nombre;
            if ($coincidencia !== null) {
                $datos["titulo_{$sufijo}"] = $coincidencia['area'];   // null si el programa no tiene área asignada
                $datos["titulo_{$sufijo}_otro"] = $coincidencia['area'] === 'Otro' ? $nombre : null;
                $datos["origen_titulo_{$sufijo}"] = 'catalogo';
                $datos[$sufijo === 'origen' ? 'clave_licenciatura_catalogo' : 'clave_posgrado_catalogo'] = $coincidencia['clave'];
            }

            return $datos;
        }

        switch ($fila->espr_estado[0]) {
            case 'G':
                $datos["titulo_{$sufijo}"] = $nombre;
                break;
            case 'O':
                $datos["titulo_{$sufijo}"] = 'Otro';
                $datos["titulo_{$sufijo}_otro"] = $nombre;
                break;
            default:
                $datos["titulo_{$sufijo}"] = $categoria;
                $datos["titulo_{$sufijo}_otro"] = $categoria === 'Otro' ? mb_substr($nombre, 0, 200) : null;
                $datos["titulo_{$sufijo}_especifico"] = $nombre;
                $datos["origen_titulo_{$sufijo}"] = $fila->espr_estado[0] === 'C' ? 'catalogo' : 'manual';
        }

        return $datos;
    }

    private function tituloPorId(int $id, string $sufijo): ?array
    {
        $catalogo = app($sufijo === 'origen' ? CatalogoLicenciaturas::class : CatalogoPosgrados::class);

        return $catalogo->porClave(ProgramasAnuiesPostgres::PREFIJO_CLAVE.$id);
    }

    /**
     * Guarda la formación (dentro de la transacción del controlador).
     *
     * @param array<string, mixed> $datos columnas validadas (nombres de las pantallas)
     * @param array<string, UploadedFile> $archivos
     * @param bool $sinPosgrado escenario «solo licenciatura»: se retira el último grado vigente
     */
    public function guardar(int $persona, int $solicitud, array $datos, array $archivos, bool $sinPosgrado, bool $conservarOrigen): void
    {
        $origen = $conservarOrigen
            ? $this->estudio($persona, 'origen')?->pees_id_estuido_profesional
            : $this->idActivo($datos['clave_licenciatura_catalogo'] ?? '', ['Licenciatura'], 'clave_licenciatura_catalogo');
        if ($origen === null) {
            throw ValidationException::withMessages(['clave_licenciatura_catalogo' => 'La licenciatura registrada ya no está disponible. Consulte a Coordinación.']);
        }
        $estudios = ['origen' => (int) $origen];
        if (!$sinPosgrado) {
            $estudios['ultimo'] = $this->idActivo(
                $datos['clave_posgrado_catalogo'] ?? '',
                [$datos['nivel_ultimo_grado']],
                'clave_posgrado_catalogo',
            );
        }

        foreach ($estudios as $papel => $espr) {
            $fila = $this->estudio($persona, $papel);
            $campoTitulo = $papel === 'origen' ? 'titulo_origen_archivo' : 'titulo_ultimo_grado_archivo';
            $campoCedula = $papel === 'origen' ? 'cedula_origen_archivo' : 'cedula_ultimo_grado_archivo';
            $urlTitulo = isset($archivos[$campoTitulo]) ? $this->guardarAcademico($solicitud, $campoTitulo, $archivos[$campoTitulo]) : $fila?->pees_url_titulo;
            $urlCedula = isset($archivos[$campoCedula]) ? $this->guardarAcademico($solicitud, $campoCedula, $archivos[$campoCedula]) : $fila?->pees_url_cedula;
            $campoNumero = $papel === 'origen' ? 'cedula_origen_numero' : 'cedula_ultimo_grado_numero';
            // null = el formulario no envió el número: se conserva el que ya está en PostgreSQL.
            $numero = array_key_exists($campoNumero, $datos) && $datos[$campoNumero] !== null ? (string) $datos[$campoNumero] : null;
            if ($fila && (int) $fila->pees_id_estuido_profesional === $espr) {
                $numeroFinal = $this->numeroAGuardar($campoNumero, $fila, $numero, $this->cedulaProtegida($persona, $solicitud, $fila));
                // Se identifica la fila por su llave primaria completa (persona_estudio_profesional).
                DB::table('persona_estudio_profesional')
                    ->where('pees_id_persona_estudio_profesi', $fila->pees_id_persona_estudio_profesi)
                    ->where('pees_id_estuido_profesional', $fila->pees_id_estuido_profesional)
                    ->where('pees_id_persona', $fila->pees_id_persona)
                    ->update(['pees_url_titulo' => $urlTitulo, 'pees_cedula' => $numeroFinal, 'pees_url_cedula' => $urlCedula]);
            } else {
                if ($fila) {
                    // Cambio de estudio: la fila anterior se retira (los archivos anteriores permanecen almacenados).
                    $this->retirar($fila);
                }
                // Estudio nuevo: el número es el capturado para ESTE estudio; nunca se hereda el del estudio anterior.
                DB::table('persona_estudio_profesional')->insert([
                    'pees_id_estuido_profesional' => $espr, 'pees_id_persona' => $persona,
                    'pees_url_titulo' => $urlTitulo, 'pees_cedula' => $numero, 'pees_url_cedula' => $urlCedula,
                ]);
            }
        }
        if ($sinPosgrado && ($fila = $this->estudio($persona, 'ultimo'))) {
            $this->retirar($fila);
        }
        if (filled($datos['institucion_afiliada_id'] ?? null)) {
            app(ExpedienteSolicitante::class)->asignarInstitucion($persona, (int) $datos['institucion_afiliada_id']);
        }
    }

    /**
     * Número a escribir en PEES_CEDULA de una fila existente del MISMO estudio. Un número ya registrado y compartido con
     * otros trámites (refrendo o solicitudes enviadas de la persona) no se sobrescribe: solo se completa el vacío.
     */
    private function numeroAGuardar(string $campo, object $fila, ?string $numero, bool $protegida): ?string
    {
        $actual = filled($fila->pees_cedula) ? (string) $fila->pees_cedula : null;
        if ($numero === null) {
            return $actual;
        }
        if ($actual !== null && $protegida && $numero !== $actual) {
            throw ValidationException::withMessages([$campo => 'El número de cédula profesional ya está registrado y no puede modificarse en este trámite. Si es incorrecto, comunícalo a Coordinación.']);
        }

        return $numero;
    }

    /**
     * ¿El número registrado en esta fila es compartido con otros trámites y por tanto no se sobrescribe?
     * PERSONA_ESTUDIO_PROFESIONAL pertenece a la persona (no a la solicitud): en un refrendo, o si la persona ya tiene
     * otra solicitud ENVIADA, modificar un número existente cambiaría también esos expedientes. Un número vacío siempre
     * puede completarse. No se escribe ninguna marca adicional: se deduce de eventos existentes (ESTADO_SOLICITUD «EN»).
     */
    public function cedulaProtegida(int $persona, ?int $solicitud, ?object $fila): bool
    {
        if ($fila === null || blank($fila->pees_cedula ?? null)) {
            return false;
        }
        if ($solicitud !== null && filled(DB::table('solicitud')->where('soli_id_solicitud', $solicitud)->value('soli_numero_certificado'))) {
            return true;
        }

        return DB::table('solicitud as s')->where('s.soli_id_persona', $persona)
            ->when($solicitud !== null, fn ($q) => $q->where('s.soli_id_solicitud', '<>', $solicitud))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('estado_solicitud as e')
                ->whereColumn('e.esso_id_solicitud', 's.soli_id_solicitud')->where('e.esso_siglas', 'EN'))
            ->exists();
    }

    private function idActivo(string $clave, array $niveles, string $campo): int
    {
        $id = preg_match(CatalogoLicenciaturas::PATRON_CLAVE, $clave) ? (int) substr($clave, 3) : 0;
        if ($id === 0 || app(ProgramasAnuiesPostgres::class)->validar($id, $niveles) === null) {
            throw ValidationException::withMessages([$campo => 'Seleccione un estudio activo registrado para el nivel indicado.']);
        }

        return $id;
    }

    private function retirar(object $fila): void
    {
        DB::table('persona_estudio_profesional')->where('pees_id_persona_estudio_profesi', $fila->pees_id_persona_estudio_profesi)
            ->where('pees_id_estuido_profesional', $fila->pees_id_estuido_profesional)->where('pees_id_persona', $fila->pees_id_persona)->delete();
    }

    private function guardarAcademico(int $solicitud, string $campo, UploadedFile $archivo): string
    {
        $extension = strtolower($archivo->guessExtension() ?: '');
        if ($extension !== 'pdf') {   // H-027: solo PDF en cargas nuevas
            throw ValidationException::withMessages([
                $campo => 'Formato de archivo no permitido.'
            ]);
        }

        $carpeta = trim(config('anfeca_8088.carpeta'), '/').'/'.$solicitud.'/academicos';
        $nombre = $campo.'_'.bin2hex(random_bytes(16)).'.'.$extension;
        $ruta = $carpeta.'/'.$nombre;

        if (strlen($ruta) > 180) {
            throw ValidationException::withMessages([
                $campo => 'La ruta del documento excede la longitud permitida.'
            ]);
        }

        $guardado = $this->documentos->disco()->putFileAs($carpeta, $archivo, $nombre);

        if (!$guardado) {
            throw new \RuntimeException('No fue posible guardar el documento academico.');
        }

        return $guardado;
    }

}
