<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AlumniProfile;
use App\Models\EmploymentRecord;
use App\Models\MentorshipMatch;
use App\Models\Student;
use App\Models\TracerSurveyCycle;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\Phase2\Phase2TestCase;

/**
 * Moving to Supabase (sunates:copy-to-supabase) and nightly backups (sunates:backup / sunates:restore).
 *
 * The "other database" here is a separate schema in the same throwaway local test database, never Supabase.
 * The real MySQL-to-PostgreSQL copy was also checked by hand, value for value (see docs/moving-to-supabase.md).
 */
class DatabaseCopyTest extends Phase2TestCase
{
    private const TARGET = 'copytarget';

    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();

        // Its own connection: with reused (persistent) connections on, two settings for the same database would
        // otherwise share one, and the schema switch would move the main test connection too.
        $options = config('database.connections.pgsql.options');
        $options[\PDO::ATTR_PERSISTENT] = false;
        config(['database.connections.'.self::TARGET => ['search_path' => 'copytest', 'options' => $options] + config('database.connections.pgsql')]);
        DB::connection(self::TARGET)->statement('DROP SCHEMA IF EXISTS copytest CASCADE');
        DB::connection(self::TARGET)->statement('CREATE SCHEMA copytest');

        $this->backups = storage_path('framework/testing/backups-'.uniqid());
        config(['sunates.backups.path' => $this->backups]);
    }

    protected function tearDown(): void
    {
        DB::connection(self::TARGET)->statement('DROP SCHEMA IF EXISTS copytest CASCADE');
        DB::purge(self::TARGET);
        File::deleteDirectory($this->backups);

        parent::tearDown();
    }

    private function someRecords(): AlumniProfile
    {
        $profile = $this->graduate(['first_name' => 'Ëlla', 'last_name' => 'Ñambi-Okot']);
        $user = User::factory()->alumnus()->create(['email' => 'Ella.Nambi@Example.test']);
        $profile->update(['user_id' => $user->id]);
        $user->createToken('phone');
        EmploymentRecord::factory()->create(['alumni_profile_id' => $profile->id, 'is_current' => true]);
        $student = Student::factory()->create(['mentor_requested_at' => now()]);
        MentorshipMatch::create(['alumni_profile_id' => $profile->id, 'student_id' => $student->id, 'status' => 'active', 'started_at' => now()]);
        ActivityLog::create(['user_id' => $user->id, 'action' => 'alumni.updated', 'meta' => ['note' => 'ünïcode ✓'], 'changed_fields' => ['phone']]);

        return $profile;
    }

    private function counts(string $connection): array
    {
        $db = DB::connection($connection);
        $tables = \App\Support\DatabaseCopier::tables($db);
        sort($tables);

        return \App\Support\DatabaseCopier::counts($db, $tables);
    }

    // ---- moving to Supabase -------------------------------------------------------------------

    public function test_every_record_is_copied_with_its_id_and_the_copy_works_as_the_site_database(): void
    {
        $profile = $this->someRecords();

        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => self::TARGET, '--yes' => true])
            ->expectsOutputToContain('Every record was copied.')
            ->assertSuccessful();

        $this->assertSame($this->counts('pgsql'), $this->counts(self::TARGET));

        $copy = DB::connection(self::TARGET);
        $this->assertSame('Ëlla', $copy->table('alumni_profiles')->where('id', $profile->id)->value('first_name'));
        $this->assertTrue((bool) $copy->table('employment_records')->value('is_current'));
        $this->assertSame(['note' => 'ünïcode ✓'], json_decode($copy->table('activity_logs')->value('meta'), true));
        $this->assertSame(1, $copy->table('personal_access_tokens')->count(), 'alumni stay signed in');
        $this->assertSame(
            DB::table('users')->where('email', 'Ella.Nambi@Example.test')->value('password'),
            $copy->table('users')->where('email', 'ella.nambi@example.test')->value('password'),
            'the password carries over, and email still ignores capitals'
        );

        // The survey cycle <-> version loop is filled back in.
        $cycle = TracerSurveyCycle::first();
        $this->assertSame($cycle->current_version_id, $copy->table('tracer_survey_cycles')->where('id', $cycle->id)->value('current_version_id'));

        // New records are numbered after the copied ones.
        $max = (int) $copy->table('alumni_profiles')->max('id');
        $copy->table('schools')->insert(['name' => 'School of New Things', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertGreaterThan(DB::table('schools')->max('id'), $copy->table('schools')->max('id'));
        $this->assertSame($max, (int) $copy->table('alumni_profiles')->max('id'));
    }

    public function test_the_tests_can_never_reach_a_real_supabase_project(): void
    {
        $this->assertSame('supabase-is-not-used-in-tests.invalid', config('database.connections.supabase.host'));
        $this->assertEmpty(config('database.connections.supabase.password'));
    }

    public function test_it_refuses_to_copy_a_database_onto_itself(): void
    {
        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => 'pgsql', '--yes' => true])
            ->expectsOutputToContain('would erase it')
            ->assertFailed();
    }

    public function test_it_will_not_erase_a_target_that_holds_records_unless_told_to(): void
    {
        $this->someRecords();
        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => self::TARGET, '--yes' => true])->assertSuccessful();
        $before = $this->counts(self::TARGET);
        $this->graduate();

        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => self::TARGET, '--yes' => true])
            ->expectsOutputToContain('already holds records')
            ->assertFailed();
        $this->assertSame($before, $this->counts(self::TARGET), 'nothing was changed');

        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => self::TARGET, '--yes' => true, '--replace' => true])->assertSuccessful();
        $this->assertSame($this->counts('pgsql'), $this->counts(self::TARGET));
    }

    public function test_an_old_database_that_is_not_up_to_date_is_refused_before_anything_is_touched(): void
    {
        DB::table('migrations')->where('migration', 'like', '%ignore_case_in_emails%')->delete();

        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => self::TARGET, '--yes' => true])
            ->expectsOutputToContain('Run `php artisan migrate` first')
            ->assertFailed();
        $this->assertFalse(DB::connection(self::TARGET)->getSchemaBuilder()->hasTable('users'));
    }

    public function test_nothing_happens_without_a_yes(): void
    {
        $this->artisan('sunates:copy-to-supabase', ['--from' => 'pgsql', '--to' => self::TARGET])
            ->expectsConfirmation('Copy every record now?', 'no')
            ->assertFailed();
        $this->assertFalse(DB::connection(self::TARGET)->getSchemaBuilder()->hasTable('users'));
    }

    // ---- backups --------------------------------------------------------------------------------

    public function test_a_backup_restores_every_record_into_an_empty_database(): void
    {
        $this->someRecords();
        $this->artisan('sunates:backup')->expectsOutputToContain('Saved')->assertSuccessful();
        $files = glob($this->backups.'/sunates-*.jsonl.gz');
        $this->assertCount(1, $files);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4), 'personal data: readable by the site only');

        $expected = $this->counts('pgsql');
        DB::setDefaultConnection(self::TARGET);
        try {
            $this->artisan('sunates:restore', ['--yes' => true])->expectsOutputToContain('Restored')->assertSuccessful();
        } finally {
            DB::setDefaultConnection('pgsql');
        }

        $this->assertSame($expected, $this->counts(self::TARGET));
        $this->assertSame('Ëlla', DB::connection(self::TARGET)->table('alumni_profiles')->where('first_name', 'Ëlla')->value('first_name'));
    }

    public function test_a_restore_will_not_erase_a_database_that_holds_records_unless_told_to(): void
    {
        $this->graduate();
        $this->artisan('sunates:backup')->assertSuccessful();

        $this->artisan('sunates:restore', ['--yes' => true])
            ->expectsOutputToContain('already holds records')
            ->assertFailed();
        $this->assertSame(1, AlumniProfile::count());
    }

    public function test_a_backup_that_was_cut_short_is_refused(): void
    {
        $this->graduate();
        $this->artisan('sunates:backup')->assertSuccessful();
        $file = glob($this->backups.'/sunates-*.jsonl.gz')[0];
        $lines = explode("\n", trim(gzdecode(file_get_contents($file))));
        file_put_contents($file, gzencode(implode("\n", array_slice($lines, 0, -2))."\n")); // lose the end

        DB::setDefaultConnection(self::TARGET);
        try {
            $this->artisan('sunates:restore', [$file, '--yes' => true])
                ->expectsOutputToContain('incomplete')
                ->assertFailed();
        } finally {
            DB::setDefaultConnection('pgsql');
        }
        $this->assertFalse(DB::connection(self::TARGET)->table('alumni_profiles')->exists(), 'nothing half-restored');
    }

    public function test_a_backup_from_another_version_of_the_app_is_refused(): void
    {
        $this->artisan('sunates:backup')->assertSuccessful();
        $file = glob($this->backups.'/sunates-*.jsonl.gz')[0];
        $lines = explode("\n", gzdecode(file_get_contents($file)));
        $header = json_decode($lines[0], true);
        array_pop($header['migrations']);
        $lines[0] = json_encode($header);
        file_put_contents($file, gzencode(implode("\n", $lines)));

        $this->artisan('sunates:restore', [$file, '--yes' => true])
            ->expectsOutputToContain('different version of the app')
            ->assertFailed();
    }

    public function test_old_backups_are_removed_and_one_is_made_every_night(): void
    {
        File::ensureDirectoryExists($this->backups);
        foreach (['20260101-013000', '20260102-013000', '20260103-013000'] as $stamp) {
            touch($this->backups."/sunates-{$stamp}.jsonl.gz");
        }

        $this->artisan('sunates:backup', ['--keep' => 2])->assertSuccessful();

        $left = array_map('basename', glob($this->backups.'/sunates-*.jsonl.gz'));
        $this->assertCount(2, $left);
        $this->assertContains('sunates-20260103-013000.jsonl.gz', $left);

        $nightly = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'sunates:backup'));
        $this->assertNotNull($nightly);
        $this->assertSame('30 1 * * *', $nightly->expression);
    }
}
