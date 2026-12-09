<?php

namespace App\Console\Commands;

use App\Services\Anfeca\Catalogo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * VERIFICACIÓN de catálogos (SOLO LECTURA). Desde la Fase 17.2 (AUD005-04) este comando YA NO CARGA nada: no inserta, no modifica y no elimina filas de ningún catálogo
 * institucional, ni crea convocatorias, roles, privilegios o asignaciones. Los catálogos son institucionales: el desarrollo los CONSULTA y los respeta.
 *
 * Comprueba que existan los valores que la aplicación necesita (los de config/anfeca_8088.php solo describen lo que la aplicación BUSCA; no son una referencia de autorización).
 * Códigos de salida: 0 = no falta nada indispensable · 1 = falta al menos un valor indispensable (se detalla) · 2 = sin conexión con PostgreSQL.
 * Una convocatoria faltante se informa como pendiente institucional (no se crea).
 */
class CargarCatalogosAnfeca extends Command
{
    protected $signature = 'anfeca:catalogos {--json : Salida JSON} {--solo-documentos : RETIRADO (el comando ya no inserta)} {--convocatoria-anio= : RETIRADO (no se crean convocatorias)}';

    protected $description = 'Verifica (solo lectura) que existan los valores de catálogo que la aplicación necesita. No inserta, no modifica y no elimina.';

    public function handle(): int
    {
        if ($this->option('solo-documentos') || $this->option('convocatoria-anio') !== null) {
            $this->error('Opción retirada: anfeca:catalogos es de SOLO LECTURA y no inserta documentos, estados ni convocatorias. Los catálogos y las convocatorias son institucionales.');

            return self::FAILURE;
        }
        try {
            DB::selectOne('select 1');
        } catch (\Throwable $e) {
            $this->error('Sin conexión con PostgreSQL: '.$e->getMessage());

            return 2;
        }
        Catalogo::olvidar();
        $faltan = [];
        $falta = function (string $tabla, string $valor, string $nota = '') use (&$faltan): void { $faltan[] = ['tabla' => $tabla, 'valor' => $valor, 'nota' => $nota]; };

        foreach (array_keys((array) config('anfeca_8088.tipos_comunicacion')) as $clave) {
            if (!DB::table('tipo_comunicacion')->whereIn('tico_tipo_comunicacion', Catalogo::descripcionesComunicacion($clave))->exists()) {
                $falta('tipo_comunicacion', $clave);
            }
        }
        foreach ((array) config('anfeca_8088.estados_generales') as $siglas => [$id, $texto]) {
            if (!DB::table('c_estado_solicitud')->where('ceso_id_c_estado_solicitud', $id)->where('ceso_estado_solicitud', $texto)->exists()) {
                $falta('c_estado_solicitud', "{$id} «{$texto}» ({$siglas})", 'estado general institucional');
            }
        }
        foreach ((array) config('anfeca_8088.documentos') as $campo => $descripcion) {
            if (!DB::table('documento')->where('docu_descripcion', $descripcion)->exists()) {
                $falta('documento', $descripcion);
            }
        }
        // Estados documentales que el código REQUIERE (CARGADO = Entregado) y los dos de la revisión (Validado, Rechazado): los 3 institucionales. Los demás de la configuración
        // histórica (Sustituido…, Con observaciones…) no son requeridos y no forman parte del catálogo institucional.
        foreach (['CARGADO', 'VALIDADO', 'NO_VALIDO'] as $clave) {
            $descripcion = (string) config("anfeca_8088.estados_documento.{$clave}");
            if (!DB::table('estado_documento')->where('esdo_estado_documento', $descripcion)->exists()) {
                $falta('estado_documento', $descripcion);
            }
        }
        foreach ((array) config('anfeca_8088.niveles_profesionales') as $nivel) {
            if (!DB::table('nivel_profesional')->where('nipr_nivel_profesional', $nivel)->exists()) {
                $falta('nivel_profesional', $nivel);
            }
        }
        foreach ((array) config('anfeca_8088.areas_certificacion') as $area) {
            if (Catalogo::area($area) === null) {
                $falta('area_certificacion', $area);
            }
        }
        foreach ((array) config('anfeca_8088.articulos_subindice') as $subindice => $descripcion) {
            if (!DB::table('articulo_subindice')->where('arce_subindice', (string) $subindice)->exists()) {
                $falta('articulo_subindice', (string) $subindice);
            }
        }
        foreach (array_keys((array) config('anfeca_8088.certificaciones')) as $siglas) {
            if (!DB::table('tipo_convocatoria')->where('tico_siglas', $siglas)->exists()) {
                $falta('tipo_convocatoria', $siglas);
            }
        }
        foreach (['solicitante', 'coordinador', 'superusuario'] as $rol) {
            if (!DB::table('rol')->where('rol_nombre', $rol)->exists()) {
                $falta('rol', $rol, 'rol institucional: la aplicación no lo crea');
            }
        }
        $sinConvocatoria = DB::table('tipo_convocatoria as t')->whereNotExists(fn ($q) => $q->from('convocatoria as c')->whereColumn('c.conv_id_tipo_convocatoria', 't.tico_id_tipo_convocatoria'))->pluck('tico_siglas')->all();
        foreach ($sinConvocatoria as $siglas) {
            $falta('convocatoria', "del tipo {$siglas}", 'pendiente institucional: la aplicación no crea convocatorias');
        }
        Catalogo::olvidar();
        $resumen = ['solo_lectura' => true, 'faltantes' => $faltan, 'estado' => $faltan === [] ? 'completo' : 'faltan_valores'];
        if ($this->option('json')) {
            $this->line(json_encode($resumen, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } elseif ($faltan === []) {
            $this->info('Catálogos verificados (solo lectura): no falta ningún valor indispensable. No se insertó ni modificó nada.');
        } else {
            $this->error(count($faltan).' valor(es) indispensable(s) faltan en catálogos institucionales (NO se crean):');
            foreach ($faltan as $f) {
                $this->line(" - {$f['tabla']}: {$f['valor']}".($f['nota'] !== '' ? " ({$f['nota']})" : ''));
            }
        }

        return $faltan === [] ? self::SUCCESS : self::FAILURE;
    }
}
