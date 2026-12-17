<?php

namespace App\Livewire\Admin;

use App\Enums\EscalationStatus;
use App\Enums\MentorshipStatus;
use App\Enums\SurveyInvitationStatus;
use App\Enums\VerificationStatus;
use App\Models\AlumniProfile;
use App\Models\Student;
use App\Models\SurveyInvitation;
use App\Models\VerificationEscalation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function render()
    {
        $byStatus = AlumniProfile::query()
            ->selectRaw('verification_status, count(*) as n')
            ->groupBy('verification_status')
            ->pluck('n', 'verification_status');

        $count = fn (VerificationStatus $status) => (int) ($byStatus[$status->value] ?? 0);

        // Sent and answered in one query: every trip to the database costs time on a distant server.
        $surveys = SurveyInvitation::query()
            ->selectRaw('count(*) as sent, sum(case when status = ? then 1 else 0 end) as done', [SurveyInvitationStatus::Completed->value])
            ->first();

        $canManage = auth()->user()->canManageRecords();

        return view('livewire.admin.dashboard', [
            'canManage' => $canManage,
            // Work waiting for a person, shown first. Only staff who can act on it see this list.
            'attention' => $canManage ? [
                [
                    'n' => $count(VerificationStatus::Pending),
                    'label' => 'Graduates waiting to be verified',
                    'hint' => 'Check each sign-up against the Registrar\'s records.',
                    'href' => route('admin.verification'),
                    'action' => 'Open the verification queue',
                ],
                [
                    'n' => VerificationEscalation::where('status', EscalationStatus::Open)->count(),
                    'label' => 'Employer enquiries to answer',
                    'hint' => 'Employers who could not confirm a degree online.',
                    'href' => route('admin.verification-enquiries'),
                    'action' => 'Answer enquiries',
                ],
                [
                    'n' => Student::query()
                        ->whereNotNull('mentor_requested_at')
                        ->whereDoesntHave('mentorships', fn ($q) => $q->where('status', MentorshipStatus::Active))
                        ->count(),
                    'label' => 'Students asking for a mentor',
                    'hint' => 'Match each one with an alumnus who has offered to mentor.',
                    'href' => route('admin.mentorship'),
                    'action' => 'Match mentors',
                ],
            ] : [],
            'total' => (int) $byStatus->sum(),
            'verified' => $count(VerificationStatus::Verified),
            'unclaimed' => $count(VerificationStatus::Unclaimed),
            'pending' => $count(VerificationStatus::Pending),
            // "Fresh" = the alumnus themselves updated their record in the last 12 months; the same test drives the FR-7 nudges.
            'fresh' => AlumniProfile::query()->where('profile_updated_at', '>=', now()->subYear())->count(),
            'surveysSent' => (int) $surveys->sent,
            'surveysDone' => (int) $surveys->done,
            'taCandidates' => AlumniProfile::query()->taCandidates()->count(),
            'byYear' => AlumniProfile::query()
                ->selectRaw('graduation_year, count(*) as n')
                ->whereNotNull('graduation_year')
                ->groupBy('graduation_year')
                ->orderByDesc('graduation_year')
                ->limit(8)
                ->get(),
        ]);
    }
}
