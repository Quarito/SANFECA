<?php

/**
 * Lector del ESQUEMA FÍSICO REAL exportado con pg_dump --schema-only (database/modelo_actual_8088/esquema.sql).
 * Devuelve la misma forma que ModeloOficial::leer() (tablas, columnas, PK, FK e índices) para que la verificación
 * del esquema compare la base contra la referencia estructural vigente: la base real de 8088.
 * No modifica el archivo ni ejecuta SQL.
 */
final class ModeloFisico
{
    private const TIPOS = [
        'integer' => 'INT4', 'character varying' => 'VARCHAR', 'boolean' => 'BOOL', 'date' => 'DATE',
        'time without time zone' => 'TIME', 'money' => 'MONEY', 'bigint' => 'INT8', 'smallint' => 'INT2',
        'text' => 'TEXT', 'numeric' => 'NUMERIC', 'timestamp without time zone' => 'TIMESTAMP',
    ];

    /** @return array{tablas: array<string, array>, fks: list<array>, indices: list<array>} */
    public static function leer(string $ruta): array
    {
        $sql = (string) file_get_contents($ruta);
        $tablas = [];
        preg_match_all('/^CREATE TABLE public\.(\w+) \((.*?)\n\);/ms', $sql, $m, PREG_SET_ORDER);
        foreach ($m as [$_, $tabla, $cuerpo]) {
            $columnas = [];
            foreach (explode("\n", trim($cuerpo)) as $linea) {
                $linea = rtrim(trim($linea), ',');
                if ($linea === '') {
                    continue;
                }
                // PostgreSQL 18 puede exportar la restricción NOT NULL con nombre: «CONSTRAINT <nombre> NOT NULL».
                if (!preg_match('/^(\w+) ([a-z ]+?)(?:\((\d+)\))?((?: CONSTRAINT \w+)? NOT NULL)?(?: DEFAULT .*)?$/', $linea, $c)) {
                    throw new RuntimeException("Línea no reconocida en {$tabla}: {$linea}");
                }
                $tipo = self::TIPOS[$c[2]] ?? throw new RuntimeException("Tipo no reconocido en {$tabla}.{$c[1]}: {$c[2]}");
                $columnas[$c[1]] = ['tipo' => $tipo, 'longitud' => ($c[3] ?? '') !== '' ? (int) $c[3] : null, 'nulo' => empty($c[4])];
            }
            $tablas[$tabla] = ['columnas' => $columnas, 'pk' => []];
        }
        // SERIAL: columnas con valor por omisión de una secuencia.
        preg_match_all("/^ALTER TABLE ONLY public\.(\w+) ALTER COLUMN (\w+) SET DEFAULT nextval\(/m", $sql, $s, PREG_SET_ORDER);
        foreach ($s as [$_, $tabla, $col]) {
            if (isset($tablas[$tabla]['columnas'][$col])) {
                $tablas[$tabla]['columnas'][$col]['tipo'] = 'SERIAL';
            }
        }
        preg_match_all('/^ALTER TABLE ONLY public\.(\w+)\s+ADD CONSTRAINT (\w+) PRIMARY KEY \((.*?)\);/ms', $sql, $p, PREG_SET_ORDER);
        foreach ($p as [$_, $tabla, $nombre, $cols]) {
            $tablas[$tabla]['pk'] = array_map('trim', explode(',', $cols));
            $tablas[$tabla]['pk_nombre'] = $nombre;
        }
        preg_match_all('/^ALTER TABLE ONLY public\.(\w+)\s+ADD CONSTRAINT (\w+) FOREIGN KEY \((\w+)\) REFERENCES public\.(\w+)\((\w+)\)(?: ON UPDATE (\w+))?(?: ON DELETE (\w+))?;/ms', $sql, $f, PREG_SET_ORDER);
        $regla = fn (?string $r) => ['RESTRICT' => 'r', 'CASCADE' => 'c', 'SET' => 'n'][$r ?? ''] ?? 'a';   // sin cláusula = NO ACTION
        $fks = array_map(fn ($x) => ['tabla' => $x[1], 'nombre' => $x[2], 'columna' => $x[3], 'referencia' => $x[4], 'columna_referencia' => $x[5],
            'al_actualizar' => $regla($x[6] ?? null), 'al_eliminar' => $regla($x[7] ?? null)], $f);
        preg_match_all('/^CREATE (UNIQUE )?INDEX (\w+) ON public\.(\w+) USING \w+ \((.*?)\);/m', $sql, $i, PREG_SET_ORDER);
        $indices = array_map(fn ($x) => ['nombre' => $x[2], 'tabla' => $x[3], 'unico' => trim($x[1]) !== '',
            'columnas' => array_map('trim', explode(',', $x[4]))], $i);

        return compact('tablas', 'fks', 'indices');
    }
}
