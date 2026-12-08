<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Auditoría de catálogos (Fase 14 · ampliación). SOLO LECTURA: no inserta, modifica ni elimina nada y no usa DDL.
 *
 * Para cada catálogo compara el CONTENIDO real de PostgreSQL contra (a) los valores que la aplicación declara/carga
 * en config/anfeca_8088.php (`anfeca:catalogos`) y (b) los registros que la instrucción institucional de la Fase 14
 * confirma como autorizados (documento, estado_documento) o candidatos (c_estado_solicitud). Cuenta las referencias
 * entrantes por llave foránea (dependencias funcionales) leyendo pg_constraint, y clasifica el riesgo.
 *
 * Clasificación de cada fila:
 *   autorizado      → coincide con el registro confirmado por la institución.
 *   candidato       → coincide por denominación con el autorizado; falta confirmar el identificador.
 *   incorporado     → lo carga la aplicación (anfeca:catalogos) y NO está en la lista autorizada.
 *   sin_clasificar  → no figura en el código ni en la lista autorizada: requiere confirmación institucional.
 */
class AuditarCatalogosAnfeca extends Command
{
    protected $signature = 'anfeca:auditar-catalogos {--json : Salida JSON}';

    protected $description = 'Audita (solo lectura) el contenido de los catálogos: autorizados, incorporados por la aplicación y dependencias.';

    /** tabla => [id, descripción, estado|null, config|null, autorizados(desc=>id|null), candidatos] */
    private function especificacion(): array
    {
        $cfg = fn (string $k) => array_values((array) config("anfeca_8088.$k"));

        return [
            // H-20: autorizados 7 «En borrador», 8 «Enviado», 9 «Completado». Los IDs 1-6 los incorporó el desarrollo (BO=«Borrador»,
            // EN=«Enviada», RF, FA, DP, CA): se conservan como históricos (referenciados por FK) y NO se escriben con nuevos registros.
            'c_estado_solicitud' => ['ceso_id_c_estado_solicitud', 'ceso_estado_solicitud', null, array_merge($cfg('estados_solicitud'), ['Borrador', 'Enviada']),
                ['En borrador' => 7, 'Enviado' => 8, 'Completado' => 9], []],
            'documento' => ['docu_id_documento', 'docu_descripcion', 'docu_estatus', $cfg('documentos'),
                ['Constancia de antigüedad' => 1, 'Carta solicitud de refrendo por Art. 14' => 2, 'Constancia de refrendo por Art. 14' => 3,
                    'Documento probatorio por Art. 14' => 4, 'Comprobante de pago' => 5, 'Fotografías físicas' => 6, 'Comprobante de pago original' => 7], []],
            'estado_documento' => ['esdo_id_estado_documento', 'esdo_estado_documento', 'esdo_estado', $cfg('estados_documento'),
                ['Entregado' => 1, 'Rechazado' => 2, 'Validado' => 3], []],
            'nivel_profesional' => ['nipr_id_nivel_profesional', 'nipr_nivel_profesional', null, $cfg('niveles_profesionales'), [], []],
            'area_certificacion' => ['area_id_area_certificacion', 'area_descripcion', null, $cfg('areas_certificacion'), [], []],
            'articulo_subindice' => ['arce_id_articulo', 'arce_subindice', null, array_map('strval', array_keys((array) config('anfeca_8088.articulos_subindice'))), [], []],
            'tipo_convocatoria' => ['tico_id_tipo_convocatoria', 'tico_siglas', 'tico_estado', array_keys((array) config('anfeca_8088.certificaciones')), [], []],
            'tipo_comunicacion' => ['tico_id_tipo_comunicacion', 'tico_tipo_comunicacion', 'tico_estado', $cfg('tipos_comunicacion'), [], []],
            'rol' => ['rol_id_rol', 'rol_nombre', null, array_keys((array) config('anfeca_8088.roles')), [], []],
            'privilegio' => ['priv_id_privilegio', 'priv_nombre', null, array_keys((array) config('anfeca_8088.privilegios')), [], []],
            'tipo_dictamen' => ['tidi_id_tipo_dictamen', 'tidi_tipo_dictamen', null, [], [], []],
            'tipo_personal_academico' => ['tipa_id_tipo_personal_academico', 'tipa_descripcion', null, [], [], []],
            'organismo_accede_certificacion' => ['orac_id_organismo_accede_certificacion', 'orac_siglas', 'orac_estado', [], [], []],
        ];
    }

    /** Referencias entrantes (llaves foráneas) por tabla: [tabla_origen, columna_origen, columna_destino]. */
    private function referencias(string $tabla): array
    {
        return DB::select("
            select cl.relname as origen, a.attname as columna, af.attname as destino
            from pg_constraint k
            join pg_class cl on cl.oid = k.conrelid
            join pg_class cf on cf.oid = k.confrelid
            join pg_namespace n on n.oid = cf.relnamespace and n.nspname = 'public'
            join lateral unnest(k.conkey, k.confkey) as u(c, cf2) on true
            join pg_attribute a on a.attrelid = k.conrelid and a.attnum = u.c
            join pg_attribute af on af.attrelid = k.confrelid and af.attnum = u.cf2
            where k.contype = 'f' and cf.relname = ?", [$tabla]);
    }

    public function handle(): int
    {
        $salida = [];
        foreach ($this->especificacion() as $tabla => [$id, $desc, $estado, $declarados, $autorizados, $candidatos]) {
            $existe = DB::selectOne("select to_regclass(?) as t", ["public.$tabla"])->t !== null;
            if (!$existe) {
                $salida[$tabla] = ['error' => 'La tabla no existe en esta base.'];
                continue;
            }
            $refs = $this->referencias($tabla);
            $filas = [];
            foreach (DB::table($tabla)->orderBy($id)->get() as $f) {
                $usos = 0;
                foreach ($refs as $r) {
                    $usos += (int) DB::table($r->origen)->where($r->columna, $f->{$id})->count();
                }
                $d = (string) $f->{$desc};
                $clase = match (true) {
                    isset($autorizados[$d]) && (int) $autorizados[$d] === (int) $f->{$id} => 'autorizado',
                    isset($autorizados[$d]) => 'autorizado_id_distinto',
                    in_array($d, $candidatos, true) => 'candidato',
                    in_array($d, array_map('strval', $declarados), true) => ($autorizados === [] && $candidatos === [] ? 'declarado_por_aplicacion' : 'incorporado'),
                    default => 'sin_clasificar',
                };
                $filas[] = ['id' => (int) $f->{$id}, 'descripcion' => $d, 'estatus' => $estado ? ($f->{$estado} ?? null) : null,
                    'referencias' => $usos, 'clasificacion' => $clase];
            }
            $presentes = array_column($filas, 'descripcion');
            $faltan = array_values(array_diff(array_keys($autorizados), $presentes));
            $duplicados = array_keys(array_filter(array_count_values(array_map('mb_strtolower', $presentes)), fn ($n) => $n > 1));
            $riesgo = 'bajo';
            foreach ($filas as $f) {
                if (in_array($f['clasificacion'], ['incorporado'], true) && $f['referencias'] > 0) {
                    $riesgo = 'alto';
                } elseif (in_array($f['clasificacion'], ['incorporado', 'autorizado_id_distinto'], true) && $riesgo === 'bajo') {
                    $riesgo = 'medio';
                }
            }
            $salida[$tabla] = ['filas' => $filas, 'autorizados_faltantes' => $faltan, 'duplicados' => $duplicados, 'riesgo' => $riesgo,
                'referenciada_por' => array_map(fn ($r) => "$r->origen.$r->columna", $refs)];
        }

        if ($this->option('json')) {
            $this->line(json_encode($salida, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }
        foreach ($salida as $tabla => $d) {
            if (isset($d['error'])) {
                $this->warn("$tabla: {$d['error']}");
                continue;
            }
            $this->line("== $tabla · riesgo {$d['riesgo']} · referenciada por: ".implode(', ', $d['referenciada_por']));
            foreach ($d['filas'] as $f) {
                $this->line(sprintf('   %3d | %-60s | %-22s | refs %d%s', $f['id'], mb_substr($f['descripcion'], 0, 60), $f['clasificacion'], $f['referencias'],
                    $f['estatus'] !== null ? " | {$f['estatus']}" : ''));
            }
            if ($d['autorizados_faltantes']) {
                $this->warn('   Autorizados ausentes: '.implode('; ', $d['autorizados_faltantes']));
            }
            if ($d['duplicados']) {
                $this->warn('   Duplicados: '.implode('; ', $d['duplicados']));
            }
        }

        return self::SUCCESS;
    }
}
