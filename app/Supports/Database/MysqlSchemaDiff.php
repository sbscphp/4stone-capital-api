<?php

namespace App\Supports\Database;

/**
 * Turns the difference between two MySQL `SHOW CREATE TABLE` outputs into the ALTER statements that
 * bring the current table in line with the desired one.
 *
 *     $diff = new MysqlSchemaDiff;
 *     $diff->table('rooms', $currentCreateSql, $desiredCreateSql);
 *     $diff->createTable('watchlists', $desiredCreateSql);
 *     $diff->statements(); // foreign keys dropped first, added last
 *
 * Statements are grouped into phases so a foreign key never blocks a column or index change: every
 * stale foreign key is dropped before any table is altered, and every new one is added after. All
 * other changes to a table go into one ALTER TABLE, which MySQL applies atomically and which lets
 * clauses depend on each other (an AUTO_INCREMENT column and the key it needs). Columns are
 * compared by name, so a renamed column shows up as a drop plus an add.
 */
class MysqlSchemaDiff
{
    /**
     * @var array{drop_foreign_keys: list<string>, tables: list<string>, add_foreign_keys: list<string>}
     */
    private array $phases = ['drop_foreign_keys' => [], 'tables' => [], 'add_foreign_keys' => []];

    /**
     * Queue a table that exists in the desired schema only. Its foreign keys are held back to the
     * last phase so the tables they reference can be created first.
     */
    public function createTable(string $table, string $desiredSql): self
    {
        $desired = self::parse($desiredSql);
        $definitions = [...$desired['columns'], ...$desired['indexes'], ...$desired['checks']];

        $this->phases['tables'][] = 'CREATE TABLE '.self::quote($table)." (\n    "
            .implode(",\n    ", $definitions)
            ."\n) ".preg_replace('/\s*AUTO_INCREMENT=\d+/', '', $desired['options']);

        foreach ($desired['foreignKeys'] as $definition) {
            $this->phases['add_foreign_keys'][] = self::alter($table, ["ADD {$definition}"]);
        }

        return $this;
    }

    /**
     * Queue the statements that turn the current table into the desired one.
     */
    public function table(string $table, string $currentSql, string $desiredSql): self
    {
        $current = self::parse($currentSql);
        $desired = self::parse($desiredSql);
        $clauses = [];

        foreach (self::changed($current['foreignKeys'], $desired['foreignKeys']) as $name) {
            $this->phases['drop_foreign_keys'][] = self::alter($table, ['DROP FOREIGN KEY '.self::quote($name)]);
        }

        foreach (self::added($current['foreignKeys'], $desired['foreignKeys']) as $name) {
            $this->phases['add_foreign_keys'][] = self::alter($table, ["ADD {$desired['foreignKeys'][$name]}"]);
        }

        foreach (self::changed($current['indexes'], $desired['indexes']) as $name) {
            $clauses[] = $name === 'PRIMARY' ? 'DROP PRIMARY KEY' : 'DROP INDEX '.self::quote($name);
        }

        foreach (self::changed($current['checks'], $desired['checks']) as $name) {
            $clauses[] = 'DROP CONSTRAINT '.self::quote($name);
        }

        foreach (array_keys(array_diff_key($current['columns'], $desired['columns'])) as $name) {
            $clauses[] = 'DROP COLUMN '.self::quote($name);
        }

        $previousColumn = null;

        foreach ($desired['columns'] as $name => $definition) {
            if (! isset($current['columns'][$name])) {
                $clauses[] = "ADD COLUMN {$definition} ".($previousColumn === null ? 'FIRST' : 'AFTER '.self::quote($previousColumn));
            } elseif ($current['columns'][$name] !== $definition) {
                $clauses[] = "MODIFY COLUMN {$definition}";
            }

            $previousColumn = $name;
        }

        foreach (self::added($current['indexes'], $desired['indexes']) as $name) {
            $clauses[] = "ADD {$desired['indexes'][$name]}";
        }

        foreach (self::added($current['checks'], $desired['checks']) as $name) {
            $clauses[] = "ADD {$desired['checks'][$name]}";
        }

        if ($clauses !== []) {
            $this->phases['tables'][] = self::alter($table, $clauses);
        }

        return $this;
    }

    /**
     * Every queued statement, in the order it has to run.
     *
     * @return list<string>
     */
    public function statements(): array
    {
        return [...$this->phases['drop_foreign_keys'], ...$this->phases['tables'], ...$this->phases['add_foreign_keys']];
    }

    /**
     * Whether the statement throws data away (it drops a column).
     */
    public static function isDestructive(string $statement): bool
    {
        return preg_match('/^\s+DROP COLUMN /m', $statement) === 1;
    }

    /**
     * Split a `SHOW CREATE TABLE` statement into its definitions, keyed by name.
     *
     * Column collations are normalised so only a deliberate one is compared: the character set is
     * dropped when a collation follows it (the collation implies it), and a collation equal to the
     * table's default is dropped entirely. Otherwise a table created on a connection with a
     * different default collation would show every text column as changed.
     *
     * @return array{columns: array<string, string>, indexes: array<string, string>, foreignKeys: array<string, string>, checks: array<string, string>, options: string}
     */
    public static function parse(string $createSql): array
    {
        $parsed = ['columns' => [], 'indexes' => [], 'foreignKeys' => [], 'checks' => [], 'options' => ''];

        $body = substr($createSql, strpos($createSql, '(') + 1);
        $closingParenthesis = strrpos($body, "\n)");
        $parsed['options'] = trim(substr($body, $closingParenthesis + 2));

        $columnPatterns = ['/ CHARACTER SET \w+(?= COLLATE )/'];

        if (preg_match('/\bCOLLATE=(\w+)/', $parsed['options'], $match)) {
            $columnPatterns[] = '/ COLLATE '.preg_quote($match[1], '/').'\b/';
        }

        foreach (explode("\n", substr($body, 0, $closingParenthesis)) as $line) {
            $line = rtrim(trim($line), ',');

            if ($line === '') {
                continue;
            }

            if (preg_match('/^`((?:[^`]|``)+)`/', $line, $match)) {
                $parsed['columns'][self::unquote($match[1])] = preg_replace($columnPatterns, '', $line);
            } elseif (str_starts_with($line, 'PRIMARY KEY')) {
                $parsed['indexes']['PRIMARY'] = $line;
            } elseif (preg_match('/^(?:UNIQUE |FULLTEXT |SPATIAL )?KEY `((?:[^`]|``)+)`/', $line, $match)) {
                $parsed['indexes'][self::unquote($match[1])] = $line;
            } elseif (preg_match('/^CONSTRAINT `((?:[^`]|``)+)` FOREIGN KEY/', $line, $match)) {
                $parsed['foreignKeys'][self::unquote($match[1])] = $line;
            } elseif (preg_match('/^CONSTRAINT `((?:[^`]|``)+)` CHECK/', $line, $match)) {
                $parsed['checks'][self::unquote($match[1])] = $line;
            }
        }

        return $parsed;
    }

    /**
     * Names present in the current definitions that are gone or defined differently in the desired ones.
     *
     * @param  array<string, string>  $current
     * @param  array<string, string>  $desired
     * @return list<string>
     */
    private static function changed(array $current, array $desired): array
    {
        return array_keys(array_filter(
            $current,
            fn (string $definition, string $name): bool => ($desired[$name] ?? null) !== $definition,
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * Names in the desired definitions that are new or defined differently from the current ones.
     *
     * @param  array<string, string>  $current
     * @param  array<string, string>  $desired
     * @return list<string>
     */
    private static function added(array $current, array $desired): array
    {
        return self::changed($desired, $current);
    }

    /**
     * @param  list<string>  $clauses
     */
    private static function alter(string $table, array $clauses): string
    {
        return 'ALTER TABLE '.self::quote($table)."\n    ".implode(",\n    ", $clauses);
    }

    private static function unquote(string $identifier): string
    {
        return str_replace('``', '`', $identifier);
    }

    private static function quote(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }
}
