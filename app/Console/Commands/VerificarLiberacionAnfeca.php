<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * CONTROL PERMANENTE DE LIBERACIÓN (SOLO LECTURA; Fase 17.2 · Bloque H). Verifica conjuntamente:
 *   1. Estructura PostgreSQL frente al modelo vigente de 38 tablas (tablas, atributos, tipos, nulabilidad, llaves, índices, secuencias, objetos extra).
 *   2. Contenido COMPLETO de los catálogos frente a la referencia institucional y, con --antes=<exportación>, frente al contenido de ANTES (altas, bajas, cambios: ninguno permitido).
 *   3. Ausencia de roles, privilegios y asignaciones no institucionales (parte de 2).
 *   4. Integridad referencial: ninguna llave foránea con registros huérfanos.
 *   5. Ausencia de escrituras de la APLICACIÓN sobre catálogos protegidos (análisis estático de app/, database/seeders y database/migrations: Query Builder, SQL crudo, tablas dinámicas).
 *   6. Permisos efectivos del rol de base de datos de la aplicación sobre los catálogos (informativo).
 * Códigos de salida: 0 = todo verificado y sin hallazgos · 1 = hallazgos (se detallan) · 2 = sin conexión · 4 = sin hallazgos pero con catálogos NO VERIFICABLES (referencia pendiente).
 * Nunca regenera la referencia ni modifica datos; una estructura o un catálogo alterado NO se «corrige»: se reporta.
 */
class VerificarLiberacionAnfeca extends Command
{
    protected $signature = 'anfeca:verificar-liberacion {--antes= : Exportación de catálogos previa (anfeca:auditar-catalogos --exportar=…)} {--json : Salida JSON}';

    protected $description = 'Control de liberación (solo lectura): estructura, catálogos, referencias, escrituras no autorizadas y permisos.';

    /** Catálogos protegidos: la aplicación NO escribe en ellos. */
    public const PROTEGIDOS = ['rol', 'privilegio', 'rol_privilegio', 'organismo_accede_certificacion', 'c_estado_solicitud', 'documento', 'estado_documento', 'nivel_profesional', 'area_certificacion',
        'articulo_subindice', 'tipo_convocatoria', 'tipo_comunicacion', 'tipo_dictamen', 'tipo_personal_academico', 'convocatoria'];

    /** Usos de DB::table($variable) con escritura REVISADOS (la variable solo toma tablas operativas, nunca catálogos protegidos). */
    private const DINAMICAS_REVISADAS = [
        'app/Services/Coordinacion/CorreccionCertificados.php' => 'la tabla es certificado o refrendo_certificado (operativas; corrección autorizada de certificados)',
        'app/Http/Controllers/Coordinacion/EdicionFormacionController.php' => 'la tabla es persona_estudio_profesional (operativa; edición administrativa de formación)',
    ];

    public function handle(): int
    {
        try {
            DB::selectOne('select 1');
        } catch (\Throwable $e) {
            $this->error('Sin conexión con PostgreSQL: '.$e->getMessage());

            return 2;
        }
        $informe = ['control' => []];
        $fallos = 0;
        $pendiente = false;
        $anota = function (string $id, string $nombre, string $estado, mixed $detalle = null) use (&$informe, &$fallos, &$pendiente): void {
            $informe['control'][] = ['id' => $id, 'nombre' => $nombre, 'estado' => $estado, 'detalle' => $detalle];
            $fallos += $estado === 'FALLA' ? 1 : 0;
            $pendiente = $pendiente || $estado === 'NO_VERIFICABLE';
        };

        // 1. Estructura
        Artisan::call('anfeca:verificar-esquema', ['--referencia' => 'vigente', '--json' => true]);
        $esq = json_decode(Artisan::output(), true) ?: [];
        $anota('L1', 'Estructura frente al modelo vigente de 38 tablas', ($esq['estado'] ?? '') === 'sin_diferencias' ? 'OK' : 'FALLA',
            ($esq['estado'] ?? '') === 'sin_diferencias' ? ['tablas' => $esq['tablas']['fisicas'] ?? null, 'atributos' => $esq['atributos']['fisicos'] ?? null] : array_slice($esq['diferencias'] ?? ['sin datos'], 0, 15));

        // 2-3. Catálogos (contenido completo)
        $opts = ['--json' => true];
        if ($this->option('antes')) {
            $opts['--comparar'] = (string) $this->option('antes');
        }
        $codigo = Artisan::call('anfeca:auditar-catalogos', $opts);
        $cat = json_decode(Artisan::output(), true) ?: [];
        $anota('L2', 'Catálogos: contenido completo frente a la referencia institucional'.($this->option('antes') ? ' y frente al estado ANTERIOR' : ''),
            $codigo === 0 ? 'OK' : ($codigo === 4 ? 'NO_VERIFICABLE' : 'FALLA'),
            $codigo === 4 ? ['no_verificables' => $cat['resumen']['no_verificables'] ?? [], 'coincidencia_historica_pendiente_de_aprobacion' => $cat['resumen']['coincidencia_historica_pendiente_de_aprobacion'] ?? [], 'pendientes_de_definicion' => collect($cat['tablas'] ?? [])->map(fn ($t) => $t['pendientes_de_definicion'] ?? [])->filter()->all()] : array_merge(
                collect($cat['tablas'] ?? [])->map(fn ($t) => $t['hallazgos'])->filter()->map(fn ($h) => array_slice($h, 0, 6))->all(),
                ['cambios' => $cat['cambios_frente_a_exportacion_previa'] ?? []]));
        if (!$this->option('antes')) {
            $anota('L3', 'Contenido de catálogos frente al estado anterior', 'NO_VERIFICABLE', 'Sin --antes: no hay exportación previa para comparar altas, bajas y cambios.');
        }
        // 4. Referencias huérfanas
        $huerfanos = [];
        foreach (DB::select("select cl.relname as hijo, a.attname as col, rf.relname as padre, af.attname as colpadre from pg_constraint c join pg_class cl on cl.oid = c.conrelid
            join pg_class rf on rf.oid = c.confrelid join pg_attribute a on a.attrelid = c.conrelid and a.attnum = c.conkey[1] join pg_attribute af on af.attrelid = c.confrelid and af.attnum = c.confkey[1]
            where c.contype = 'f' and c.connamespace = 'public'::regnamespace and array_length(c.conkey, 1) = 1") as $fk) {
            $n = (int) DB::selectOne(sprintf('select count(*) as n from "%s" h left join "%s" p on p."%s" = h."%s" where h."%s" is not null and p."%s" is null', $fk->hijo, $fk->padre, $fk->colpadre, $fk->col, $fk->col, $fk->colpadre))->n;
            if ($n > 0) {
                $huerfanos[] = "{$fk->hijo}.{$fk->col} → {$fk->padre}: {$n}";
            }
        }
        $anota('L4', 'Integridad referencial (sin registros huérfanos)', $huerfanos === [] ? 'OK' : 'FALLA', $huerfanos);
        // 5. Escrituras de la aplicación sobre catálogos protegidos (análisis estático)
        [$violaciones, $revision] = $this->escaneo();
        $anota('L5', 'La aplicación no escribe en catálogos protegidos (Query Builder, SQL crudo)', $violaciones === [] ? 'OK' : 'FALLA', $violaciones);
        $anota('L6', 'Tablas dinámicas (DB::table($var)) con escritura: revisión manual documentada', $revision === [] ? 'OK' : 'NO_VERIFICABLE', $revision);
        // 7. Permisos efectivos
        $permisos = [];
        foreach (self::PROTEGIDOS as $t) {
            $r = DB::selectOne("select has_table_privilege(current_user, ?, 'INSERT') as i, has_table_privilege(current_user, ?, 'UPDATE') as u, has_table_privilege(current_user, ?, 'DELETE') as d", [$t, $t, $t]);
            if ($r->i || $r->u || $r->d) {
                $permisos[] = $t.' ('.implode('/', array_filter([$r->i ? 'INSERT' : null, $r->u ? 'UPDATE' : null, $r->d ? 'DELETE' : null])).')';
            }
        }
        $anota('L7', 'Permisos efectivos del rol de BD sobre catálogos protegidos (informativo: la aplicación no escribe; se recomienda solo SELECT)', $permisos === [] ? 'OK' : 'INFORMATIVO',
            $permisos === [] ? 'solo lectura' : ['rol_de_bd' => DB::selectOne('select current_user as u')->u, 'con_escritura' => $permisos]);

        $informe['resultado'] = $fallos > 0 ? 'FALLA' : ($pendiente ? 'NO_VERIFICABLE' : 'VERIFICADO');
        if ($this->option('json')) {
            $this->line(json_encode($informe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            foreach ($informe['control'] as $c) {
                $this->line(sprintf('%-3s %-14s %s', $c['id'], $c['estado'], $c['nombre']));
                if ($c['detalle'] && $c['estado'] !== 'OK') {
                    $this->line('      '.mb_substr(json_encode($c['detalle'], JSON_UNESCAPED_UNICODE), 0, 600));
                }
            }
            $this->line('RESULTADO: '.$informe['resultado']);
        }

        return $fallos > 0 ? 1 : ($pendiente ? 4 : 0);
    }

    /** @return array{0: list<string>, 1: list<string>} violaciones y tablas dinámicas con escritura */
    private function escaneo(): array
    {
        $violaciones = [];
        $revision = [];
        $verbos = '(?:->insert\(|->insertGetId\(|->insertOrIgnore\(|->upsert\(|->update\(|->updateOrInsert\(|->delete\(|->truncate\(|->increment\(|->decrement\()';
        $protegidas = implode('|', self::PROTEGIDOS);
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        $archivos = [];
        foreach ($it as $f) {
            if ($f->isFile() && $f->getExtension() === 'php') {
                $archivos[] = $f->getPathname();
            }
        }
        // Seeders y MIGRACIONES: una migración operativa que escriba en un catálogo protegido (o cree objetos de catálogo) debe detener la liberación.
        foreach (array_merge(glob(database_path('seeders/*.php')) ?: [], glob(database_path('migrations/*.php')) ?: []) as $f) {
            $archivos[] = $f;
        }
        foreach ($archivos as $ruta) {
            $rel = str_replace(base_path().'/', '', $ruta);
            $src = (string) file_get_contents($ruta);
            // Sentencias de Query Builder con tabla literal
            if (preg_match_all('/DB::table\(\s*[\'"](?:public\.)?('.$protegidas.')(?:\s+as\s+\w+)?[\'"]\s*\)([^;]*);/s', $src, $m, PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    if (preg_match('/'.$verbos.'/', $x[2])) {
                        $violaciones[] = "{$rel}: escritura sobre {$x[1]}";
                    }
                }
            }
            // SQL crudo
            if (preg_match_all('/\b(insert\s+into|update|delete\s+from|truncate(?:\s+table)?)\s+(?:only\s+)?(?:public\.)?("?)('.$protegidas.')\2\b/i', $src, $m, PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    $violaciones[] = "{$rel}: SQL crudo ".strtoupper(trim(preg_replace('/\s+/', ' ', $x[1])))." {$x[3]}";
                }
            }
            // Eloquent sobre modelos de catálogos protegidos (Pdm\Rol, Privilegio, …)
            if (preg_match('/\b(?:Rol|Privilegio|RolPrivilegio|CEstadoSolicitud|TipoDictamen|TipoPersonalAcademico|TipoConvocatoria|TipoComunicacion|Convocatoria|Documento|EstadoDocumento|NivelProfesional|AreaCertificacion|ArticuloSubindice)::(?:create|insert|update|upsert|firstOrCreate|updateOrCreate|destroy|truncate)\b/', $src, $e)) {
                $violaciones[] = "{$rel}: Eloquent con escritura sobre un catálogo protegido ({$e[0]})";
            }
            // Tablas dinámicas con escritura
            if (preg_match_all('/DB::table\(\s*\$[^)]*\)([^;]*);/s', $src, $m, PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    if (preg_match('/'.$verbos.'/', $x[1])) {
                        if (!isset(self::DINAMICAS_REVISADAS[$rel])) {
                            $revision[] = "{$rel}: DB::table(\$variable) con escritura";
                        }
                    }
                }
            }
        }

        return [array_values(array_unique($violaciones)), array_values(array_unique($revision))];
    }
}
