<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * On MySQL these columns compare without regard to case, and the app relies on it: one account per
 * email however it is typed, and one "School of Science" however a spreadsheet spells it. PostgreSQL
 * compares exactly unless told otherwise, so tell it. Nothing to do on MySQL.
 */
return new class extends Migration
{
    private const REFERENCE_TABLES = ['schools', 'departments', 'programmes'];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Emails: ignore case only. Accents must count, or a look-alike address could reach someone else's account.
        DB::statement("CREATE COLLATION IF NOT EXISTS sunates_ci (provider = icu, locale = 'und-u-ks-level2', deterministic = false)");
        // Reference names: ignore case and accents.
        DB::statement("CREATE COLLATION IF NOT EXISTS sunates_ci_ai (provider = icu, locale = 'und-u-ks-level1', deterministic = false)");

        DB::statement('ALTER TABLE users ALTER COLUMN email TYPE varchar(255) COLLATE sunates_ci');
        foreach (self::REFERENCE_TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN name TYPE varchar(255) COLLATE sunates_ci_ai");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE users ALTER COLUMN email TYPE varchar(255) COLLATE "default"');
        foreach (self::REFERENCE_TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN name TYPE varchar(255) COLLATE \"default\"");
        }

        DB::statement('DROP COLLATION IF EXISTS sunates_ci');
        DB::statement('DROP COLLATION IF EXISTS sunates_ci_ai');
    }
};
