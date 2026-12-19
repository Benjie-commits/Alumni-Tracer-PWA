<?php

namespace App\Console\Commands;

use App\Support\DatabaseCopier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Every record in one compressed file, readable back with sunates:restore. Supabase's free plan keeps no backups,
 * and this needs no extra software on the computer that runs the site; the scheduler runs it every night.
 *
 * The files hold personal data (names, contacts, password hashes): by default they stay in storage/app/private/backups,
 * which the web server never serves. BACKUP_PATH can point at a synced folder so a copy leaves this computer.
 */
#[Signature('sunates:backup {--keep= : How many backup files to keep (default: BACKUP_KEEP, 14)}')]
#[Description('Save every record to a backup file (restore with sunates:restore)')]
class BackupDatabase extends Command
{
    public const FORMAT = 1;

    public static function folder(): string
    {
        return rtrim((string) config('sunates.backups.path'), '/\\');
    }

    public function handle(): int
    {
        $db = DB::connection();
        $tables = DatabaseCopier::tables($db);
        $folder = self::folder();
        if (! is_dir($folder) && ! mkdir($folder, 0700, true) && ! is_dir($folder)) {
            throw new RuntimeException("Cannot create {$folder}");
        }

        $final = $folder.'/sunates-'.now(config('sunates.timezone'))->format('Ymd-His').'.jsonl.gz';
        $partial = $final.'.part'; // a file is only given its real name once it is complete and checked
        $out = gzopen($partial, 'wb6');
        $counts = array_fill_keys($tables, 0);
        try {
            self::put($out, [
                'sunates_backup' => self::FORMAT,
                'made_at' => now()->toIso8601String(),
                'database' => $db->getDriverName(),
                'migrations' => DatabaseCopier::migrationsRun($db),
                'tables' => $tables,
            ]);
            foreach (DatabaseCopier::readAll($db, $tables) as [$table, $row]) {
                self::put($out, ['t' => $table, 'r' => $row]);
                $counts[$table]++;
            }
            self::put($out, ['end' => true, 'counts' => $counts]);
        } finally {
            gzclose($out);
        }
        @chmod($partial, 0600);

        // A backup that cannot be read back is not a backup.
        $read = array_fill_keys($tables, 0);
        foreach (self::read($partial) as [$table]) {
            $read[$table]++;
        }
        if ($read !== $counts) {
            @unlink($partial);
            $this->error('The backup file did not read back correctly, so it was deleted. Nothing else was changed.');

            return self::FAILURE;
        }
        rename($partial, $final);

        $this->prune((int) ($this->option('keep') ?: config('sunates.backups.keep')));
        $this->info(sprintf('Saved %s records to %s (%s KB).', number_format(array_sum($counts)), $final, number_format(filesize($final) / 1024)));

        return self::SUCCESS;
    }

    /**
     * The header, then each [table, row]. Checks the file is complete: a backup cut short (disk full, power cut)
     * is refused rather than restored halfway.
     *
     * @return \Generator<int, array{0: string, 1: array}, mixed, array> the header, when finished
     */
    public static function read(string $path): \Generator
    {
        $in = @gzopen($path, 'rb');
        if (! $in) {
            throw new RuntimeException("Cannot open {$path}");
        }
        try {
            $header = json_decode((string) gzgets($in), true);
            if (($header['sunates_backup'] ?? null) !== self::FORMAT) {
                throw new RuntimeException("{$path} is not a backup made by sunates:backup.");
            }
            $ended = false;
            while (($line = gzgets($in)) !== false) {
                $entry = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                if (isset($entry['end'])) {
                    $ended = true;
                    break;
                }
                yield [$entry['t'], $entry['r']];
            }
            if (! $ended) {
                throw new RuntimeException("{$path} is incomplete (the backup was cut short). Use an older one.");
            }

            return $header;
        } finally {
            gzclose($in);
        }
    }

    /** Only the header: which version of the app made it, and its tables. */
    public static function header(string $path): array
    {
        $in = @gzopen($path, 'rb');
        if (! $in) {
            throw new RuntimeException("Cannot open {$path}");
        }
        $header = json_decode((string) gzgets($in), true) ?: [];
        gzclose($in);

        return $header;
    }

    private static function put($out, array $entry): void
    {
        gzwrite($out, json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }

    private function prune(int $keep): void
    {
        $files = glob(self::folder().'/sunates-*.jsonl.gz') ?: [];
        rsort($files); // names sort by date, newest first
        foreach (array_slice($files, max(1, $keep)) as $old) {
            @unlink($old);
        }
    }
}
