<?php

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Enums\VerificationStatus;
use App\Livewire\Admin\AlumniDirectory;
use App\Livewire\Admin\FollowUp;
use App\Livewire\Admin\Outcomes;
use App\Models\AlumniProfile;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Services\VerificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Things MySQL did by itself and PostgreSQL does not: ignoring case and accents, and shrugging at odd input. */
class DatabasePortabilityTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $this->seed(RoleSeeder::class);

        return User::factory()->create(['role_id' => Role::idFor(RoleSlug::IctAdmin)]);
    }

    public function test_people_sign_in_however_they_capitalise_their_email(): void
    {
        User::factory()->alumnus()->create(['email' => 'Amina@Example.com', 'password' => 'a-good-passphrase']);

        $this->postJson('/api/v1/auth/login', ['email' => 'aMINA@example.COM', 'password' => 'a-good-passphrase'])->assertOk();
    }

    public function test_one_email_cannot_have_two_accounts_by_changing_its_case(): void
    {
        User::factory()->create(['email' => 'amina@example.com']);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['email' => 'AMINA@example.com']);
    }

    public function test_an_email_with_an_accent_is_a_different_email(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('MySQL\'s collation treats these as equal.');
        }
        User::factory()->create(['email' => 'amina@example.com']);

        $this->assertFalse(User::query()->where('email', 'amína@example.com')->exists());
    }

    public function test_a_school_spelt_with_other_capitals_is_the_same_school(): void
    {
        $school = School::query()->create(['name' => 'School of Science']);

        $this->assertTrue($school->is(School::query()->firstOrCreate(['name' => 'SCHOOL OF SCIENCE'])));
    }

    public function test_searches_ignore_case_and_accents(): void
    {
        $match = AlumniProfile::factory()->create(['first_name' => 'Renée', 'last_name' => 'Akello']);
        AlumniProfile::factory()->create(['first_name' => 'Peter', 'last_name' => 'Ojok']);

        foreach (['renee', 'RENÉE', 'aKeLLo'] as $term) {
            $this->assertSame([$match->id], AlumniProfile::query()->search($term)->pluck('id')->all(), $term);
        }
    }

    public function test_a_candidate_record_is_found_by_surname_whatever_its_case_and_the_same_year_comes_first(): void
    {
        $noYear = AlumniProfile::factory()->create(['last_name' => 'OKELLO', 'graduation_year' => null, 'user_id' => null]);
        $sameYear = AlumniProfile::factory()->create(['last_name' => 'Okello', 'graduation_year' => 2022, 'user_id' => null]);
        $pending = AlumniProfile::factory()->make(['last_name' => 'okello', 'graduation_year' => 2022, 'verification_status' => VerificationStatus::Pending]);

        $this->assertSame([$sameYear->id, $noYear->id], app(VerificationService::class)->candidateRecords($pending)->pluck('id')->all());
    }

    public function test_jobs_without_a_start_date_come_last(): void
    {
        $profile = AlumniProfile::factory()->create();
        foreach (['Undated' => null, 'Old' => '2019-01-01', 'New' => '2023-01-01'] as $employer => $start) {
            $profile->employmentRecords()->create(['employer' => $employer, 'job_title' => 'Analyst', 'start_date' => $start, 'is_current' => false]);
        }

        $this->assertSame(['New', 'Old', 'Undated'], $profile->employmentRecords()->newestFirst()->pluck('employer')->all());
    }

    public function test_odd_filters_and_addresses_are_not_server_errors(): void
    {
        $staff = $this->staff();

        foreach (['abc', '99999', '999999999999999999999999', "1' OR '1'='1"] as $odd) {
            Livewire::actingAs($staff)->test(AlumniDirectory::class)
                ->set('schoolId', $odd)->assertOk()->set('departmentId', $odd)->assertOk()
                ->set('programmeId', $odd)->set('year', $odd)->assertOk();
            Livewire::actingAs($staff)->test(FollowUp::class)->set('programme', $odd)->set('year', $odd)->assertOk();
            Livewire::actingAs($staff)->test(Outcomes::class)->set('schoolId', $odd)->set('yearFrom', $odd)->set('yearTo', $odd)->assertOk();
        }

        foreach (['/admin/alumni/abc', '/admin/surveys/abc/responses', '/admin/alumni/99999999999999999999'] as $url) {
            $this->actingAs($staff)->get($url)->assertNotFound();
        }

        $this->actingAs($staff)->getJson('/admin/alumni/export?year=99999')->assertOk();
    }
}
