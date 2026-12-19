<?php

namespace App\Console\Commands;

use App\Support\DatabaseCopier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Moving a site from MySQL to Supabase: every record, with its id, so accounts, passwords, survey answers and
 * every link between them carry over. The old database is only read, never changed, so going back is a matter
 * of setting DB_CONNECTION to the old value again. Steps for people: docs/moving-to-supabase.md.
 */
#[Signature('sunates:copy-to-supabase
    {--from= : Connection to copy from (default: the one the site uses now, DB_CONNECTION)}
    {--to=supabase : Connection to copy into (default: the SUPABASE_DB_* settings)}
    {--replace : Allow erasing a target that already holds records}
    {--yes : Do not ask for confirmation}')]
#[Description('Copy every record from the current database (MySQL) into Supabase, then check nothing is missing')]
class CopyToSupabase extends Command
{
    public function handle(): int
    {
        $from = $this->option('from') ?: DB::getDefaultConnection();
        $to = (string) $this->option('to');

        if ($from === $to || $this->sameDatabase($from, $to)) {
            $this->error("Copying from and to the same database ({$from} → {$to}) would erase it. Check DB_CONNECTION and SUPABASE_DB_* in backend/.env.");

            return self::FAILURE;
        }

        try {
            $source = DB::connection($from);
            $target = DB::connection($to);
            $sourceMigrations = DatabaseCopier::migrationsRun($source);
            $nonEmpty = DatabaseCopier::nonEmptyTables($target);
        } catch (Throwable $e) {
            $this->error('Could not connect: '.$e->getMessage());
            $this->line('Check the database settings in backend/.env (and for Supabase, that the project is not paused).');

            return self::FAILURE;
        }

        if ($sourceMigrations === []) {
            $this->error("The database to copy from ({$from}) has no tables of this app.");

            return self::FAILURE;
        }
        $migrator = app('migrator');
        $expected = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
        sort($expected);
        if ($sourceMigrations !== $expected) {
            $this->error("The old database is not up to date with this version of the app. Run `php artisan migrate` first (while DB_CONNECTION={$from}), then try again.");
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }
        if ($nonEmpty && ! $this->option('replace')) {
            $this->error('The target already holds records ('.implode(', ', array_slice($nonEmpty, 0, 5)).(count($nonEmpty) > 5 ? ', …' : '').').');
            $this->line('Nothing was changed. If you are sure those records may be erased, run the command again with --replace.');

            return self::FAILURE;
        }

        $this->line("From: <info>{$this->describe($from)}</info> (only read, never changed)");
        $this->line("To:   <info>{$this->describe($to)}</info> (".($nonEmpty ? '<error>its records will be ERASED</error>' : 'empty').')');
        if (! $this->option('yes') && ! $this->confirm('Copy every record now?')) {
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        $this->line('Making the tables…');
        DatabaseCopier::freshTables($to);
        $target = DB::connection($to);

        $tables = DatabaseCopier::tables($target);
        $this->line('Copying '.count($tables).' tables…');
        $bar = $this->output->createProgressBar(array_sum(array_map(
            fn ($t) => DatabaseCopier::connectionFor($source, $t)->table($t)->count(), $tables)));
        DatabaseCopier::write($target, DatabaseCopier::readAll($source, $tables), fn (string $table, int $n) => $bar->advance($n));
        $bar->finish();
        $this->newLine();

        return $this->check($source, $target, $tables) ? self::SUCCESS : self::FAILURE;
    }

    private function check($source, $target, array $tables): bool
    {
        $rows = [];
        $ok = true;
        foreach ($tables as $table) {
            $before = DatabaseCopier::connectionFor($source, $table)->table($table)->count();
            $after = $target->table($table)->count();
            $ok = $ok && $before === $after;
            if ($before || $after) {
                $rows[] = [$table, number_format($before), number_format($after), $before === $after ? 'ok' : 'DIFFERENT'];
            }
        }
        $this->table(['Table', 'Old database', 'Supabase', ''], $rows);

        if (! $ok) {
            $this->error('Some tables do not match. Keep using the old database (do not change DB_CONNECTION) and ask for help.');

            return false;
        }

        $this->info('Every record was copied.');
        $this->line('Next: in backend/.env set DB_CONNECTION='.$target->getName().', then restart the site (stop.cmd, start.cmd).');
        $this->line('Staff sign in again once; alumni stay signed in. To go back, set DB_CONNECTION to the old value.');

        return true;
    }

    private function describe(string $name): string
    {
        $c = config("database.connections.{$name}");

        return sprintf('%s, %s database "%s" on %s', $name, $c['driver'] ?? '?', $c['database'] ?? '?', $c['host'] ?? 'local file');
    }

    private function sameDatabase(string $a, string $b): bool
    {
        $x = config("database.connections.{$a}");
        $y = config("database.connections.{$b}");

        return $x && $y && ($x['host'] ?? null) === ($y['host'] ?? null) && (string) ($x['port'] ?? '') === (string) ($y['port'] ?? '')
            && ($x['database'] ?? null) === ($y['database'] ?? null)
            && ($x['search_path'] ?? 'public') === ($y['search_path'] ?? 'public');
    }
}
