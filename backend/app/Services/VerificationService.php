<?php

namespace App\Services;

use App\Enums\VerificationStatus;
use App\Models\AlumniProfile;
use App\Models\User;
use App\Support\StudentNumber;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registrar review of self-declared ("pending") alumni.
 */
class VerificationService
{
    /** @return bool whether the claimed student number became the record's official one */
    public function approve(AlumniProfile $profile, User $staff): bool
    {
        $this->assertPending($profile);

        // Staff approving a claim vouch for it, so the student number the graduate gave becomes the
        // record's official number (and employers can then confirm the degree) when it is in the
        // university format and no other record already holds it. Otherwise it stays a claim, and
        // the caller tells staff what to fix.
        $claimed = StudentNumber::normalise($profile->declared_student_number);
        $usable = StudentNumber::isValid($claimed)
            && ! AlumniProfile::withTrashed()->where('student_number', $claimed)->whereKeyNot($profile->id)->exists();

        $profile->update([
            'verification_status' => VerificationStatus::Verified,
            'verified_at' => now(),
            'verified_by' => $staff->id,
        ] + ($usable ? ['student_number' => $claimed, 'declared_student_number' => null] : []));

        return $usable;
    }

    public function reject(AlumniProfile $profile, User $staff): void
    {
        $this->assertPending($profile);

        $profile->update([
            'verification_status' => VerificationStatus::Rejected,
            'verified_at' => now(),
            'verified_by' => $staff->id,
        ]);
    }

    /**
     * The alumnus really is an imported record (e.g. a misspelt surname stopped the automatic
     * match): attach their account to that record and discard the self-declared shell.
     */
    public function linkToRecord(AlumniProfile $pending, AlumniProfile $record, User $staff): AlumniProfile
    {
        $this->assertPending($pending);

        return DB::transaction(function () use ($pending, $record, $staff) {
            $record = AlumniProfile::query()->lockForUpdate()->findOrFail($record->id);

            if ($record->isClaimed()) {
                throw ValidationException::withMessages(['record' => 'That record already belongs to another account.']);
            }

            $userId = $pending->user_id;
            // user_id is unique, so release it from the shell before handing it to the record.
            $pending->update(['user_id' => null]);

            $record->fill([
                'user_id' => $userId,
                'email' => $pending->email ?? $record->email,
                'phone' => $pending->phone ?? $record->phone,
                'whatsapp_number' => $pending->whatsapp_number ?? $record->whatsapp_number,
                'country' => $pending->country ?? $record->country,
                'city' => $pending->city ?? $record->city,
                'employment_status' => $pending->employment_status ?? $record->employment_status,
                'further_study_status' => $pending->further_study_status ?? $record->further_study_status,
                'further_study_institution' => $pending->further_study_institution ?? $record->further_study_institution,
                'further_study_programme' => $pending->further_study_programme ?? $record->further_study_programme,
                'verification_status' => VerificationStatus::Verified,
                'claimed_at' => $pending->claimed_at ?? now(),
                'verified_at' => now(),
                'verified_by' => $staff->id,
                'consented_at' => $pending->consented_at,
                'profile_updated_at' => $pending->profile_updated_at,
            ])->save();

            $pending->employmentRecords()->update(['alumni_profile_id' => $record->id]);
            $pending->forceDelete();

            return $record;
        });
    }

    /**
     * Unclaimed imported records that might be the same person as a pending claim.
     *
     * @return Collection<int, AlumniProfile>
     */
    public function candidateRecords(AlumniProfile $pending)
    {
        return AlumniProfile::query()
            ->whereNull('user_id')
            ->where(function ($q) use ($pending) {
                $q->whereSurname($pending->last_name);

                if ($pending->declared_student_number) {
                    $q->orWhere('student_number', $pending->declared_student_number);
                }
            })
            ->when($pending->graduation_year, fn ($q, $year) => $q->orderByRaw('CASE WHEN graduation_year = ? THEN 0 ELSE 1 END', [$year]))
            ->with('programme.department.school')
            ->limit(10)
            ->get();
    }

    private function assertPending(AlumniProfile $profile): void
    {
        if ($profile->verification_status !== VerificationStatus::Pending) {
            throw ValidationException::withMessages(['profile' => 'Only pending profiles can be reviewed.']);
        }
    }
}
