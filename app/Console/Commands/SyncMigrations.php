<?php

namespace App\Console\Commands;

use App\Supports\Database\MysqlSchemaDiff;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Database\Connection;
use Illuminate\Database\Console\Migrations\BaseCommand;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Syncs a database with migration files that were edited in place.
 *
 * The migrations are run into a throwaway shadow database on the same server, and the shadow's
 * schema is compared with the real one table by table. The differences — new, changed or removed
 * columns, indexes and foreign keys — are applied as ALTER statements, so a column can be added to
 * its original create migration instead of a new migration.
 *
 * Development and staging only. Once production holds real data, schema changes ship as new,
 * reviewed migrations (see .ai/rules/migrations.md); in production this command only previews.
 */
#[Signature('migrate:sync
    {--database=mysql : The database connection to sync}
    {--path=* : The path(s) to the migrations files to compare against}
    {--realpath : Indicate any provided migration file paths are pre-resolved absolute paths}
    {--pretend : Show the SQL statements without running them}
    {--force : Apply the changes without the confirmation prompt}')]
#[Description('Apply edits made to existing migration files to the database without a new migration')]
class SyncMigrations extends BaseCommand
{
    private const SHADOW_CONNECTION = 'migrate_sync_shadow';

    private const SUPPORTED_DRIVERS = ['mysql', 'mariadb'];

    public function __construct(protected Migrator $migrator)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $connectionName = (string) $this->option('database');
        $config = config("database.connections.{$connectionName}");

        if (! is_array($config)) {
            $this->components->error("Database connection [{$connectionName}] is not configured.");

            return self::FAILURE;
        }

        if (! in_array($config['driver'] ?? null, self::SUPPORTED_DRIVERS, true)) {
            $this->components->error("Only MySQL and MariaDB connections can be synced; [{$connectionName}] uses [{$config['driver']}].");

            return self::FAILURE;
        }

        if (empty($config['database'])) {
            $this->components->error("Connection [{$connectionName}] has no database selected.");

            return self::FAILURE;
        }

        if ($this->laravel->isProduction() && ! $this->option('pretend')) {
            $this->components->error('migrate:sync only previews in production (--pretend). Ship schema changes as new migrations.');

            return self::FAILURE;
        }

        $paths = $this->getMigrationPaths();
        $pendingMigrations = $this->pendingMigrations($connectionName, $paths);

        if ($pendingMigrations === null) {
            $this->components->error("[{$config['database']}] has never been migrated. Run [php artisan migrate --database={$connectionName}] first.");

            return self::FAILURE;
        }

        if ($pendingMigrations !== []) {
            $this->components->error('There are migrations that have not run yet. Run [php artisan migrate] first, then sync:');
            $this->components->bulletList($pendingMigrations);

            return self::FAILURE;
        }

        $connection = DB::connection($connectionName);
        $shadowDatabase = substr($config['database'], 0, 52).'_sync_shadow';

        try {
            $this->components->task('Building the schema from the migration files', fn () => $this->migrateShadowDatabase($connection, $config, $shadowDatabase, $paths));

            [$diff, $untrackedTables] = $this->diff($connection, DB::connection(self::SHADOW_CONNECTION));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            $this->dropShadowDatabase($connection, $shadowDatabase);
        }

        if ($untrackedTables !== []) {
            $this->components->warn('These tables are not created by any migration and were left untouched:');
            $this->components->bulletList($untrackedTables);
        }

        $statements = $diff->statements();

        if ($statements === []) {
            $this->components->info("[{$config['database']}] already matches the migration files.");

            return self::SUCCESS;
        }

        $this->components->info('The following statements bring the database in line with the migration files:');

        foreach ($statements as $statement) {
            foreach (explode("\n", "{$statement};") as $line) {
                $this->line(str_starts_with(ltrim($line), 'DROP COLUMN') ? "  <fg=red>{$line}</>" : "  {$line}");
            }

            $this->newLine();
        }

        if ($this->option('pretend')) {
            return self::SUCCESS;
        }

        if (array_filter($statements, MysqlSchemaDiff::isDestructive(...)) !== []) {
            $this->components->warn('Lines in red drop columns and their data. A renamed column also appears as a drop and an add.');
        }

        if (! $this->option('force') && ! $this->confirm("Apply these changes to [{$config['database']}]?")) {
            $this->components->info('Cancelled. Nothing was changed.');

            return self::SUCCESS;
        }

        foreach ($statements as $index => $statement) {
            try {
                $connection->statement($statement);
            } catch (Throwable $exception) {
                $this->components->error("Failed on: {$statement}");
                $this->line("  {$exception->getMessage()}");
                $this->components->warn('MySQL cannot roll back schema changes; the '.$index.' statement(s) before this one were applied.');

                return self::FAILURE;
            }
        }

        $this->components->info(count($statements).' statement(s) applied.');

        return self::SUCCESS;
    }

    /**
     * The migration names under the paths that have not run on the connection, or null when the
     * connection has no migrations table at all.
     *
     * @param  list<string>  $paths
     * @return list<string>|null
     */
    private function pendingMigrations(string $connectionName, array $paths): ?array
    {
        return $this->migrator->usingConnection($connectionName, function () use ($paths): ?array {
            if (! $this->migrator->repositoryExists()) {
                return null;
            }

            return array_values(array_diff(
                array_keys($this->migrator->getMigrationFiles($paths)),
                $this->migrator->getRepository()->getRan(),
            ));
        });
    }

    /**
     * Create the shadow database with the real database's defaults and run the migrations into it.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $paths
     */
    private function migrateShadowDatabase(Connection $connection, array $config, string $shadowDatabase, array $paths): void
    {
        $defaults = $connection->selectOne(
            'select default_character_set_name as charset, default_collation_name as collation from information_schema.schemata where schema_name = ?',
            [$config['database']],
        );

        $connection->statement("DROP DATABASE IF EXISTS `{$shadowDatabase}`");
        $connection->statement("CREATE DATABASE `{$shadowDatabase}` CHARACTER SET {$defaults->charset} COLLATE {$defaults->collation}");

        config(['database.connections.'.self::SHADOW_CONNECTION => [...$config, 'database' => $shadowDatabase]]);

        $output = new BufferedOutput;

        try {
            $exitCode = Artisan::call('migrate', [
                '--database' => self::SHADOW_CONNECTION,
                '--path' => $paths,
                '--realpath' => true,
                '--force' => true,
            ], $output);
        } catch (Throwable $exception) {
            throw new RuntimeException("The migration files failed to run on a fresh database: {$exception->getMessage()}", previous: $exception);
        }

        if ($exitCode !== self::SUCCESS) {
            throw new RuntimeException("The migration files failed to run on a fresh database:\n".trim($output->fetch()));
        }
    }

    /**
     * Compare every migrated table in the shadow database with the real one.
     *
     * @return array{0: MysqlSchemaDiff, 1: list<string>}
     */
    private function diff(Connection $current, Connection $desired): array
    {
        $diff = new MysqlSchemaDiff;
        $currentTables = $this->tables($current);
        $desiredTables = $this->tables($desired);

        foreach ($desiredTables as $table) {
            $desiredSql = $this->createTableSql($desired, $table);

            if (in_array($table, $currentTables, true)) {
                $diff->table($table, $this->createTableSql($current, $table), $desiredSql);
            } else {
                $diff->createTable($table, $desiredSql);
            }
        }

        return [$diff, array_values(array_diff($currentTables, $desiredTables))];
    }

    /**
     * The base tables in the connection's database, without the migrations table.
     *
     * @return list<string>
     */
    private function tables(Connection $connection): array
    {
        $tables = array_column($connection->select(
            "select table_name as name from information_schema.tables where table_schema = ? and table_type = 'BASE TABLE' order by table_name",
            [$connection->getDatabaseName()],
        ), 'name');

        return array_values(array_diff($tables, [config('database.migrations.table')]));
    }

    private function createTableSql(Connection $connection, string $table): string
    {
        $row = (array) $connection->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');

        return $row['Create Table'];
    }

    private function dropShadowDatabase(Connection $connection, string $shadowDatabase): void
    {
        DB::purge(self::SHADOW_CONNECTION);
        $connection->statement("DROP DATABASE IF EXISTS `{$shadowDatabase}`");
    }
}
