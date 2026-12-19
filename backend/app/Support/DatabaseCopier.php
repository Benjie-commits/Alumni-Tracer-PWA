<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Moves every record of the app from one database to another (MySQL to Supabase, or into and out of a backup
 * file), keeping the ids so every link between records still holds. Used by sunates:copy-to-supabase,
 * sunates:backup and sunates:restore.
 *
 * The target always gets its tables from this app's own migrations, so it ends up exactly as `php artisan migrate`
 * would make it on that kind of database; only the rows come from the source.
 */
final class DatabaseCopier
{
    /** Never copied: rebuilt by migrate, or short-lived (sign-in sessions, cache, queued jobs, reset links). */
    public const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    private const CHUNK = 250;

    /** The tables to copy, each after the tables it points to. */
    public static function tables(Connection $db): array
    {
        return array_keys(self::plan($db)['order']);
    }

    /**
     * Tables in an order that keeps foreign keys valid, plus the links that form a loop (a survey cycle points
     * to its current version, which points back to its cycle). Those columns are copied as empty and filled in
     * once both rows exist.
     *
     * @return array{order: array<string, true>, deferred: array<string, list<string>>}
     */
    public static function plan(Connection $db): array
    {
        $schema = $db->getSchemaBuilder();
        $tables = array_values(array_diff(self::tableNames($db), self::SKIP));
        $needs = [];
        $nullable = [];
        foreach ($tables as $table) {
            foreach ($schema->getColumns($table) as $column) {
                $nullable[$table][$column['name']] = $column['nullable'];
            }
            foreach ($schema->getForeignKeys($table) as $key) {
                if (in_array($key['foreign_table'], $tables, true)) {
                    $needs[$table][$key['columns'][0]] = $key['foreign_table'];
                }
            }
        }

        $order = [];
        $deferred = [];
        $left = $tables;
        sort($left);
        while ($left) {
            $ready = array_values(array_filter($left, fn ($t) => array_diff(array_values($needs[$t] ?? []), array_keys($order)) === []));
            if ($ready === []) {
                // A loop: wait for one optional link, fill it in at the end.
                [$table, $column] = self::loopToBreak($left, $needs, $nullable, $order);
                unset($needs[$table][$column]);
                $deferred[$table][] = $column;

                continue;
            }
            foreach ($ready as $table) {
                $order[$table] = true;
            }
            $left = array_values(array_diff($left, $ready));
        }

        return ['order' => $order, 'deferred' => $deferred];
    }

    /** Number of rows in each table. */
    public static function counts(Connection $db, array $tables): array
    {
        return collect($tables)->mapWithKeys(fn ($t) => [$t => $db->table($t)->count()])->all();
    }

    /** Tables (of those this app copies) that already hold rows. */
    public static function nonEmptyTables(Connection $db): array
    {
        $present = array_values(array_diff(self::tableNames($db), self::SKIP));

        return array_values(array_filter($present, fn ($t) => $db->table($t)->exists()));
    }

    /** Migrations recorded as run, so two databases can be checked to have the same tables and columns. */
    public static function migrationsRun(Connection $db): array
    {
        return $db->getSchemaBuilder()->hasTable('migrations')
            ? $db->table('migrations')->orderBy('migration')->pluck('migration')->all()
            : [];
    }

    /**
     * Give the target fresh, empty tables from this app's migrations. Migrations look at the default connection
     * to decide what the database needs (PostgreSQL gets case-insensitive emails), so the target is made the
     * default while they run.
     */
    public static function freshTables(string $target): void
    {
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection($target);
        try {
            $exit = Artisan::call('migrate:fresh', ['--database' => $target, '--force' => true]);
            if ($exit !== 0) {
                throw new RuntimeException('Making the tables failed: '.trim(Artisan::output()));
            }
        } finally {
            DB::setDefaultConnection($default);
        }

        // A migration may have added starting rows; the copy brings its own, with their original ids.
        $db = DB::connection($target);
        foreach (self::tables($db) as $table) {
            if ($db->table($table)->exists()) {
                $db->getDriverName() === 'pgsql'
                    ? $db->statement('TRUNCATE TABLE '.$db->getQueryGrammar()->wrapTable($table).' RESTART IDENTITY CASCADE')
                    : $db->table($table)->delete();
            }
        }
    }

    /** Read one table, in primary-key order, a chunk at a time. */
    public static function rows(Connection $db, string $table): iterable
    {
        $query = $db->table($table);
        foreach (self::primaryKey($db, $table) as $column) {
            $query->orderBy($column);
        }

        foreach ($query->lazy(self::CHUNK) as $row) {
            yield (array) $row;
        }
    }

    /**
     * Write rows into the target, table by table, in one transaction: if anything fails, nothing is left half-copied.
     *
     * @param  iterable<array{0: string, 1: array}>  $rows  [table, row] pairs, grouped by table, in plan order
     */
    public static function write(Connection $target, iterable $rows, ?callable $progress = null): void
    {
        $plan = self::plan($target);
        $schema = $target->getSchemaBuilder();
        $columns = [];
        $booleans = [];
        $later = []; // table => column => [primary key value => value]

        $target->transaction(function () use ($target, $rows, $plan, $schema, &$columns, &$booleans, &$later, $progress) {
            $batch = [];
            $current = null;
            $flush = function () use (&$batch, &$current, $target, $progress) {
                if ($batch) {
                    $target->table($current)->insert($batch);
                    $progress && $progress($current, count($batch));
                    $batch = [];
                }
            };

            foreach ($rows as [$table, $row]) {
                if (! isset($plan['order'][$table])) {
                    throw new RuntimeException("The source has a table this app does not know: {$table}. Is it the right database?");
                }
                if ($table !== $current) {
                    $flush();
                    $current = $table;
                    if (! isset($columns[$table])) {
                        foreach ($schema->getColumns($table) as $column) {
                            $columns[$table][$column['name']] = true;
                            if (in_array(strtolower($column['type_name']), ['bool', 'boolean'], true)) {
                                $booleans[$table][] = $column['name'];
                            }
                        }
                    }
                }

                if ($unknown = array_diff(array_keys($row), array_keys($columns[$table]))) {
                    throw new RuntimeException("{$table}.".implode(', ', $unknown).' is not in the new tables. Run `php artisan migrate` on the old database first.');
                }
                foreach ($booleans[$table] ?? [] as $column) {
                    if (array_key_exists($column, $row) && $row[$column] !== null) {
                        $row[$column] = (bool) $row[$column]; // MySQL keeps true/false as 1/0
                    }
                }
                foreach ($plan['deferred'][$table] ?? [] as $column) {
                    if (($row[$column] ?? null) !== null) {
                        $later[$table][$column][$row['id']] = $row[$column];
                        $row[$column] = null;
                    }
                }

                $batch[] = $row;
                if (count($batch) >= self::CHUNK) {
                    $flush();
                }
            }
            $flush();

            foreach ($later as $table => $byColumn) {
                foreach ($byColumn as $column => $values) {
                    foreach ($values as $id => $value) {
                        $target->table($table)->where('id', $id)->update([$column => $value]);
                    }
                }
            }

            self::resetIdCounters($target);
        });
    }

    /** All rows of the source, as [table, row] pairs in a safe order. */
    public static function readAll(Connection $source, array $tables): iterable
    {
        foreach ($tables as $table) {
            foreach (self::rows(self::connectionFor($source, $table), $table) as $row) {
                yield [$table, $row];
            }
        }
    }

    /**
     * The verification log can live in a database of its own (VERIFICATION_DB_CONNECTION). When it does, it is
     * read from there.
     */
    public static function connectionFor(Connection $source, string $table): Connection
    {
        $separate = config('sunates.verification.connection');

        return $table === 'credential_verification_requests' && $separate && $source->getName() === DB::getDefaultConnection()
            ? DB::connection($separate)
            : $source;
    }

    /** After inserting rows with their own ids, PostgreSQL must be told to number new rows after the highest one. */
    private static function resetIdCounters(Connection $db): void
    {
        if ($db->getDriverName() !== 'pgsql') {
            return; // MySQL moves its counter past inserted ids by itself
        }
        foreach (self::tables($db) as $table) {
            if (! $db->getSchemaBuilder()->hasColumn($table, 'id')) {
                continue;
            }
            $sequence = $db->selectOne('select pg_get_serial_sequence(?, ?) as s', [$table, 'id'])?->s;
            if ($sequence) {
                $max = $db->table($table)->max('id');
                $db->select('select setval(?, ?, ?)', [$sequence, $max ?? 1, $max !== null]);
            }
        }
    }

    private static function tableNames(Connection $db): array
    {
        $schema = $db->getSchemaBuilder();

        // PostgreSQL: only this app's schema (Supabase keeps its own tables in others, such as auth and storage).
        $own = trim(explode(',', (string) ($db->getConfig('search_path') ?: 'public'))[0], ' "');

        return collect($schema->getTables())
            ->filter(fn ($t) => $db->getDriverName() !== 'pgsql' || ($t['schema'] ?? 'public') === $own)
            ->pluck('name')->unique()->values()->all();
    }

    private static function primaryKey(Connection $db, string $table): array
    {
        foreach ($db->getSchemaBuilder()->getIndexes($table) as $index) {
            if ($index['primary']) {
                return $index['columns'];
            }
        }

        return [array_column($db->getSchemaBuilder()->getColumns($table), 'name')[0]];
    }

    private static function loopToBreak(array $left, array $needs, array $nullable, array $done): array
    {
        foreach ($left as $table) {
            foreach ($needs[$table] ?? [] as $column => $parent) {
                if (! isset($done[$parent]) && ($nullable[$table][$column] ?? false)) {
                    return [$table, $column];
                }
            }
        }

        throw new RuntimeException('These tables point to each other in a way that cannot be copied: '.implode(', ', $left));
    }
}
