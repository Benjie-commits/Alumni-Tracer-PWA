<?php

namespace App\Console\Commands;

use App\Support\DatabaseCopier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Put a sunates:backup file back. The database the site uses (DB_CONNECTION) gets fresh tables and the records
 * from the file. A file made by another version of the app is refused: restore it with that version.
 */
#[Signature('sunates:restore
    {file? : The backup file (default: the newest in the backup folder)}
    {--replace : Allow erasing a database that already holds records}
    {--yes : Do not ask for confirmation}')]
#[Description('Restore a backup made by sunates:backup into the database the site uses')]
class RestoreDatabase extends Command
{
    public function handle(): int
    {
        $file = $this->argument('file') ?: collect(glob(BackupDatabase::folder().'/sunates-*.jsonl.gz') ?: [])->sort()->last();
        if (! $file || ! is_file($file)) {
            $this->error('No backup file found'.($file ? ": {$file}" : ' in '.BackupDatabase::folder()).'.');

            return self::FAILURE;
        }

        $header = BackupDatabase::header($file);
        if (($header['sunates_backup'] ?? null) !== BackupDatabase::FORMAT) {
            $this->error("{$file} is not a backup made by sunates:backup.");

            return self::FAILURE;
        }
        $migrator = app('migrator');
        $expected = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
        sort($expected);
        if (($header['migrations'] ?? null) !== $expected) {
            $this->error('This backup was made by a different version of the app (its tables differ). Restore it with the version that made it.');

            return self::FAILURE;
        }

        $name = DB::getDefaultConnection();
        $nonEmpty = DatabaseCopier::nonEmptyTables(DB::connection($name));
        if ($nonEmpty && ! $this->option('replace')) {
            $this->error('The database already holds records. Nothing was changed. To erase them and restore the backup, add --replace.');

            return self::FAILURE;
        }

        $this->line("Backup:   <info>{$file}</info> (made {$header['made_at']})");
        $this->line("Database: <info>{$name}</info> (".($nonEmpty ? '<error>its records will be ERASED</error>' : 'empty').')');
        if (! $this->option('yes') && ! $this->confirm('Restore this backup now?')) {
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        DatabaseCopier::freshTables($name);
        $db = DB::connection($name);
        try {
            DatabaseCopier::write($db, BackupDatabase::read($file));
        } catch (Throwable $e) {
            $this->error('The restore stopped and was undone: '.$e->getMessage());

            return self::FAILURE;
        }

        $counts = DatabaseCopier::counts($db, DatabaseCopier::tables($db));
        $fromFile = $this->countsInFile($file);
        ksort($counts);
        ksort($fromFile);
        if ($counts !== $fromFile) {
            $this->error('The restored database does not match the backup. Do not use it; ask for help.');

            return self::FAILURE;
        }

        $this->info('Restored '.number_format(array_sum($counts)).' records. Restart the site (stop.cmd, start.cmd).');

        return self::SUCCESS;
    }

    private function countsInFile(string $file): array
    {
        $header = BackupDatabase::header($file);
        $counts = array_fill_keys($header['tables'] ?? [], 0);
        foreach (BackupDatabase::read($file) as [$table]) {
            $counts[$table] = ($counts[$table] ?? 0) + 1;
        }

        return $counts;
    }
}
